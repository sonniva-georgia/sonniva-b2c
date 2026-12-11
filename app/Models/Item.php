<?php

namespace App\Models;

use App\Models\Concerns\HasLocalizedAttributes;
use App\Services\ItemPricingService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute as AttributeCast;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Spatie\Image\Image;

class Item extends Model
{
    use HasLocalizedAttributes, HasUuids, SoftDeletes;

    public const float DEFAULT_DISCOUNT = 5;

    protected $guarded = ['id', 'created_at', 'updated_at'];

    protected $hidden = [
        'ka_keywords', 'en_keywords', 'ru_keywords', 'tr_keywords',
        'name_en', 'name_ru', 'name_tr',
        'description_en', 'description_ru', 'description_tr',
        'notice_title_en', 'notice_title_ru', 'notice_title_tr',
        'notice_description_en', 'notice_description_ru', 'notice_description_tr',
    ];

    protected $appends = ['storage_path', 'discounted_price', 'has_setup_service', 'setup_service_price', 'bc_unit_price'];

    protected $casts = [
        'images' => 'array',
        'prices' => 'array',
        'weights' => 'array',
        'discount' => 'decimal:4',
        'online_only_discount' => 'boolean',
        'wholesale_discount_percent' => 'decimal:4',
        'vip_discount_percent' => 'decimal:4',
        'bc_discount_percent' => 'decimal:4',
        'fake_price' => 'decimal:2',
        'unit_price_override' => 'decimal:2',
        'needs_review' => 'boolean',
    ];

    /**
     * `unit_price` is overwritten from Business Central every 30 minutes by
     * `items:sync-data`. `unit_price_override` lets an admin charge more than
     * that synced price without it getting wiped out on the next sync - every
     * read of `unit_price` transparently returns the override when one is
     * set, so cart/checkout/order/invoice/BC-payment code needs no changes.
     */
    protected function unitPrice(): AttributeCast
    {
        return AttributeCast::make(
            get: fn ($value) => $this->attributes['unit_price_override'] ?? $value,
        );
    }

    public function getBcUnitPriceAttribute(): ?float
    {
        return isset($this->attributes['unit_price']) ? (float) $this->attributes['unit_price'] : null;
    }

    protected function name(): AttributeCast
    {
        return AttributeCast::get(fn ($value) => $this->localized('name', $value));
    }

    protected function description(): AttributeCast
    {
        return AttributeCast::get(fn ($value) => $this->localized('description', $value));
    }

    protected function noticeTitle(): AttributeCast
    {
        return AttributeCast::get(fn ($value) => $this->localized('notice_title', $value));
    }

    protected function noticeDescription(): AttributeCast
    {
        return AttributeCast::get(fn ($value) => $this->localized('notice_description', $value));
    }

    /** Columns to add to a restricted select() so the localized name accessor can resolve. */
    const LOCALE_NAME_COLUMNS = ['name_en', 'name_ru', 'name_tr'];

    const SETUP_SERVICE_CATEGORY_CODE = '2300-02';

    /**
     * Categories where the Wholesale tier is opt-in: it only applies to buyers an admin
     * has granted "Can view wholesales". Every other category applies wholesale to all
     * buyers as usual. Keep in sync with WHOLESALE_GATED_CATEGORY_CODES in usePricing.js.
     *
     * @var list<string>
     */
    const WHOLESALE_GATED_CATEGORY_CODES = ['1201-08'];

    /**
     * Categories (with all their subcategories) that never get the DEFAULT_DISCOUNT (retail + wholesale).
     *
     * @var list<string>
     */
    const NO_DEFAULT_DISCOUNT_CATEGORY_CODES = ['1300-01', '1400', '1500', '1600', '1700'];

    /**
     * @return list<string>
     */
    public static function noDefaultDiscountCategoryCodes(): array
    {
        return once(fn () => Category::whereIn('code', self::NO_DEFAULT_DISCOUNT_CATEGORY_CODES)
            ->get()
            ->flatMap(fn (Category $category) => $category->descendantCodes())
            ->merge(self::NO_DEFAULT_DISCOUNT_CATEGORY_CODES)
            ->unique()
            ->values()
            ->all());
    }

