<?php

namespace App\Events;

use App\Models\SupportMessage;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class OrderChatMessageSent implements ShouldBroadcastNow
{
    use Dispatchable;
    use InteractsWithSockets;
    use SerializesModels;

    public function __construct(public SupportMessage $message)
    {
    }

    public function broadcastOn(): array
    {
        $this->message->loadMissing('conversation.order');

        return [
            new PrivateChannel("order.chat.{$this->message->conversation->order->uuid}"),
            new PrivateChannel('orders.all'),
        ];
    }

    public function broadcastAs(): string
    {
        return 'OrderChatMessageSent';
    }

    public function broadcastWith(): array
    {
        $this->message->loadMissing(['sender', 'conversation.order']);

        return [
            'id' => $this->message->id,
            'order_uuid' => $this->message->conversation->order->uuid,
            'sender_id' => $this->message->sender?->uuid,
            'sender_name' => $this->message->sender?->name,
            'sender_type' => $this->message->sender_type,
            'text' => $this->message->text,
            'created_at' => $this->message->created_at?->toISOString(),
        ];
    }
}
