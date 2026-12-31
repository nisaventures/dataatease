<?php

namespace App\Http\Controllers\Ops\Sales;

use App\Http\Controllers\Controller;
use App\Models\SalesLead;
use App\Support\Phone;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Sales outreach (round 26): a list of companies Data At Ease has reached out to. Each company
 * holds its entries (person, email, phone, a link such as LinkedIn, a note); the date and time
 * of each entry is recorded automatically. Operations Console only.
 */
class SalesController extends Controller
{
    public function index(Request $request): View
    {
        $q = trim((string) $request->query('q'));
        $leads = SalesLead::query()
            ->with(['latestContact.staff'])
            ->withCount('contacts')
            ->when($q !== '', function ($query) use ($q) {
                $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q).'%';
                $query->where(fn ($w) => $w->where('company_name', 'like', $like)
                    ->orWhereHas('contacts', fn ($c) => $c->where('person_name', 'like', $like)->orWhere('email', 'like', $like)->orWhere('phone', 'like', $like)));
            })
            ->orderByRaw('COALESCE(last_contact_at, created_at) DESC')
            ->paginate(25)->withQueryString();

        return view('ops.sales.index', ['leads' => $leads, 'q' => $q]);
    }

    /** Add a company with its first entry. A company already in the list gets the entry instead. */
    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate(['company_name' => ['required', 'string', 'max:255']] + $this->contactRules());
        $entry = $this->contactData($data);
        $name = trim($data['company_name']);
        $existing = SalesLead::whereRaw('LOWER(company_name) = ?', [mb_strtolower($name)])->first();

        $lead = DB::transaction(function () use ($existing, $name, $entry, $request) {
            $lead = $existing ?? SalesLead::create(['company_name' => $name, 'created_by' => $request->user('staff')->id]);
            if ($this->hasDetails($entry)) {
                $lead->contacts()->create($entry + ['staff_user_id' => $request->user('staff')->id]);
            }
            $lead->touchLastContact();

            return $lead;
        });

        return to_route('ops.sales.show', $lead)->with('status', $existing
            ? $lead->company_name.' was already in the list, so the entry was added to it.'
            : $lead->company_name.' added.');
    }

    public function show(SalesLead $lead): View
    {
        $lead->load(['contacts.staff', 'creator']);

        return view('ops.sales.show', ['lead' => $lead, 'last' => $lead->contacts->first()]);
    }

    /** Rename the company or change its notes. */
    public function update(Request $request, SalesLead $lead): RedirectResponse
    {
        $data = $request->validate(['company_name' => ['required', 'string', 'max:255'], 'notes' => ['nullable', 'string', 'max:5000']]);
        $lead->update(['company_name' => trim($data['company_name']), 'notes' => $data['notes'] ?? null]);

        return to_route('ops.sales.show', $lead)->with('status', 'Company details saved.');
    }

    public function destroy(SalesLead $lead): RedirectResponse
    {
        DB::transaction(function () use ($lead) {
            $lead->contacts()->get()->each->delete();
            $lead->delete();
        });

        return to_route('ops.sales.index')->with('status', $lead->company_name.' removed from Sales.');
    }

    public function storeContact(Request $request, SalesLead $lead): RedirectResponse
    {
        $entry = $this->contactData($request->validate($this->contactRules()));
        if (! $this->hasDetails($entry)) {
            throw ValidationException::withMessages(['person_name' => 'Fill in at least one detail: a name, email, phone, link or note.']);
        }
        $lead->contacts()->create($entry + ['staff_user_id' => $request->user('staff')->id]);
        $lead->touchLastContact();

        return to_route('ops.sales.show', $lead)->with('status', 'Entry added.');
    }

    public function updateContact(Request $request, SalesLead $lead, int $contact): RedirectResponse
    {
        $item = $lead->contacts()->findOrFail($contact);
        $entry = $this->contactData($request->validateWithBag('contact'.$item->id, $this->contactRules()));
        if (! $this->hasDetails($entry)) {
            throw ValidationException::withMessages(['person_name' => 'Fill in at least one detail: a name, email, phone, link or note.'])->errorBag('contact'.$item->id);
        }
        $item->update($entry);

        return redirect(route('ops.sales.show', $lead).'#entry-'.$item->id)->with('status', 'Entry saved.');
    }

    public function destroyContact(SalesLead $lead, int $contact): RedirectResponse
    {
        $lead->contacts()->findOrFail($contact)->delete();
        $lead->touchLastContact();

        return to_route('ops.sales.show', $lead)->with('status', 'Entry removed.');
    }

    private function contactRules(): array
    {
        return [
            'person_name' => ['nullable', 'string', 'max:255'],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:40'],
            'link' => ['nullable', 'string', 'max:500', function ($attribute, $value, $fail) {
                $url = self::normalizeLink($value);
                if ($url !== null && ! self::isWebLink($url)) {
                    $fail('Paste a full web address, for example linkedin.com/in/jane-doe.');
                }
            }],
            'note' => ['nullable', 'string', 'max:5000'],
        ];
    }

    private function contactData(array $data): array
    {
        $clean = fn ($v) => ($v = trim((string) $v)) === '' ? null : $v;

        return [
            'person_name' => $clean($data['person_name'] ?? null),
            'email' => $clean($data['email'] ?? null) ? mb_strtolower($clean($data['email'])) : null,
            'phone' => $clean(Phone::format($data['phone'] ?? null)),
            'link' => self::normalizeLink($data['link'] ?? null),
            'note' => $clean($data['note'] ?? null),
        ];
    }

    private function hasDetails(array $entry): bool
    {
        return collect($entry)->filter()->isNotEmpty();
    }

    /**
     * "linkedin.com/in/jane" becomes "https://linkedin.com/in/jane". Only web links (http or https
     * with a site name) are accepted, so a pasted "javascript:" or "mailto:" link never becomes a link.
     */
    public static function normalizeLink(?string $value): ?string
    {
        $value = trim((string) $value);
        if ($value === '') {
            return null;
        }

        return preg_match('#^https?://#i', $value) ? $value : 'https://'.ltrim($value, '/');
    }

    public static function isWebLink(string $url): bool
    {
        $host = parse_url($url, PHP_URL_HOST);

        return (bool) preg_match('#^https?://#i', $url) && filter_var($url, FILTER_VALIDATE_URL) !== false
            && is_string($host) && str_contains($host, '.') && ! preg_match('/\s/', $url);
    }
}
