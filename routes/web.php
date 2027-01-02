<?php

use App\Http\Controllers\Application;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\PasswordResetController;
use App\Http\Controllers\Auth\TwoFactorController;
use App\Http\Controllers\CandidateUploadController;
use App\Http\Controllers\DashboardLayoutController;
use App\Http\Controllers\LookupController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\Ops;
use App\Http\Controllers\Ops\Admin;
use App\Http\Controllers\Ops\Billing;
use App\Http\Controllers\Ops\Cases;
use App\Http\Controllers\Ops\Catalogue;
use App\Http\Controllers\Ops\Clients;
use App\Http\Controllers\Ops\Forms;
use App\Http\Controllers\Ops\Sales;
use App\Http\Controllers\Portal;
use App\Http\Controllers\PreferenceController;
use Illuminate\Support\Facades\Route;

// Works when the app is installed in a sub-folder (e.g. /data) as well as at the domain root.
Route::get('/', fn () => to_route('portal.dashboard'))->name('home');

/*
| Sign-in routes, identical for both areas:
|   /ops/...     Operations Console (Data At Ease staff, guard "staff")
|   /portal/...  Client Portal      (client users,    guard "client")
*/
$authRoutes = function (string $area) {
    Route::middleware('guest:'.($area === 'ops' ? 'staff' : 'client'))->group(function () {
        Route::get('login', [LoginController::class, 'create'])->name('login');
        Route::post('login', [LoginController::class, 'store'])->middleware('throttle:login')->name('login.store');

        Route::get('two-factor/challenge', [TwoFactorController::class, 'challenge'])->name('two-factor.challenge');
        Route::post('two-factor/challenge', [TwoFactorController::class, 'verify'])->middleware('throttle:two-factor')->name('two-factor.verify');
        Route::get('two-factor/setup', [TwoFactorController::class, 'setup'])->name('two-factor.setup');
        Route::post('two-factor/setup', [TwoFactorController::class, 'confirm'])->middleware('throttle:two-factor')->name('two-factor.confirm');

        Route::get('forgot-password', [PasswordResetController::class, 'request'])->name('password.request');
        Route::post('forgot-password', [PasswordResetController::class, 'email'])->middleware('throttle:login')->name('password.email');
        Route::get('reset-password/{token}', [PasswordResetController::class, 'edit'])->name('password.reset');
        Route::post('reset-password', [PasswordResetController::class, 'update'])->middleware('throttle:login')->name('password.update');
    });
};

