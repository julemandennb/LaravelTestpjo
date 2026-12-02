<?php

namespace App\Events;

use App\Models\SupportMessage;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class SupportMessageSent implements ShouldBroadcastNow
{
    use Dispatchable;
    use InteractsWithSockets;
    use SerializesModels;

    public function __construct(public SupportMessage $message)
    {
    }

    public function broadcastOn(): array
    {
        return [
            new Channel("support.conversation.{$this->message->conversation_uuid}"),
            new PrivateChannel('support.inbox'),
        ];
    }

    public function broadcastAs(): string
    {
        return 'SupportMessageSent';
    }

    public function broadcastWith(): array
    {
        $this->message->loadMissing('sender');

        return [
            'id' => $this->message->id,
            'conversation_uuid' => $this->message->conversation_uuid,
            'sender_id' => $this->message->sender?->uuid,
            'sender_type' => $this->message->sender_type,
            'text' => $this->message->text,
            'seen' => $this->message->seen,
            'created_at' => $this->message->created_at?->toISOString(),
        ];
    }
}