    public function wholesaleTierGated(bool $canViewWholesales): bool
    {
        return ! $canViewWholesales && in_array($this->category_code, self::WHOLESALE_GATED_CATEGORY_CODES, true);
    }

    public function getStoragePathAttribute()
    {
        return '/storage/items';
    }

    public function hasSetupService(): bool
    {
        return $this->category_code === self::SETUP_SERVICE_CATEGORY_CODE;
    }

    public function getHasSetupServiceAttribute(): bool
    {
        return $this->hasSetupService();
    }

    public function getSetupServicePriceAttribute(): ?float
    {
        return $this->hasSetupService() ? Service::setupPrice() : null;
    }

    public function getDiscountedPriceAttribute(): ?string
    {
        $base = (float) ($this->fake_price ?? 0) > 0 ? (float) $this->fake_price : (float) $this->unit_price;

        if ((float) $this->discount <= 0 || $base <= 0) {
            return null;
        }

        return number_format(ItemPricingService::discountedLineTotal($base, 1, (float) $this->discount), 2, '.', '');
    }

    /**
     * Orders by the price a buyer sees on the card: package items by their first
     * tier, others by the discounted (or overridden) unit price. Unpriced items go last.
     */
    public function scopeOrderByPrice(Builder $query, string $direction): Builder
    {
        $direction = $direction === 'desc' ? 'desc' : 'asc';

        $discountBase = '(CASE WHEN fake_price > 0 THEN fake_price ELSE COALESCE(unit_price_override, unit_price) END)';

        $price = "CASE
            WHEN unit_price = 0 THEN JSON_EXTRACT(prices, '$[0].price') - ROUND(JSON_EXTRACT(prices, '$[0].price') * COALESCE(discount, 0) / 100.0, 2)
            WHEN discount > 0 THEN {$discountBase} - ROUND({$discountBase} * discount / 100.0, 2)
            ELSE COALESCE(unit_price_override, unit_price)
        END";

        return $query
            ->orderByRaw("COALESCE({$price}, 0) <= 0")
            ->orderByRaw("{$price} {$direction}")
            ->orderBy('id');
    }

    public function scopeManuallyDiscounted(Builder $query): Builder
    {
        return $query->where('discount', '>', self::DEFAULT_DISCOUNT);
    }

    public function scopeSearch(Builder $query, string $q): Builder
    {
        return $query->whereAny([
            DB::raw('`name` COLLATE utf8mb4_0900_as_ci'),
            DB::raw('`name_en` COLLATE utf8mb4_0900_as_ci'),
            DB::raw('`name_ru` COLLATE utf8mb4_0900_as_ci'),
            DB::raw('`name_tr` COLLATE utf8mb4_0900_as_ci'),
            DB::raw('`no` COLLATE utf8mb4_0900_as_ci'),
            DB::raw('`ka_keywords` COLLATE utf8mb4_0900_as_ci'),
            DB::raw('`en_keywords` COLLATE utf8mb4_0900_as_ci'),
            DB::raw('`ru_keywords` COLLATE utf8mb4_0900_as_ci'),
            DB::raw('`tr_keywords` COLLATE utf8mb4_0900_as_ci'),
        ], 'like', "%{$q}%");
    }

    public function attributes(): HasMany
    {
        return $this->hasMany(Attribute::class);
    }

    public function liquidation(): HasOne
    {
        return $this->hasOne(LiquidationItem::class);
    }

    public function carts(): HasMany
    {
        return $this->hasMany(Cart::class);
    }

    public function orderItems(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    public static function storeImageFromBase64(string $base64): ?string
    {
        if (empty($base64)) {
            return null;
        }

        $imageData = base64_decode($base64);
        $hash = md5($imageData);
        $fileName = $hash.'.jpg';
        $path = "items/{$fileName}";

        if (! Storage::disk('public')->exists($path)) {
            Storage::disk('public')->put($path, $imageData);

            $fullPath = storage_path("app/public/{$path}");

            Image::load($fullPath)
                ->optimize()
                ->save($fullPath);
        }

        return $fileName;
    }
}
