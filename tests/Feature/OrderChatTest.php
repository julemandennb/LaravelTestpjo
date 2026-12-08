<?php

namespace Tests\Feature;

use App\Events\OrderChatMessageSent;
use App\Events\OrderChatTyping;
use App\Actions\Orders\GetOrderListAction;
use App\Http\Middleware\HandleInertiaRequests;
use App\Models\Order;
use App\Models\SupportConversation;
use App\Models\SupportMessage;
use App\Models\User;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Http\Request;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class OrderChatTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Permission::firstOrCreate(
            ['name' => 'canGetAllOrderChat', 'guard_name' => 'web'],
            ['display' => 'Can get all order chat'],
        );
        Permission::firstOrCreate(
            ['name' => 'livechatDashboard', 'guard_name' => 'web'],
            ['display' => 'Livechat dashboard'],
        );
    }

    public function test_order_owner_can_load_and_send_order_messages(): void
    {
        Event::fake([OrderChatMessageSent::class]);

        /** @var User $customer */
        $customer = User::factory()->createOne();
        $order = Order::factory()->for($customer)->createOne();

        $this->actingAs($customer)
            ->getJson(route('customer.orders.chat.show', $order))
            ->assertOk()
            ->assertJsonPath('messages', []);

        $this->actingAs($customer)
            ->postJson(route('customer.orders.chat.messages.store', $order), [
                'message' => 'Can I change my delivery address?',
            ])
            ->assertCreated()
            ->assertJsonPath('sender_type', 'customer')
            ->assertJsonPath('text', 'Can I change my delivery address?');

        $conversation = SupportConversation::where('order_id', $order->id)->firstOrFail();
        $this->assertSame($customer->id, $conversation->user_id);
        $this->assertDatabaseHas('support_messages', [
            'conversation_uuid' => $conversation->uuid,
            'sender_id' => $customer->id,
            'sender_type' => 'customer',
        ]);

        Event::assertDispatched(OrderChatMessageSent::class, function (OrderChatMessageSent $event) use ($order) {
            $channels = $event->broadcastOn();

            return count($channels) === 2
                && $channels[0] instanceof PrivateChannel
                && str_contains($channels[0]->name, $order->uuid)
                && $channels[1] instanceof PrivateChannel
                && str_contains($channels[1]->name, 'orders.all');
        });
    }

    public function test_other_customers_cannot_access_an_order_chat(): void
    {
        $order = Order::factory()->createOne();

        /** @var User $firstOtherCustomer */
        $firstOtherCustomer = User::factory()->createOne();
        $this->actingAs($firstOtherCustomer)
            ->getJson(route('customer.orders.chat.show', $order))
            ->assertForbidden();

        /** @var User $secondOtherCustomer */
        $secondOtherCustomer = User::factory()->createOne();
        $this->actingAs($secondOtherCustomer)
            ->postJson(route('customer.orders.chat.messages.store', $order), [
                'message' => 'Unauthorized',
            ])
            ->assertForbidden();

        $this->postJson(route('customer.orders.chat.typing', $order))
            ->assertForbidden();

        $this->assertDatabaseMissing('support_conversations', ['order_id' => $order->id]);
    }

    public function test_staff_with_order_chat_permission_can_reply(): void
    {
        /** @var User $staff */
        $staff = User::factory()->createOne();
        $staff->givePermissionTo(Permission::where('name', 'canGetAllOrderChat')->firstOrFail());
        $order = Order::factory()->createOne();

        $this->actingAs($staff)
            ->postJson(route('customer.orders.chat.messages.store', $order), [
                'message' => 'I updated your delivery address.',
            ])
            ->assertCreated()
            ->assertJsonPath('sender_type', 'support');
    }

    public function test_order_owner_can_broadcast_typing_status_privately(): void
    {
        Event::fake([OrderChatTyping::class]);

        /** @var User $customer */
        $customer = User::factory()->createOne();
        $order = Order::factory()->for($customer)->createOne();

        $this->actingAs($customer)
            ->postJson(route('customer.orders.chat.typing', $order))
            ->assertNoContent();

        Event::assertDispatched(OrderChatTyping::class, function (OrderChatTyping $event) use ($order, $customer) {
            $channels = $event->broadcastOn();

            return count($channels) === 1
                && $channels[0] instanceof PrivateChannel
                && str_contains($channels[0]->name, $order->uuid)
                && $event->broadcastWith()['sender_id'] === $customer->uuid
                && $event->broadcastWith()['sender_type'] === 'customer';
        });
    }

    public function test_staff_order_list_shows_unread_messages_until_chat_is_opened(): void
    {
        Event::fake([OrderChatMessageSent::class]);

        /** @var User $customer */
        $customer = User::factory()->createOne();
        /** @var User $staff */
        $staff = User::factory()->createOne();
        $staff->givePermissionTo(Permission::where('name', 'canGetAllOrderChat')->firstOrFail());
        $order = Order::factory()->for($customer)->createOne();

        $this->actingAs($customer)
            ->postJson(route('customer.orders.chat.messages.store', $order), [
                'message' => 'Where is my order?',
            ])
            ->assertCreated();

        $listRequest = Request::create('/admin/order', 'GET');
        $listRequest->setUserResolver(fn () => $staff);
        $list = app(GetOrderListAction::class)->execute($listRequest);

        $this->assertTrue($list['canViewOrderChats']);
        $this->assertSame(1, $list['orderList']->first()->unread_customer_chat_messages_count);

        /** @var User $otherCustomer */
        $otherCustomer = User::factory()->createOne();
        Order::factory()->for($otherCustomer)->createOne();
        $sortedRequest = Request::create('/admin/order?sort=unread_messages&direction=desc', 'GET');
        $sortedRequest->setUserResolver(fn () => $staff);
        $sortedList = app(GetOrderListAction::class)->execute($sortedRequest);
        $this->assertSame($order->uuid, $sortedList['orderList']->first()->uuid);

        $this->actingAs($staff)
            ->getJson(route('customer.orders.chat.show', $order))
            ->assertOk();

        $listRequest = Request::create('/admin/order', 'GET');
        $listRequest->setUserResolver(fn () => $staff);
        $list = app(GetOrderListAction::class)->execute($listRequest);

        $this->assertSame(0, $list['orderList']->first()->unread_customer_chat_messages_count);
    }

    public function test_livechat_inbox_prioritizes_conversations_with_unread_messages(): void
    {
        /** @var User $staff */
        $staff = User::factory()->createOne();
        $staff->givePermissionTo(Permission::where('name', 'livechatDashboard')->firstOrFail());

        /** @var User $firstCustomer */
        $firstCustomer = User::factory()->createOne();
        /** @var User $secondCustomer */
        $secondCustomer = User::factory()->createOne();
        $unreadConversation = SupportConversation::create([
            'user_id' => $firstCustomer->id,
            'status' => 'open',
        ]);
        $readConversation = SupportConversation::create([
            'user_id' => $secondCustomer->id,
            'status' => 'open',
        ]);

        SupportMessage::create([
            'conversation_uuid' => $unreadConversation->uuid,
            'sender_id' => $firstCustomer->id,
            'sender_type' => SupportMessage::SENDER_CUSTOMER,
            'text' => 'New support message',
        ]);
        SupportMessage::create([
            'conversation_uuid' => $readConversation->uuid,
            'sender_id' => $secondCustomer->id,
            'sender_type' => SupportMessage::SENDER_CUSTOMER,
            'text' => 'Already read message',
            'seen' => true,
        ]);

        \Illuminate\Support\Facades\DB::table('support_conversations')
            ->where('id', $unreadConversation->id)
            ->update(['updated_at' => now()->subDay()]);

        $this->actingAs($staff)
            ->getJson(route('livechat.support.conversations'))
            ->assertOk()
            ->assertJsonPath('0.uuid', $unreadConversation->uuid)
            ->assertJsonPath('0.unread_count', 1);
    }

    public function test_navigation_shares_separate_unread_order_and_livechat_totals(): void
    {
        /** @var User $staff */
        $staff = User::factory()->createOne();
        $staff->givePermissionTo(Permission::whereIn('name', [
            'canGetAllOrderChat',
            'livechatDashboard',
        ])->get());

        $order = Order::factory()->createOne();
        $orderConversation = SupportConversation::create([
            'order_id' => $order->id,
            'user_id' => $order->user_id,
            'status' => 'open',
        ]);
        /** @var User $supportCustomer */
        $supportCustomer = User::factory()->createOne();
        $supportConversation = SupportConversation::create([
            'user_id' => $supportCustomer->id,
            'status' => 'open',
        ]);

        foreach ([[$orderConversation, $order->user], [$supportConversation, $supportCustomer]] as [$conversation, $customer]) {
            SupportMessage::create([
                'conversation_uuid' => $conversation->uuid,
                'sender_id' => $customer->id,
                'sender_type' => SupportMessage::SENDER_CUSTOMER,
                'text' => 'Unread message',
            ]);
        }

        $request = Request::create('/admin/order', 'GET');
        $request->setUserResolver(fn () => $staff);
        $shared = app(HandleInertiaRequests::class)->share($request);
        $counts = ($shared['unreadMessageCounts'])();

        $this->assertSame(1, $counts['orders']);
        $this->assertSame(1, $counts['livechat']);
        $this->assertTrue($counts['canViewOrders']);
        $this->assertTrue($counts['canViewLivechat']);
    }

    public function test_order_conversations_cannot_be_resumed_in_the_support_widget(): void
    {
        $order = Order::factory()->createOne();
        $conversation = SupportConversation::create([
            'order_id' => $order->id,
            'user_id' => $order->user_id,
            'status' => 'open',
        ]);

        $this->getJson('/support-chat/session', [
            'X-Support-Conversation' => $conversation->uuid,
        ])
            ->assertOk()
            ->assertJsonPath('conversation_uuid', null);
    }
}
