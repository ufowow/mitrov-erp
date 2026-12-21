<?php

namespace Tests\Feature\WorkCenters;

use App\Models\AuditLog;
use App\Models\Membership;
use App\Models\OrderStage;
use App\Models\WorkCenter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\CreatesOrders;
use Tests\Concerns\CreatesWorkspace;
use Tests\TestCase;

/**
 * The work centers screen (stage 10, design §6): the CRUD of the sections and
 * the membership of the employees in them. The schema itself is covered by
 * SchemaTest — here only the screen, the rights and the rules of the service.
 */
class WorkCenterScreensTest extends TestCase
{
    use CreatesOrders, CreatesWorkspace, RefreshDatabase;

    public function test_owner_sees_the_screen_with_the_center_and_the_forms(): void
    {
        [$owner, $tenant] = $this->createWorkspace();
        $center = WorkCenter::query()->create([
            'tenant_id' => $tenant->id,
            'name' => 'Сварка',
            'color' => '#22c55e',
            'workers_count' => 2,
            'hours_per_day' => 8,
            'working_days' => [1, 2, 3, 4, 5],
        ]);

        $worker = $this->addMember($tenant, $this->roleByName($tenant, 'Исполнитель'));
        $center->memberships()->attach(Membership::query()->where('user_id', $worker->id)->sole()->id);

        $this->actAsMember($owner, $tenant)
            ->get('/work-centers')
            ->assertOk()
            ->assertSee('Участки')
            ->assertSee('Сварка')
            // 2 чел × 8 ч, сплошная неделя — «Пн–Пт» (сокращения из номера ISO).
            ->assertSee('2 чел × 8 ч')
            ->assertSee('Пн–Пт')
            ->assertSee('1 участник')
            ->assertSee($worker->name)
            ->assertSee('Добавить участок')
            // Правка — по ?edit=ID в модалке.
            ->assertSee(route('workcenters.index', ['edit' => $center->id]))
            ->assertSee('work-center-modal-'.$center->id, false);
    }

    public function test_center_is_created_from_the_html_form(): void
    {
        [$owner, $tenant] = $this->createWorkspace();

        $this->actAsMember($owner, $tenant)
            ->post('/work-centers', [
                'name' => 'Покраска',
                'color' => '#0ea5e9',
                'workers_count' => 2,
                'hours_per_day' => '7.5',
                'working_days' => [1, 2, 6, 7],
            ])
            ->assertRedirect(route('workcenters.index'));

        $center = WorkCenter::query()->where('tenant_id', $tenant->id)->where('name', 'Покраска')->sole();
        $this->assertSame(2, $center->workers_count);
        $this->assertSame(7.5, (float) $center->hours_per_day);
        $this->assertSame([1, 2, 6, 7], $center->working_days);
        // Форма создания без чекбокса активности — участок активен по умолчанию.
        $this->assertTrue($center->is_active);

        $this->assertSame(1, AuditLog::query()->where('action', 'workcenter.created')->count());

        // Разрозненные дни — списком сокращений, не «Пн–Вс».
        $this->actAsMember($owner, $tenant)->get('/work-centers')->assertOk()->assertSee('Пн, Вт, Сб, Вс');
    }

    public function test_duplicate_name_shows_the_error_on_the_screen(): void
    {
        [$owner, $tenant] = $this->createWorkspace();
        WorkCenter::query()->create(['tenant_id' => $tenant->id, 'name' => 'Сварка']);

        $this->actAsMember($owner, $tenant)
            ->post('/work-centers', [
                'name' => 'Сварка', 'workers_count' => 1, 'hours_per_day' => 8, 'working_days' => [1],
            ])
            ->assertRedirect(route('workcenters.index'))
            ->assertSessionHasErrors('name');

        // Ошибка — снова на экране, панель создания открыта с текстом ошибки.
        $this->actAsMember($owner, $tenant)
            ->followingRedirects()
            ->post('/work-centers', [
                'name' => 'Сварка', 'workers_count' => 1, 'hours_per_day' => 8, 'working_days' => [1],
            ])
            ->assertOk()
            ->assertSee('Новый участок')
            ->assertSee('Участок с таким названием уже есть.');

        $this->assertSame(1, WorkCenter::query()->where('tenant_id', $tenant->id)->count());
    }

