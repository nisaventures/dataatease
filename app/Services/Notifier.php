<?php

namespace App\Services;

use App\Http\Controllers\Ops\Insights\TimeOffController;
use App\Models\ApplicantInvitation;
use App\Models\ChatConversation;
use App\Models\ChatMessage;
use App\Models\ClientUser;
use App\Models\Company;
use App\Models\DocumentRequest;
use App\Models\Invoice;
use App\Models\NotificationTemplate;
use App\Models\Order;
use App\Models\OrderSearch;
use App\Models\StaffUser;
use App\Models\SystemSetting;
use App\Models\TimeOffRequest;
use App\Notifications\PlatformNotification;
use App\Support\Audit;
use App\Support\Features;
use App\Support\Money;
use App\Support\Text;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Throwable;

/**
 * Sends Part 7 notifications. Who gets what:
 *  - client events go to active users of the order's company who can see orders,
 *    when the Client Settings switch for that event is ON (if it has one), and the
 *    user wants it (their own orders by default, or all orders);
 *  - staff events go to the staff assigned to the case, plus staff who manage cases
 *    and chose to hear about every case, plus the optional operations mailbox;
 *  - a failure to send never stops the work that triggered it.
 */
class Notifier
{
    /** Set while one action would otherwise send several emails (e.g. reopening a whole case). */
    public bool $muted = false;

    public function formSubmitted(Order $order): void
    {
        $this->toClient('form_submitted', $order);
        $this->toStaff('form_submitted_staff', $order);
    }

    /** A search completed; when it was the last one, send "order completed" instead. */
    public function searchCompleted(OrderSearch $search): void
    {
        $order = $search->order->fresh();
        $order->status === 'completed'
            ? $this->toClient('order_completed', $order)
            : $this->toClient('search_completed', $order, ['search' => $search->product->name]);
    }

    /** The case was completed without a search being completed at that moment. */
    public function orderCompleted(Order $order): void
    {
        $this->toClient('order_completed', $order);
    }

    public function reportReopened(Order $order, string $what): void
    {
        $this->toClient('report_reopened', $order, ['search' => $what]);
    }

    public function messageToClient(Order $order): void
    {
        if (! Features::clientMessages()) {
            return;
        }
        $this->toClient('message_to_client', $order, [], scopeOverride: 'all');
    }

    public function messageToStaff(Order $order): void
    {
        if (! Features::clientMessages()) {
            return;
        }
        $this->toStaff('message_to_staff', $order);
    }

    /** A client added or removed searches in the Client Portal: in-app (bell) notification for staff. */
    public function clientSearchesChanged(Order $order, string $change, array $searches): void
    {
        if ($this->muted || ! $searches) {
            return;
        }
        $order->loadMissing(['company', 'applicant']);
        $names = count($searches) > 1 ? implode(', ', array_slice($searches, 0, -1)).' and '.end($searches) : $searches[0];
        [$subject, $body, $action] = $this->render('client_searches_changed', null, $this->vars($order, ['change' => $change, 'search' => $names]));
        $notification = new PlatformNotification('client_searches_changed', $subject, $body, $action, route('ops.cases.show', $order), ['database']);
        foreach ($this->staffRecipients('client_searches_changed', $order) as $staff) {
            $this->deliver(fn () => $staff->notify($notification), $order, 'client_searches_changed');
        }
    }

    // ------------------------------------------------------------------ team notifications (staff to staff)

    /** A case or one of its searches was assigned to someone other than the person assigning it. */
    public function assigned(Order $order, ?OrderSearch $search, ?StaffUser $assignee, StaffUser $by): void
    {
        if ($this->muted || ! $assignee || ! $assignee->is_active || $assignee->id === $by->id) {
            return;
        }
        $what = $search ? 'assigned you the '.$search->product->name.' search' : 'assigned you the case';
        $this->toTeam('case_assigned', $order, $by, $what, collect([$assignee]));
    }

