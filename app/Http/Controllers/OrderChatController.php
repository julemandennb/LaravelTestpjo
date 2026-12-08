<?php

namespace App\Http\Controllers;

use App\Events\OrderChatMessageSent;
use App\Events\OrderChatTyping;
use App\Models\Order;
use App\Models\SupportConversation;
use App\Models\SupportMessage;
use App\Models\User;
use Illuminate\Http\Request;
use Spatie\Permission\Models\Permission;

class OrderChatController extends Controller
{
    public function show(Request $request, Order $order)
    {
        $this->authorizeOrderChat($request->user(), $order);

        $conversation = $this->conversationFor($order);
        $markedSeenCount = 0;

        if ($request->user()->id !== $order->user_id) {
            $unreadMessages = $conversation->messages()
                ->where('sender_type', SupportMessage::SENDER_CUSTOMER)
                ->where('seen', false);
            $markedSeenCount = $unreadMessages->count();
            $unreadMessages->update(['seen' => true]);
        }

        return response()->json([
            'messages' => $conversation->messages()
                ->with('sender')
                ->oldest('id')
                ->get()
                ->map(fn (SupportMessage $message) => $this->formatMessage($message)),
            'marked_seen_count' => $markedSeenCount,
        ]);
    }

    public function send(Request $request, Order $order)
    {
        $user = $request->user();
        $this->authorizeOrderChat($user, $order);

        $validated = $request->validate([
            'message' => ['required', 'string', 'max:5000'],
        ]);

        $message = $this->conversationFor($order)->messages()->create([
            'sender_id' => $user->id,
            'sender_type' => $user->id === $order->user_id
                ? SupportMessage::SENDER_CUSTOMER
                : SupportMessage::SENDER_SUPPORT,
            'text' => trim($validated['message']),
        ]);

        broadcast(new OrderChatMessageSent($message));

        return response()->json($this->formatMessage($message), 201);
    }

    public function typing(Request $request, Order $order)
    {
        $user = $request->user();
        $this->authorizeOrderChat($user, $order);

        broadcast(new OrderChatTyping($order, $user));

        return response()->noContent();
    }

    private function authorizeOrderChat(User $user, Order $order): void
    {
        if ($user->id === $order->user_id) {
            return;
        }

        $permission = Permission::query()
            ->where('name', 'canGetAllOrderChat')
            ->first();

        abort_unless($permission && $user->hasPermissionTo($permission), 403);
    }

    private function conversationFor(Order $order): SupportConversation
    {
        return SupportConversation::firstOrCreate(
            ['order_id' => $order->id],
            ['user_id' => $order->user_id, 'status' => 'open'],
        );
    }

    private function formatMessage(SupportMessage $message): array
    {
        $message->loadMissing('sender');

        return [
            'id' => $message->id,
            'sender_id' => $message->sender?->uuid,
            'sender_name' => $message->sender?->name,
            'sender_type' => $message->sender_type,
            'text' => $message->text,
            'created_at' => $message->created_at?->toISOString(),
        ];
    }
}