// ---------------------------------------------------------------- Operations Console
Route::prefix('ops')->name('ops.')->group(function () use ($authRoutes) {
    $authRoutes('ops');

    Route::middleware(['auth:staff', 'account.usable:ops'])->group(function () {
        Route::get('/', [Ops\DashboardController::class, 'index'])->name('dashboard');
        Route::put('dashboard/layout', [DashboardLayoutController::class, 'update'])->defaults('area', 'ops')->middleware('throttle:120,1')->name('dashboard.layout');
        Route::post('dashboard/layout/reset', [DashboardLayoutController::class, 'reset'])->defaults('area', 'ops')->name('dashboard.layout.reset');
        Route::get('two-factor/recovery-codes', [TwoFactorController::class, 'recoveryCodes'])->name('two-factor.recovery-codes');
        Route::post('logout', [LoginController::class, 'destroy'])->name('logout');
        Route::put('preferences/theme', [PreferenceController::class, 'theme'])->name('preferences.theme');
        Route::get('notifications', [NotificationController::class, 'index'])->name('notifications.index');
        Route::post('notifications/read-all', [NotificationController::class, 'readAll'])->name('notifications.read-all');
        Route::get('notifications/settings', [NotificationController::class, 'preferences'])->name('notifications.preferences');
        Route::put('notifications/settings', [NotificationController::class, 'savePreferences'])->name('notifications.preferences.save');
        Route::get('notifications/{notification}', [NotificationController::class, 'open'])->whereUuid('notification')->name('notifications.open');
        Route::post('system/update', [Ops\SystemUpdateController::class, 'update'])->middleware('throttle:5,1')->name('system.update');

        // Living style guide for the Liquid Glass design system.
        Route::get('design-system', [Ops\DesignSystemController::class, 'index'])->middleware('permission:design-system.view,staff')->name('design-system');
        Route::get('design-system/applicant', [Ops\DesignSystemController::class, 'applicant'])->middleware('permission:design-system.view,staff')->name('design-system.applicant');

        // Cases: work queues, workspace, findings and reports (Parts 5–6)
        Route::get('search', [Ops\SearchController::class, 'index'])->name('search');
        Route::prefix('cases')->name('cases.')->middleware('permission:cases.view,staff')->group(function () {
            Route::get('/', [Cases\CaseController::class, 'index'])->name('index');
            Route::post('bulk', [Cases\CaseController::class, 'bulk'])->middleware('permission:cases.manage,staff')->name('bulk');

            Route::prefix('{order}')->whereUuid('order')->group(function () {
                Route::get('/', [Cases\CaseController::class, 'show'])->name('show');
                Route::post('reveal-id', [Cases\CaseController::class, 'revealId'])->middleware('throttle:20,1')->name('reveal-id');
                Route::get('documents/{document}', [Cases\CaseController::class, 'document'])->whereUuid('document')->name('document');
                Route::put('documents/{document}/visibility', [Cases\CaseController::class, 'documentVisibility'])->whereUuid('document')->middleware('permission:cases.manage,staff')->name('documents.visibility');
                Route::post('documents', [Cases\CaseController::class, 'uploadDocuments'])->middleware(['permission:cases.manage,staff', 'throttle:30,1'])->name('documents.upload');
                Route::get('release', [Cases\CaseController::class, 'release'])->name('release');
                Route::get('report', [Cases\ReportController::class, 'full'])->name('report');
                Route::get('progress-report', [Cases\ReportController::class, 'progress'])->name('progress-report');
                Route::middleware('permission:results.edit,staff')->group(function () {
                    Route::get('report/edit', [Cases\ReportEditController::class, 'edit'])->name('report.edit');
                    Route::get('report/edit/page', [Cases\ReportEditController::class, 'page'])->name('report.page');
                    Route::put('report/edit', [Cases\ReportEditController::class, 'update'])->name('report.update');
                });
                Route::get('authorization', [Cases\ReportController::class, 'authorization'])->name('authorization');
                Route::get('searches/{search}', [Cases\SearchController::class, 'show'])->whereNumber('search')->name('search');
                Route::get('searches/{search}/report', [Cases\ReportController::class, 'search'])->whereNumber('search')->name('search.report');

                Route::middleware('permission:cases.manage,staff')->group(function () {
                    Route::post('ongoing', [Cases\CaseController::class, 'moveToOngoing'])->name('ongoing');
                    Route::put('assign', [Cases\CaseController::class, 'assign'])->name('assign');
                    Route::post('notes', [Cases\CaseController::class, 'note'])->name('notes');
                    Route::put('notes/{note}', [Cases\CaseController::class, 'updateNote'])->whereNumber('note')->name('notes.update');
                    Route::post('email', [Cases\CandidateEmailController::class, 'send'])->middleware('throttle:20,1')->name('email');
                    Route::post('document-requests', [Cases\DocumentRequestController::class, 'store'])->middleware('throttle:20,1')->name('document-requests.store');
                    Route::post('messages', [Cases\CaseController::class, 'message'])->name('messages');
                    Route::post('searches', [Cases\CaseController::class, 'addSearches'])->name('searches.add');
                    Route::get('entries/{entry}/verification-email', [Cases\VerificationEmailController::class, 'compose'])->whereNumber('entry')->name('verification-email');
                    Route::post('entries/{entry}/verification-email', [Cases\VerificationEmailController::class, 'send'])->whereNumber('entry')->middleware('throttle:20,1')->name('verification-email.send');
                    Route::delete('searches/{search}', [Cases\CaseController::class, 'removeSearch'])->whereNumber('search')->name('searches.remove');
                    Route::put('searches/{search}/assign', [Cases\SearchController::class, 'assign'])->whereNumber('search')->name('search.assign');
                    Route::put('searches/{search}/fee', [Cases\SearchController::class, 'fee'])->whereNumber('search')->name('search.fee');
                    Route::post('searches/{search}/attempts', [Cases\SearchController::class, 'attempt'])->whereNumber('search')->name('search.attempt');
                    Route::put('searches/{search}/billing', [Cases\SearchController::class, 'billing'])->whereNumber('search')->middleware('permission:pricing.manage,staff')->name('search.billing');
                });
                Route::post('searches/{search}/results', [Cases\SearchController::class, 'save'])->whereNumber('search')->middleware('permission:results.enter,staff')->name('search.save');
                Route::delete('searches/{search}/results/{result}', [Cases\SearchController::class, 'destroyResult'])->whereNumber(['search', 'result'])->middleware('permission:results.delete,staff')->name('search.result.destroy');
                Route::middleware('permission:cases.reopen,staff')->group(function () {
                    Route::post('reopen', [Cases\CaseController::class, 'reopen'])->name('reopen');
                    Route::post('complete', [Cases\CaseController::class, 'complete'])->name('complete');
                    Route::post('searches/{search}/reopen', [Cases\SearchController::class, 'reopen'])->whereNumber('search')->name('search.reopen');
                });
                Route::middleware('permission:reports.upload,staff')->group(function () {
                    Route::post('report-upload', [Cases\ReportController::class, 'upload'])->name('report.upload');
                    Route::delete('report-upload', [Cases\ReportController::class, 'removeUpload'])->name('report.upload.remove');
                    Route::post('searches/{search}/upload', [Cases\SearchController::class, 'upload'])->whereNumber('search')->name('search.upload');
                    Route::delete('searches/{search}/upload', [Cases\SearchController::class, 'removeUpload'])->whereNumber('search')->name('search.upload.remove');
                });
                Route::middleware('permission:applicants.edit,staff')->group(function () {
                    Route::get('applicant/{section}', [Cases\ApplicantController::class, 'edit'])->name('applicant');
                    Route::put('applicant/{section}', [Cases\ApplicantController::class, 'save'])->name('applicant.save');
                    Route::delete('applicant/{section}/{entry}', [Cases\ApplicantController::class, 'destroy'])->whereNumber('entry')->name('applicant.destroy');
                });
            });
        });

        // Sales outreach (round 26)
        Route::prefix('sales')->name('sales.')->middleware('permission:sales.manage,staff')->group(function () {
            Route::get('/', [Sales\SalesController::class, 'index'])->name('index');
            Route::post('/', [Sales\SalesController::class, 'store'])->middleware('throttle:60,1')->name('store');
            Route::get('{lead}', [Sales\SalesController::class, 'show'])->whereNumber('lead')->name('show');
            Route::put('{lead}', [Sales\SalesController::class, 'update'])->whereNumber('lead')->name('update');
            Route::delete('{lead}', [Sales\SalesController::class, 'destroy'])->whereNumber('lead')->name('destroy');
            Route::post('{lead}/entries', [Sales\SalesController::class, 'storeContact'])->whereNumber('lead')->middleware('throttle:60,1')->name('contacts.store');
            Route::put('{lead}/entries/{contact}', [Sales\SalesController::class, 'updateContact'])->whereNumber(['lead', 'contact'])->name('contacts.update');
            Route::delete('{lead}/entries/{contact}', [Sales\SalesController::class, 'destroyContact'])->whereNumber(['lead', 'contact'])->name('contacts.destroy');
        });

        // Billing (Part 8)
        Route::prefix('billing')->name('billing.')->middleware('permission:billing.view,staff')->scopeBindings()->group(function () {
            Route::get('/', [Billing\BillingController::class, 'overview'])->name('overview');
            Route::get('unbilled', [Billing\BillingController::class, 'unbilled'])->name('unbilled');
            Route::get('review', [Billing\BillingController::class, 'review'])->name('review');
            Route::get('invoices', [Billing\BillingController::class, 'invoices'])->name('invoices');
            Route::get('invoices/{invoice}', [Billing\BillingController::class, 'show'])->name('invoice');
            Route::get('invoices/{invoice}/pdf', [Billing\BillingController::class, 'pdf'])->name('invoice.pdf');
            Route::middleware('permission:billing.manage,staff')->group(function () {
                Route::post('drafts', [Billing\BillingController::class, 'createDrafts'])->name('drafts');
                Route::post('invoices/upload', [Billing\BillingController::class, 'upload'])->middleware('throttle:30,1')->name('invoices.upload');
                Route::put('invoices/{invoice}/uploaded', [Billing\BillingController::class, 'updateUploaded'])->middleware('throttle:30,1')->name('invoice.uploaded.update');
                Route::post('review/{search}', [Billing\BillingController::class, 'reviewDecision'])->name('review.decide');
                Route::put('invoices/{invoice}', [Billing\BillingController::class, 'updateDraft'])->name('invoice.update');
                Route::put('invoices/{invoice}/lines/{line}', [Billing\BillingController::class, 'updateLine'])->name('invoice.line.update');
                Route::delete('invoices/{invoice}/lines/{line}', [Billing\BillingController::class, 'removeLine'])->name('invoice.line.remove');
                Route::post('invoices/{invoice}/adjustments', [Billing\BillingController::class, 'addAdjustment'])->name('invoice.adjustment');
                Route::post('invoices/{invoice}/issue', [Billing\BillingController::class, 'issue'])->name('invoice.issue');
                Route::post('invoices/{invoice}/reopen', [Billing\BillingController::class, 'reopen'])->name('invoice.reopen');
                Route::delete('invoices/{invoice}', [Billing\BillingController::class, 'discard'])->name('invoice.discard');
                Route::post('invoices/{invoice}/credit', [Billing\BillingController::class, 'credit'])->name('invoice.credit');
                Route::post('invoices/{invoice}/payments', [Billing\BillingController::class, 'payment'])->name('invoice.payment');
                Route::delete('invoices/{invoice}/payments/{payment}', [Billing\BillingController::class, 'deletePayment'])->name('invoice.payment.delete');
                Route::get('settings', [Billing\BillingController::class, 'settings'])->name('settings');
                Route::put('settings', [Billing\BillingController::class, 'saveSettings'])->name('settings.save');
            });
        });

        // Team Chat (round 22): private messages between staff, one to one or in groups.
        Route::prefix('chat')->name('chat.')->middleware('permission:chat.use,staff')->group(function () {
            Route::get('/', [Ops\Chat\ChatController::class, 'index'])->name('index');
            Route::post('/', [Ops\Chat\ChatController::class, 'store'])->middleware('throttle:30,1')->name('store');
            Route::get('unread', [Ops\Chat\ChatController::class, 'unread'])->name('unread');
            Route::get('mentions', [Ops\Chat\ChatController::class, 'mentions'])->name('mentions');
            Route::get('{conversation}', [Ops\Chat\ChatController::class, 'show'])->whereUuid('conversation')->name('show');
            Route::post('{conversation}/messages', [Ops\Chat\ChatController::class, 'send'])->whereUuid('conversation')->middleware('throttle:60,1')->name('send');
            Route::get('{conversation}/poll', [Ops\Chat\ChatController::class, 'poll'])->whereUuid('conversation')->name('poll');
            Route::post('{conversation}/typing', [Ops\Chat\ChatController::class, 'typing'])->whereUuid('conversation')->middleware('throttle:60,1')->name('typing');
            Route::put('{conversation}/messages/{message}', [Ops\Chat\ChatController::class, 'update'])->whereUuid('conversation')->whereNumber('message')->name('message.update');
            Route::delete('{conversation}/messages/{message}', [Ops\Chat\ChatController::class, 'destroy'])->whereUuid('conversation')->whereNumber('message')->name('message.destroy');
            Route::put('{conversation}/members', [Ops\Chat\ChatController::class, 'members'])->whereUuid('conversation')->name('members');
            Route::post('{conversation}/leave', [Ops\Chat\ChatController::class, 'leave'])->whereUuid('conversation')->name('leave');
            Route::post('{conversation}/messages/{message}/reactions', [Ops\Chat\ChatController::class, 'react'])->whereUuid('conversation')->whereNumber('message')->middleware('throttle:120,1')->name('react');
            Route::get('{conversation}/files/{document}', [Ops\Chat\ChatController::class, 'attachment'])->whereUuid(['conversation', 'document'])->name('attachment');
        });

        // Time off: every staff member requests; reviewers (staff.manage) approve or reject.
        Route::get('time-off', [Ops\Insights\TimeOffController::class, 'index'])->name('time-off.index');
        Route::post('time-off', [Ops\Insights\TimeOffController::class, 'store'])->middleware('throttle:20,1')->name('time-off.store');
        Route::post('time-off/{timeOff}/cancel', [Ops\Insights\TimeOffController::class, 'cancel'])->whereNumber('timeOff')->name('time-off.cancel');
        Route::put('time-off/{timeOff}/review', [Ops\Insights\TimeOffController::class, 'review'])->whereNumber('timeOff')->middleware('permission:time-off.review,staff')->name('time-off.review');

        // Activity Explorer, management insights and staff quality (Part 9)
        Route::middleware('permission:audit.view,staff')->group(function () {
            Route::get('activity', [Ops\Insights\ActivityController::class, 'index'])->name('activity.index');
            Route::get('activity/export', [Ops\Insights\ActivityController::class, 'export'])->name('activity.export');
        });
        Route::prefix('insights')->name('insights.')->middleware('permission:insights.view,staff')->group(function () {
            Route::get('/', [Ops\Insights\InsightsController::class, 'overview'])->name('overview');
            Route::get('export/{table}', [Ops\Insights\InsightsController::class, 'export'])->whereIn('table', ['clients', 'products', 'months'])->name('export');
        });
        Route::prefix('insights')->name('insights.')->middleware('permission:staff-quality.view,staff')->group(function () {
            Route::get('staff', [Ops\Insights\StaffQualityController::class, 'index'])->name('staff');
            Route::get('staff/export', [Ops\Insights\StaffQualityController::class, 'export'])->name('staff.export');
            Route::get('staff/{staff}', [Ops\Insights\StaffQualityController::class, 'show'])->whereNumber('staff')->name('staff.show');
        });
        Route::middleware('permission:templates.manage,staff')->group(function () {
            Route::get('verification-templates', [Catalogue\VerificationTemplateController::class, 'index'])->name('verification-templates.index');
            Route::post('verification-templates', [Catalogue\VerificationTemplateController::class, 'store'])->name('verification-templates.store');
            Route::put('verification-templates/{template}', [Catalogue\VerificationTemplateController::class, 'update'])->whereNumber('template')->name('verification-templates.update');
            Route::delete('verification-templates/{template}', [Catalogue\VerificationTemplateController::class, 'destroy'])->whereNumber('template')->name('verification-templates.destroy');
            // Reporting Templates: ready-made text inserted into the findings (Details, Comment) while entering results.
            Route::get('reporting-templates', [Catalogue\ReportingTemplateController::class, 'index'])->name('reporting-templates.index');
            Route::post('reporting-templates', [Catalogue\ReportingTemplateController::class, 'store'])->name('reporting-templates.store');
            Route::put('reporting-templates/{template}', [Catalogue\ReportingTemplateController::class, 'update'])->whereNumber('template')->name('reporting-templates.update');
            Route::delete('reporting-templates/{template}', [Catalogue\ReportingTemplateController::class, 'destroy'])->whereNumber('template')->name('reporting-templates.destroy');
        });

        // Data migration from the legacy system (Part 10)
        Route::prefix('migration')->name('migration.')->middleware('permission:migration.manage,staff')->group(function () {
            Route::get('/', [Admin\MigrationController::class, 'index'])->name('index');
            Route::post('run', [Admin\MigrationController::class, 'run'])->middleware('throttle:6,1')->name('run');
            Route::post('invite', [Admin\MigrationController::class, 'invite'])->middleware('throttle:6,1')->name('invite');
            Route::get('{run}', [Admin\MigrationController::class, 'show'])->whereNumber('run')->name('show');
            Route::get('{run}/problems', [Admin\MigrationController::class, 'problems'])->whereNumber('run')->name('problems');
            Route::post('{run}/rollback', [Admin\MigrationController::class, 'rollback'])->whereNumber('run')->name('rollback');
        });

        // Staff, roles and holidays (Part 2)
        Route::middleware('permission:staff.manage,staff')->group(function () {
            Route::get('staff', [Admin\StaffController::class, 'index'])->name('staff.index');
            Route::post('staff', [Admin\StaffController::class, 'store'])->name('staff.store');
            Route::get('staff/{staff}', [Admin\StaffController::class, 'edit'])->name('staff.edit');
            Route::put('staff/{staff}', [Admin\StaffController::class, 'update'])->name('staff.update');
            Route::put('staff/{staff}/password', [Admin\StaffController::class, 'setPassword'])->name('staff.password');
            Route::post('staff/{staff}/two-factor-reset', [Admin\StaffController::class, 'resetTwoFactor'])->name('staff.two-factor-reset');

            Route::get('roles', [Admin\RoleController::class, 'index'])->name('roles.index');
            Route::post('roles', [Admin\RoleController::class, 'store'])->name('roles.store');
            Route::put('roles', [Admin\RoleController::class, 'update'])->name('roles.update');
            Route::put('roles/two-factor', [Admin\RoleController::class, 'twoFactor'])->name('roles.two-factor');
        });
        Route::middleware('permission:emails.manage,staff')->group(function () {
            Route::get('templates', [Admin\TemplateController::class, 'index'])->name('templates.index');
            Route::get('templates/{event}', [Admin\TemplateController::class, 'edit'])->name('templates.edit');
            Route::post('templates/{event}', [Admin\TemplateController::class, 'save'])->name('templates.save');
            Route::delete('templates/{event}', [Admin\TemplateController::class, 'reset'])->name('templates.reset');
        });
        Route::middleware('permission:settings.manage,staff')->group(function () {
            Route::get('holidays', [Admin\HolidayController::class, 'index'])->name('holidays.index');
            Route::post('holidays', [Admin\HolidayController::class, 'store'])->name('holidays.store');
            Route::post('holidays/federal', [Admin\HolidayController::class, 'addFederal'])->name('holidays.federal');
            Route::delete('holidays/{holiday}', [Admin\HolidayController::class, 'destroy'])->name('holidays.destroy');
            Route::get('settings', [Admin\SystemSettingsController::class, 'index'])->name('settings.index');
            Route::put('settings', [Admin\SystemSettingsController::class, 'update'])->name('settings.update');
            Route::get('email', [Admin\EmailController::class, 'index'])->name('email.index');
            Route::post('email/test', [Admin\EmailController::class, 'test'])->middleware('throttle:6,1')->name('email.test');
        });

        // Product catalogue (Part 2)
        Route::prefix('products')->name('products.')->middleware('permission:products.manage,staff')->scopeBindings()->group(function () {
            Route::get('/', [Catalogue\ProductController::class, 'index'])->name('index');
            Route::get('create', [Catalogue\ProductController::class, 'create'])->name('create');
            Route::get('categories', [Catalogue\ProductCategoryController::class, 'index'])->name('categories.index');
            Route::post('categories', [Catalogue\ProductCategoryController::class, 'store'])->name('categories.store');
            Route::put('categories/{category}', [Catalogue\ProductCategoryController::class, 'update'])->whereNumber('category')->name('categories.update');
            Route::delete('categories/{category}', [Catalogue\ProductCategoryController::class, 'destroy'])->whereNumber('category')->name('categories.destroy');
            Route::post('/', [Catalogue\ProductController::class, 'store'])->name('store');
            Route::get('{product}', [Catalogue\ProductController::class, 'edit'])->name('edit');
            Route::put('{product}', [Catalogue\ProductController::class, 'update'])->name('update');
            Route::put('{product}/requirements', [Catalogue\ProductController::class, 'updateRequirements'])->name('requirements.update');
            Route::put('{product}/status', [Catalogue\ProductController::class, 'updateStatus'])->name('status.update');

            Route::post('{product}/fields', [Catalogue\ResultFieldController::class, 'store'])->name('fields.store');
            Route::put('{product}/fields/{field}', [Catalogue\ResultFieldController::class, 'update'])->name('fields.update');
            Route::put('{product}/result-layout', [Catalogue\ResultFieldController::class, 'layout'])->name('fields.layout');
            Route::post('{product}/fields/{field}/move', [Catalogue\ResultFieldController::class, 'move'])->name('fields.move');
            Route::delete('{product}/fields/{field}', [Catalogue\ResultFieldController::class, 'destroy'])->name('fields.destroy');
        });

        // Applicant form builder and consent texts (Part 2)
        Route::middleware('permission:forms.manage,staff')->scopeBindings()->group(function () {
            Route::get('forms', [Forms\FormTemplateController::class, 'index'])->name('forms.index');
            Route::post('forms', [Forms\FormTemplateController::class, 'store'])->name('forms.store');
            Route::get('forms/{form}', [Forms\FormTemplateController::class, 'edit'])->name('forms.edit');
            Route::put('forms/{form}', [Forms\FormTemplateController::class, 'update'])->name('forms.update');
            Route::post('forms/{form}/publish', [Forms\FormTemplateController::class, 'publish'])->name('forms.publish');
            Route::get('forms/{form}/versions/{version}', [Forms\FormTemplateController::class, 'version'])->name('forms.version');
            Route::post('forms/{form}/pages', [Forms\FormPageController::class, 'store'])->name('forms.pages.store');
            Route::put('forms/{form}/pages/{page}', [Forms\FormPageController::class, 'update'])->name('forms.pages.update');
            Route::post('forms/{form}/pages/{page}/move', [Forms\FormPageController::class, 'move'])->name('forms.pages.move');
            Route::delete('forms/{form}/pages/{page}', [Forms\FormPageController::class, 'destroy'])->name('forms.pages.destroy');

            Route::get('consents', [Forms\ConsentController::class, 'index'])->name('consents.index');
            Route::post('consents', [Forms\ConsentController::class, 'store'])->name('consents.store');
            Route::get('consents/{consent}', [Forms\ConsentController::class, 'edit'])->name('consents.edit');
            Route::put('consents/{consent}', [Forms\ConsentController::class, 'update'])->name('consents.update');
            Route::post('consents/{consent}/versions', [Forms\ConsentController::class, 'publish'])->name('consents.publish');
        });

        // Clients and the Client Settings workspace (Part 2)
        Route::prefix('clients')->name('clients.')->scopeBindings()->group(function () {
            Route::middleware('permission:clients.view,staff')->group(function () {
                Route::get('/', [Clients\ClientController::class, 'index'])->name('index');
                Route::get('{company}', [Clients\ClientController::class, 'show'])->whereNumber('company')->name('show');
            });
            Route::post('{company}/sign-in-as', [Clients\SignInAsController::class, 'storeForCompany'])
                ->middleware(['permission:clients.sign-in-as,staff', 'throttle:10,1'])->name('sign-in-as');
            Route::get('{company}/view-as', [Clients\ClientPreviewController::class, 'show'])
                ->middleware('permission:clients.impersonate-view,staff')->name('preview');
            Route::put('{company}/pricing', [Clients\ClientPricingController::class, 'update'])
                ->middleware('permission:pricing.manage,staff')->name('pricing.update');

            Route::middleware('permission:clients.manage,staff')->group(function () {
                Route::get('create', [Clients\ClientController::class, 'create'])->name('create');
                Route::post('/', [Clients\ClientController::class, 'store'])->name('store');
                Route::put('{company}', [Clients\ClientController::class, 'update'])->name('update');
                Route::put('{company}/settings', [Clients\ClientController::class, 'updateSettings'])->name('settings.update');

                Route::post('{company}/users', [Clients\ClientUserController::class, 'store'])->name('users.store');
                Route::put('{company}/users/{user}', [Clients\ClientUserController::class, 'update'])->name('users.update');
                Route::post('{company}/users/{user}/password-reset', [Clients\ClientUserController::class, 'sendReset'])->name('users.password-reset');
                Route::put('{company}/users/{user}/password', [Clients\ClientUserController::class, 'setPassword'])->middleware('throttle:10,1')->name('users.password');
                Route::post('{company}/users/{user}/sign-in-as', [Clients\SignInAsController::class, 'store'])->middleware(['permission:clients.sign-in-as,staff', 'throttle:10,1'])->name('users.sign-in-as');
                Route::post('{company}/users/{user}/two-factor-reset', [Clients\ClientUserController::class, 'resetTwoFactor'])->name('users.two-factor-reset');

                Route::post('{company}/bundles', [Clients\BundleController::class, 'store'])->name('bundles.store');
                Route::put('{company}/bundles/{bundle}', [Clients\BundleController::class, 'update'])->name('bundles.update');
                Route::delete('{company}/bundles/{bundle}', [Clients\BundleController::class, 'destroy'])->name('bundles.destroy');
            });
        });
    });
});