    public function test_center_is_edited_and_the_members_are_synced(): void
    {
        [$owner, $tenant] = $this->createWorkspace();
        $center = WorkCenter::query()->create([
            'tenant_id' => $tenant->id,
            'name' => 'Сварка',
            'workers_count' => 1,
            'hours_per_day' => 8,
            'working_days' => [1, 2, 3, 4, 5],
        ]);

        $first = $this->addMember($tenant, $this->roleByName($tenant, 'Исполнитель'));
        $second = $this->addMember($tenant, $this->roleByName($tenant, 'Менеджер'));
        $firstMembership = Membership::query()->where('user_id', $first->id)->sole();
        $secondMembership = Membership::query()->where('user_id', $second->id)->sole();

        // Чужой тенант: его membership не должен попасть в участок.
        [, $otherTenant] = $this->createWorkspace();
        $foreignMembership = Membership::query()->where('tenant_id', $otherTenant->id)->sole();

        $this->actAsMember($owner, $tenant)
            ->patch("/work-centers/{$center->id}", [
                'name' => 'Сварка',
                'color' => '#ef4444',
                'workers_count' => 3,
                'hours_per_day' => '9.5',
                'working_days' => [1, 2, 3, 4, 5, 6],
                'is_active' => 1,
            ])
            ->assertRedirect(route('workcenters.index'));

        $updated = $center->fresh();
        $this->assertSame(3, $updated->workers_count);
        $this->assertSame(9.5, (float) $updated->hours_per_day);
        $this->assertSame([1, 2, 3, 4, 5, 6], $updated->working_days);
        $this->assertSame('#ef4444', $updated->color);
        $this->assertTrue($updated->is_active);
        $this->assertSame(1, AuditLog::query()->where('action', 'workcenter.updated')->count());

        // Три чекбокса: два своих сотрудника и чужой id — чужой отсекается.
        $this->actAsMember($owner, $tenant)
            ->post("/work-centers/{$center->id}/members", [
                'members' => [$firstMembership->id, $secondMembership->id, $foreignMembership->id],
            ])
            ->assertRedirect(route('workcenters.index'));

        $this->assertDatabaseHas('membership_work_centers', ['work_center_id' => $center->id, 'membership_id' => $firstMembership->id]);
        $this->assertDatabaseHas('membership_work_centers', ['work_center_id' => $center->id, 'membership_id' => $secondMembership->id]);
        $this->assertDatabaseMissing('membership_work_centers', ['work_center_id' => $center->id, 'membership_id' => $foreignMembership->id]);
        $this->assertSame(2, DB::table('membership_work_centers')->where('work_center_id', $center->id)->count());
        $this->assertSame(1, AuditLog::query()->where('action', 'workcenter.members_synced')->count());
    }

    public function test_failed_update_returns_to_the_edit_modal_with_the_old_input(): void
    {
        [$owner, $tenant] = $this->createWorkspace();
        $center = WorkCenter::query()->create([
            'tenant_id' => $tenant->id,
            'name' => 'Сварка',
            'workers_count' => 1,
            'hours_per_day' => 8,
            'working_days' => [1, 2, 3, 4, 5],
        ]);

        $payload = [
            'name' => '',
            'workers_count' => 3,
            'hours_per_day' => '9.5',
            'working_days' => [1, 2],
        ];

        $this->actAsMember($owner, $tenant)
            ->patch("/work-centers/{$center->id}", $payload)
            ->assertRedirect(route('workcenters.index', ['edit' => $center->id]))
            ->assertSessionHasErrors('name');

        // Фидбек п. 18: модалка правки открыта, старый ввод восстановлен,
        // включая отмеченные рабочие дни.
        $this->actAsMember($owner, $tenant)
            ->followingRedirects()
            ->patch("/work-centers/{$center->id}", $payload)
            ->assertOk()
            ->assertSee('show: true', false)
            ->assertSee('value="3"', false)
            ->assertSee('value="1" checked', false)
            ->assertSee('value="2" checked', false);

        $this->assertSame([1, 2, 3, 4, 5], $center->fresh()->working_days);
    }

