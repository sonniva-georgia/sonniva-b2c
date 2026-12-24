<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class Order extends Model
{
    use HasFactory, HasUuids, SoftDeletes;

    protected $guarded = ['created_at', 'updated_at'];

    protected function createdAt(): Attribute
    {
        return Attribute::make(
            get: fn (string $value) => Carbon::parse($value)->timezone('Asia/Tbilisi')->format('d-m-Y')
        );
    }

    protected function approvedAt(): Attribute
    {
        return Attribute::make(
            get: fn ($value) => $value ? Carbon::parse($value)->timezone('Asia/Tbilisi')->format('d-m-Y') : null
        );
    }

    protected function invoicedAt(): Attribute
    {
        return Attribute::make(
            get: fn ($value) => $value ? Carbon::parse($value)->timezone('Asia/Tbilisi')->format('d-m-Y') : null
        );
    }

    protected function readyAt(): Attribute
    {
        return Attribute::make(
            get: fn ($value) => $value ? Carbon::parse($value)->timezone('Asia/Tbilisi')->format('d-m-Y') : null
        );
    }

    protected function dispatchedAt(): Attribute
    {
        return Attribute::make(
            get: fn ($value) => $value ? Carbon::parse($value)->timezone('Asia/Tbilisi')->format('d-m-Y') : null
        );
    }

    protected function deliveredAt(): Attribute
    {
        return Attribute::make(
            get: fn ($value) => $value ? Carbon::parse($value)->timezone('Asia/Tbilisi')->format('d-m-Y') : null
        );
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }

    public function placedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'placed_by_id')->withTrashed();
    }

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    public function services(): HasMany
    {
        return $this->hasMany(OrderService::class);
    }

    /**
     * Wholesale/VIP + % discount + fake_price savings. Wholesale comes from the order-level column:
     * order_items.wholesale_discount was never persisted for orders placed before ~2026-07-05.
     * The setup service is part of the line subtotal but is never discounted, so it's taken out first.
     */
    public function discountTotal(): float
    {
        $lineDiscount = $this->items->sum(function (OrderItem $item) {
            if ($item->wholesale_discount > 0) {
                return 0.0;
            }

            $lineTotal = (float) $item->subtotal - (float) $item->service_price * $item->quantity;

            if ($item->discount > 0 && $item->discount < 100) {
                return $lineTotal / (1 - (float) $item->discount / 100) - $lineTotal;
            }

            if ($item->fake_price > 0) {
                return max(0.0, (float) $item->fake_price * $item->quantity - $lineTotal);
            }

            return 0.0;
        });

        return round((float) $this->wholesale_discount + $lineDiscount, 2);
    }

    public function canBePickedUp(): bool
    {
        return $this->delivery_type === 'office' && in_array($this->status, ['paid', 'limit']);
    }

    public function isReadyForPickup(): bool
    {
        return $this->canBePickedUp() && $this->ready_at !== null;
    }

    public function payment(): HasOne
    {
        return $this->hasOne(Payment::class);
    }

    public static function paymentConfirmedMessage(string $invoice): string
    {
        return "თქვენს მიერ გაფორმებული შეკვეთა ინვოისის ნომრით #{$invoice} წარმატებით დადასტურდა. გმადლობთ რომ ირჩევთ Sonniva Georgia-ს";
    }
}
