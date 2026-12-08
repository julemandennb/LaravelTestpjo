<?php

namespace App\Http\Controllers\Admin;

use App\Events\SupportMessageSent;
use App\Http\Controllers\Controller;
use App\Models\SupportConversation;
use App\Models\SupportMessage;
use Illuminate\Http\Request;
use Inertia\Inertia;

class SupportInboxController extends Controller
{
    public function index()
    {
        return Inertia::render('LiveChat/SupportInbox', [
            'conversations' => $this->conversations(),
        ]);
    }

    public function list()
    {
        return response()->json($this->conversations());
    }

    public function show(SupportConversation $conversation)
    {
        abort_if($conversation->order_id !== null, 404);

        $unreadMessages = $conversation->messages()
            ->where('sender_type', SupportMessage::SENDER_CUSTOMER)
            ->where('seen', false);
        $markedSeenCount = $unreadMessages->count();
        $unreadMessages->update(['seen' => true]);

        return response()->json([
            'conversation' => $this->formatConversation($conversation->fresh()),
            'messages' => $conversation->messages()->oldest('id')->get()
                ->map(fn (SupportMessage $message) => $this->formatMessage($message)),
            'marked_seen_count' => $markedSeenCount,
        ]);
    }

    public function send(Request $request, SupportConversation $conversation)
    {
        abort_if($conversation->order_id !== null, 404);

        $validated = $request->validate([
            'message' => ['required', 'string', 'max:5000'],
        ]);

        abort_if($conversation->status === 'closed', 409, 'This support conversation is closed.');

        $message = $conversation->messages()->create([
            'sender_id' => $request->user()->id,
            'sender_type' => SupportMessage::SENDER_SUPPORT,
            'text' => $validated['message'],
        ]);

        broadcast(new SupportMessageSent($message));

        return response()->json($this->formatMessage($message), 201);
    }

    private function conversations(): array
    {
        return SupportConversation::query()
            ->whereNull('order_id')
            ->with('latestMessage.sender')
            ->withCount([
                'messages as unread_count' => fn ($query) => $query
                    ->where('sender_type', SupportMessage::SENDER_CUSTOMER)
                    ->where('seen', false),
            ])
            ->orderByDesc('unread_count')
            ->latest('updated_at')
            ->get()
            ->map(fn (SupportConversation $conversation) => $this->formatConversation($conversation))
            ->all();
    }

    private function formatConversation(SupportConversation $conversation): array
    {
        return [
            'uuid' => $conversation->uuid,
            'Customer' => $conversation->user?->only(['uuid', 'name', 'email']),
            'status' => $conversation->status,
            'unread_count' => $conversation->unread_count ?? 0,
            'updated_at' => $conversation->updated_at?->toISOString(),
            'latest_message' => $conversation->latestMessage
                ? $this->formatMessage($conversation->latestMessage)
                : null,
        ];
    }

    private function formatMessage(SupportMessage $message): array
    {
        $message->loadMissing('sender');

        return [
            'id' => $message->id,
            'conversation_uuid' => $message->conversation_uuid,
            'sender_id' => $message->sender?->uuid,
            'sender_name' => $message->sender?->name,
            'sender_type' => $message->sender_type,
            'text' => $message->text,
            'seen' => $message->seen,
            'created_at' => $message->created_at?->toISOString(),
        ];
    }
}
