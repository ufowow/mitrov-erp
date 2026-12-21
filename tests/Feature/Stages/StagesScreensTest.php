<?php

namespace Tests\Feature\Stages;

use App\Models\Membership;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderStage;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesOrders;
use Tests\Concerns\CreatesStages;
use Tests\Concerns\CreatesWorkspace;
use Tests\TestCase;

/**
 * The screens of the stages (stage 10, design §6, criteria 10 and 11): the
 * board by the work centers, «Мои задания», the production block of the
 * order card. The buttons follow the rights of the viewer — the same gates
 * the actions check.
 */
class StagesScreensTest extends TestCase
{
    use CreatesOrders, CreatesStages, CreatesWorkspace, RefreshDatabase;

    /** Criterion 10: the columns are the centers, the cards are the stages. */
    public function test_the_board_shows_the_columns_of_the_centers(): void
    {
        [$owner, $tenant] = $this->createWorkspace();
        [$order, , $weld] = $this->routedOrder($owner, $tenant);

        $this->actAsMember($owner, $tenant)
            ->get('/stages')
            ->assertOk()
            ->assertSee('Этапы по участкам')
            ->assertSee('Сварка')
            ->assertSee('Покраска')
            ->assertSee($order->number)
            ->assertSee('Ожидает')
            // The owner is allowed everything: the take and the manage buttons.
            ->assertSee('Взять')
            ->assertSee('Пропустить')
            ->assertSee('Назначить')
            ->assertSee('план 60 мин')
            ->assertSee(route('orders.show', $order->id), false);

        $this->assertSame('Сварка', $weld->name);
    }

    /** The 'own' scope (D6): the executor sees the work of his center only. */
    public function test_the_executor_sees_only_the_stages_of_his_center(): void
    {
        [$owner, $tenant] = $this->createWorkspace();
        [, , $weld, $paint] = $this->routedOrder($owner, $tenant);

        $worker = $this->addMember($tenant, $this->roleByName($tenant, 'Исполнитель'));
        $this->attachCenterMember($weld->workCenter, $worker);
        // The foreign center is not empty — another executor works there: a
        // broken own-predicate (a center with any member) would still leak it.
        $other = $this->addMember($tenant, $this->roleByName($tenant, 'Исполнитель'));
        $this->attachCenterMember($paint->workCenter, $other);

        $this->actAsMember($worker, $tenant)
            ->get('/stages')
            ->assertOk()
            ->assertSee('Сварка')
            ->assertSee('Взять')
            // The foreign center: no card, and no manage buttons anywhere.
            ->assertDontSee('Покраска')
            ->assertDontSee('Пропустить')
            ->assertDontSee('Назначить');
    }

    /** The storekeeper watches everything but manages nothing. */
    public function test_the_storekeeper_sees_every_stage_without_the_action_buttons(): void
    {
        [$owner, $tenant] = $this->createWorkspace();
        [, , , $paint] = $this->routedOrder($owner, $tenant);

        $storekeeper = $this->addMember($tenant, $this->roleByName($tenant, 'Кладовщик'));

        $this->actAsMember($storekeeper, $tenant)
            ->get('/stages')
            ->assertOk()
            ->assertSee('Сварка')
            ->assertSee('Покраска')
            ->assertDontSee('Взять')
            ->assertDontSee('Старт')
            ->assertDontSee('Пропустить')
            ->assertDontSee('Назначить');
    }

    /** The Менеджер preset: the manage and assign buttons, no take of them. */
    public function test_the_manager_sees_the_manage_buttons_only(): void
    {
        [$owner, $tenant] = $this->createWorkspace();
        [, , $weld] = $this->routedOrder($owner, $tenant);

        $manager = $this->addMember($tenant, $this->roleByName($tenant, 'Менеджер'));

        $this->actAsMember($manager, $tenant)
            ->get('/stages')
            ->assertOk()
            ->assertSee('Пропустить')
            ->assertSee('Назначить')
            // The preset has no stages.take and no stages.complete.
            ->assertDontSee('Взять')
            ->assertDontSee('Завершить');
    }

