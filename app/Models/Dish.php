<?php

namespace App\Models;

use App\Enums\DishKind;
use App\Enums\Station;
use App\Models\Concerns\HasLocalizedName;
use Carbon\CarbonInterface;
use Database\Factories\DishFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphOne;

class Dish extends Model
{
    /** @use HasFactory<DishFactory> */
    use HasFactory, HasLocalizedName;

    public const MAX_PHOTOS = 10;

    protected $fillable = [
        'category_id', 'kind', 'name_tm', 'name_ru', 'description_tm', 'description_ru',
        'weight', 'price', 'sale_price', 'sale_from', 'sale_until', 'station', 'is_active', 'sort',
    ];

    protected $attributes = [
        'kind' => 'made',
    ];

    protected function casts(): array
    {
        return [
            'kind' => DishKind::class,
            'price' => 'integer',
            'sale_price' => 'integer',
            'sale_from' => 'date',
            'sale_until' => 'date',
            'station' => Station::class,
            'is_active' => 'boolean',
            'sort' => 'integer',
        ];
    }

    /**
     * Действует ли акционная цена: задана, ниже обычной и сегодня внутри периода (границы включительно).
     * Период без начала или конца — открытый с этой стороны.
     */
    public function onSale(?CarbonInterface $at = null): bool
    {
        if ($this->sale_price === null || $this->sale_price >= $this->price) {
            return false;
        }

        $day = ($at ?? now())->toDateString();

        return ($this->sale_from === null || $this->sale_from->toDateString() <= $day)
            && ($this->sale_until === null || $this->sale_until->toDateString() >= $day);
    }

    /** Цена, по которой блюдо продаётся сейчас, — её берут в заказ и показывают гостю. */
    public function currentPrice(?CarbonInterface $at = null): int
    {
        return $this->onSale($at) ? (int) $this->sale_price : $this->price;
    }

    /** @return BelongsTo<Category, $this> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    /** Состав на одну порцию (калькуляция, ТЗ 2.3). У готовой продукции — один товар. */
    /** @return HasMany<DishIngredient, $this> */
    public function ingredients(): HasMany
    {
        return $this->hasMany(DishIngredient::class)->orderBy('id');
    }

    /** @return MorphOne<StopListEntry, $this> */
    public function stopEntry(): MorphOne
    {
        return $this->morphOne(StopListEntry::class, 'stoppable');
    }

    /**
     * Фото по порядку, первое — главное.
     *
     * @return HasMany<DishPhoto, $this>
     */
    public function photos(): HasMany
    {
        return $this->hasMany(DishPhoto::class)->orderBy('sort')->orderBy('id');
    }

    /**
     * Ссылки на готовые фото. Связь photos должна быть загружена заранее.
     *
     * @return list<string>
     */
    public function photoUrls(): array
    {
        return array_values($this->photos->map(fn (DishPhoto $p) => $p->url())->filter()->all());
    }

    /** Главное фото. */
    public function photoUrl(): ?string
    {
        return $this->photoUrls()[0] ?? null;
    }

    /**
     * Превью 400×400 готовых фото, в том же порядке, что photoUrls().
     *
     * @return list<string>
     */
    public function photoThumbUrls(): array
    {
        return array_values($this->photos->filter(fn (DishPhoto $p) => $p->path !== null)
            ->map(fn (DishPhoto $p) => (string) $p->thumbUrl())->all());
    }

    /** Превью главного фото. */
    public function photoThumbUrl(): ?string
    {
        return $this->photoThumbUrls()[0] ?? null;
    }

    public function localizedDescription(?string $locale = null): ?string
    {
        return ($locale ?? app()->getLocale()) === 'ru' ? $this->description_ru : $this->description_tm;
    }
}
