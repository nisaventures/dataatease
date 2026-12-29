<?php

namespace Tests\Feature;

use App\Models\ChatConversation;
use App\Models\ClientUser;
use App\Models\Product;
use App\Models\StaffUser;
use App\Notifications\PlatformNotification;
use App\Services\OrderPlacement;
use App\Services\TeamChat;
use Database\Seeders\ConsentDocumentSeeder;
use Database\Seeders\DefaultFormTemplateSeeder;
use Database\Seeders\ProductCatalogSeeder;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class TeamChatTest extends TestCase
{
    private function staff(string $name, string $role = 'Operations'): StaffUser
    {
        $s = StaffUser::factory()->withTwoFactor('JBSWY3DPEHPK3PXP')->create(['name' => $name]);
        $s->assignRole($role);

        return $s;
    }

    private function as(StaffUser $s): static
    {
        $this->app['auth']->forgetGuards();

        return $this->actingAs($s, 'staff');
    }

    public function test_direct_and_group_chats_are_private_to_their_members(): void
    {
        $owner = $this->signInStaff();
        $megha = $this->staff('Megha Shah');
        $raj = $this->staff('Raj Patel');

        // A direct chat: one per pair.
        $this->post('/ops/chat', ['type' => 'direct', 'person' => $megha->id])->assertRedirect();
        $direct = ChatConversation::where('type', 'direct')->firstOrFail();
        $this->post('/ops/chat', ['type' => 'direct', 'person' => $megha->id])->assertRedirect("/ops/chat/{$direct->uuid}");
        $this->assertSame(1, ChatConversation::count());

        $this->post("/ops/chat/{$direct->uuid}/messages", ['body' => 'Can you call the county clerk today?'])->assertRedirect();
        $this->get("/ops/chat/{$direct->uuid}")->assertOk()->assertSee('Can you call the county clerk today?')->assertSee('Megha Shah');

        // Someone not in the chat cannot open it, send to it or read it, not even through search.
        $this->as($raj)->get("/ops/chat/{$direct->uuid}")->assertNotFound();
        $this->post("/ops/chat/{$direct->uuid}/messages", ['body' => 'Hi'])->assertNotFound();
        $this->getJson("/ops/chat/{$direct->uuid}/poll?after=0")->assertNotFound();
        $this->get('/ops/chat?q=county')->assertOk()->assertDontSee('Can you call the county clerk today?');

        // Megha sees it as unread until she opens it.
        $this->as($megha)->getJson('/ops/chat/unread')->assertJson(['unread' => 1, 'conversations' => [$direct->uuid => 1]]);
        $this->get('/ops')->assertSee('nav-count nav-count-alert', false)->assertSee('aria-label="1 unread message"', false)->assertSee('data-chat-dot', false);
        $this->get('/ops')->assertSee('data-chat-badge', false);
        $this->get("/ops/chat/{$direct->uuid}")->assertOk()->assertSee($owner->name);
        $this->getJson('/ops/chat/unread')->assertJson(['unread' => 0, 'conversations' => []]);

        // A group with a name; members can be added; leaving hides it.
        $this->post('/ops/chat', ['type' => 'group', 'name' => 'Verifications Team', 'members' => [$owner->id]])->assertRedirect();
        $group = ChatConversation::where('type', 'group')->firstOrFail();
        $this->put("/ops/chat/{$group->uuid}/members", ['name' => 'Verifications Team', 'add' => [$raj->id]])->assertRedirect();
        $this->assertSame(3, $group->members()->count());
        $this->as($raj)->get("/ops/chat/{$group->uuid}")->assertOk()->assertSee('Verifications Team');
        $this->post("/ops/chat/{$group->uuid}/leave")->assertRedirect('/ops/chat');
        $this->get("/ops/chat/{$group->uuid}")->assertNotFound();
        $this->assertDatabaseHas('audit_logs', ['event' => 'chat_group_created']);
        $this->assertDatabaseMissing('audit_logs', ['new_values' => json_encode(['body' => 'Can you call the county clerk today?'])]);
    }

    public function test_mentions_link_cases_and_search_finds_order_ids_and_names(): void
    {
        $owner = $this->signInStaff();
        $megha = $this->staff('Megha Shah');
        $this->seed([ConsentDocumentSeeder::class, ProductCatalogSeeder::class, DefaultFormTemplateSeeder::class]);
        $client = ClientUser::factory()->create();
        $client->assignRole('Client Administrator');
        $order = app(OrderPlacement::class)->place($client->company, $client, ['first_name' => 'Samar', 'last_name' => 'Desai', 'email' => 'samar@example.com'],
            Product::where('legacy_id', 5)->pluck('id')->all(), null, 'applicant');
        $chat = app(TeamChat::class)->direct($owner, $megha);

        // Suggestions while typing "@".
        $this->getJson('/ops/chat/mentions?q=Samar')->assertOk()->assertJsonFragment(['reference' => $order->reference, 'name' => 'Samar Desai']);

        $this->postJson("/ops/chat/{$chat->uuid}/messages", ['body' => "Please check @{$order->reference} (Samar Desai) before 3 PM.\nThanks"])
            ->assertOk()->assertJsonStructure(['html', 'last_id']);
        $message = $chat->messages()->latest('id')->first();
        $this->assertSame([$order->id], $message->orders()->pluck('orders.id')->all());

        $page = $this->get("/ops/chat/{$chat->uuid}")->assertOk()->getContent();
        $this->assertStringContainsString('href="'.route('ops.cases.show', $order).'">@'.$order->reference.'</a>', $page);
        $this->assertStringContainsString('<br>', $page);

        // Search: text, Order ID, and the applicant's name of a mentioned case.
        foreach (['before 3', $order->reference, 'Desai'] as $q) {
            $this->get('/ops/chat?q='.urlencode($q))->assertOk()->assertSee('1 message found')->assertSee('<mark>', false);
        }
        $this->get('/ops/chat?q=nothing+here')->assertSee('No messages match');

        // Escaped, never run as HTML.
        $this->post("/ops/chat/{$chat->uuid}/messages", ['body' => '<script>alert(1)</script>']);
        $this->get("/ops/chat/{$chat->uuid}")->assertDontSee('<script>alert(1)</script>', false)->assertSee('&lt;script&gt;', false);

        // New messages for the other person arrive by polling.
        $this->as($megha)->getJson("/ops/chat/{$chat->uuid}/poll?after=0")->assertOk()->assertJsonFragment(['last_id' => $chat->messages()->max('id')]);
    }

    public function test_only_your_own_messages_can_be_deleted_and_chat_can_be_switched_off(): void
    {
        $owner = $this->signInStaff();
        $megha = $this->staff('Megha Shah');
        $chat = app(TeamChat::class);
        $conversation = $chat->direct($owner, $megha);
        $mine = $chat->send($conversation, $owner, 'Typo here');
        $hers = $chat->send($conversation, $megha, 'Reply');

        $this->delete("/ops/chat/{$conversation->uuid}/messages/{$hers->id}")->assertForbidden();
        $this->delete("/ops/chat/{$conversation->uuid}/messages/{$mine->id}")->assertRedirect();
        $this->assertSoftDeleted($mine);
        $this->get("/ops/chat/{$conversation->uuid}")->assertSee('Message deleted.')->assertDontSee('Typo here');

        // Team Chat is a permission like every other menu item.
        $megha->syncRoles([]);
        $megha->givePermissionTo('cases.view');
        $this->as($megha)->get('/ops/chat')->assertForbidden();
        $this->get('/ops')->assertDontSee('Team Chat');
    }

    public function test_colleagues_can_be_mentioned_and_messages_answered_in_threads(): void
    {
        Notification::fake();
        $owner = $this->signInStaff();
        $megha = $this->staff('Megha Shah');
        $raj = $this->staff('Raj Patel');
        $outsider = $this->staff('Olga Outside');
        $chat = app(TeamChat::class)->group($owner, 'Verifications Team', [$megha->id, $raj->id]);

        // "@" suggests the people in this conversation (not outsiders).
        $this->getJson("/ops/chat/mentions?conversation={$chat->uuid}&q=me")->assertOk()->assertJsonFragment(['type' => 'person', 'name' => 'Megha Shah'])
            ->assertJsonMissing(['name' => 'Olga Outside']);
        $this->getJson("/ops/chat/mentions?conversation={$chat->uuid}&q=ol")->assertJsonMissing(['name' => 'Olga Outside']);

        // Mentioning a member notifies them in the bell; mentioning someone outside the chat does nothing.
        $this->post("/ops/chat/{$chat->uuid}/messages", ['body' => '@Megha Shah can you take the county search? @Olga Outside FYI'])->assertRedirect();
        $first = $chat->messages()->latest('id')->first();
        Notification::assertSentTo($megha, PlatformNotification::class,
            fn ($n) => $n->event === 'chat_mention' && str_contains($n->body, '“Verifications Team”') && str_contains($n->url, '#message-'.$first->id));
        Notification::assertNotSentTo($outsider, PlatformNotification::class);
        Notification::assertNotSentTo($raj, PlatformNotification::class);
        $this->get("/ops/chat/{$chat->uuid}")->assertSee('<span class="chat-mention-person">@Megha Shah</span>', false);

        // Replies: a reply to a reply stays in the same thread; the thread shows only its messages.
        $this->as($megha)->post("/ops/chat/{$chat->uuid}/messages", ['body' => 'On it.', 'reply_to' => $first->id])->assertRedirect();
        $reply = $chat->messages()->latest('id')->first();
        $this->assertSame($first->id, $reply->reply_to_id);
        $this->as($raj)->post("/ops/chat/{$chat->uuid}/messages", ['body' => 'Thanks both.', 'reply_to' => $reply->id]);
        $this->assertSame($first->id, $chat->messages()->latest('id')->first()->reply_to_id);
        $this->post("/ops/chat/{$chat->uuid}/messages", ['body' => 'Unrelated news.']);

        $this->get("/ops/chat/{$chat->uuid}")->assertSee('2 Replies')->assertSee('class="chat-quote"', false);
        $this->get("/ops/chat/{$chat->uuid}?thread={$first->id}")->assertOk()->assertSee('Thread: replies to')->assertSee('On it.')->assertSee('Thanks both.')
            ->assertDontSee('<p class="chat-text">Unrelated news.</p>', false);
        $this->getJson("/ops/chat/{$chat->uuid}/poll?after={$first->id}&thread={$first->id}")->assertOk()
            ->assertJson(fn ($j) => $j->where('last_id', $chat->messages()->where('reply_to_id', $first->id)->max('id'))->etc());

        // A reply can only answer a message in the same conversation.
        $other = app(TeamChat::class)->direct($raj, $megha);
        $foreign = app(TeamChat::class)->send($other, $raj, 'Private');
        $this->post("/ops/chat/{$chat->uuid}/messages", ['body' => 'Sneaky', 'reply_to' => $foreign->id]);
        $this->assertNull($chat->messages()->latest('id')->first()->reply_to_id);
    }
}