    /** The forms of the board: take and complete work from the screen. */
    public function test_the_board_forms_take_and_complete_the_stage(): void
    {
        [$owner, $tenant] = $this->createWorkspace();
        [, , $weld] = $this->routedOrder($owner, $tenant);

        $this->actAsMember($owner, $tenant)
            ->post("/stages/{$weld->id}/take")
            ->assertRedirect(route('stages.index'))
            ->assertSessionHas('success');

        $this->assertSame(OrderStage::STATUS_IN_PROGRESS, $weld->fresh()->status);

        // The completion closes the stage: it leaves the column into «Закрытые».
        $this->actAsMember($owner, $tenant)
            ->followingRedirects()
            ->post("/stages/{$weld->id}/complete")
            ->assertOk()
            ->assertSee('закрытый этап')
            ->assertSee('Вернуть');
    }

    /** The strict error of the action comes back to the board as a flash. */
    public function test_the_strict_error_is_shown_on_the_board(): void
    {
        [$owner, $tenant] = $this->createWorkspace();
        [, , $weld, $paint] = $this->routedOrder($owner, $tenant);

        // A viewer without stages.manage: the strict order applies to him.
        $worker = $this->addMember($tenant, $this->roleByName($tenant, 'Исполнитель'));
        $this->attachCenterMember($weld->workCenter, $worker);
        $this->attachCenterMember($paint->workCenter, $worker);

        $actor = $this->actAsMember($worker, $tenant);

        $actor->post("/stages/{$weld->id}/start")->assertRedirect(route('stages.index'));

        // The painting waits for the welding: the error — again on the board
        // (the form sends the viewer from the board, the referer decides).
        $actor->post("/stages/{$paint->id}/start", [], ['referer' => route('stages.index')])
            ->assertRedirect(route('stages.index'))
            ->assertSessionHasErrors('stage');

        $actor->followingRedirects()
            ->post("/stages/{$paint->id}/start", [], ['referer' => route('stages.index')])
            ->assertOk()
            ->assertSee('Сначала завершите этап «Сварка»');
    }

    /** The assignment from the board (design §5) and the ?mine=1 filter. */
    public function test_the_mine_filter_shows_the_own_work_of_the_all_scope(): void
    {
        [$owner, $tenant] = $this->createWorkspace();
        [, , $weld] = $this->routedOrder($owner, $tenant);

        $manager = $this->addMember($tenant, $this->roleByName($tenant, 'Менеджер'));
        $membership = Membership::query()->where('user_id', $manager->id)->sole();

        $this->actAsMember($owner, $tenant)
            ->post("/stages/{$weld->id}/assign", ['assignee_id' => $membership->id])
            ->assertRedirect(route('stages.index'));

        $actor = $this->actAsMember($manager, $tenant);

        // Without the filter the 'all' scope shows both stages...
        $actor->get('/stages')->assertOk()->assertSee('Покраска');

        // ...and with it — the assignment only.
        $actor->get('/stages?mine=1')
            ->assertOk()
            ->assertSee('Сварка')
            ->assertDontSee('Покраска');
    }

    /** Criterion 11: the assigned ones and the free ones in the routing order. */
    public function test_my_lists_the_assigned_and_the_free_stages_of_my_centers(): void
    {
        [$owner, $tenant] = $this->createWorkspace();
        [$order, , $weld, $paint] = $this->routedOrder($owner, $tenant);

        $worker = $this->addMember($tenant, $this->roleByName($tenant, 'Исполнитель'));
        $this->attachCenterMember($weld->workCenter, $worker);
        $this->attachCenterMember($paint->workCenter, $worker);
        $membership = Membership::query()->where('user_id', $worker->id)->sole();

        // The painting is assigned to the worker by hand: it is his work even
        // though the welding is not closed yet.
        $this->actAsMember($owner, $tenant)
            ->post("/stages/{$paint->id}/assign", ['assignee_id' => $membership->id])
            ->assertRedirect(route('stages.index'));

        $actor = $this->actAsMember($worker, $tenant);

        $actor->get('/stages/my')
            ->assertOk()
            ->assertSee($order->number)
            ->assertSee('Сварка')
            ->assertSee('Покраска');

        // The welding done — the assignment of the painting stays the work
        // of the worker on the screen.
        $actor->post("/stages/{$weld->id}/take")->assertRedirect();
        $actor->post("/stages/{$weld->id}/complete")->assertRedirect();

        $this->assertSame(OrderStage::STATUS_DONE, $weld->fresh()->status);
        $this->assertSame('in_progress', $order->fresh()->status->key);

        $actor->get('/stages/my')
            ->assertOk()
            ->assertSee('Покраска')
            // The closed stage left the list: it lives in the order card.
            ->assertDontSee('Сварка');
    }

