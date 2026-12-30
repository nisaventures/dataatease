<?php

namespace App\Services\Application;

use App\Models\ApplicantEntry;
use App\Services\Notifier;
use App\Support\Audit;
use Illuminate\Support\Facades\DB;

/** Submits a completed application: the order moves to Requested (shared by the form and the signed-release upload). */
final class FormSubmitter
{
    /** @param  string|null  $how  replaces the usual status reason, e.g. when the signed authorization was uploaded on the order page */
    public static function submit(ApplicationContext $ctx, ?string $how = null): void
    {
        $order = $ctx->order;
        DB::transaction(function () use ($order, $ctx, $how) {
            // Keep the answers exactly as submitted; later corrections by staff change "data" only.
            $order->entries()->get()->each(fn (ApplicantEntry $e) => $e->forceFill(['original_data' => $e->data])->saveQuietly());
            $order->forceFill(['submitted_at' => now(), 'requested_at' => now(), 'fill_mode' => $ctx->role])->save();
            $order->transitionTo('requested', $how ?? ($ctx->isApplicant() ? 'Submitted by the applicant' : 'Submitted on the applicant\'s behalf'), $ctx->author());
            $order->invitations()->whereNull('revoked_at')->update(['revoked_at' => now()]);
            Audit::event('form_submitted', $order, ['by' => $ctx->role], $how);
        });
        app(Notifier::class)->formSubmitted($order->fresh());
    }
}