// ---------------------------------------------------------------- Client Portal
Route::prefix('portal')->name('portal.')->group(function () use ($authRoutes) {
    $authRoutes('portal');
    Route::post('sign-in-as/end', [Clients\SignInAsController::class, 'end'])->name('impersonation.end');

    Route::middleware(['auth:client', 'account.usable:portal'])->group(function () {
        Route::get('/', [Portal\DashboardController::class, 'index'])->name('dashboard');
        Route::post('dashboard/attention/dismiss', [Portal\DashboardController::class, 'dismiss'])->middleware('throttle:60,1')->name('dashboard.attention.dismiss');
        Route::put('dashboard/layout', [DashboardLayoutController::class, 'update'])->defaults('area', 'portal')->middleware('throttle:120,1')->name('dashboard.layout');
        Route::post('dashboard/layout/reset', [DashboardLayoutController::class, 'reset'])->defaults('area', 'portal')->name('dashboard.layout.reset');

        // Invoices (Part 8)
        Route::middleware('permission:packages.manage,client')->group(function () {
            Route::get('packages', [Portal\PackageController::class, 'index'])->name('packages.index');
            Route::post('packages', [Portal\PackageController::class, 'store'])->name('packages.store');
            Route::put('packages/{package}', [Portal\PackageController::class, 'update'])->whereNumber('package')->name('packages.update');
            Route::delete('packages/{package}', [Portal\PackageController::class, 'destroy'])->whereNumber('package')->name('packages.destroy');
        });
        Route::middleware('permission:invoices.view,client')->group(function () {
            Route::get('invoices', [Portal\InvoiceController::class, 'index'])->name('invoices.index');
            Route::get('invoices/statement', [Portal\InvoiceController::class, 'statement'])->name('invoices.statement');
            Route::get('invoices/{invoice}', [Portal\InvoiceController::class, 'show'])->whereNumber('invoice')->name('invoices.show');
            Route::get('invoices/{invoice}/pdf', [Portal\InvoiceController::class, 'pdf'])->whereNumber('invoice')->name('invoices.pdf');
        });

        // Team and company profile (Part 4)
        Route::middleware('permission:users.manage,client')->group(function () {
            // View only: Data At Ease manages client users in the Operations Console.
            Route::get('team', [Portal\TeamController::class, 'index'])->name('team.index');
        });
        Route::middleware('permission:company.edit,client')->group(function () {
            Route::get('company', [Portal\CompanyController::class, 'edit'])->name('company.edit');
            Route::put('company', [Portal\CompanyController::class, 'update'])->name('company.update');
        });

        // Orders (Part 3 minimum: place, invite or fill on behalf, follow the form). Part 4 completes this area.
        Route::middleware('permission:orders.view,client')->group(function () {
            Route::get('search', [Portal\SearchController::class, 'index'])->middleware('throttle:240,1')->name('search');
            Route::get('orders', [Portal\OrderController::class, 'index'])->name('orders.index');
            Route::get('orders/new', [Portal\OrderController::class, 'create'])->middleware('permission:orders.create,client')->name('orders.create');
            Route::post('orders', [Portal\OrderController::class, 'store'])->middleware('permission:orders.create,client')->name('orders.store');
            Route::get('orders/export', [Portal\OrderController::class, 'export'])->name('orders.export');
            Route::middleware('permission:orders.create,client')->group(function () {
                Route::get('orders/reorder', [Portal\ReorderController::class, 'index'])->name('orders.reorder');
                Route::get('orders/reorder/{order}', [Portal\ReorderController::class, 'show'])->whereUuid('order')->name('orders.reorder.show');
                Route::post('orders/reorder/{order}', [Portal\ReorderController::class, 'store'])->whereUuid('order')->middleware('throttle:20,1')->name('orders.reorder.store');
            });
            Route::middleware('permission:orders.create,client')->group(function () {
                Route::get('orders/bulk', [Portal\BulkOrderController::class, 'create'])->name('orders.bulk');
                Route::get('orders/bulk/template', [Portal\BulkOrderController::class, 'template'])->name('orders.bulk.template');
                Route::get('orders/bulk/authorization', [Portal\BulkOrderController::class, 'release'])->name('orders.bulk.release');
                Route::post('orders/bulk', [Portal\BulkOrderController::class, 'preview'])->middleware('throttle:20,1')->name('orders.bulk.preview');
                Route::post('orders/bulk/confirm', [Portal\BulkOrderController::class, 'confirm'])->name('orders.bulk.confirm');
                Route::post('orders/bulk/cancel', [Portal\BulkOrderController::class, 'cancel'])->name('orders.bulk.cancel');
            });
            Route::get('orders/{order}', [Portal\OrderController::class, 'show'])->whereUuid('order')->name('orders.show');
            Route::middleware('permission:reports.download,client')->whereUuid('order')->group(function () {
                Route::get('orders/{order}/report', [Portal\ReportController::class, 'full'])->name('orders.report');
                Route::get('orders/{order}/progress-report', [Portal\ReportController::class, 'progress'])->name('orders.progress-report');
                Route::get('orders/{order}/searches/{search}/report', [Portal\ReportController::class, 'search'])->whereNumber('search')->name('orders.search.report');
                Route::get('orders/{order}/authorization', [Portal\ReportController::class, 'authorization'])->name('orders.authorization');
            });
            Route::post('orders/{order}/messages', [Portal\OrderController::class, 'message'])->whereUuid('order')->middleware('throttle:30,1')->name('orders.messages');
            Route::post('orders/{order}/signed-release', [Portal\OrderController::class, 'uploadSignedRelease'])->whereUuid('order')->middleware(['permission:orders.create,client', 'throttle:20,1'])->name('orders.signed-release');
            Route::post('orders/{order}/invitation', [Portal\OrderController::class, 'resendInvitation'])->whereUuid('order')->middleware('permission:orders.create,client')->name('orders.invitation');
            Route::middleware('permission:orders.edit-requested,client')->whereUuid('order')->group(function () {
                Route::get('orders/{order}/edit/{section}', [Portal\OrderEditController::class, 'editSection'])->name('orders.edit-section');
                Route::put('orders/{order}/edit/{section}', [Portal\OrderEditController::class, 'saveSection'])->name('orders.save-section');
                Route::delete('orders/{order}/edit/{section}/{entry}', [Portal\OrderEditController::class, 'destroyEntry'])->whereNumber('entry')->name('orders.destroy-entry');
                Route::post('orders/{order}/searches', [Portal\OrderEditController::class, 'addSearches'])->name('orders.searches.add');
                Route::delete('orders/{order}/searches/{search}', [Portal\OrderEditController::class, 'removeSearch'])->whereNumber('search')->name('orders.searches.remove');
                Route::put('orders/{order}/email', [Portal\OrderEditController::class, 'changeEmail'])->name('orders.email');
            });
            Route::get('orders/{order}/release', [Portal\OrderEditController::class, 'release'])->whereUuid('order')->middleware('permission:orders.create,client')->name('orders.release');
            Route::get('orders/{order}/documents/{document}', [Portal\OrderController::class, 'document'])->whereUuid(['order', 'document'])->name('orders.document');
            Route::post('orders/{order}/documents', [Portal\OrderController::class, 'uploadDocuments'])->whereUuid('order')->middleware(['permission:orders.create,client', 'throttle:30,1'])->name('orders.documents.upload');
        });
        Route::get('two-factor/recovery-codes', [TwoFactorController::class, 'recoveryCodes'])->name('two-factor.recovery-codes');
        Route::post('logout', [LoginController::class, 'destroy'])->name('logout');
        Route::put('preferences/theme', [PreferenceController::class, 'theme'])->name('preferences.theme');
        Route::get('notifications', [NotificationController::class, 'index'])->name('notifications.index');
        Route::post('notifications/read-all', [NotificationController::class, 'readAll'])->name('notifications.read-all');
        Route::get('notifications/settings', [NotificationController::class, 'preferences'])->name('notifications.preferences');
        Route::put('notifications/settings', [NotificationController::class, 'savePreferences'])->name('notifications.preferences.save');
        Route::get('notifications/{notification}', [NotificationController::class, 'open'])->whereUuid('notification')->name('notifications.open');
    });
});