    /**
     * Something a team member did on a case, for the rest of the team: everyone assigned
     * to the case or one of its searches, and (by default) Owners and others who manage
     * staff, who hear about every case. Never the person who did it.
     */
    public function teamUpdate(string $event, Order $order, StaffUser $by, string $what): void
    {
        if ($this->muted) {
            return;
        }
        $assigned = collect([$order->assigned_to])->merge($order->searches()->pluck('assigned_to'))->filter()->unique();
        $recipients = StaffUser::where('is_active', true)->whereKeyNot($by->id)->get()
            ->filter(fn (StaffUser $s) => $s->can('cases.view')
                && ($assigned->contains($s->id) || $s->notificationSetting($event, 'scope', $s->defaultNotificationScope($event)) === 'all'))
            ->values();
        $this->toTeam($event, $order, $by, $what, $recipients);
    }

    /** Someone named colleagues with "@Full Name" in Team Chat (round 24): a bell notification for each. */
    public function chatMention(ChatConversation $conversation, ChatMessage $message, StaffUser $by, Collection $people): void
    {
        if ($this->muted) {
            return;
        }
        $where = $conversation->isGroup() ? '“'.$conversation->name.'”' : 'a direct message';
        foreach ($people as $staff) {
            [$subject, $body, $action] = $this->render('chat_mention', null, [
                'staff' => $by->name, 'where' => $where, 'message' => Str::limit(preg_replace('/\s+/', ' ', $message->body), 140),
            ]);
            $notification = new PlatformNotification('chat_mention', $subject, $body, $action, route('ops.chat.show', $conversation).'#message-'.$message->id);
            $this->deliver(fn () => $staff->notify($notification), null, 'chat_mention');
        }
    }

    /** The client uploaded files to an order: tell the people assigned to it (or those who see every case). */
    public function clientDocumentsUploaded(Order $order, $by, int $count): void
    {
        if ($this->muted) {
            return;
        }
        $order->loadMissing(['company', 'applicant']);
        $ids = collect([$order->assigned_to])->merge($order->searches()->pluck('assigned_to'))->filter()->unique();
        $staff = $ids->isNotEmpty() ? StaffUser::whereIn('id', $ids)->where('is_active', true)->get()
            : StaffUser::where('is_active', true)->get()->filter(fn ($s) => $s->can('cases.manage'));
        $subject = 'Client documents: '.$order->applicant->fullName().' ('.$order->company->name.')';
        $body = $by->name.' at '.$order->company->name.' uploaded '.$count.' '.Str::plural('file', $count).'. Order ID '.$order->reference.'.';
        $notification = new PlatformNotification('case_updated', $subject, $body, 'Open the case', route('ops.cases.show', [$order, 'tab' => 'documents']));
        foreach ($staff as $member) {
            $this->deliver(fn () => $member->notify($notification), $order, 'case_updated');
        }
    }

    /** The candidate sent files through a secure upload link: tell whoever asked, and the people assigned to the case. */
    public function documentsReceived(DocumentRequest $request, int $count): void
    {
        if ($this->muted) {
            return;
        }
        $order = $request->order->loadMissing(['company', 'applicant']);
        $ids = collect([$request->requested_by, $order->assigned_to])->merge($order->searches()->pluck('assigned_to'))->filter()->unique();
        $subject = ($count ? 'Documents received: ' : 'Message received: ').$order->applicant->fullName().' ('.$order->company->name.')';
        $body = $order->applicant->fullName().' sent '.($count ? $count.' '.Str::plural('file', $count).(! empty($request->notes) ? ' and a message' : '') : 'a message').' through the secure link. Order ID '.$order->reference.'.';
        $notification = new PlatformNotification('case_updated', $subject, $body, 'Open the case', route('ops.cases.show', [$order, 'tab' => 'documents']));
        foreach (StaffUser::whereIn('id', $ids)->where('is_active', true)->get() as $staff) {
            $this->deliver(fn () => $staff->notify($notification), $order, 'case_updated');
        }
    }

