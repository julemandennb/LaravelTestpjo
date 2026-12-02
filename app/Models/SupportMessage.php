<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class SupportMessage extends Model
{
    use SoftDeletes;

    protected $touches = ['conversation'];

    public const SENDER_CUSTOMER = 'customer';
    public const SENDER_SUPPORT = 'support';

    protected $fillable = [
        'conversation_uuid',
        'sender_id',
        'sender_type',
        'text',
        'seen',
    ];

    protected function casts(): array
    {
        return [
            'seen' => 'boolean',
        ];
    }

    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sender_id');
    }

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(SupportConversation::class, 'conversation_uuid', 'uuid');
    }

    public function scopeUnreadForCustomer($query)
    {
        return $query
            ->where('sender_type', self::SENDER_SUPPORT)
            ->where('seen', false);
    }

    public function scopeUnreadForSupport($query)
    {
        return $query
            ->where('sender_type', self::SENDER_CUSTOMER)
            ->where('seen', false);
    }
}
