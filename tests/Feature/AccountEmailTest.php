<?php

namespace Tests\Feature;

use App\Models\ClientUser;
use App\Models\Company;
use App\Notifications\AccountInvitation;
use Illuminate\Mail\Events\MessageSent;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use RuntimeException;
use Tests\TestCase;

class AccountEmailTest extends TestCase
{
    public function test_invitation_email_is_delivered_to_the_typed_address(): void
    {
        config(['mail.default' => 'array']);
        $this->signInStaff();
        $company = Company::factory()->create(['name' => 'Acme']);
        Event::fake([MessageSent::class]);

        $this->post("/ops/clients/{$company->id}/users", ['name' => 'Ann Lee', 'email' => 'Ann.Lee@Example.com', 'role' => 'Client Manager']);

        Event::assertDispatched(MessageSent::class, function (MessageSent $e) {
            $to = collect($e->message->getTo())->map->getAddress()->all();

            return $to === ['ann.lee@example.com']
                && $e->message->getSubject() === 'Your Data At Ease Client Portal account'
                && str_contains($e->message->getHtmlBody(), 'Choose your password')
                && str_contains($e->message->getHtmlBody(), 'Acme');
        });
    }

    public function test_screen_warns_when_email_sending_is_switched_off(): void
    {
        config(['mail.default' => 'log']);
        $this->signInStaff();

        $this->post('/ops/clients/'.Company::factory()->create()->id.'/users', ['name' => 'Kim', 'email' => 'kim@dataatease.test', 'role' => 'Client Manager', 'password_setup' => 'invite'])
            ->assertSessionHas('warning', fn ($m) => str_contains($m, 'was NOT emailed') && str_contains($m, 'MAIL_MAILER=log'));

        $this->get('/ops')->assertSee('Email sending is switched off');
    }

    public function test_a_mail_server_error_is_reported_on_screen_not_as_a_crash(): void
    {
        config(['mail.default' => 'smtp']);
        $this->signInStaff();
        Notification::shouldReceive('send')->andThrow(new RuntimeException('Connection could not be established with host "mail.example.com"'));

        $this->post('/ops/clients/'.Company::factory()->create()->id.'/users', ['name' => 'Kim', 'email' => 'kim@dataatease.test', 'role' => 'Client Manager', 'password_setup' => 'invite'])
            ->assertRedirect()
            ->assertSessionHas('warning', fn ($m) => str_contains($m, 'could not be sent') && str_contains($m, 'mail.example.com'));

        $this->assertDatabaseHas('client_users', ['email' => 'kim@dataatease.test']);
        $this->assertDatabaseHas('audit_logs', ['event' => 'email_failed']);
    }

    public function test_invitation_link_lets_the_new_user_choose_a_password_after_more_than_an_hour(): void
    {
        Notification::fake();
        config(['mail.default' => 'array']);
        $this->signInStaff();
        $company = Company::factory()->create();

        $this->post("/ops/clients/{$company->id}/users", ['name' => 'Ann', 'email' => 'ann@example.com', 'role' => 'Client Manager']);
        $user = ClientUser::where('email', 'ann@example.com')->firstOrFail();

        $token = null;
        Notification::assertSentTo($user, AccountInvitation::class, function (AccountInvitation $n) use (&$token) {
            $token = $n->token;

            return true;
        });

        $this->travel(5)->hours();
        $this->app['auth']->forgetGuards();

        $this->get("/portal/reset-password/{$token}?email=ann@example.com&invite=1")->assertOk()->assertSee('Welcome');
        $this->post('/portal/reset-password', [
            'token' => $token, 'email' => 'ann@example.com',
            'password' => 'Brand-New-Pass-2027!', 'password_confirmation' => 'Brand-New-Pass-2027!',
        ])->assertRedirect('/portal/login');

        $this->assertNotNull($user->fresh()->password_changed_at);
    }

    public function test_email_page_and_test_email(): void
    {
        config(['mail.default' => 'array']);
        $me = $this->signInStaff();
        Event::fake([MessageSent::class]);

        $this->get('/ops/email')->assertOk()->assertDontSee('Email sending is switched off');
        $this->post('/ops/email/test')->assertSessionHas('status');
        Event::assertDispatched(MessageSent::class, fn (MessageSent $e) => collect($e->message->getTo())->first()->getAddress() === $me->email);

        $this->signInStaff('Operations');
        $this->get('/ops/email')->assertForbidden();
    }
}