// ---------------------------------------------------------------- Applicant form (Part 3)
// The same form pages serve the applicant (emailed link) and client staff filling on their behalf.
$formRoutes = function () {
    Route::get('form', [Application\ApplicationController::class, 'show'])->name('form');
    Route::get('form/{page}', [Application\ApplicationController::class, 'show'])->name('page');
    Route::post('form/{page}', [Application\ApplicationController::class, 'save'])->name('page.save');
    Route::post('form/{page}/sign-release', [Application\ApplicationController::class, 'signRelease'])->middleware('throttle:20,1')->name('page.release-sign');
    Route::post('form/{page}/entries', [Application\ApplicationController::class, 'storeEntry'])->name('entries.store');
    Route::put('form/{page}/entries/{entry}', [Application\ApplicationController::class, 'updateEntry'])->whereNumber('entry')->name('entries.update');
    Route::delete('form/{page}/entries/{entry}', [Application\ApplicationController::class, 'destroyEntry'])->whereNumber('entry')->name('entries.destroy');
    Route::post('form/{page}/documents', [Application\ApplicationController::class, 'storeDocument'])->middleware('throttle:30,1')->name('documents.store');
    Route::delete('form/{page}/documents/{document}', [Application\ApplicationController::class, 'destroyDocument'])->whereUuid('document')->name('documents.destroy');
    Route::post('submit', [Application\ApplicationController::class, 'submit'])->name('submit');
};

