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
}
