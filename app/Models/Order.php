<?php

namespace App\Models;

use App\Notifications\OrderEmailNotification;
use App\Notifications\OrderStatusChangedNotification;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

class Order extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'address_id',
        'coupon_id',
        'order_code',
        'subtotal',
        'discount_amount',
        'shipping_fee',
        'total_amount',
        'payment_method',
        'payment_status',
        'order_status',
        'shipping_carrier',
        'tracking_number',
        'estimated_delivery_date',
        'note',
        'receiver_name',
        'receiver_phone',
        'shipping_address',
    ];

    protected function casts(): array
    {
        return [
            'subtotal' => 'decimal:2',
            'discount_amount' => 'decimal:2',
            'shipping_fee' => 'decimal:2',
            'total_amount' => 'decimal:2',
            'estimated_delivery_date' => 'date',
        ];
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function address()
    {
        return $this->belongsTo(Address::class);
    }

    public function coupon()
    {
        return $this->belongsTo(Coupon::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    public function statusHistories(): HasMany
    {
        return $this->hasMany(OrderStatusHistory::class)->orderBy('changed_at')->orderBy('id');
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function transitionStatusTo(
        string $status,
        ?User $changedBy = null,
        ?string $note = null,
        array $attributes = [],
    ): bool {
        $statusChanged = DB::transaction(function () use ($status, $changedBy, $note, $attributes): bool {
            $order = self::query()->lockForUpdate()->findOrFail($this->getKey());
            $previousStatus = $order->order_status;

            $order->fill($attributes);
            $order->order_status = $status;
            $order->save();

            if ($previousStatus !== $status) {
                $order->statusHistories()->create([
                    'previous_status' => $previousStatus,
                    'new_status' => $status,
                    'changed_by_user_id' => $changedBy?->id,
                    'note' => $note,
                    'changed_at' => now(),
                ]);

                if (in_array($status, ['PROCESSING', 'SHIPPED', 'DELIVERED', 'CANCELLED'], true)) {
                    $order->user->notify(new OrderStatusChangedNotification($order));
                }
            }

            $this->setRawAttributes($order->getAttributes(), true);

            return $previousStatus !== $status;
        });

        if ($statusChanged && in_array($status, ['PROCESSING', 'SHIPPED', 'DELIVERED', 'CANCELLED'], true)) {
            DB::afterCommit(function (): void {
                $this->user->notify(new OrderEmailNotification($this));
            });
        }

        return $statusChanged;
    }

    public function payments()
    {
        return $this->hasMany(Payment::class);
    }

    public function inventoryTransactions()
    {
        return $this->hasMany(InventoryTransaction::class);
    }
}
