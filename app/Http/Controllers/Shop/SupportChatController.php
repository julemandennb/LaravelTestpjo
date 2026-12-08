<?php

namespace App\Http\Controllers\Shop;

use App\Events\SupportMessageSent;
use App\Http\Controllers\Controller;
use App\Models\SupportConversation;
use App\Models\SupportMessage;
use Illuminate\Http\Request;

class SupportChatController extends Controller
{
    private const SESSION_KEY = 'support_conversation_uuid';

    public function session(Request $request)
    {
        $conversation = $this->sessionConversation($request);

        return response()->json([
            'conversation_uuid' => $conversation?->uuid,
            'messages' => $conversation
                ? $conversation->messages()->oldest('id')->get()->map(fn (SupportMessage $message) => $this->formatMessage($message))
                : [],
        ]);
    }

    public function start(Request $request)
    {
        $conversation = $this->sessionConversation($request);

        if (! $conversation) {
            $conversation = SupportConversation::create([
                'user_id' => $request->user()?->id,
                'status' => 'open',
            ]);

            $request->session()->put(self::SESSION_KEY, $conversation->uuid);
        } elseif ($request->user() && $conversation->user_id !== $request->user()->id) {
            $conversation->update(['user_id' => $request->user()->id]);
        }

        return response()->json(['conversation_uuid' => $conversation->uuid]);
    }

    public function send(Request $request)
    {
        $validated = $request->validate([
            'message' => ['required', 'string', 'max:5000'],
        ]);

        $conversation = $this->sessionConversation($request);
        abort_unless($conversation, 404);
        abort_if($conversation->status === 'closed', 409, 'This support conversation is closed.');

        $message = $conversation->messages()->create([
            'sender_id' => $request->user()?->id,
            'sender_type' => SupportMessage::SENDER_CUSTOMER,
            'text' => $validated['message'],
        ]);

        broadcast(new SupportMessageSent($message));

        return response()->json($this->formatMessage($message), 201);
    }

    public function markSeen(Request $request)
    {
        $conversation = $this->sessionConversation($request);
        abort_unless($conversation, 404);

        $conversation->messages()
            ->where('sender_type', SupportMessage::SENDER_SUPPORT)
            ->where('seen', false)
            ->update(['seen' => true]);

        return response()->json(['seen' => true]);
    }

    private function sessionConversation(Request $request): ?SupportConversation
    {
        $uuid = $request->session()->get(self::SESSION_KEY)
            ?? $request->header('X-Support-Conversation');

        if (! $uuid) {
            return null;
        }

        $conversation = SupportConversation::where('uuid', $uuid)
            ->whereNull('order_id')
            ->first();

        if ($conversation) {
            $request->session()->put(self::SESSION_KEY, $conversation->uuid);
        }

        return $conversation;
    }

    private function formatMessage(SupportMessage $message): array
    {
        $message->loadMissing('sender');

        return [
            'id' => $message->id,
            'conversation_uuid' => $message->conversation_uuid,
            'sender_id' => $message->sender?->uuid,
            'sender_type' => $message->sender_type,
            'text' => $message->text,
            'seen' => $message->seen,
            'created_at' => $message->created_at?->toISOString(),
        ];
    }
}
