<?php

namespace App\Events;

use App\Models\Order;
use App\Models\User;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class OrderChatTyping implements ShouldBroadcastNow
{
    use Dispatchable;
    use InteractsWithSockets;
    use SerializesModels;

    public function __construct(
        public Order $order,
        public User $sender,
    ) {
    }

    public function broadcastOn(): array
    {
        return [new PrivateChannel("order.chat.{$this->order->uuid}")];
    }

    public function broadcastAs(): string
    {
        return 'OrderChatTyping';
    }

    public function broadcastWith(): array
    {
        return [
            'sender_id' => $this->sender->uuid,
            'sender_name' => $this->sender->name,
            'sender_type' => $this->sender->id === $this->order->user_id ? 'customer' : 'support',
        ];
    }
}
