<?php

namespace Tests\Feature\WorkCenters;

use App\Models\Membership;
use App\Models\OrderStatus;
use App\Models\WorkCenter;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\Concerns\CreatesWorkspace;
use Tests\TestCase;

/**
 * The schema of the work centers and the order stages (stage 10, design §1):
 * the tables, the unique keys, the false defaults of the status flags and
 * the backfill of the flags for the existing tenants (D7).
 */
class SchemaTest extends TestCase
{
    use CreatesWorkspace, RefreshDatabase;

    public function test_work_centers_tables_exist_with_unique_keys(): void
    {
        $this->assertTrue(Schema::hasTable('work_centers'));
        $this->assertTrue(Schema::hasTable('membership_work_centers'));
        $this->assertTrue(Schema::hasTable('order_stages'));

        [$owner, $tenant] = $this->createWorkspace();

        $center = WorkCenter::query()->create([
            'tenant_id' => $tenant->id,
            'name' => 'Сварка',
            'workers_count' => 2,
            'hours_per_day' => 8,
            'working_days' => [1, 2, 3, 4, 5],
        ]);

        $this->assertSame(960, $center->dailyCapacityMinutes()); // 2 × 8ч × 60
        $this->assertSame([1, 2, 3, 4, 5], $center->workingDays());

        // The member of the workspace joins the work center.
        $member = $this->addMember($tenant, $this->roleByName($tenant, 'Исполнитель'));
        $membership = Membership::query()->where('user_id', $member->id)->sole();
        $center->memberships()->attach($membership->id);

        $this->assertSame(1, $center->memberships()->count());
        $this->assertTrue($center->memberships()->where('memberships.user_id', $member->id)->exists());

        // The name is unique inside the workspace, free in the other one.
        $this->expectException(UniqueConstraintViolationException::class);
        WorkCenter::query()->create(['tenant_id' => $tenant->id, 'name' => 'Сварка']);
    }

    public function test_working_days_fall_back_to_the_five_day_week(): void
    {
        [$owner, $tenant] = $this->createWorkspace();

        $empty = WorkCenter::query()->create(['tenant_id' => $tenant->id, 'name' => 'Лазер', 'working_days' => []]);
        $broken = WorkCenter::query()->create(['tenant_id' => $tenant->id, 'name' => 'Покраска', 'working_days' => [0, 9]]);

        $this->assertSame([1, 2, 3, 4, 5], $empty->workingDays());
        $this->assertSame([1, 2, 3, 4, 5], $broken->workingDays());
    }

    public function test_status_flags_backfilled_by_preset_keys(): void
    {
        [$owner, $tenant] = $this->createWorkspace();

        $byKey = OrderStatus::query()->where('tenant_id', $tenant->id)->get()->keyBy('key');

        $this->assertTrue($byKey['new']->in_queue);
        $this->assertFalse($byKey['new']->counts_for_load);

        $this->assertTrue($byKey['in_progress']->counts_for_load);
        $this->assertTrue($byKey['in_progress']->auto_on_first_stage_start);
        $this->assertFalse($byKey['in_progress']->auto_on_all_stages_done);

        $this->assertTrue($byKey['ready']->auto_on_all_stages_done);
        $this->assertFalse($byKey['ready']->counts_for_load);

        // The status without a preset key keeps all the flags false (D7);
        // fresh() — the defaults of the columns are read from the database.
        $custom = $tenant->orderStatuses()->create([
            'key' => 'review', 'name' => 'На проверке', 'color' => '#000000',
            'position' => 5, 'is_initial' => false, 'is_final' => false,
        ])->fresh();
        $this->assertFalse($custom->counts_for_load);
        $this->assertFalse($custom->in_queue);
        $this->assertFalse($custom->auto_on_first_stage_start);
        $this->assertFalse($custom->auto_on_all_stages_done);
    }

    public function test_operation_has_the_work_center_columns(): void
    {
        [$owner, $tenant] = $this->createWorkspace();
        $center = WorkCenter::query()->create(['tenant_id' => $tenant->id, 'name' => 'Сварка']);

        $operation = $tenant->operations()->create([
            'name' => 'Сварка каркаса', 'unit' => 'шт', 'price' => 50000,
            'kind' => 'internal', 'is_active' => true,
            'work_center_id' => $center->id, 'minutes_per_unit' => 30,
        ]);

        $this->assertSame($center->id, $operation->workCenter->id);
        $this->assertSame(30.0, (float) $operation->minutes_per_unit);

        // A nullable center and norm: the operation without a stage.
        $plain = $tenant->operations()->create([
            'name' => 'Ручная доработка', 'unit' => 'ч', 'price' => 80000,
            'kind' => 'internal', 'is_active' => true,
        ]);
        $this->assertNull($plain->work_center_id);
        $this->assertNull($plain->minutes_per_unit);
    }
}
