<?php

namespace App\Models;

use App\Enum\LogName;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\Relations\HasOne;
use App\Models\OrderProdukt;
use App\Enum\OrderStatus;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;
use Illuminate\Support\Str;
use App\Observers\OrderObserver;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;

#[ObservedBy(OrderObserver::class)]
class Order extends Model
{
    /** @use HasFactory<\Database\Factories\OrderFactory> */
    use HasFactory,LogsActivity;

    protected $fillable = [
        'user_id', // foreign key to User
        'total_price', // You may want to store the total price of the order

        'name',
        'email',
        'phone',
        'address',
        'postNr',
        'status',
        'tracking_code'
    ];

    protected $casts = [
        'status' => OrderStatus::class,
        'uuid' => 'string',
    ];

    /**
     * Boot the model and assign a UUID to `uuid` on creating.
     */
    protected static function boot(): void
    {
        parent::boot();

        static::creating(function ($model) {
            if (empty($model->uuid)) {
                $model->uuid = (string) Str::uuid();
            }
            if (empty($model->tracking_code)) {
                $model->tracking_code = 'TRK-' . strtoupper(Str::random(10));
            }
        });
    }

    /**
     * Use `uuid` for route model binding instead of the default primary key.
     */
    public function getRouteKeyName(): string
    {
        return 'uuid';
    }


    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
        ->useLogName(LogName::ORDER)
        ->logOnly([
            'status',
            'name',
            'email',
            'phone',
            'address',
        ])
        ->logOnlyDirty();
    }

    // A single order belongs to a single user (one-to-many)
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class); // user_id is the foreign key
    }

    public function chatConversation(): HasOne
    {
        return $this->hasOne(SupportConversation::class);
    }

    public function unreadCustomerChatMessages(): HasManyThrough
    {
        return $this->hasManyThrough(
            SupportMessage::class,
            SupportConversation::class,
            'order_id',
            'conversation_uuid',
            'id',
            'uuid',
        )
            ->where('support_messages.sender_type', SupportMessage::SENDER_CUSTOMER)
            ->where('support_messages.seen', false);
    }

    // An order can have many products (many-to-many)
    public function products(): BelongsToMany
    {
        return $this->belongsToMany(
            Produkt::class,
            'order_produkts',
            'order_id',
            'produkt_id'
        )
        ->using(OrderProdukt::class)
        ->withPivot('id', 'quantity', 'price');
    }

    public function removeProductsExceptPivotIds($pivotIds): int
    {
        $query = OrderProdukt::where('order_id', $this->id);

        if ($pivotIds->isNotEmpty()) {
            $query->whereNotIn('id', $pivotIds);
        }

        $products = $query->get();

        foreach ($products as $product) {
            $product->delete();
        }

        return $products->count();
    }
}