    /** Criterion 11 strict: a free stage without the closed previous is not offered. */
    public function test_my_hides_the_free_stage_until_the_previous_is_closed(): void
    {
        [$owner, $tenant] = $this->createWorkspace();
        [, , $weld, $paint] = $this->routedOrder($owner, $tenant);

        $worker = $this->addMember($tenant, $this->roleByName($tenant, 'Исполнитель'));
        $this->attachCenterMember($weld->workCenter, $worker);
        $this->attachCenterMember($paint->workCenter, $worker);

        $actor = $this->actAsMember($worker, $tenant);

        // The welding is first in the routing order — offered...
        $actor->get('/stages/my')
            ->assertOk()
            ->assertSee('Сварка')
            // ...the painting waits for it (criterion 11).
            ->assertDontSee('Покраска');

        // Taken but not closed — the painting is still hidden.
        $actor->post("/stages/{$weld->id}/take")->assertRedirect();

        $actor->get('/stages/my')->assertOk()->assertDontSee('Покраска');

        // Closed — the painting is the free work of the center: it appears.
        $actor->post("/stages/{$weld->id}/complete")->assertRedirect();

        $actor->get('/stages/my')->assertOk()->assertSee('Покраска');
    }

    /** The production block of the order card (design §6): the chains of the positions. */
    public function test_the_order_card_shows_the_production_block(): void
    {
        [$owner, $tenant] = $this->createWorkspace();
        [$order, , $weld, $paint] = $this->routedOrder($owner, $tenant);

        $this->actAsMember($owner, $tenant)
            ->get("/orders/{$order->id}")
            ->assertOk()
            ->assertSee('Производство')
            ->assertSee('Позиция')
            ->assertSee('Стол × 1')
            ->assertSee('план 60 мин')
            ->assertSee('план 20 мин')
            ->assertSee('Ожидает')
            ->assertSee('Взять');

        // The chain follows the routing order of the position (§2).
        $this->actAsMember($owner, $tenant)
            ->get("/orders/{$order->id}")
            ->assertOk()
            ->assertSeeInOrder(['план 60 мин', 'план 20 мин']);
    }

    /** The warning of the stages without a norm (design §4). */
    public function test_the_card_warns_about_the_stage_without_a_norm(): void
    {
        [$owner, $tenant] = $this->createWorkspace();
        [$order, , $weld] = $this->routedOrder($owner, $tenant);

        $weld->update(['planned_minutes' => 0]);

        $this->actAsMember($owner, $tenant)
            ->get("/orders/{$order->id}")
            ->assertOk()
            ->assertSee('не задана норма времени');

        // Without the normless stages the warning is not there.
        $weld->update(['planned_minutes' => 60]);

        $this->actAsMember($owner, $tenant)
            ->get("/orders/{$order->id}")
            ->assertOk()
            ->assertDontSee('не задана норма времени');
    }

