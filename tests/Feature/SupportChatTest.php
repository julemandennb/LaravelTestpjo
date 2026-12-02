<?php

namespace Tests\Feature;

use App\Events\SupportMessageSent;
use App\Models\SupportConversation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

class SupportChatTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_can_start_a_support_conversation_and_send_messages(): void
    {
        Event::fake([SupportMessageSent::class]);

        $this->getJson('/support-chat/session')
            ->assertOk()
            ->assertJsonPath('conversation_uuid', null);

        $response = $this->postJson('/support-chat/session')->assertOk();
        $conversationUuid = $response->json('conversation_uuid');

        $this->assertNotEmpty($conversationUuid);
        $this->postJson('/support-chat/messages', ['message' => 'I need help'])
            ->assertCreated()
            ->assertJsonPath('sender_type', 'customer')
            ->assertJsonPath('text', 'I need help');

        $this->getJson('/support-chat/session')
            ->assertOk()
            ->assertJsonPath('conversation_uuid', $conversationUuid)
            ->assertJsonPath('messages.0.text', 'I need help');

        Event::assertDispatched(SupportMessageSent::class);
    }

    public function test_guest_cannot_access_a_conversation_without_its_session(): void
    {
        $conversation = SupportConversation::create(['status' => 'open']);
        $this->assertNotSame('another-conversation', $conversation->uuid);

        $this->withSession(['support_conversation_uuid' => 'another-conversation'])
            ->getJson('/support-chat/session')
            ->assertOk()
            ->assertJsonPath('conversation_uuid', null);

        $this->postJson('/support-chat/messages', ['message' => 'Not authorized'])
            ->assertNotFound();
    }

    public function test_guest_can_resume_a_conversation_using_the_saved_visitor_id(): void
    {
        $conversationUuid = $this->postJson('/support-chat/session')
            ->assertOk()
            ->json('conversation_uuid');

        $this->withSession([])
            ->getJson('/support-chat/session', [
                'X-Support-Conversation' => $conversationUuid,
            ])
            ->assertOk()
            ->assertJsonPath('conversation_uuid', $conversationUuid);
    }
}
