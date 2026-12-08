<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Services\OrderPlacement;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Bulk onboarding (CP-03): upload a spreadsheet (CSV) of applicants, check it,
 * then create one order per row and email each applicant their own link.
 */
class BulkOrderController extends Controller
{
    public const MAX_ROWS = 200;

    public const COLUMNS = ['first_name', 'last_name', 'email', 'phone', 'client_reference'];

    public function create(Request $request): View
    {
        $company = $request->user('client')->company;

        return view('portal.orders.bulk', [
            'bundles' => $company->bundles()->where('is_active', true)->with(['products' => fn ($q) => $q->where('status', 'active')])->orderBy('name')->get(),
            'products' => ProductCategory::group(Product::active()->ordered()->get()),
            'preview' => $request->session()->get('bulk.preview'),
        ]);
    }

    public function template(): StreamedResponse
    {
        return response()->streamDownload(function () {
            $out = fopen('php://output', 'w');
            fputcsv($out, self::COLUMNS);
            fputcsv($out, ['Jamie', 'Rivera', 'jamie.rivera@example.com', '404-555-0101', 'REQ-1001']);
            fclose($out);
        }, 'data-at-ease-bulk-applicants.csv', ['Content-Type' => 'text/csv']);
    }

    /** Step 1: read and check the file; nothing is created yet. */
    public function preview(Request $request): RedirectResponse
    {
        $company = $request->user('client')->company;
        $data = $request->validate([
            'file' => ['required', 'file', 'max:2048', 'mimes:csv,txt'],
            'bundle_id' => ['nullable', 'integer', Rule::exists('bundles', 'id')->where('company_id', $company->id)->where('is_active', true)->whereNull('deleted_at')],
            'products' => ['array'],
            'products.*' => ['integer', Rule::exists('products', 'id')->where('status', 'active')],
        ], ['file.mimes' => 'Upload a CSV file. In Excel, use File > Save As > CSV.']);

        $bundle = ($data['bundle_id'] ?? null) ? $company->bundles()->find($data['bundle_id']) : null;
        $productIds = array_values(array_unique(array_merge($bundle ? $bundle->products()->where('status', 'active')->pluck('products.id')->all() : [], $data['products'] ?? [])));
        if (! $productIds) {
            return back()->withErrors(['products' => 'Choose a cluster or at least one search for these applicants.']);
        }

        $rows = $this->readCsv($request->file('file')->getRealPath());
        if (isset($rows['error'])) {
            return back()->withErrors(['file' => $rows['error']]);
        }

        $seen = [];
        $checked = [];
        foreach ($rows as $i => $row) {
            $errors = [];
            foreach (['first_name' => 'First name', 'last_name' => 'Last name', 'email' => 'Email'] as $key => $label) {
                if (trim((string) ($row[$key] ?? '')) === '') {
                    $errors[] = "{$label} is missing";
                }
            }
            $email = mb_strtolower(trim((string) ($row['email'] ?? '')));
            if ($email !== '' && ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $errors[] = 'The email address is not valid';
            }
            if ($email !== '' && isset($seen[$email])) {
                $errors[] = 'Same email as row '.$seen[$email];
            }
            foreach (['first_name' => 100, 'last_name' => 100, 'phone' => 40, 'client_reference' => 100] as $key => $max) {
                if (mb_strlen((string) ($row[$key] ?? '')) > $max) {
                    $errors[] = str_replace('_', ' ', ucfirst($key))." is longer than {$max} characters";
                }
            }
            $seen[$email] ??= $i + 2;
            $checked[] = ['line' => $i + 2, 'data' => array_map(fn ($v) => trim((string) $v), $row) + ['email' => $email], 'errors' => $errors];
        }

        $request->session()->put('bulk.preview', [
            'rows' => $checked,
            'product_ids' => $productIds,
            'bundle_id' => $bundle?->id,
            'products' => Product::whereIn('id', $productIds)->orderBy('sort')->pluck('name')->all(),
            'file' => mb_substr($request->file('file')->getClientOriginalName(), 0, 120),
        ]);

        return to_route('portal.orders.bulk');
    }

    /** Step 2: create the orders for every valid row and email the applicants. */
    public function confirm(Request $request, OrderPlacement $placement): RedirectResponse
    {
        $preview = $request->session()->pull('bulk.preview');
        abort_unless($preview, 410, 'This upload has expired. Please upload the file again.');
        $user = $request->user('client');
        $company = $user->company;
        $bundle = $preview['bundle_id'] ? $company->bundles()->find($preview['bundle_id']) : null;

        $created = 0;
        $notEmailed = 0;
        foreach ($preview['rows'] as $row) {
            if ($row['errors']) {
                continue;
            }
            try {
                $order = $placement->place($company, $user, $row['data'], $preview['product_ids'], $bundle, 'applicant', $row['data']['client_reference'] ?: null);
            } catch (RuntimeException) {
                continue;
            }
            $created++;
            $notEmailed += $placement->sendInvitation($order, $user)['sent'] ? 0 : 1;
        }

        $skipped = collect($preview['rows'])->filter(fn ($r) => $r['errors'])->count();
        $message = "{$created} ".str('order')->plural($created).' created and applicants invited.'.($skipped ? " {$skipped} ".str('row')->plural($skipped).' with problems were skipped.' : '');

        return to_route('portal.orders.index')->with($notEmailed ? 'warning' : 'status', $message.($notEmailed ? " {$notEmailed} invitation emails could not be sent; use Resend on those orders." : ''));
    }

    public function cancel(Request $request): RedirectResponse
    {
        $request->session()->forget('bulk.preview');

        return to_route('portal.orders.bulk');
    }

    /** @return array<int, array<string, string>>|array{error: string} */
    private function readCsv(string $path): array
    {
        $handle = fopen($path, 'r');
        $first = fgets($handle);
        if ($first === false) {
            return ['error' => 'The file is empty.'];
        }
        $first = preg_replace('/^\xEF\xBB\xBF/', '', $first); // Excel's byte-order mark
        $delimiter = substr_count($first, ';') > substr_count($first, ',') ? ';' : ',';
        $header = array_map(fn ($h) => str_replace([' ', '-'], '_', mb_strtolower(trim($h))), str_getcsv($first, $delimiter));

        $aliases = ['firstname' => 'first_name', 'first' => 'first_name', 'lastname' => 'last_name', 'last' => 'last_name', 'surname' => 'last_name',
            'email_address' => 'email', 'e_mail' => 'email', 'telephone' => 'phone', 'phone_number' => 'phone', 'reference' => 'client_reference', 'your_reference' => 'client_reference'];
        $header = array_map(fn ($h) => $aliases[$h] ?? $h, $header);
        foreach (['first_name', 'last_name', 'email'] as $required) {
            if (! in_array($required, $header, true)) {
                fclose($handle);

                return ['error' => "The first row must be the column names. Missing column: {$required}. Download the template to see the layout."];
            }
        }

        $rows = [];
        while (($line = fgetcsv($handle, 0, $delimiter)) !== false) {
            if (count(array_filter($line, fn ($v) => trim((string) $v) !== '')) === 0) {
                continue;
            }
            if (count($rows) >= self::MAX_ROWS) {
                fclose($handle);

                return ['error' => 'The file has more than '.self::MAX_ROWS.' applicants. Split it into smaller files.'];
            }
            $row = [];
            foreach (self::COLUMNS as $column) {
                $index = array_search($column, $header, true);
                $row[$column] = $index === false ? '' : ($line[$index] ?? '');
            }
            $rows[] = $row;
        }
        fclose($handle);

        return $rows ?: ['error' => 'The file has column names but no applicants.'];
    }
}
