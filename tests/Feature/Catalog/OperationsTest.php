<?php

namespace Tests\Feature\Catalog;

use App\Models\Operation;
use App\Models\Tenant;
use App\Models\User;
use App\Models\WorkCenter;
use App\Services\OperationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\CreatesWorkspace;
use Tests\TestCase;

/**
 * The operations reference of the tech card (spec §4.2, addendum №1 §1) and
 * its rights (§6.3, addendum №1 §1.7): the manager uses the screen, the
 * executor and the warehouse roles have no operations.
 */
class OperationsTest extends TestCase
{
    use CreatesWorkspace, RefreshDatabase;

    public function test_workspace_is_created_with_the_system_work_operation(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->post('/tenants', ['name' => 'Мастерская А']);

        $tenant = Tenant::query()->where('name', 'Мастерская А')->sole();
        $work = $tenant->operations()->where('is_system', true)->sole();

        $this->assertSame('Работа', $work->name);
        $this->assertSame('ч', $work->unit);
        // The default price is the hourly rate of the workspace (addendum №1 §1.4).
        $this->assertSame(100000, $work->price);
        $this->assertSame('internal', $work->kind);
        $this->assertTrue($work->is_active);
    }

    public function test_work_operation_price_comes_from_the_hourly_rate(): void
    {
        [$user, $tenant] = $this->createWorkspace();
        $tenant->update(['settings' => ['hourly_rate' => 80000]]);
        $this->setTenantContext($user, $tenant);

        $operation = app(OperationService::class)->ensureWorkOperation($tenant);

        $this->assertSame(80000, $operation->price);
        $this->assertSame(1, $tenant->operations()->where('is_system', true)->count());
    }

    public function test_work_operation_is_created_only_once(): void
    {
        [$user, $tenant] = $this->createWorkspace();
        $this->setTenantContext($user, $tenant);

        $service = app(OperationService::class);
        $first = $service->ensureWorkOperation($tenant);
        $second = $service->ensureWorkOperation($tenant);

        $this->assertSame($first->id, $second->id);
        $this->assertSame(1, Operation::query()->where('is_system', true)->count());
    }

    public function test_operations_are_created_updated_and_deleted(): void
    {
        [$owner, $tenant] = $this->createWorkspace();

        $response = $this->actAsMember($owner, $tenant)
            ->postJson('/operations', [
                'name' => 'Порошковая покраска',
                'unit' => 'м²',
                'price' => 150000,
                'kind' => 'external',
                'note' => 'Подрядчик, минимальный тираж 10 м²',
            ])
            ->assertCreated()
            ->assertJsonPath('data.name', 'Порошковая покраска')
            ->assertJsonPath('data.kind', 'external');

        $operation = Operation::query()->where('tenant_id', $tenant->id)->sole();
        $this->assertSame(150000, $operation->price);
        $this->assertSame('Подрядчик, минимальный тираж 10 м²', $operation->note);

        $this->actAsMember($owner, $tenant)
            ->patchJson("/operations/{$operation->id}", [
                'name' => 'Порошковая покраска',
                'unit' => 'изделие',
                'price' => 120000,
                'kind' => 'external',
            ])
            ->assertOk()
            ->assertJsonPath('data.unit', 'изделие');

        $this->actAsMember($owner, $tenant)
            ->deleteJson("/operations/{$operation->id}")
            ->assertOk();

        $this->assertSoftDeleted($operation);
    }

    public function test_system_operation_cannot_be_deleted(): void
    {
        [$owner, $tenant] = $this->createWorkspace();
        $work = app(OperationService::class)->ensureWorkOperation($tenant);

        $this->actAsMember($owner, $tenant)
            ->deleteJson("/operations/{$work->id}")
            ->assertStatus(422)
            ->assertJsonValidationErrors('operation');

        $this->assertNull($work->fresh()->deleted_at);

        // …and the HTML form does not offer the deletion of «Работа» (the edit
        // modal shares the URL with DELETE, so we check the confirm message).
        $screen = $this->actAsMember($owner, $tenant)->get('/operations')->assertOk();
        $this->assertStringNotContainsString(
            __('Удалить операцию «:name»?', ['name' => $work->name]),
            $screen->getContent(),
        );
    }