    private function toTeam(string $event, Order $order, StaffUser $by, string $what, Collection $recipients): void
    {
        if ($recipients->isEmpty()) {
            return;
        }
        $order->loadMissing(['company', 'applicant']);
        [$subject, $body, $action] = $this->render($event, null, $this->vars($order, ['staff' => $by->name, 'update' => $what]));
        $notification = new PlatformNotification($event, $subject, $body, $action, route('ops.cases.show', $order));
        foreach ($recipients as $staff) {
            $this->deliver(fn () => $staff->notify($notification), $order, $event);
        }
    }

    public function timeOffRequested(TimeOffRequest $request): void
    {
        $reviewers = StaffUser::where('is_active', true)->get()->filter(fn (StaffUser $s) => $s->can('time-off.review') && $s->id !== $request->staff_user_id);
        $this->toStaffMembers('time_off_requested', $request, $reviewers);
    }

    public function timeOffReviewed(TimeOffRequest $request): void
    {
        $this->toStaffMembers('time_off_reviewed', $request, collect([$request->staff])->filter(fn ($s) => $s?->is_active));
    }

    private function toStaffMembers(string $event, TimeOffRequest $request, Collection $recipients): void
    {
        if ($this->muted || $recipients->isEmpty()) {
            return;
        }
        $request->loadMissing('staff');
        [$subject, $body, $action] = $this->render($event, null, [
            'staff' => $request->staff->name, 'period' => $request->period(), 'days' => TimeOffController::days($request->days),
            'type' => mb_strtolower($request->typeLabel()), 'decision' => $request->status,
            'note' => $request->review_note ? ' Note: '.Text::sentenceEnd($request->review_note) : '',
        ]);
        $notification = new PlatformNotification($event, $subject, $body, $action, route('ops.time-off.index'));
        foreach ($recipients as $staff) {
            $this->deliver(fn () => $staff->notify($notification), null, $event);
        }
    }

    public function invoiceIssued(Invoice $invoice): void
    {
        $this->toBilling('invoice_issued', $invoice);
    }

    public function invoiceOverdue(Invoice $invoice): bool
    {
        return $this->toBilling('invoice_overdue', $invoice);
    }

    /** Invoice emails go to client users who can see invoices, and to the company's main email address. */
    private function toBilling(string $event, Invoice $invoice): bool
    {
        $company = $invoice->company;
        $vars = ['number' => $invoice->number, 'amount' => Money::format($event === 'invoice_overdue' ? $invoice->balance() : $invoice->total, $invoice->currency),
            'due' => $invoice->due_date?->appDate() ?? '', 'client' => $company->name];
        [$subject, $body, $action] = $this->render($event, $company, $vars);
        // Round 26: invoices are not emailed when issued; the client sees them (and a bell notification) in the portal.
        $inAppOnly = $event === 'invoice_issued';
        $notification = new PlatformNotification($event, $subject, $body, $action, route('portal.invoices.show', $invoice), $inAppOnly ? ['database'] : ['database', 'mail']);

        $ok = true;
        $users = $company->users()->where('is_active', true)->get()->filter(fn (ClientUser $u) => $u->can('invoices.view'));
        foreach ($users as $user) {
            $ok = $this->deliver(fn () => $user->notify($notification), null, $event) && $ok;
        }
        if (! $inAppOnly && $company->email && ! $users->contains(fn ($u) => strcasecmp($u->email, $company->email) === 0)) {
            $ok = $this->deliver(fn () => Notification::route('mail', $company->email)->notify($notification), null, $event) && $ok;
        }

        return $ok;
    }

    public function applicantReminder(ApplicantInvitation $invitation, string $token): bool
    {
        $order = $invitation->order;
        [$subject, $body, $action] = $this->render('applicant_reminder', $order->company, $this->vars($order) + ['expires' => $invitation->expires_at->appDate()]);
        $notification = new PlatformNotification('applicant_reminder', $subject, $body, $action, route('apply.open', ['token' => $token]), ['mail']);

        return $this->deliver(fn () => Notification::route('mail', [$invitation->sent_to => $order->applicant->fullName()])->notify($notification), $order, 'applicant_reminder');
    }