    /** The warning lives on the open orders only — like on «Цехе» (design §4). */
    public function test_the_card_hides_the_norm_warning_on_the_closed_order(): void
    {
        [$owner, $tenant] = $this->createWorkspace();
        [$order, , $weld] = $this->routedOrder($owner, $tenant);

        $weld->update(['planned_minutes' => 0]);

        // The shipped order: the work is over, the norm has no point anymore.
        $shipped = $tenant->orderStatuses()->where('key', 'shipped')->firstOrFail();
        $order->update(['status_id' => $shipped->id]);

        $this->actAsMember($owner, $tenant)
            ->get("/orders/{$order->id}")
            ->assertOk()
            ->assertSee('Производство')
            ->assertDontSee('не задана норма времени');
    }

    /** The closed stage takes nobody: the assign form hides itself (design §5). */
    public function test_the_closed_stage_hides_the_assign_form(): void
    {
        [$owner, $tenant] = $this->createWorkspace();
        $welding = $this->operation($tenant, $this->center($tenant, 'Сварка'), 'Сварка каркаса', 30);
        $product = $this->product($tenant, [[$welding, 2]]);
        $order = $this->createOrder($owner, $tenant, [['product_id' => $product->id, 'qty' => 1]]);
        $weld = $order->items()->sole()->stages()->sole();

        $actor = $this->actAsMember($owner, $tenant);
        $actor->post("/stages/{$weld->id}/take")->assertRedirect();

        // The open stage offers the assignment...
        $actor->get('/stages')->assertOk()->assertSee('Назначить');

        // ...the closed one does not: the «stage.assigned» about a closed
        // work would be noise.
        $actor->post("/stages/{$weld->id}/complete")->assertRedirect();

        $actor->get('/stages')->assertOk()->assertDontSee('Назначить');
    }

    /** The production block follows the stages.view right. */
    public function test_the_production_block_needs_the_stages_view_right(): void
    {
        [$owner, $tenant] = $this->createWorkspace();
        [$order] = $this->routedOrder($owner, $tenant);

        $observer = $this->memberWithRole($tenant, ['orders.view' => 'all']);

        $this->actAsMember($observer, $tenant)
            ->get("/orders/{$order->id}")
            ->assertOk()
            ->assertDontSee('Производство');
    }

    /** The screens need the viewing right — 403 without it. */
    public function test_the_stage_screens_need_the_stages_view_right(): void
    {
        [$owner, $tenant] = $this->createWorkspace();
        $this->routedOrder($owner, $tenant);

        $member = $this->memberWithRole($tenant, ['orders.view' => 'all']);

        $this->actAsMember($member, $tenant)->get('/stages')->assertForbidden();
        $this->actAsMember($member, $tenant)->get('/stages/my')->assertForbidden();
    }

    /** A workspace without centers: the empty board, no error (self-review 5). */
    public function test_a_workspace_without_centers_shows_the_empty_board(): void
    {
        [$owner, $tenant] = $this->createWorkspace();

        $this->actAsMember($owner, $tenant)
            ->get('/stages')
            ->assertOk()
            ->assertSee('Участков пока нет')
            ->assertDontSee('Взять');

        $this->actAsMember($owner, $tenant)
            ->get('/stages/my')
            ->assertOk()
            ->assertSee('Этапов для вас пока нет');
    }

    /**
     * The order with two routed stages (60 min of welding, 20 min of
     * painting) and a material for the write-off — like the lifecycle
     * fixture, with the traits of the generation tests.
     *
     * @return array{0: Order, 1: OrderItem, 2: OrderStage, 3: OrderStage}
     */
    protected function routedOrder(User $owner, Tenant $tenant): array
    {
        $welding = $this->operation($tenant, $this->center($tenant, 'Сварка'), 'Сварка каркаса', 30);
        $painting = $this->operation($tenant, $this->center($tenant, 'Покраска'), 'Порошковая покраска', 20);

        $product = $this->product($tenant, [[$welding, 2], [$painting, 1]]);

        $order = $this->createOrder($owner, $tenant, [['product_id' => $product->id, 'qty' => 1]]);
        $item = $order->items()->sole();
        $stages = $item->stages()->ordered()->get()->keyBy('name');

        return [$order, $item, $stages['Сварка'], $stages['Покраска']];
    }
}
