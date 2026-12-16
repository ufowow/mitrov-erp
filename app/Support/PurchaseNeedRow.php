<?php

namespace App\Support;

use App\Models\Material;

/**
 * One row of the purchase calculation (stage 16): the need and the stock in
 * the base (расходная) unit, the quantity to buy in the purchase unit —
 * without rounding (stage 15 UnitConverter::toPurchase).
 */
final readonly class PurchaseNeedRow
{
    public function __construct(
        public Material $material,
        public float $need,
        public float $stock,
        public float $purchaseQty,
        public string $purchaseUnit,
    ) {}
}