    // ------------------------------------------------------------------ recipients

    /** @return Collection<int, ClientUser> */
    public function clientRecipients(string $event, Order $order, ?string $scopeOverride = null): Collection
    {
        $switch = config("notifications.events.{$event}.company");
        if ($switch && ! $order->company->setting($switch)) {
            return collect();
        }

        return $order->company->users()->where('is_active', true)->get()
            ->filter(fn (ClientUser $u) => $u->can('orders.view'))
            ->filter(fn (ClientUser $u) => ($scopeOverride ?? $u->notificationScope($event)) === 'all'
                || ($order->created_by_type === 'client_user' && $order->created_by_id === $u->id))
            ->values();
    }

    /** @return Collection<int, StaffUser> */
    public function staffRecipients(string $event, Order $order): Collection
    {
        $assigned = collect([$order->assigned_to])->merge($order->searches()->pluck('assigned_to'))->filter()->unique();

        return StaffUser::where('is_active', true)->get()
            ->filter(fn (StaffUser $s) => $assigned->contains($s->id)
                || ($s->can('cases.manage') && $s->notificationSetting($event, 'scope', 'all') === 'all'))
            ->values();
    }

    // ------------------------------------------------------------------ rendering and delivery

    /** @return array{0: string, 1: string, 2: string} subject, body, button label */
    public function render(string $event, ?Company $company, array $vars): array
    {
        $default = config("notifications.events.{$event}");
        $template = NotificationTemplate::where('event', $event)->where('is_active', true)
            ->where(fn ($q) => $q->whereNull('company_id')->when($company, fn ($q) => $q->orWhere('company_id', $company->id)))
            ->orderByRaw('company_id is null')->first(); // client-specific wording wins

        $replace = collect($vars)->mapWithKeys(fn ($v, $k) => ['{'.$k.'}' => (string) $v])->all();

        return [
            Text::fill($template->subject ?? $default['subject'], $replace),
            Text::fill($template->body ?? $default['body'], $replace),
            $default['action'] ?? 'Open',
        ];
    }

    private function vars(Order $order, array $extra = []): array
    {
        return $extra + [
            'applicant' => $order->applicant->fullName(),
            'reference' => $order->reference,
            'client' => $order->company->name,
            'client_reference' => $order->client_reference ?? '',
            'search' => '',
            'reason' => '',
        ];
    }

    private function toClient(string $event, Order $order, array $extra = [], ?string $scopeOverride = null): void
    {
        if ($this->muted) {
            return;
        }
        $order->loadMissing(['company', 'applicant']);
        $recipients = $this->clientRecipients($event, $order, $scopeOverride);
        if ($recipients->isEmpty()) {
            return;
        }
        [$subject, $body, $action] = $this->render($event, $order->company, $this->vars($order, $extra));
        $notification = new PlatformNotification($event, $subject, $body, $action, route('portal.orders.show', $order));
        foreach ($recipients as $user) {
            $this->deliver(fn () => $user->notify($notification), $order, $event);
        }
    }

    private function toStaff(string $event, Order $order): void
    {
        if ($this->muted) {
            return;
        }
        $order->loadMissing(['company', 'applicant']);
        [$subject, $body, $action] = $this->render($event, null, $this->vars($order));
        $notification = new PlatformNotification($event, $subject, $body, $action, route('ops.cases.show', $order));

        $recipients = $this->staffRecipients($event, $order);
        foreach ($recipients as $staff) {
            $this->deliver(fn () => $staff->notify($notification), $order, $event);
        }
        if ($mailbox = SystemSetting::get('ops_mailbox')) {
            $this->deliver(fn () => Notification::route('mail', $mailbox)->notify($notification), $order, $event);
        }
    }

    private function deliver(callable $send, ?Order $order, string $event): bool
    {
        try {
            $send();

            return true;
        } catch (Throwable $e) {
            report($e);
            Audit::event('email_failed', $order, ['type' => $event, 'error' => mb_substr($e->getMessage(), 0, 250)]);

            return false;
        }
    }
}