    public function test_operations_screen_lists_operations_for_the_owner(): void
    {
        [$owner, $tenant] = $this->createWorkspace();
        Operation::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Лазерная резка', 'unit' => 'см реза', 'price' => 1500]);
        Operation::factory()->external()->create(['tenant_id' => $tenant->id, 'name' => 'Хромирование']);
        $work = app(OperationService::class)->ensureWorkOperation($tenant);

        $this->actAsMember($owner, $tenant)
            ->get('/operations')
            ->assertOk()
            ->assertSee('Операции')
            ->assertSee('Лазерная резка')
            ->assertSee('Работа')
            ->assertSee('системная')
            ->assertSee('подрядчик', false)
            // Фидбек п. 18: «Изменить» открывает модалку, а не панель ?edit=ID.
            ->assertSee("open-modal', 'operation-modal-{$work->id}'", false);
    }

    public function test_edit_opens_in_a_modal_with_the_deep_link_and_the_validation_errors(): void
    {
        // Фидбек п. 18: правка операции в модалке; ?edit=ID (deep-link и возврат
        // с ошибкой валидации) открывает её сразу со старым вводом.
        [$owner, $tenant] = $this->createWorkspace();
        $operation = Operation::factory()->create([
            'tenant_id' => $tenant->id,
            'name' => 'Лазерная резка',
            'unit' => 'см реза',
            'price' => 1500,
        ]);

        $this->actAsMember($owner, $tenant)
            ->get('/operations?edit='.$operation->id)
            ->assertOk()
            ->assertSee('operation-modal-'.$operation->id, false)
            // Модалка открыта сразу (deep-link).
            ->assertSee('show: true', false)
            ->assertSee('Лазерная резка');

        // Ошибка валидации PATCH возвращает на ?edit=ID — модалка снова открыта.
        $this->actAsMember($owner, $tenant)
            ->patch("/operations/{$operation->id}", ['name' => 'Лазерная резка', 'unit' => '', 'price' => 100])
            ->assertRedirect(route('operations.index', ['edit' => $operation->id]))
            ->assertSessionHasErrors('unit');

        $this->actAsMember($owner, $tenant)
            ->followingRedirects()
            ->patch("/operations/{$operation->id}", ['name' => 'Лазерная резка', 'unit' => '', 'price' => 100])
            ->assertOk()
            ->assertSee('show: true', false)
            // Старый ввод восстановлен.
            ->assertSee('value="Лазерная резка"', false);

        $this->assertSame(1500, $operation->fresh()->price);
    }

    /**
     * Этап 10: PATCH из HTML-формы задаёт участок и норму; участок без нормы
     * тоже валиден (этап без минут не создаётся).
     */
    public function test_operation_is_saved_with_the_work_center_and_the_norm(): void
    {
        [$owner, $tenant] = $this->createWorkspace();
        $center = WorkCenter::query()->create(['tenant_id' => $tenant->id, 'name' => 'Сварка']);

        $this->actAsMember($owner, $tenant)
            ->post('/operations', [
                'name' => 'Сварка каркаса',
                'unit' => 'шт',
                'price' => 50000,
                'work_center_id' => (string) $center->id,
                'minutes_per_unit' => '30',
            ])
            ->assertRedirect(route('operations.index'));

        $operation = Operation::query()->where('tenant_id', $tenant->id)->sole();
        $this->assertSame($center->id, $operation->work_center_id);
        $this->assertSame(30.0, (float) $operation->minutes_per_unit);

        // Правка нормы той же формой.
        $this->actAsMember($owner, $tenant)
            ->patch("/operations/{$operation->id}", [
                'name' => 'Сварка каркаса',
                'unit' => 'шт',
                'price' => 50000,
                'work_center_id' => (string) $center->id,
                'minutes_per_unit' => '12.5',
            ])
            ->assertRedirect(route('operations.index'));

        $this->assertSame(12.5, (float) $operation->fresh()->minutes_per_unit);

        // Участок без нормы разрешён: норма сбрасывается, участок остаётся.
        $this->actAsMember($owner, $tenant)
            ->patch("/operations/{$operation->id}", [
                'name' => 'Сварка каркаса',
                'unit' => 'шт',
                'price' => 50000,
                'work_center_id' => (string) $center->id,
            ])
            ->assertRedirect(route('operations.index'));

        $this->assertSame($center->id, $operation->fresh()->work_center_id);
        $this->assertNull($operation->fresh()->minutes_per_unit);
    }

