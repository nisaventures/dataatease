<?php

namespace App\Services;

use App\Models\ClientUser;
use App\Models\Company;
use App\Models\Order;
use App\Services\Application\ApplicationContext;
use App\Services\Application\ApplicationForm;
use App\Services\Application\FormPage;
use App\Support\Audit;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Reorder (round 26): a new order for the applicant of an earlier order, reusing what is already on
 * file. The applicant's details and every form section the new searches need are copied; pages the
 * copied answers already satisfy are marked complete, so the form opens at what is missing. Consents,
 * signatures and the signed authorization are never copied: a new authorization is always needed
 * (uploaded or signed on screen when completed on the applicant's behalf, e-signed via the link).
 * Uploaded documents are not copied either.
 */
class Reorder
{
    /** Applicant fields carried over beyond the name, email and phone given to the new order. */
    private const APPLICANT_FIELDS = ['middle_name', 'other_names', 'date_of_birth', 'id_country', 'national_id'];

    public function __construct(private readonly OrderPlacement $placement) {}

    /** @param  array<int, int>  $productIds */
    public function place(Company $company, ClientUser $user, Order $source, array $productIds, string $fillMode, string $email, ?string $clientReference, ?string $instructions): Order
    {
        abort_unless($source->company_id === $company->id, 404);
        $person = $source->applicant;

        return DB::transaction(function () use ($company, $user, $source, $person, $productIds, $fillMode, $email, $clientReference, $instructions) {
            $order = $this->placement->place($company, $user,
                ['first_name' => $person->first_name, 'last_name' => $person->last_name, 'email' => $email, 'phone' => $person->phone],
                $productIds, null, $fillMode, $clientReference, $instructions, 'Reorder of '.$source->reference, ['reordered_from' => $source->reference]);

            $order->applicant->fill(collect(self::APPLICANT_FIELDS)->mapWithKeys(fn ($f) => [$f => $person->{$f}])->all())->save();

            $form = new ApplicationForm(new ApplicationContext($order->fresh(), $fillMode === 'client' ? 'client' : 'applicant', $fillMode === 'client' ? $user : null, 'portal.orders.form.', ['order' => $order->uuid]));
            $needed = $form->pages()->pluck('section')->filter()->unique()->all();
            foreach ($source->entries()->whereIn('section_key', $needed)->orderBy('sort')->orderBy('id')->get() as $entry) {
                $order->entries()->create(['section_key' => $entry->section_key, 'data' => $entry->data, 'sort' => $entry->sort,
                    'entered_by_type' => $entry->entered_by_type, 'entered_by_id' => $entry->entered_by_id]);
            }

            $carried = $this->markCarriedPages($form, $user);

            return tap($order->fresh(), fn () => Audit::event('order_reordered', $order, ['from' => $source->reference, 'pages_carried' => $carried]));
        });
    }

    /**
     * Pages the copied answers already satisfy. Content pages are skipped as read; consent, signature,
     * release and review pages always need the person completing the form.
     *
     * @return array<int, string>
     */
    private function markCarriedPages(ApplicationForm $form, ClientUser $user): array
    {
        $order = $form->order()->fresh();
        $carried = [];
        foreach ($form->pages() as $page) {
            if (! $this->satisfied($form, $page)) {
                continue;
            }
            $order->progress()->updateOrCreate(['page_key' => $page->key], [
                'completed_by_type' => $user->getMorphClass(), 'completed_by_id' => $user->getKey(),
                'completed_by_role' => 'client', 'completed_at' => now(), 'ip_address' => request()->ip(),
            ]);
            $carried[] = $page->key;
        }

        return $carried;
    }

    private function satisfied(ApplicationForm $form, FormPage $page): bool
    {
        $order = $form->order();

        return match ($page->type) {
            'content' => true,
            'documents' => ! ($page->settings['required'] ?? false),
            'section' => match (true) {
                $page->section === 'identity' => $this->valid($page, $order->applicant->only(array_keys($page->schema()->fields()))),
                $page->isRepeatable() => $form->entries($page->section)->count() >= max($page->minEntries, $page->required ? 1 : 0)
                    && $form->entries($page->section)->every(fn ($e) => $this->valid($page, $e->data ?? [])),
                default => ($entry = $form->entries($page->section)->first()) !== null && $this->valid($page, $entry->data ?? []),
            },
            default => false,
        };
    }

    /** Whether saved answers still pass the section's current rules (a changed form may ask for more). */
    private function valid(FormPage $page, array $values): bool
    {
        try {
            $page->schema()->validate($values);

            return true;
        } catch (ValidationException) {
            return false;
        }
    }
}
