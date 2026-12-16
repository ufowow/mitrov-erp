<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use App\Support\UnitConverter;
use Database\Factories\MaterialFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Material extends Model
{
    /** @use HasFactory<MaterialFactory> */
    use BelongsToTenant, HasFactory, SoftDeletes;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'tenant_id',
        'name',
        'unit',
        'purchase_unit',
        'factor_to_base',
        'price',
        'stock_qty',
        'min_stock_qty',
        'lot_size',
        'custom_fields',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'purchase_unit' => 'string',
            'factor_to_base' => 'decimal:6',
            'price' => 'integer',
            'stock_qty' => 'decimal:3',
            'min_stock_qty' => 'decimal:3',
            'lot_size' => 'decimal:3',
            'custom_fields' => 'array',
        ];
    }

    public function movements(): HasMany
    {
        return $this->hasMany(StockMovement::class);
    }

    /**
     * The purchase unit is set (stage 15): shown as «Закупка: т» even without
     * the conversion factor.
     */
    public function hasPurchaseUnit(): bool
    {
        return $this->purchase_unit !== null && $this->purchase_unit !== '';
    }

    /**
     * Both fields are set: the receipt form may accept the purchase input.
     */
    public function canConvert(): bool
    {
        return $this->hasPurchaseUnit() && (float) $this->factor_to_base > 0;
    }

    public function toBase(float $qty, ?string $unit = null): float
    {
        return app(UnitConverter::class)->toBase($this, $qty, $unit);
    }

    public function toPurchase(float $qty): float
    {
        return app(UnitConverter::class)->toPurchase($this, $qty);
    }
}