    public function test_work_center_of_another_workspace_is_rejected(): void
    {
        [$owner, $tenant] = $this->createWorkspace();
        [, $otherTenant] = $this->createWorkspace();
        $foreign = WorkCenter::query()->create(['tenant_id' => $otherTenant->id, 'name' => 'Чужой цех']);
        $operation = Operation::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Сварка', 'unit' => 'шт', 'price' => 1000]);

        $this->actAsMember($owner, $tenant)
            ->patch("/operations/{$operation->id}", [
                'name' => 'Сварка', 'unit' => 'шт', 'price' => 1000,
                'work_center_id' => $foreign->id, 'minutes_per_unit' => '30',
            ])
            ->assertRedirect(route('operations.index', ['edit' => $operation->id]))
            ->assertSessionHasErrors('work_center_id');

        // Ошибка видна на экране в модалке правки (фидбек п. 18), операция не изменена.
        $this->actAsMember($owner, $tenant)
            ->followingRedirects()
            ->patch("/operations/{$operation->id}", [
                'name' => 'Сварка', 'unit' => 'шт', 'price' => 1000,
                'work_center_id' => $foreign->id, 'minutes_per_unit' => '30',
            ])
            ->assertOk();

        $this->assertNull($operation->fresh()->work_center_id);
        $this->assertNull($operation->fresh()->minutes_per_unit);
    }

    public function test_the_norm_without_the_work_center_is_prohibited(): void
    {
        [$owner, $tenant] = $this->createWorkspace();
        $operation = Operation::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Ручная доработка', 'unit' => 'ч', 'price' => 80000]);

        $this->actAsMember($owner, $tenant)
            ->patch("/operations/{$operation->id}", [
                'name' => 'Ручная доработка', 'unit' => 'ч', 'price' => 80000,
                'minutes_per_unit' => '15',
            ])
            ->assertRedirect(route('operations.index', ['edit' => $operation->id]))
            ->assertSessionHasErrors([
                'minutes_per_unit' => 'Норма времени задаётся вместе с участком.',
            ]);

        $this->assertNull($operation->fresh()->minutes_per_unit);
    }

    public function test_the_form_marks_the_operation_work_center_as_selected(): void
    {
        [$owner, $tenant] = $this->createWorkspace();
        $laser = WorkCenter::query()->create(['tenant_id' => $tenant->id, 'name' => 'Лазер']);
        $welding = WorkCenter::query()->create(['tenant_id' => $tenant->id, 'name' => 'Сварка']);
        $plain = Operation::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Ручная доработка', 'unit' => 'ч', 'price' => 80000]);

        // Операция без участка: выбран «Без участка», активные участки — в списке.
        $this->actAsMember($owner, $tenant)
            ->get('/operations?edit='.$plain->id)
            ->assertOk()
            ->assertSee('Ручная доработка')
            ->assertSee('<option value="" selected>Без участка</option>', false)
            ->assertSee('value="'.$laser->id.'"', false)
            ->assertSee('value="'.$welding->id.'"', false)
            ->assertSee('Операция с участком создаёт этап заказа.')
            ->assertSee('Норма, мин/ед.');

        // Операция с участком: сохранённый участок отмечен.
        $weld = Operation::factory()->create([
            'tenant_id' => $tenant->id, 'name' => 'Сварка каркаса', 'unit' => 'шт', 'price' => 50000,
            'work_center_id' => $welding->id, 'minutes_per_unit' => 30,
        ]);

        $this->actAsMember($owner, $tenant)
            ->get('/operations?edit='.$weld->id)
            ->assertOk()
            ->assertSee('value="'.$welding->id.'" selected>Сварка</option>', false);

        // Деактивированный участок операции не выпадает из селекта (с пометкой),
        // иначе повторное сохранение формы молча отвязало бы участок.
        $welding->update(['is_active' => false]);

        $this->actAsMember($owner, $tenant)
            ->get('/operations?edit='.$weld->id)
            ->assertOk()
            ->assertSee('value="'.$welding->id.'" selected>Сварка (неактивен)</option>', false);

        // В форме создания неактивного нет — новые операции к нему не
        // привязываются. На странице одна пометка «неактивен» — в модалке
        // правки weld; в панели создания ноль (модалки правки соседних
        // операций рендерятся на этой же странице, поэтому не assertDontSee).
        $createPage = $this->actAsMember($owner, $tenant)->get('/operations?create=1')->getContent();
        $this->assertSame(1, substr_count($createPage, 'Сварка (неактивен)'));
    }

    public function test_operations_of_another_workspace_are_invisible(): void
    {
        [, $tenantA] = $this->createWorkspace();
        [$ownerB, $tenantB] = $this->createWorkspace();
        Operation::factory()->create(['tenant_id' => $tenantA->id, 'name' => 'Операция мастерской А']);

        $this->actAsMember($ownerB, $tenantB)
            ->getJson('/operations')
            ->assertOk()
            ->assertJsonMissing(['name' => 'Операция мастерской А']);

        // The foreign operation stays in workspace A (the context of the request is workspace B).
        $this->assertSame(1, DB::table('operations')->where('tenant_id', $tenantA->id)->count());
    }

