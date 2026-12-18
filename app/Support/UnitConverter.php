<?php

namespace App\Support;

use App\Models\Material;
use InvalidArgumentException;

/**
 * Conversion between the purchase and the base (расходная) unit of a material
 * (stage 15, discovery §2.1). The pure math lives here so the future purchase
 * calculation (этап потребности) reuses it; the controllers only orchestrate.
 */
class UnitConverter
{
    /**
     * The quantity in base units: purchase input × factor, everything else
     * passes through unchanged.
     *
     * @throws InvalidArgumentException when the unit is unknown or the
     *                                  conversion is not configured
     */
    public function toBase(Material $material, float $qty, ?string $unit = null): float
    {
        if ($unit === null || $unit === $material->unit) {
            return $qty;
        }

        if ($unit === $material->purchase_unit && $material->canConvert()) {
            return $qty * (float) $material->factor_to_base;
        }

        throw new InvalidArgumentException("Конвертация из «{$unit}» для материала недоступна.");
    }

    /**
     * The quantity in purchase units (for the future purchase calculation).
     *
     * @throws InvalidArgumentException when the conversion is not configured
     */
    public function toPurchase(Material $material, float $qty): float
    {
        if (! $material->canConvert()) {
            throw new InvalidArgumentException('У материала нет закупочной единицы с коэффициентом.');
        }

        return $qty / (float) $material->factor_to_base;
    }
}
