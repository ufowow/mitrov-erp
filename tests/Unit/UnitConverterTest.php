<?php

namespace Tests\Unit;

use App\Models\Material;
use App\Support\UnitConverter;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class UnitConverterTest extends TestCase
{
    private function material(?string $purchaseUnit = 'т', ?float $factor = 434.782): Material
    {
        return new Material([
            'unit' => 'м',
            'purchase_unit' => $purchaseUnit,
            'factor_to_base' => $factor,
        ]);
    }

    public function test_to_base_multiplies_by_the_factor(): void
    {
        $result = (new UnitConverter)->toBase($this->material(), 2, 'т');

        $this->assertEqualsWithDelta(869.564, $result, 0.000001);
    }

    public function test_to_base_keeps_the_base_unit_and_null_unchanged(): void
    {
        $converter = new UnitConverter;
        $material = $this->material();

        $this->assertSame(3.0, $converter->toBase($material, 3, 'м'));
        $this->assertSame(3.0, $converter->toBase($material, 3, null));
    }

    public function test_to_base_without_conversion_throws(): void
    {
        // Закупочная есть, фактора нет — конвертации не будет.
        $this->expectException(InvalidArgumentException::class);

        (new UnitConverter)->toBase($this->material(purchaseUnit: 'т', factor: null), 1, 'т');
    }

    public function test_to_base_with_an_unknown_unit_throws(): void
    {
        $this->expectException(InvalidArgumentException::class);

        (new UnitConverter)->toBase($this->material(), 1, 'кг');
    }

    public function test_to_purchase_divides_by_the_factor(): void
    {
        $result = (new UnitConverter)->toPurchase($this->material(), 869.564);

        $this->assertEqualsWithDelta(2.0, $result, 0.000001);
    }

    public function test_flags_of_partial_and_full_configuration(): void
    {
        $this->assertFalse($this->material(purchaseUnit: null)->hasPurchaseUnit());
        $this->assertFalse($this->material(purchaseUnit: null)->canConvert());
        $this->assertTrue($this->material(factor: null)->hasPurchaseUnit());
        $this->assertFalse($this->material(factor: null)->canConvert());
        $this->assertTrue($this->material()->canConvert());
    }
}