    public function test_manager_preset_can_maintain_operations(): void
    {
        [$owner, $tenant] = $this->createWorkspace();
        $manager = $this->addMember($tenant, $this->roleByName($tenant, 'Менеджер'));

        $this->actAsMember($manager, $tenant)
            ->get('/operations')
            ->assertOk()
            ->assertSee('Операции')
            ->assertDontSee('Добавить операцию'); // the prices, and with them the nomenclature, are hidden without view_cost

        $this->actAsMember($manager, $tenant)
            ->postJson('/operations', ['name' => 'Гибка', 'unit' => 'изделие', 'price' => 5000])
            ->assertCreated()
            ->assertJsonPath('data.kind', 'internal');

        $operation = Operation::query()->where('tenant_id', $tenant->id)->sole();

        $this->actAsMember($manager, $tenant)
            ->patchJson("/operations/{$operation->id}", ['name' => 'Гибка', 'unit' => 'изделие', 'price' => 6000])
            ->assertOk();

        $this->assertSame(6000, $operation->fresh()->price);

        // The operations item of the navigation is visible with operations.view.
        $this->actAsMember($manager, $tenant)
            ->get('/products')
            ->assertOk()
            ->assertSee(route('operations.index'));
    }

    public function test_members_without_operations_rights_are_forbidden(): void
    {
        [$owner, $tenant] = $this->createWorkspace();
        $worker = $this->addMember($tenant, $this->roleByName($tenant, 'Исполнитель'));
        $storekeeper = $this->addMember($tenant, $this->roleByName($tenant, 'Кладовщик'));
        $accountant = $this->addMember($tenant, $this->roleByName($tenant, 'Бухгалтер'));

        foreach ([$worker, $storekeeper, $accountant] as $member) {
            $this->actAsMember($member, $tenant)->get('/operations')->assertForbidden();
            $this->actAsMember($member, $tenant)
                ->postJson('/operations', ['name' => 'Сверловка', 'unit' => 'изделие', 'price' => 1])
                ->assertForbidden();
        }

        $this->assertSame(0, Operation::query()->where('is_system', false)->count());
    }

    public function test_operation_price_is_hidden_without_cost_rights(): void
    {
        [$owner, $tenant] = $this->createWorkspace();
        $member = $this->memberWithRole($tenant, ['operations.view' => 'all']);
        Operation::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Сварка', 'unit' => 'см', 'price' => 9900]);

        $item = $this->actAsMember($member, $tenant)->getJson('/operations')->assertOk()->json('data.0');

        $this->assertSame('Сварка', $item['name']);
        $this->assertArrayNotHasKey('price', $item);

        // The screen hides the nomenclature editing together with the prices.
        $this->actAsMember($member, $tenant)->get('/operations')->assertDontSee('Добавить операцию');

        // The owner sees the prices.
        $item = $this->actAsMember($owner, $tenant)->getJson('/operations')->assertOk()->json('data.0');
        $this->assertSame(9900, $item['price']);
    }

    /** The center and the norm in the JSON (stage 10): the plan of the time — not a finance field. */
    public function test_operation_json_exposes_the_center_and_the_norm(): void
    {
        [$owner, $tenant] = $this->createWorkspace();
        $center = WorkCenter::query()->create(['tenant_id' => $tenant->id, 'name' => 'Лазер']);

        Operation::factory()->create([
            'tenant_id' => $tenant->id,
            'name' => 'Резка',
            'work_center_id' => $center->id,
            'minutes_per_unit' => 0.05,
        ]);
        // The operation without a center: the nulls go into the payload too.
        Operation::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Работа вручную']);

        $items = collect($this->actAsMember($owner, $tenant)->getJson('/operations')->assertOk()->json('data'))
            ->keyBy('name');

        $cut = $items['Резка'];

        $this->assertSame($center->id, $cut['work_center_id']);
        $this->assertSame('Лазер', $cut['work_center_name']);
        $this->assertSame(0.05, $cut['minutes_per_unit']);

        // The naked operation: no center, no norm.
        $manual = $items['Работа вручную'];

        $this->assertNull($manual['work_center_id']);
        $this->assertNull($manual['minutes_per_unit']);
        $this->assertArrayNotHasKey('work_center_name', $manual);
    }
}