    public function test_center_with_an_order_stage_is_not_deleted(): void
    {
        [$owner, $tenant] = $this->createWorkspace();
        $center = WorkCenter::query()->create(['tenant_id' => $tenant->id, 'name' => 'Сварка']);
        [$product] = $this->createPricedProduct($tenant);
        $order = $this->createOrder($owner, $tenant, [['product_id' => $product->id, 'qty' => 1]]);

        OrderStage::query()->create([
            'order_id' => $order->id,
            'order_item_id' => $order->items()->first()->id,
            'work_center_id' => $center->id,
            'name' => 'Сварка',
            'position' => 0,
            'status' => OrderStage::STATUS_WAITING,
            'planned_minutes' => 60,
        ]);

        $this->actAsMember($owner, $tenant)
            ->followingRedirects()
            ->delete("/work-centers/{$center->id}")
            ->assertOk()
            ->assertSee('У участка есть этапы заказов — сначала уберите этапы.');

        $this->assertDatabaseHas('work_centers', ['id' => $center->id]);
        $this->assertSame(0, AuditLog::query()->where('action', 'workcenter.deleted')->count());
    }

    public function test_center_without_stages_is_deleted(): void
    {
        [$owner, $tenant] = $this->createWorkspace();
        $center = WorkCenter::query()->create(['tenant_id' => $tenant->id, 'name' => 'Сварка']);
        $worker = $this->addMember($tenant, $this->roleByName($tenant, 'Исполнитель'));
        $center->memberships()->attach(Membership::query()->where('user_id', $worker->id)->sole()->id);

        $this->actAsMember($owner, $tenant)
            ->delete("/work-centers/{$center->id}")
            ->assertRedirect(route('workcenters.index'));

        // SoftDeletes у участка нет — запись исчезла вместе со связями.
        $this->assertDatabaseMissing('work_centers', ['id' => $center->id]);
        $this->assertDatabaseMissing('membership_work_centers', ['work_center_id' => $center->id]);
        $this->assertSame(1, AuditLog::query()->where('action', 'workcenter.deleted')->count());
    }

    public function test_storekeeper_without_the_right_is_forbidden(): void
    {
        [$owner, $tenant] = $this->createWorkspace();
        $storekeeper = $this->addMember($tenant, $this->roleByName($tenant, 'Кладовщик'));

        $this->actAsMember($storekeeper, $tenant)->get('/work-centers')->assertForbidden();
        $this->assertSame(0, WorkCenter::query()->where('tenant_id', $tenant->id)->count());
    }

    public function test_center_of_another_tenant_is_not_reachable(): void
    {
        [$owner, $tenant] = $this->createWorkspace();
        [, $otherTenant] = $this->createWorkspace();
        $foreign = WorkCenter::query()->create(['tenant_id' => $otherTenant->id, 'name' => 'Чужой']);

        $this->actAsMember($owner, $tenant)
            ->patch("/work-centers/{$foreign->id}", ['name' => 'Взлом', 'workers_count' => 1, 'hours_per_day' => 8, 'working_days' => [1]])
            ->assertNotFound();

        $this->actAsMember($owner, $tenant)->delete("/work-centers/{$foreign->id}")->assertNotFound();
        $this->actAsMember($owner, $tenant)->post("/work-centers/{$foreign->id}/members", ['members' => []])->assertNotFound();

        $this->assertSame('Чужой', $foreign->fresh()->name);
    }

    public function test_center_is_deactivated_by_the_form_and_kept_without_the_key(): void
    {
        [$owner, $tenant] = $this->createWorkspace();
        $center = WorkCenter::query()->create(['tenant_id' => $tenant->id, 'name' => 'Сварка']);

        // Форма при снятом чекбоксе шлёт hidden 0 — участок выключен.
        $this->actAsMember($owner, $tenant)
            ->patch("/work-centers/{$center->id}", [
                'name' => 'Сварка', 'workers_count' => 1, 'hours_per_day' => 8, 'working_days' => [1],
                'is_active' => 0,
            ])
            ->assertRedirect(route('workcenters.index'));

        $this->assertFalse($center->fresh()->is_active);

        // PATCH без ключа (не из HTML-формы) активность не меняет.
        $this->actAsMember($owner, $tenant)
            ->patch("/work-centers/{$center->id}", [
                'name' => 'Сварка', 'workers_count' => 1, 'hours_per_day' => 8, 'working_days' => [1],
            ])
            ->assertRedirect(route('workcenters.index'));

        $this->assertFalse($center->fresh()->is_active);
    }
}
