<?php

namespace App\Providers;

use App\Models\Applicant;
use App\Models\ApplicantConsent;
use App\Models\ApplicantEntry;
use App\Models\ApplicantInvitation;
use App\Models\AuditLog;
use App\Models\Bundle;
use App\Models\CaseNote;
use App\Models\ChatConversation;
use App\Models\ChatMessage;
use App\Models\ClientPrice;
use App\Models\ClientUser;
use App\Models\Company;
use App\Models\ConsentDocument;
use App\Models\ConsentDocumentVersion;
use App\Models\Document;
use App\Models\DocumentRequest;
use App\Models\FormPage;
use App\Models\FormTemplate;
use App\Models\FormTemplateVersion;
use App\Models\Holiday;
use App\Models\Invoice;
use App\Models\InvoiceLine;
use App\Models\NotificationTemplate;
use App\Models\Order;
use App\Models\OrderMessage;
use App\Models\OrderSearch;
use App\Models\Payment;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\ProductRequirement;
use App\Models\ProductResultField;
use App\Models\ResultTemplate;
use App\Models\SalesContact;
use App\Models\SalesLead;
use App\Models\SavedView;
use App\Models\SearchAttempt;
use App\Models\SearchResult;
use App\Models\StaffUser;
use App\Models\SystemSetting;
use App\Models\TimeOffRequest;
use App\Models\VerificationTemplate;
use App\Services\Notifier;
use App\Subscribers\RecordAuthenticationEvents;
use App\Support\DateFormat;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\Request;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(Notifier::class);
        //
    }

    public function boot(): void
    {
        // The company name is written "Data At Ease". Servers set up earlier may
        // still have APP_NAME="Data@Ease" in .env; show the new name anyway.
        foreach (['app.name', 'mail.from.name'] as $key) {
            if (config($key) === 'Data@Ease') {
                config([$key => 'Data At Ease']);
            }
        }

        // Stable names stored in polymorphic columns (audit log, roles).
        Relation::enforceMorphMap([
            'staff_user' => StaffUser::class,
            'client_user' => ClientUser::class,
            'company' => Company::class,
            'audit_log' => AuditLog::class,
            'product' => Product::class,
            'product_requirement' => ProductRequirement::class,
            'product_result_field' => ProductResultField::class,
            'consent_document' => ConsentDocument::class,
            'consent_document_version' => ConsentDocumentVersion::class,
            'client_price' => ClientPrice::class,
            'bundle' => Bundle::class,
            'form_template' => FormTemplate::class,
            'form_page' => FormPage::class,
            'form_template_version' => FormTemplateVersion::class,
            'holiday' => Holiday::class,
            'order' => Order::class,
            'order_search' => OrderSearch::class,
            'applicant' => Applicant::class,
            'applicant_invitation' => ApplicantInvitation::class,
            'applicant_entry' => ApplicantEntry::class,
            'applicant_consent' => ApplicantConsent::class,
            'document' => Document::class,
            'system_setting' => SystemSetting::class,
            'order_message' => OrderMessage::class,
            'chat_conversation' => ChatConversation::class,
            'document_request' => DocumentRequest::class,
            'chat_message' => ChatMessage::class,
            'sales_lead' => SalesLead::class,
            'sales_contact' => SalesContact::class,
            'invoice' => Invoice::class,
            'invoice_line' => InvoiceLine::class,
            'payment' => Payment::class,
            'notification_template' => NotificationTemplate::class,
            'search_result' => SearchResult::class,
            'search_attempt' => SearchAttempt::class,
            'case_note' => CaseNote::class,
            'saved_view' => SavedView::class,
            'result_template' => ResultTemplate::class,
            'product_category' => ProductCategory::class,
            'verification_template' => VerificationTemplate::class,
            'time_off_request' => TimeOffRequest::class,
        ]);

        // Catch lazy-loading and silently discarded attributes during development.
        // Outside production, fail loudly on typos in attribute names and on mass-assignment slips.
        // (Lazy loading stays allowed: list pages eager-load what they show.)
        Model::preventSilentlyDiscardingAttributes(! $this->app->isProduction());
        Model::preventAccessingMissingAttributes(! $this->app->isProduction());

        // Staff with the Owner role have every permission.
        // Dates follow the format chosen in System settings: $date->appDate(), $date->appDateTime().
        foreach ([Carbon::class, CarbonImmutable::class] as $carbon) {
            $carbon::macro('appDate', fn () => DateFormat::display($this));
            $carbon::macro('appDateTime', fn () => DateFormat::displayDateTime($this));
        }

        Paginator::defaultView('partials.pagination');
        Paginator::defaultSimpleView('partials.pagination');

        Gate::before(function ($user) {
            return $user instanceof StaffUser && $user->hasRole('Owner', 'staff') ? true : null;
        });

        Password::defaults(fn () => Password::min(12)->mixedCase()->numbers()->symbols()->uncompromised(
            $this->app->isProduction() ? 0 : PHP_INT_MAX
        ));

        RateLimiter::for('login', function (Request $request) {
            $key = mb_strtolower((string) $request->input('email')).'|'.$request->ip();

            return [Limit::perMinute(5)->by($key), Limit::perMinute(30)->by($request->ip())];
        });

        RateLimiter::for('two-factor', function (Request $request) {
            return Limit::perMinute(5)->by($request->session()->getId());
        });

        Event::subscribe(RecordAuthenticationEvents::class);

        // Password reset links point to the sign-in area the account belongs to.
        ResetPassword::createUrlUsing(function ($user, string $token) {
            $area = $user instanceof StaffUser ? 'ops' : 'portal';

            return route("{$area}.password.reset", ['token' => $token, 'email' => $user->email]);
        });
        ResetPassword::toMailUsing(function ($user, string $token) {
            $area = $user instanceof StaffUser ? 'ops' : 'portal';
            $minutes = (int) config("auth.passwords.{$user->getTable()}.expire", 60);

            return (new MailMessage)
                ->subject('Reset your Data At Ease password')
                ->greeting('Hello '.strtok((string) $user->name, ' ').',')
                ->line('We received a request to reset the password for your Data At Ease account.')
                ->action('Choose a new password', route("{$area}.password.reset", ['token' => $token, 'email' => $user->email]))
                ->line("This link is valid for {$minutes} minutes.")
                ->line('If you did not ask to reset your password, you can safely ignore this email. Your password will not change.');
        });
    }
}
