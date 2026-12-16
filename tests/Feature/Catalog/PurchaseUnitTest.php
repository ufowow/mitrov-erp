<?php

namespace Tests\Feature\Catalog;

use App\Models\Material;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesWorkspace;
use Tests\TestCase;

class PurchaseUnitTest extends TestCase
{
    use CreatesWorkspace, RefreshDatabase;

    public function test_purchase_unit_fields_are_persisted(): void
    {
        [$user, $tenant] = $this->createWorkspace();

        $material = Material::factory()->create([
            'tenant_id' => $tenant->id,
            'unit' => 'м',
            'purchase_unit' => 'т',
            'factor_to_base' => 434.782,
        ]);

        $fresh = $material->fresh();

        $this->assertSame('т', $fresh->purchase_unit);
        $this->assertEqualsWithDelta(434.782, (float) $fresh->factor_to_base, 0.000001);
    }

    public function test_store_saves_purchase_unit_with_and_without_factor(): void
    {
        [$owner, $tenant] = $this->createWorkspace();

        $this->actAsMember($owner, $tenant)
            ->post('/materials', [
                'name' => 'Труба 20×20×2',
                'unit' => 'м',
                'price' => 250,
                'purchase_unit' => 'т',
                'factor_to_base' => '434.782',
            ])
            ->assertRedirect();

        $pipe = Material::query()->where('name', 'Труба 20×20×2')->firstOrFail();
        $this->assertSame('т', $pipe->purchase_unit);
        $this->assertEqualsWithDelta(434.782, (float) $pipe->factor_to_base, 0.000001);

        // Закупочная без фактора — справочно, сохраняется.
        $this->actAsMember($owner, $tenant)
            ->post('/materials', [
                'name' => 'Фанера',
                'unit' => 'м²',
                'price' => 900,
                'purchase_unit' => 'лист',
            ])
            ->assertRedirect();

        $ply = Material::query()->where('name', 'Фанера')->firstOrFail();
        $this->assertSame('лист', $ply->purchase_unit);
        $this->assertNull($ply->factor_to_base);
    }

    public function test_store_rejects_the_factor_without_the_purchase_unit(): void
    {
        [$owner, $tenant] = $this->createWorkspace();

        $this->actAsMember($owner, $tenant)
            ->post('/materials', [
                'name' => 'Труба 40×40×3',
                'unit' => 'м',
                'price' => 250,
                'factor_to_base' => '500',
            ])
            ->assertSessionHasErrors('factor_to_base');

        $this->actAsMember($owner, $tenant)
            ->post('/materials', [
                'name' => 'Труба 40×40×3',
                'unit' => 'м',
                'price' => 250,
                'purchase_unit' => 'т',
                'factor_to_base' => '0',
            ])
            ->assertSessionHasErrors('factor_to_base');
    }

    public function test_screen_shows_the_labels_and_the_purchase_badge(): void
    {
        [$owner, $tenant] = $this->createWorkspace();

        Material::factory()->create([
            'tenant_id' => $tenant->id,
            'name' => 'Труба 20×20×2',
            'unit' => 'м',
            'purchase_unit' => 'т',
            'factor_to_base' => 434.782,
        ]);

        $this->actAsMember($owner, $tenant)
            ->get('/stock')
            ->assertOk()
            ->assertSee('Расходная единица')
            ->assertSee('Закупочная единица')
            ->assertSee('Сколько расходных единиц в одной закупочной')
            ->assertSee('1 т ≈ 434,782 м');
    }

    public function test_update_clears_the_pair_and_rejects_the_factor_without_it(): void
    {
        [$owner, $tenant] = $this->createWorkspace();

        $material = Material::factory()->create([
            'tenant_id' => $tenant->id,
            'name' => 'Труба 60×60×4',
            'unit' => 'м',
            'price' => 250,
            'purchase_unit' => 'т',
            'factor_to_base' => 400,
        ]);

        // Очистка закупочной в редактировании сбрасывает пару в null/null.
        $this->actAsMember($owner, $tenant)
            ->patch("/materials/{$material->id}", [
                'name' => 'Труба 60×60×4',
                'unit' => 'м',
                'price' => 250,
                'purchase_unit' => '',
                'factor_to_base' => '',
            ])
            ->assertRedirect();

        $fresh = $material->fresh();
        $this->assertNull($fresh->purchase_unit);
        $this->assertNull($fresh->factor_to_base);

        // Число без закупочной при обновлении — ошибка валидации на factor_to_base.
        $this->actAsMember($owner, $tenant)
            ->patch("/materials/{$material->id}", [
                'name' => 'Труба 60×60×4',
                'unit' => 'м',
                'price' => 250,
                'factor_to_base' => '500',
            ])
            ->assertSessionHasErrors('factor_to_base');
    }

    public function test_receive_in_purchase_units_converts_to_base(): void
    {
        [$owner, $tenant] = $this->createWorkspace();

        $material = Material::factory()->create([
            'tenant_id' => $tenant->id,
            'name' => 'Труба 20×20×2',
            'unit' => 'м',
            'price' => 100,
            'stock_qty' => 0,
            'purchase_unit' => 'т',
            'factor_to_base' => 434.782,
        ]);

        // 2 т × 434,782 = 869,564 м; 500 ₽ за т = 50 000 коп. / 434,782 = 115 коп. за м.
        $response = $this->actAsMember($owner, $tenant)
            ->post('/stock/receive', [
                'material_id' => $material->id,
                'qty' => '2',
                'input_unit' => 'purchase',
                'unit_price' => 50000,
                'update_price' => '1',
            ]);

        $response->assertRedirect();
        $this->assertEqualsWithDelta(869.564, (float) $material->fresh()->stock_qty, 0.001);
        $this->assertSame(115, $material->fresh()->price);

        $movement = $material->movements()->firstOrFail();
        $this->assertEqualsWithDelta(869.564, (float) $movement->qty, 0.001);
        $this->assertSame(115, (int) $movement->unit_cost);
    }

    public function test_receive_in_purchase_units_without_conversion_is_rejected(): void
    {
        [$owner, $tenant] = $this->createWorkspace();

        $material = Material::factory()->create([
            'tenant_id' => $tenant->id,
            'unit' => 'м²',
            // Закупочная без фактора: конвертации нет.
            'purchase_unit' => 'лист',
            'factor_to_base' => null,
        ]);

        $this->actAsMember($owner, $tenant)
            ->post('/stock/receive', [
                'material_id' => $material->id,
                'qty' => '1',
                'input_unit' => 'purchase',
            ])
            ->assertSessionHasErrors('input_unit');
    }
}
