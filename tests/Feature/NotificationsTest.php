<?php

namespace Tests\Feature;

use App\Models\ApplicantInvitation;
use App\Models\ClientUser;
use App\Models\Order;
use App\Models\Product;
use App\Models\StaffUser;
use App\Models\SystemSetting;
use App\Notifications\PlatformNotification;
use App\Services\Notifier;
use App\Services\OrderPlacement;
use Database\Seeders\ConsentDocumentSeeder;
use Database\Seeders\DefaultFormTemplateSeeder;
use Database\Seeders\ProductCatalogSeeder;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Notifications\ChannelManager;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class NotificationsTest extends TestCase
{
    private ClientUser $creator;

    private ClientUser $colleague;

    private StaffUser $staff;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([ConsentDocumentSeeder::class, ProductCatalogSeeder::class, DefaultFormTemplateSeeder::class]);
        Notification::fake();
        $this->creator = ClientUser::factory()->create(['name' => 'Alex Admin']);
        $this->creator->assignRole('Client Administrator');
        $this->colleague = ClientUser::factory()->for($this->creator->company)->create();
        $this->colleague->assignRole('Client Manager');
        $this->staff = $this->signInStaff();
    }

    private function order(array $legacy = [5]): Order
    {
        return app(OrderPlacement::class)->place($this->creator->company, $this->creator,
            ['first_name' => 'Jamie', 'last_name' => 'Rivera', 'email' => 'jamie@example.com'],
            Product::whereIn('legacy_id', $legacy)->pluck('id')->all(), null, 'applicant');
    }

    private function requested(array $legacy = [5]): Order
    {
        $order = $this->order($legacy);
        $order->applicant->update(['national_id' => '123-45-6789', 'id_country' => 'US']);
        $order->forceFill(['submitted_at' => now(), 'requested_at' => now()])->save();
        $order->transitionTo('requested');

        return $order->fresh();
    }

    private function complete(Order $order, int $legacy): void
    {
        $search = $order->searches()->where('product_id', Product::where('legacy_id', $legacy)->value('id'))->first();
        $this->post("/ops/cases/{$order->uuid}/searches/{$search->id}/results", ['save' => 'complete', 'fields' => ['record_found' => 'no']])->assertSessionHasNoErrors();
    }

    private function sentEvents(object $to): array
    {
        return Notification::sent($to, PlatformNotification::class)->map->event->all();
    }

    public function test_form_submitted_reaches_the_ordering_client_user_and_staff(): void
    {
        $order = $this->order();
        app(Notifier::class)->formSubmitted($order);

        $this->assertSame(['form_submitted'], $this->sentEvents($this->creator));
        $this->assertSame([], $this->sentEvents($this->colleague), 'Others hear only about orders they placed, unless they choose all orders.');
        $this->assertSame(['form_submitted_staff'], $this->sentEvents($this->staff));

        Notification::assertSentTo($this->creator, PlatformNotification::class, function (PlatformNotification $n, array $channels) use ($order) {
            return $channels === ['database', 'mail'] && str_contains($n->url, "/portal/orders/{$order->uuid}") && ! str_contains($n->body, '6789');
        });
    }

    public function test_users_choose_scope_and_channels(): void
    {
        $this->colleague->forceFill(['notification_settings' => ['form_submitted' => ['email' => false, 'in_app' => true, 'scope' => 'all']]])->save();
        app(Notifier::class)->formSubmitted($this->order());

        Notification::assertSentTo($this->colleague, PlatformNotification::class, fn ($n, array $channels) => $channels === ['database']);
    }

    public function test_search_and_order_completion_follow_client_settings(): void
    {
        $order = $this->requested([5, 8]);
        $this->post("/ops/cases/{$order->uuid}/ongoing");

        $this->complete($order, 5);
        $this->assertSame(['search_completed'], $this->sentEvents($this->creator));

        $this->complete($order, 8);
        $this->assertSame(['search_completed', 'order_completed'], $this->sentEvents($this->creator), 'The last search sends “order completed” only.');

        // A client who switched "search completed" off does not get it.
        $other = $this->requested([5, 8]);
        $this->creator->company->update(['settings' => ['notify_search_completed' => false] + $this->creator->company->settings]);
        Notification::fake();
        $this->post("/ops/cases/{$other->uuid}/ongoing");
        $this->complete($other, 5);
        $this->assertSame([], $this->sentEvents($this->creator));
    }

    public function test_reopen_is_emailed_only_when_the_client_setting_is_on(): void
    {
        $order = $this->requested([5, 8]);
        $this->post("/ops/cases/{$order->uuid}/ongoing");
        $this->complete($order, 5);
        $this->complete($order, 8);
        Notification::fake();

        $this->post("/ops/cases/{$order->uuid}/reopen", ['reason' => 'Re-check requested']);
        $this->assertSame([], $this->sentEvents($this->creator), 'Off by default.');

        $this->creator->company->update(['settings' => ['notify_report_reopened' => true] + $this->creator->company->settings]);
        $this->post("/ops/cases/{$order->uuid}/complete")->assertSessionHas('status'); // searches stayed completed
        Notification::fake();
        $this->post("/ops/cases/{$order->uuid}/reopen", ['reason' => 'Second re-check']);
        $this->assertSame(['report_reopened'], $this->sentEvents($this->creator), 'One email for the whole case.');
    }

    public function test_messages_notify_the_other_side(): void
    {
        SystemSetting::put('client_messages', true);
        $order = $this->requested();
        $this->post("/ops/cases/{$order->uuid}/messages", ['body' => 'Please confirm the employer phone.']);
        $this->assertSame(['message_to_client'], $this->sentEvents($this->creator));
        $this->assertSame(['message_to_client'], $this->sentEvents($this->colleague), 'Messages go to everyone who can see orders.');

        $this->app['auth']->forgetGuards();
        $this->actingAs($this->creator, 'client')->post("/portal/orders/{$order->uuid}/messages", ['body' => 'Done, thanks.']);
        $this->assertContains('message_to_staff', $this->sentEvents($this->staff));
    }

    public function test_client_specific_template_wording_and_ops_mailbox(): void
    {
        SystemSetting::put('ops_mailbox', 'operations@dataatease.test');
        $order = $this->order();

        $this->get('/ops/templates')->assertOk();
        $this->get('/ops/templates/form_submitted?client='.$this->creator->company_id)->assertOk()->assertSee('Preview');
        $this->post('/ops/templates/form_submitted', ['company_id' => $this->creator->company_id, 'subject' => 'Form in for {applicant} [{reference}]', 'body' => 'Hi team at {client}.'])->assertRedirect();

        app(Notifier::class)->formSubmitted($order);
        Notification::assertSentTo($this->creator, PlatformNotification::class, fn ($n) => $n->subject === "Form in for Jamie Rivera [{$order->reference}]");
        Notification::assertSentOnDemand(PlatformNotification::class, fn ($n, $c, AnonymousNotifiable $to) => ($to->routes['mail'] ?? null) === 'operations@dataatease.test' && $n->event === 'form_submitted_staff');
    }

    public function test_applicant_reminders_reuse_the_same_link_and_stop_after_submission(): void
    {
        $order = $this->order();
        [$invitation, $token] = ApplicantInvitation::issue($order);

        $this->travel(1)->days();
        $this->artisan('dae:send-reminders')->assertSuccessful();
        Notification::assertNothingSentTo(new AnonymousNotifiable);
        $this->assertSame(0, $invitation->fresh()->reminders_sent);

        $this->travel(1)->days();
        $this->artisan('dae:send-reminders');
        $this->artisan('dae:send-reminders'); // a second run on the same day sends nothing more
        Notification::assertSentOnDemandTimes(PlatformNotification::class, 1);
        Notification::assertSentOnDemand(PlatformNotification::class, fn ($n) => $n->event === 'applicant_reminder' && str_ends_with($n->url, '/apply/'.$token));
        $this->assertSame(1, $invitation->fresh()->reminders_sent);

        $order->transitionTo('requested');
        $this->travel(5)->days();
        $this->artisan('dae:send-reminders');
        Notification::assertSentOnDemandTimes(PlatformNotification::class, 1);

        SystemSetting::put('reminder_days', []);
        $this->artisan('dae:send-reminders')->expectsOutputToContain('switched off');
    }

    public function test_due_soon_and_overdue_are_gone(): void
    {
        $this->assertArrayNotHasKey('due_digest', config('notifications.events'));
        $this->assertArrayNotHasKey('dae:due-digest', Artisan::all());
        $this->get('/ops/notifications/settings')->assertOk()->assertDontSee('Due and Overdue');
    }

    public function test_notification_centre_and_preferences(): void
    {
        Notification::swap(new ChannelManager($this->app));
        config(['mail.default' => 'array']);
        $order = $this->order();
        app(Notifier::class)->formSubmitted($order);

        $this->app['auth']->forgetGuards();
        $this->actingAs($this->creator, 'client');
        $this->get('/portal')->assertSee('bell-count', false);
        $this->get('/portal/notifications')->assertOk()->assertSee('submitted the Employment Screening form');
        $id = $this->creator->notifications()->first()->id;
        $this->get("/portal/notifications/{$id}")->assertRedirect("/portal/orders/{$order->uuid}");
        $this->assertNotNull($this->creator->notifications()->first()->read_at);

        // Read notifications leave the New list (the default) and stay under All; Mark All As Read empties New.
        $this->get('/portal/notifications')->assertOk()->assertSee('You are all caught up')->assertDontSee('submitted the Employment Screening form');
        $this->get('/portal/notifications?show=all')->assertOk()->assertSee('submitted the Employment Screening form');
        app(Notifier::class)->formSubmitted($order);
        $this->get('/portal/notifications')->assertSee('submitted the Employment Screening form')->assertSee('Mark All As Read');
        $this->post('/portal/notifications/read-all')->assertRedirect('/portal/notifications');
        $this->get('/portal/notifications')->assertSee('You are all caught up')->assertDontSee('Mark All As Read');
        $this->assertSame(0, $this->creator->unreadNotifications()->count());

        $this->actingAs($this->colleague, 'client')->get("/portal/notifications/{$id}")->assertNotFound();

        $this->actingAs($this->creator, 'client')->get('/portal/notifications/settings')->assertOk()->assertSee('Order Completed');
        $this->put('/portal/notifications/settings', ['prefs' => ['order_completed' => ['email' => 0, 'in_app' => 1, 'scope' => 'all']]])->assertRedirect();
        $this->assertFalse($this->creator->fresh()->wantsNotification('order_completed', 'email'));
        $this->assertSame('all', $this->creator->fresh()->notificationScope('order_completed'));

        $this->app['auth']->forgetGuards();
        $this->actingAs($this->staff, 'staff')->get('/ops/notifications')->assertOk();
        $this->get('/ops/notifications/settings')->assertOk()->assertSee('New Case to Start')->assertDontSee('Order completed');
    }

    public function test_system_settings_show_reminders_and_scheduler(): void
    {
        $this->get('/ops/settings')->assertOk()->assertSee('Not running')->assertSee('schedule:run');
        $this->put('/ops/settings', ['reminder_days' => '3, 7', 'ops_mailbox' => 'ops@example.com', 'reason' => 'Fewer reminders'])->assertRedirect();
        $this->assertSame([3, 7], SystemSetting::get('reminder_days'));
        $this->assertSame('ops@example.com', SystemSetting::get('ops_mailbox'));
        $this->put('/ops/settings', ['reminder_days' => 'often', 'reason' => 'Bad input'])->assertSessionHasErrors('reminder_days');
    }

    public function test_team_members_are_notified_of_assignments_and_of_each_others_work(): void
    {
        $owner = $this->staff;
        $ops = StaffUser::factory()->withTwoFactor('JBSWY3DPEHPK3PXP')->create(['name' => 'Opal Operations']);
        $ops->assignRole('Operations');
        $bystander = StaffUser::factory()->create();
        $bystander->assignRole('Operations');
        $order = $this->requested([5]);

        // Owner assigns the case to Operations: the assignee hears about it (bell and email), nobody else.
        $this->put("/ops/cases/{$order->uuid}/assign", ['assignee' => $ops->id])->assertRedirect();
        $assigned = Notification::sent($ops, PlatformNotification::class)->firstWhere('event', 'case_assigned');
        $this->assertNotNull($assigned);
        $this->assertStringContainsString('assigned you the case', $assigned->body);
        $this->assertSame(['database', 'mail'], $assigned->via($ops));
        $this->assertNotContains('case_assigned', $this->sentEvents($owner));

        // Owner completes the search: the assignee gets a team update in the bell only (email is off by default).
        $this->complete($order, 5);
        $update = Notification::sent($ops, PlatformNotification::class)->firstWhere('event', 'case_updated');
        $this->assertStringContainsString('completed the', $update->body);
        $this->assertSame(['database'], $update->via($ops));
        $this->assertNotContains('case_updated', $this->sentEvents($owner)); // never about your own work
        $this->assertNotContains('case_updated', $this->sentEvents($bystander)); // not their case

        // Operations adds a note: the Owner hears about every case by default.
        $this->actingAs($ops, 'staff')->post("/ops/cases/{$order->uuid}/notes", ['body' => 'Called the county.'])->assertRedirect();
        $note = Notification::sent($owner, PlatformNotification::class)->firstWhere('event', 'case_updated');
        $this->assertSame('Opal Operations added a note. Applicant: Jamie Rivera, Order ID '.$order->reference.'.', $note->body);
        $this->assertNotContains('case_updated', $this->sentEvents($bystander));

        // Emails sent on a case are shared the same way.
        app(Notifier::class)->teamUpdate('case_email_sent', $order->fresh(), $ops, 'emailed the applicant');
        $this->assertContains('case_email_sent', $this->sentEvents($owner));
        $this->assertNotContains('case_email_sent', $this->sentEvents($ops));

        // Assigning to yourself sends nothing.
        $this->put("/ops/cases/{$order->uuid}/assign", ['assignee' => $ops->id]);
        $this->assertCount(1, Notification::sent($ops, PlatformNotification::class)->where('event', 'case_assigned'));

        // The preferences page lists the new events with the right default scope.
        $this->get('/ops/notifications/settings')->assertOk()->assertSee('Assigned to You')->assertSee('Case Updates from the Team')->assertSee('Only me');
    }
}
