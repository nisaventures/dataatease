<?php

namespace App\Services;

use App\Models\ApplicantInvitation;
use App\Models\Bundle;
use App\Models\Company;
use App\Models\FormTemplate;
use App\Models\FormTemplateVersion;
use App\Models\Order;
use App\Models\Product;
use App\Notifications\ApplicantFormInvitation;
use App\Support\Audit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use RuntimeException;
use Throwable;

/** Places an order: applicant, searches (with price snapshot), form version, and the invitation. */
class OrderPlacement
{
    /**
     * @param  array{first_name: string, last_name: string, email: string, phone?: ?string}  $applicant
     * @param  array<int, int>  $productIds
     */
    /**
     * @param  string  $channel  where the order came from, recorded in the activity history so it can be traced:
     *                           "New Order" (the order form) or "Batch Order" (the Excel template)
     * @param  array<string, mixed>  $details  extra facts for the audit row (for example the uploaded file's name)
     */
    public function place(Company $company, Model $createdBy, array $applicant, array $productIds, ?Bundle $bundle, string $fillMode, ?string $clientReference = null, ?string $instructions = null, string $channel = 'New Order', array $details = []): Order
    {
        $version = $this->formVersionFor($company);

        return DB::transaction(function () use ($company, $createdBy, $applicant, $productIds, $bundle, $fillMode, $clientReference, $instructions, $version, $channel, $details) {
            $person = $company->applicants()->create([
                'first_name' => $applicant['first_name'],
                'last_name' => $applicant['last_name'],
                'email' => mb_strtolower($applicant['email']),
                'phone' => $applicant['phone'] ?? null,
            ]);

            $order = Order::create([
                'company_id' => $company->id,
                'applicant_id' => $person->id,
                'status' => 'invited',
                'fill_mode' => $fillMode,
                'form_template_version_id' => $version->id,
                'bundle_id' => $bundle?->id,
                'client_reference' => $clientReference,
                'instructions' => $instructions,
            ]);
            $order->forceFill(['created_by_type' => $createdBy->getMorphClass(), 'created_by_id' => $createdBy->getKey()])->saveQuietly();

            $products = Product::active()->whereIn('id', $productIds)->with('clientPrices')->get();
            if ($products->isEmpty()) {
                throw new RuntimeException('Choose at least one available search.');
            }
            // A package with a fixed price is billed as one line; its searches carry no price of their own.
            $packaged = $bundle && $bundle->bundle_price !== null ? $bundle->products()->pluck('products.id')->all() : [];
            if ($packaged) {
                $order->forceFill(['bundle_price' => $bundle->bundle_price, 'bundle_billing_status' => 'unbilled'])->saveQuietly();
            }
            foreach ($products as $product) {
                $inPackage = in_array($product->id, $packaged, true);
                $order->searches()->create(['product_id' => $product->id, 'status' => 'requested', 'in_package' => $inPackage,
                    'unit_price' => $inPackage ? 0 : $product->priceFor($company)]);
            }

            $order->statusHistory()->create(['from' => null, 'to' => 'invited', 'actor_type' => $createdBy->getMorphClass(), 'actor_id' => $createdBy->getKey(), 'reason' => 'Placed through '.$channel]);
            Audit::event('order_placed', $order, ['channel' => $channel, 'searches' => $products->pluck('name')->all(), 'fill_mode' => $fillMode] + $details, 'Placed through '.$channel);

            return $order;
        });
    }

    /** Client-specific published form, otherwise the default form of the company's country, otherwise the US default. */
    public function formVersionFor(Company $company): FormTemplateVersion
    {
        $template = FormTemplate::active()->where('company_id', $company->id)->whereHas('versions')->latest('id')->first()
            ?? FormTemplate::active()->whereNull('company_id')->whereNull('state')->where('is_default', true)->where('country_code', $company->country_code)->whereHas('versions')->first()
            ?? FormTemplate::active()->whereNull('company_id')->whereNull('state')->where('is_default', true)->where('country_code', 'US')->whereHas('versions')->first();

        if (! $template) {
            throw new RuntimeException('No published applicant form is available. Publish one in the Operations Console form builder.');
        }

        return $template->publishConsentUpdates() ?? $template->versions()->first();
    }

    /**
     * Email the applicant a new secure link (older links stop working).
     *
     * @return array{sent: bool, message: string}
     */
    public function sendInvitation(Order $order, ?Model $sentBy = null): array
    {
        [$invitation, $token] = ApplicantInvitation::issue($order, $sentBy);
        $email = $order->applicant->email;

        try {
            Notification::route('mail', [$email => $order->applicant->fullName()])
                ->notify(new ApplicantFormInvitation($order, $token, $invitation->expires_at));
        } catch (Throwable $e) {
            report($e);
            Audit::event('email_failed', $order, ['type' => 'applicant invitation', 'error' => mb_substr($e->getMessage(), 0, 250)]);

            return ['sent' => false, 'message' => "The invitation to {$email} could not be sent. Please try “Resend invitation” later or contact Data At Ease."];
        }

        Audit::event('applicant_invited', $order, ['to' => $email, 'expires_at' => $invitation->expires_at->toDateTimeString()]);

        if (AccountInvitations::deliveryProblem()) {
            return ['sent' => false, 'message' => "The invitation for {$email} was not emailed because email sending is switched off on this server. Please contact Data At Ease."];
        }

        return ['sent' => true, 'message' => "Invitation sent to {$email}."];
    }
}