// Secure upload link emailed to the candidate (round 24): no sign-in, the token is the key.
Route::get('upload/{token}', [CandidateUploadController::class, 'show'])->where('token', '[A-Za-z0-9]{48}')->middleware('throttle:60,1')->name('upload.show');
Route::post('upload/{token}', [CandidateUploadController::class, 'store'])->where('token', '[A-Za-z0-9]{48}')->middleware('throttle:20,1')->name('upload.store');

Route::prefix('apply')->name('apply.')->group(function () use ($formRoutes) {
    Route::get('done', [Application\InvitationController::class, 'done'])->name('done');
    Route::get('{token}', [Application\InvitationController::class, 'open'])->where('token', '[A-Za-z0-9]{48}')->middleware('throttle:30,1')->name('open');
    Route::middleware('applicant.session')->group($formRoutes);
});

Route::prefix('portal/orders/{order}')->name('portal.orders.form.')->whereUuid('order')
    ->middleware(['auth:client', 'account.usable:portal', 'permission:orders.create,client', 'application.on-behalf'])
    ->group($formRoutes);

Route::prefix('ops/cases/{order}')->name('ops.cases.form.')->whereUuid('order')
    ->middleware(['auth:staff', 'account.usable:ops', 'permission:applicants.edit,staff', 'application.staff'])
    ->group($formRoutes);

// Address autocomplete and ZIP lookup for the form (applicant session or signed-in user).
Route::prefix('lookup')->name('lookup.')->middleware(['lookup.access', 'throttle:120,1'])->group(function () {
    Route::get('postal-code', [LookupController::class, 'postalCode'])->name('postal-code');
    Route::get('address', [LookupController::class, 'address'])->name('address');
    Route::get('school', [LookupController::class, 'school'])->name('school');
});

// Every route tells the shared controllers which area it belongs to.
foreach (Route::getRoutes() as $route) {
    foreach (['ops', 'portal'] as $area) {
        if (str_starts_with((string) $route->getName(), "{$area}.")) {
            $route->defaults('area', $area);
        }
    }
}
