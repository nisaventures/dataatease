<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Services\Application\ApplicationContext;
use App\Services\Application\ApplicationForm;
use App\Services\OrderPlacement;
use App\Services\OrderWorkbook;
use App\Support\Audit;
use App\Support\Phone;
use App\Support\SimpleXlsx;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use RuntimeException;

/**
 * Order Upload (round 24, replaces Bulk Upload): the client downloads an Excel template made
 * for their company (their packages and the searches), fills in ONE applicant, and uploads it.
 * The portal shows what it read and any problems; nothing is created until they confirm.
 * One file = one order, so a mistake can never affect more than one applicant.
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
        $bytes = SimpleXlsx::write(self::rows($company), $this->bundles($company)->pluck('name')->all());

        return response($bytes, 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="Data At Ease Order Template.xlsx"',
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
            ['cells' => ['One applicant per file. Fill in the shaded cells, save the file, and upload it in the Client Portal under New Order > Batch Order. Fields marked * are required. Choose who completes the application: the applicant (we email them a secure link) or you, in this file.'], 'style' => 'note'],
            ['cells' => ['Field', 'Your Entry', 'Instructions'], 'style' => 'header'],
            ['cells' => ['Applicant'], 'style' => 'section'],
            $field('first_name', 'First Name', true, 'As shown on the applicant\'s ID.'),
            $field('last_name', 'Last Name', true, 'As shown on the applicant\'s ID.'),
            $field('email', 'Email', true, 'The applicant\'s email address.'),
            $field('phone', 'Phone', false, 'For example, 404-555-0101. Required if you complete the application in this file.'),
            ['cells' => ['Order'], 'style' => 'section'],
            $field('instructions', 'Notes for Data At Ease', $notesRequired, $notesRequired ? 'Required for your company. Anything Data At Ease should know about this order.' : 'Optional. Anything Data At Ease should know about this order.'),
            ['cells' => ['Who Completes the Application? *', $values['fill_mode'] ?? OrderWorkbook::BY_APPLICANT, 'Choose “'.OrderWorkbook::BY_CLIENT.'” to fill in the whole application below; the applicant then only signs the Disclosure and Authorization.', 'fill_mode'], 'style' => 'required', 'list' => [OrderWorkbook::BY_APPLICANT, OrderWorkbook::BY_CLIENT]],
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
        $request->validate(['file' => ['required', 'file', 'max:2048']], ['file.required' => 'Choose the filled-in order template (.xlsx).']);
        $file = $request->file('file');
        if (mb_strtolower($file->getClientOriginalExtension()) !== 'xlsx') {
            return back()->withErrors(['file' => 'Upload the Excel order template (.xlsx). Download it above if you do not have it.']);
        }

        try {
            $cells = SimpleXlsx::read($file->getRealPath());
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
        $reference = mb_substr($by['client_reference'] ?? '', 0, 100) ?: null;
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
        // Completed in the file: check the whole application with the online form's rules.
        $byClient = mb_strtolower($by['fill_mode'] ?? '') === mb_strtolower(OrderWorkbook::BY_CLIENT);
        $application = null;
        $sections = [];
        if ($byClient && $productIds) {
            [$application, $problems] = OrderWorkbook::read($by, $applicant, $productIds);
            $errors = array_merge($errors, $problems);
            $sections = ['Personal Details', 'Current Address'];
            foreach ($application['entries'] as $section => $entries) {
                $n = count($entries);
                $sections[] = config("screening.sections.{$section}.label").(isset(OrderWorkbook::COPIES[$section]) ? ' ('.$n.' '.str(config("screening.sections.{$section}.entry", 'entry'))->plural($n).')' : '');
            }
        }

        if ($applicant['email'] !== '' && Order::where('company_id', $company->id)->whereIn('status', ['invited', 'requested', 'ongoing'])
            ->whereHas('applicant', fn ($a) => $a->where('email', $applicant['email']))->exists()) {
            $notes[] = 'There is already an open order for this email address. Check that this is not a duplicate.';
        }

        $request->session()->put('order_upload.preview', [
            'applicant' => $applicant, 'client_reference' => $reference, 'instructions' => $instructions,
            'bundle_id' => $bundle?->id, 'bundle' => $bundle?->name, 'product_ids' => $productIds,
            'products' => Product::whereIn('id', $productIds)->ordered()->pluck('name')->all(),
            'errors' => $errors, 'notes' => $notes, 'file' => mb_substr($file->getClientOriginalName(), 0, 120),
            'by_client' => $byClient, 'application' => $application, 'sections' => $sections,
        ]);

        return to_route('portal.orders.bulk');
    }

    /** Step 2: create the order and email the applicant. */
    public function confirm(Request $request, OrderPlacement $placement): RedirectResponse
    {
        $preview = $request->session()->pull('order_upload.preview');
        abort_unless($preview, 410, 'This upload has expired. Please upload the file again.');
        if ($preview['errors']) {
            return to_route('portal.orders.bulk')->withErrors(['file' => 'Please correct the file and upload it again.']);
        }
        $user = $request->user('client');
        $company = $user->company;
        $bundle = $preview['bundle_id'] ? $company->bundles()->find($preview['bundle_id']) : null;

        if (! empty($preview['by_client'])) {
            $request->session()->put('order_upload.preview', $preview); // kept if the box below is not ticked
            $request->validate(['confirm' => ['accepted']], ['confirm.accepted' => 'Please confirm that the applicant provided this information.']);
            $request->session()->forget('order_upload.preview');
            $order = DB::transaction(function () use ($placement, $company, $user, $preview, $bundle) {
                $order = $placement->place($company, $user, $preview['applicant'], $preview['product_ids'], $bundle, 'client', $preview['client_reference'], $preview['instructions'], 'Batch Order', ['file' => $preview['file'], 'application' => 'completed in the file']);
                $this->saveApplication($order, $user, $preview['application']);

                return $order;
            });

            return to_route('portal.orders.show', $order)->withFragment('signed-release')->with('status',
                'Order '.$order->reference.' created with the application from your file. One step left: have the applicant sign the Disclosure and Authorization, then upload it below.');
        }

        $order = $placement->place($company, $user, $preview['applicant'], $preview['product_ids'], $bundle, 'applicant', $preview['client_reference'], $preview['instructions'], 'Batch Order', ['file' => $preview['file'], 'application' => 'by the applicant']);
        $sent = $placement->sendInvitation($order, $user)['sent'];

        return to_route('portal.orders.show', $order)->with($sent ? 'status' : 'warning',
            $sent ? 'Order '.$order->reference.' created. We emailed '.$order->applicant->fullName().' a secure link to complete the form.'
                : 'Order '.$order->reference.' created, but the email to the applicant could not be sent. Use Resend on this page.');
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
        $request->session()->forget('order_upload.preview');

        return to_route('portal.orders.bulk');
    }

    private function bundles(Company $company)
    {
        return $company->bundles()->where('is_active', true)->orderBy('name')->get();
    }
}
