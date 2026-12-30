<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\Document;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Services\Application\ApplicationContext;
use App\Services\Application\ApplicationForm;
use App\Services\Application\FormSubmitter;
use App\Services\OrderPlacement;
use App\Services\OrderWorkbook;
use App\Services\Reports;
use App\Support\Audit;
use App\Support\Phone;
use App\Support\SimpleXlsx;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\View\View;
use RuntimeException;

/**
 * Batch Order (round 24; reworked in round 25): the client downloads an Excel template made for
 * their company and the blank Disclosure and Authorization, completes the whole application for
 * ONE applicant in the file, has the applicant sign the authorization, and uploads both. The
 * portal shows what it read and any problems; nothing is created until they confirm. The order
 * is then placed and goes straight to Requested. One file = one order.
 */
class BulkOrderController extends Controller
{
    private const YES = ['yes', 'y', 'x', 'true', '1', '✓'];

    public function create(Request $request): View
    {
        return view('portal.orders.bulk', ['preview' => $request->session()->get('order_upload.preview')]);
    }

    public function template(Request $request): Response
    {
        $company = $request->user('client')->company;
        $bytes = SimpleXlsx::write(self::rows($company), $this->bundles($company)->pluck('name')->all(), 'Order', OrderWorkbook::tables());

        return response($bytes, 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="Data At Ease Order Template.xlsx"',
        ]);
    }

    /** The blank Disclosure and Authorization (PDF) for the applicant to sign, with this company's wording. */
    public function release(Request $request, Reports $reports): Response
    {
        $company = $request->user('client')->company;
        Audit::event('release_form_printed', $company, ['for' => 'Batch Order']);

        return response($reports->blankReleasePdf($company), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="Disclosure and Authorization - '.rtrim(preg_replace('/[^A-Za-z0-9 .,&-]/', '', $company->name), ' .').'.pdf"',
        ]);
    }

    /**
     * The template's rows: title, instructions, applicant and order fields, then every search.
     * Column D (hidden) holds the key the upload is read by, so labels can be changed safely.
     *
     * @param  array<string, string>  $values  Prefilled values by key (used by the tests).
     */
    public static function rows(Company $company, array $values = []): array
    {
        $notesRequired = (bool) $company->setting('order_notes_required');
        $field = fn (string $key, string $label, bool $required, string $help, ?string $list = null) => [
            'cells' => [$label.($required ? ' *' : ''), $values[$key] ?? '', $help, $key], 'style' => $required ? 'required' : 'field', 'list' => $list,
        ];
        $rows = [
            ['cells' => ['Data At Ease Employment Screening Order'], 'style' => 'title'],
            ['cells' => ['One applicant per file. Fill in the shaded cells here and on the Employers, Schools, References and Licenses tabs (as the searches need), save the file, and upload it with the signed Disclosure and Authorization under New Order > Batch Order. Fields marked * are required.'], 'style' => 'note'],
            ['cells' => ['Field', 'Your Entry', 'Instructions'], 'style' => 'header'],
            ['cells' => ['Applicant'], 'style' => 'section'],
            $field('first_name', 'First Name', true, 'As shown on the applicant\'s ID.'),
            ...OrderWorkbook::identityRows($values, ['middle_name']),
            $field('last_name', 'Last Name', true, 'As shown on the applicant\'s ID.'),
            $field('email', 'Email', true, 'The applicant\'s email address.'),
            $field('phone', 'Phone', true, 'For example, 404-555-0101.'),
            ...OrderWorkbook::identityRows($values),
            ['cells' => ['Order'], 'style' => 'section'],
            $field('instructions', 'Notes for Data At Ease', $notesRequired, $notesRequired ? 'Required for your company. Anything Data At Ease should know about this order.' : 'Optional. Anything Data At Ease should know about this order.'),
            $field('package', 'Package', false, 'Choose one of your packages from the list, or leave it empty and choose searches below.', 'packages'),
            ['cells' => ['Searches'], 'style' => 'section'],
            ['cells' => ['If you chose a package, leave this part empty. Otherwise choose Yes for each search to order.'], 'style' => 'note'],
        ];
        foreach (ProductCategory::group(Product::active()->ordered()->get()) as $category => $products) {
            foreach ($products as $product) {
                $rows[] = ['cells' => [$product->name, $values['product:'.$product->id] ?? '', ProductCategory::label($category), 'product:'.$product->id], 'style' => 'field', 'list' => 'yesno'];
            }
        }

        return array_merge($rows, OrderWorkbook::rows($values));
    }

    /** Step 1: read and check the file; nothing is created yet. */
    public function preview(Request $request): RedirectResponse
    {
        $company = $request->user('client')->company;
        $request->validate([
            'file' => ['required', 'file', 'max:2048'],
            'release' => ['required', 'file', 'max:'.config('screening.upload_max_kb'), 'mimes:'.implode(',', config('screening.upload_mimes'))],
        ], [
            'file.required' => 'Choose the filled-in order template (.xlsx).',
            'release.required' => 'Choose the Disclosure and Authorization signed by the applicant.',
            'release.mimes' => 'Upload the signed authorization as a PDF or a photo (JPG, PNG, HEIC, WEBP).',
            'release.max' => 'The signed authorization can be up to 10 MB.',
        ]);
        $file = $request->file('file');
        if (mb_strtolower($file->getClientOriginalExtension()) !== 'xlsx') {
            return back()->withErrors(['file' => 'Upload the Excel order template (.xlsx). Download it above if you do not have it.']);
        }

        try {
            $sheets = SimpleXlsx::readAll($file->getRealPath());
            $cells = reset($sheets);
        } catch (RuntimeException $e) {
            return back()->withErrors(['file' => $e->getMessage().' Please download the template again and fill it in.']);
        }
        $by = [];
        foreach ($cells as $row) {
            if (! empty($row['D'])) {
                $by[$row['D']] = trim((string) ($row['B'] ?? ''));
            }
        }
        if (! array_key_exists('email', $by) || ! array_key_exists('first_name', $by)) {
            return back()->withErrors(['file' => 'This is not the Data At Ease order template. Download the template above, fill it in and upload it.']);
        }

        $errors = [];
        $notes = [];
        $applicant = ['first_name' => $by['first_name'] ?? '', 'last_name' => $by['last_name'] ?? '', 'email' => mb_strtolower($by['email'] ?? ''), 'phone' => Phone::format($by['phone'] ?? '') ?: null];
        foreach (['first_name' => 'First Name', 'last_name' => 'Last Name', 'email' => 'Email'] as $key => $label) {
            if ($applicant[$key] === '') {
                $errors[] = "{$label} is missing.";
            }
        }
        if ($applicant['email'] !== '' && ! filter_var($applicant['email'], FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'The email address is not valid.';
        }
        foreach (['first_name' => 100, 'last_name' => 100, 'phone' => 40] as $key => $max) {
            if (mb_strlen((string) $applicant[$key]) > $max) {
                $errors[] = ucwords(str_replace('_', ' ', $key))." is longer than {$max} characters.";
            }
        }
        $instructions = ($by['instructions'] ?? '') ?: null;
        if ($company->setting('order_notes_required') && ! $instructions) {
            $errors[] = 'Notes for Data At Ease are required for your company.';
        }
        if ($instructions && mb_strlen($instructions) > 2000) {
            $errors[] = 'Notes for Data At Ease are longer than 2,000 characters.';
        }

        $chosen = collect($by)->filter(fn ($v, $k) => str_starts_with((string) $k, 'product:') && in_array(mb_strtolower($v), self::YES, true))
            ->keys()->map(fn ($k) => (int) substr($k, 8))->all();
        $bundle = null;
        if (($name = $by['package'] ?? '') !== '') {
            $bundle = $this->bundles($company)->first(fn ($b) => mb_strtolower($b->name) === mb_strtolower($name));
            if (! $bundle) {
                $errors[] = "There is no package named “{$name}”. Choose one from the list, or leave it empty and choose searches.";
            } elseif ($chosen) {
                $notes[] = 'A package was chosen, so the searches marked Yes were not added.';
            }
        }
        $productIds = $bundle
            ? $bundle->products()->where('status', 'active')->pluck('products.id')->all()
            : Product::active()->whereIn('id', $chosen)->pluck('id')->all();
        if (! $productIds && ! $bundle) {
            $errors[] = 'Choose a package, or choose Yes for at least one search.';
        }
        // The whole application, checked with the online form's rules.
        $application = null;
        $sections = [];
        if ($productIds) {
            [$application, $problems] = OrderWorkbook::read($by, $applicant, $productIds, OrderWorkbook::tableRows($sheets));
            $errors = array_merge($errors, $problems);
            $sections = ['Personal Details', 'Current Address'];
            foreach ($application['entries'] as $section => $entries) {
                $n = count($entries);
                $sections[] = ($section === 'address_history' ? 'Previous Address' : config("screening.sections.{$section}.label")).(isset(OrderWorkbook::TABLES[$section]) ? ' ('.$n.' '.str(config("screening.sections.{$section}.entry", 'entry'))->plural($n).')' : '');
            }
        }

        // Keep the signed authorization until the order is placed (or the upload is started again).
        $this->forgetRelease($request);
        $release = $request->file('release');
        $releasePath = $release->storeAs('batch-order-uploads', Str::random(40).'.'.strtolower($release->extension() ?: 'bin'), 'local');

        if ($applicant['email'] !== '' && Order::where('company_id', $company->id)->whereIn('status', ['invited', 'requested', 'ongoing'])
            ->whereHas('applicant', fn ($a) => $a->where('email', $applicant['email']))->exists()) {
            $notes[] = 'There is already an open order for this email address. Check that this is not a duplicate.';
        }

        $request->session()->put('order_upload.preview', [
            'applicant' => $applicant, 'instructions' => $instructions,
            'bundle_id' => $bundle?->id, 'bundle' => $bundle?->name, 'product_ids' => $productIds,
            'products' => Product::whereIn('id', $productIds)->ordered()->pluck('name')->all(),
            'errors' => $errors, 'notes' => $notes, 'file' => mb_substr($file->getClientOriginalName(), 0, 120),
            'application' => $application, 'sections' => $sections,
            'release' => ['path' => $releasePath, 'name' => mb_substr($release->getClientOriginalName(), 0, 200), 'mime' => $release->getMimeType() ?? 'application/octet-stream'],
        ]);

        return to_route('portal.orders.bulk');
    }

    /** Step 2: place the order with the application and the signed authorization; it moves to Requested. */
    public function confirm(Request $request, OrderPlacement $placement): RedirectResponse
    {
        $preview = $request->session()->get('order_upload.preview');
        abort_unless($preview, 410, 'This upload has expired. Please upload the file again.');
        if ($preview['errors'] || empty($preview['application'])) {
            return to_route('portal.orders.bulk')->withErrors(['file' => 'Please correct the file and upload it again.']);
        }
        $request->validate(['confirm' => ['accepted']], ['confirm.accepted' => 'Please confirm that the applicant provided this information and signed the authorization.']);
        $disk = Storage::disk('local');
        if (empty($preview['release']['path']) || ! $disk->exists($preview['release']['path'])) {
            $request->session()->forget('order_upload.preview');

            return to_route('portal.orders.bulk')->withErrors(['file' => 'This upload has expired. Please upload both files again.']);
        }
        $request->session()->forget('order_upload.preview');
        $user = $request->user('client');
        $company = $user->company;
        $bundle = $preview['bundle_id'] ? $company->bundles()->find($preview['bundle_id']) : null;

        $form = DB::transaction(function () use ($placement, $company, $user, $preview, $bundle, $disk) {
            $order = $placement->place($company, $user, $preview['applicant'], $preview['product_ids'], $bundle, 'client', null, $preview['instructions'], 'Batch Order', ['file' => $preview['file'], 'authorization' => $preview['release']['name']]);
            $this->saveApplication($order, $user, $preview['application']);
            $doc = Document::storeContents($order, $disk->get($preview['release']['path']), $preview['release']['name'], $preview['release']['mime'], 'signed_release', $user);
            Audit::event('release_uploaded', $order, ['document' => $doc->uuid, 'by' => 'client'], 'Signed authorization uploaded with the Batch Order');
            $form = new ApplicationForm(new ApplicationContext($order->fresh(), 'client', $user, 'portal.orders.form.', ['order' => $order->uuid]));
            foreach ($form->pages()->where('type', 'release') as $page) {
                $form->markComplete($page);
            }

            return $form;
        });
        $disk->delete($preview['release']['path']);
        $order = $form->order();

        if ($form->isReadyToSubmit()) {
            FormSubmitter::submit($form->context, 'Submitted through Batch Order with the signed authorization');

            return to_route('portal.orders.show', $order)->with('status', 'Order '.$order->reference.' placed and submitted. It is now Requested, and Data At Ease will review it.');
        }

        return to_route('portal.orders.show', $order)->with('warning', 'Order '.$order->reference.' placed. One more step is needed before it can be submitted: open the form and finish it.');
    }

    private function forgetRelease(Request $request): void
    {
        $path = $request->session()->get('order_upload.preview.release.path');
        if ($path) {
            Storage::disk('local')->delete($path);
        }
    }

    /**
     * Save the application from the file as if it had been completed on the applicant's behalf:
     * personal details, entries, the disclosures acknowledged on their behalf, and every page
     * marked complete except the signed authorization (and any required photo ID).
     */
    private function saveApplication(Order $order, $user, array $application): void
    {
        $order->applicant->fill($application['identity'])->save();
        $author = ['entered_by_type' => $user->getMorphClass(), 'entered_by_id' => $user->getKey()];
        $order->entries()->create(['section_key' => 'address', 'data' => $application['address']] + $author);
        foreach ($application['entries'] as $section => $entries) {
            foreach (array_values($entries) as $i => $data) {
                $order->entries()->create(['section_key' => $section, 'data' => $data, 'sort' => $i + 1] + $author);
            }
        }

        $form = new ApplicationForm(new ApplicationContext($order->fresh(), 'client', $user, 'portal.orders.form.', ['order' => $order->uuid]));
        foreach ($form->pages() as $page) {
            if (in_array($page->type, ['release', 'review'], true) || ($page->type === 'documents' && ($page->settings['required'] ?? false))) {
                continue;
            }
            if ($page->type === 'consent' && $page->consent && ($page->consent['version_id'] ?? null)) {
                $order->consents()->firstOrCreate(['page_key' => $page->key], [
                    'consent_document_version_id' => $page->consent['version_id'],
                    'text_sha256' => hash('sha256', $form->text($page->consent['body'])),
                    'copy_requested' => false,
                    'on_behalf_by_type' => $user->getMorphClass(), 'on_behalf_by_id' => $user->getKey(),
                    'signed_at' => now(), 'ip_address' => request()->ip(), 'user_agent' => mb_substr((string) request()->userAgent(), 0, 255),
                ]);
            }
            $form->markComplete($page);
        }
        Audit::event('order_application_uploaded', $order, ['sections' => array_keys($application['entries'])], 'Application completed in the Batch Order file');
    }

    public function cancel(Request $request): RedirectResponse
    {
        $this->forgetRelease($request);
        $request->session()->forget('order_upload.preview');

        return to_route('portal.orders.bulk');
    }

    private function bundles(Company $company)
    {
        return $company->bundles()->where('is_active', true)->orderBy('name')->get();
    }
}
