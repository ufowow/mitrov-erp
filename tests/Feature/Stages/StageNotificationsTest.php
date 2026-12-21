<?php

namespace Tests\Feature\Stages;

use App\Jobs\SendTelegramNotification;
use App\Models\Membership;
use App\Models\Notification;
use App\Models\NotificationPref;
use App\Models\Order;
use App\Models\OrderStage;
use App\Models\Product;
use App\Models\Tenant;
use App\Models\User;
use App\Services\NotificationPrefsService;
use App\Services\StageGenerationService;
use App\Services\Telegram\MessageRenderer;
use App\Services\Telegram\TelegramTransport;
use App\Support\NotificationEvents;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Concerns\CreatesOrders;
use Tests\Concerns\CreatesStages;
use Tests\Concerns\CreatesWorkspace;
use Tests\Support\FakeTelegramTransport;
use Tests\TestCase;

/**
 * The events of the stages (stage 10, design §7, criterion 9): the ready one
 * is announced to the members of its center, the assignment and the marks of
 * others — to the assignee, the reopen — to the members again. The worker is
 * launched by hand: the queued push is deferred to the commit
 * (`afterCommit`), and the test transaction never commits.
 */
class StageNotificationsTest extends TestCase
{
    use CreatesOrders, CreatesStages, CreatesWorkspace, RefreshDatabase;

    protected FakeTelegramTransport $transport;

    protected function setUp(): void
    {
        parent::setUp();

        // The clock is frozen in the quiet hours (see DomainEventsTest): the
        // instant rows stay «pending» until workOne() launches them by hand,
        // so the order of the messages does not depend on the wall clock.
        $this->travelTo(Carbon::parse('2026-12-15 01:30'));

        $this->transport = new FakeTelegramTransport;
        $this->app->instance(TelegramTransport::class, $this->transport);
    }

    private function workOne(int $id): void
    {
        (new SendTelegramNotification($id))->handle(
            $this->transport,
            app(MessageRenderer::class),
            app(NotificationPrefsService::class),
        );
    }

    /** Criterion 9: the ready stage is announced personally to the members of the center. */
    public function test_a_new_stage_is_announced_to_the_members_of_its_center(): void
    {
        [$owner, $tenant, $worker, $painter, $order, $weld, $paint] = $this->shop();

        $ready = Notification::query()->where('event_code', 'stage.ready')->get();

        // The first stage of the position is announced, the painting behind it
        // is not: the routing holds it closed.
        $this->assertSame(['Сварка'], $ready->pluck('payload.name')->all());
        $this->assertSame([$worker->id], $ready->pluck('user_id')->all());

        $row = $ready->sole();

        $this->assertSame('Сварка', $row->payload['name']);
        $this->assertSame('Сварка', $row->payload['center']);
        $this->assertSame((string) $order->number, $row->payload['number']);
        $this->assertSame(route('stages.my'), $row->payload['url']);

        // The instant event goes to the Telegram chat of the member (§15.7).
        $this->workOne($row->id);

        $text = $this->transport->to('300')[0] ?? '';

        $this->assertStringContainsString('Новый этап «Сварка» на участке «Сварка»', $text);
        $this->assertStringContainsString('Заказ №'.$order->number, $text);
        $this->assertStringContainsString('Открыть: '.route('stages.my'), $text);
    }

    /** The announcement follows the members of the center, not the workspace (design §7). */
    public function test_the_actor_of_the_center_reads_his_announcement_too(): void
    {
        [$owner, $tenant] = $this->createWorkspace();

        $weld = $this->center($tenant, 'Сварка');
        $owner->update(['telegram_chat_id' => '100']);
        $this->attachCenterMember($weld, $owner);

        $welding = $this->operation($tenant, $weld, 'Сварка каркаса', 30);
        $product = Product::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Стол', 'markup_percent' => 0]);
        $this->addOperationLine($product, $welding->id, 2, 0);

        $order = $this->createOrder($owner, $tenant, [['product_id' => $product->id, 'qty' => 1]]);

        // The one who created the order is a member of the center: he reads
        // the announcement like everyone on the center — the events of the
        // stages are not filtered by the actor (design §7).
        $this->assertSame([$owner->id], Notification::query()->where('event_code', 'stage.ready')->pluck('user_id')->all());
    }

    /** The closed stage announces the next one to the members of its center (design §7). */
    public function test_the_closed_stage_announces_the_next_one_to_its_center(): void
    {
        [$owner, $tenant, $worker, $painter, $order, $weld, $paint] = $this->shop();

        // The owner listens too — but he is not a member of the painting
        // center: the announcement is personal, not a broadcast.
        $owner->update(['telegram_chat_id' => '100']);

        $actor = $this->actAsMember($owner, $tenant);
        $actor->postJson("/stages/{$weld->id}/start")->assertOk();
        $actor->postJson("/stages/{$weld->id}/complete")->assertOk();

        $ready = Notification::query()->where('event_code', 'stage.ready')->orderBy('id')->get();

        // The welding (on the creation) and the painting (after the completion).
        $this->assertSame([$worker->id, $painter->id], $ready->pluck('user_id')->all());
        $this->assertSame('Покраска', $ready->last()->payload['name']);
        $this->assertSame(route('stages.my'), $ready->last()->payload['url']);
    }

    /** The recalculation does not repeat the announcements of the kept stages (design §7). */
    public function test_the_regeneration_does_not_repeat_the_announcements(): void
    {
        [$owner, $tenant, $worker, $painter, $order, $weld] = $this->shop();

        // The welding is on the shop floor: the recalculation keeps it, the
        // waiting painting is rebuilt behind it — the routing holds the new
        // stage closed, so it is not announced as ready.
        $this->actAsMember($owner, $tenant)->postJson("/stages/{$weld->id}/start")->assertOk();

        $this->setTenantContext($owner, $tenant);
        app(StageGenerationService::class)->regenerate($order->items()->sole());

        $ready = Notification::query()->where('event_code', 'stage.ready')->get();

        $this->assertSame([$worker->id], $ready->pluck('user_id')->all());
        $this->assertSame('Сварка', $ready->sole()->payload['name']);
    }

    /** The assignment is personal: the assignee learns about HIS stage (design §7). */
    public function test_the_assignment_notifies_the_assignee(): void
    {
        [$owner, $tenant, $worker, $painter, $order, $weld] = $this->shop();

        $membership = Membership::query()->where('user_id', $worker->id)->sole();

        $this->actAsMember($owner, $tenant)
            ->postJson("/stages/{$weld->id}/assign", ['assignee_id' => $membership->id])
            ->assertOk();

        $assigned = Notification::query()->where('event_code', 'stage.assigned')->sole();

        $this->assertSame($worker->id, $assigned->user_id);
        $this->assertSame('Сварка', $assigned->payload['name']);
        $this->assertSame(route('stages.my'), $assigned->payload['url']);

        $this->workOne($assigned->id);

        $text = $this->transport->to('300')[0] ?? '';

        $this->assertStringContainsString('Этап «Сварка» назначен вам', $text);
        $this->assertStringContainsString('Заказ №'.$order->number, $text);

        // The reassignment to the same person is not a new event (§15.2).
        $this->actAsMember($owner, $tenant)
            ->postJson("/stages/{$weld->id}/assign", ['assignee_id' => $membership->id])
            ->assertOk();

        $this->assertSame(1, Notification::query()->where('event_code', 'stage.assigned')->count());
    }

    /** The mark of another hands reaches the assignee, the own one stays quiet (design §7). */
    public function test_a_foreign_mark_reaches_the_assignee_and_the_own_one_is_silent(): void
    {
        [$owner, $tenant, $worker, $painter, $order, $weld] = $this->shop();

        $membership = Membership::query()->where('user_id', $worker->id)->sole();
        $this->actAsMember($owner, $tenant)
            ->postJson("/stages/{$weld->id}/assign", ['assignee_id' => $membership->id])
            ->assertOk();

        // The executor starts his stage himself — nothing to report.
        $this->actAsMember($worker, $tenant)->postJson("/stages/{$weld->id}/start")->assertOk();
        $this->assertSame(0, Notification::query()->where('event_code', 'stage.changed')->count());

        // The manager completes the stage of the executor: the assignee learns.
        $weld->update(['started_at' => now()->subMinutes(30)]);
        $this->actAsMember($owner, $tenant)->postJson("/stages/{$weld->id}/complete")->assertOk();

        $changed = Notification::query()->where('event_code', 'stage.changed')->sole();

        $this->assertSame($worker->id, $changed->user_id);
        $this->assertSame('завершён', $changed->payload['action']);
        $this->assertSame($owner->name, $changed->payload['actor']);
        $this->assertSame(route('orders.show', $order), $changed->payload['url']);

        $this->workOne($changed->id);

        $text = $this->transport->to('300')[0] ?? '';

        $this->assertStringContainsString('Этап «Сварка»: завершён', $text);
        $this->assertStringContainsString('Отметил: '.$owner->name, $text);
    }

    /** The reopen marks the members instead of a second «ready» (design §7). */
    public function test_the_reopen_marks_the_members_instead_of_a_new_ready(): void
    {
        [$owner, $tenant, $worker, $painter, $order, $weld] = $this->shop();

        $actor = $this->actAsMember($owner, $tenant);
        $actor->postJson("/stages/{$weld->id}/start")->assertOk();
        $actor->postJson("/stages/{$weld->id}/complete")->assertOk();

        // The completion opened the painting — that was the last announcement.
        $readyBefore = Notification::query()->where('event_code', 'stage.ready')->count();

        $actor->postJson("/stages/{$weld->id}/reopen")->assertOk();

        $changed = Notification::query()->where('event_code', 'stage.changed')->get();

        // The executor is taken off with the marks: the members of the center
        // are the ones who can take the stage back.
        $this->assertSame([$worker->id], $changed->pluck('user_id')->all());
        $this->assertSame('возвращён в ожидание', $changed->sole()->payload['action']);

        // The stage was announced once: the reopen is not a new «ready».
        $this->assertSame($readyBefore, Notification::query()->where('event_code', 'stage.ready')->count());
    }

    /** The second mark of the same kind is quiet for the day (§15.7 idempotency). */
    public function test_the_second_mark_of_the_same_kind_creates_no_row(): void
    {
        [$owner, $tenant, $worker, $painter, $order, $weld] = $this->shop();

        $membership = Membership::query()->where('user_id', $worker->id)->sole();
        $actor = $this->actAsMember($owner, $tenant);

        // The manager starts the stage of the executor: he learns about it.
        $actor->postJson("/stages/{$weld->id}/assign", ['assignee_id' => $membership->id])->assertOk();
        $actor->postJson("/stages/{$weld->id}/start")->assertOk();

        // The way back and into the work again: the same start of the same
        // stage on the same day — the key «stage.changed:{stage}:started:{date}»
        // stands already, the guard lets the mark through, the dedup does not.
        $actor->postJson("/stages/{$weld->id}/reopen")->assertOk();
        $actor->postJson("/stages/{$weld->id}/assign", ['assignee_id' => $membership->id])->assertOk();
        $actor->postJson("/stages/{$weld->id}/start")->assertOk();

        $this->assertSame(OrderStage::STATUS_IN_PROGRESS, $weld->fresh()->status);

        $changed = Notification::query()->where('event_code', 'stage.changed')->orderBy('id')->get();

        // Two rows only — the «начат» of the first start and the «возвращён
        // в ожидание» of the reopen; the second start repeats nothing.
        $this->assertSame(['начат', 'возвращён в ожидание'], $changed->pluck('payload.action')->all());
        $this->assertSame([$worker->id, $worker->id], $changed->pluck('user_id')->all());
    }

    /** The member of a center of another workspace reads nothing of ours (§15.2). */
    public function test_a_member_of_a_foreign_workspace_gets_no_stage_events(): void
    {
        [$owner, $tenant, $worker, $painter, $order, $weld] = $this->shop();

        // The other workspace with its own center; its member is attached to
        // OUR center — the pivot knows nothing of the tenants, the selection
        // of the recipients does.
        [$foreignOwner, $foreignTenant] = $this->createWorkspace();
        $foreignCenter = $this->center($foreignTenant, 'Сварка');
        $foreigner = $this->addMember($foreignTenant, $this->roleByName($foreignTenant, 'Исполнитель'));
        $foreigner->update(['telegram_chat_id' => '600']);
        $this->attachCenterMember($foreignCenter, $foreigner);
        $foreignMembership = Membership::query()->where('user_id', $foreigner->id)->sole();
        $weld->workCenter->memberships()->attach($foreignMembership->getKey());

        $actor = $this->actAsMember($owner, $tenant);

        // The announcement of the ready stage skips the stranger.
        $this->assertSame([$worker->id], Notification::query()->where('event_code', 'stage.ready')->pluck('user_id')->all());

        // The assignment takes a membership of the own workspace only.
        $actor->postJson("/stages/{$weld->id}/assign", ['assignee_id' => $foreignMembership->getKey()])->assertStatus(422);
        $this->assertSame(0, Notification::query()->where('event_code', 'stage.assigned')->count());

        // The marks reach the members of the center — the own ones only.
        $actor->postJson("/stages/{$weld->id}/start")->assertOk();
        $actor->postJson("/stages/{$weld->id}/reopen")->assertOk();

        $changed = Notification::query()->where('event_code', 'stage.changed')->get();

        $this->assertSame([$worker->id], $changed->pluck('user_id')->all());
        $this->assertSame('возвращён в ожидание', $changed->sole()->payload['action']);
    }

    /** The member without stages.take is not a recipient of the stage events (design §7). */
    public function test_a_member_without_the_take_right_gets_nothing(): void
    {
        [$owner, $tenant, $worker, $painter, $order, $weld] = $this->shop();

        // The observer sits on the center and sees the stages — but cannot
        // take them, so no stage event for him (§15.2: the right of the event).
        $observer = $this->memberWithRole($tenant, ['stages.view' => 'all']);
        $observer->update(['telegram_chat_id' => '500']);
        $this->attachCenterMember($weld->workCenter, $observer);

        $this->assertSame([$worker->id], Notification::query()->where('event_code', 'stage.ready')->pluck('user_id')->all());

        // The assignment to him stays silent for the same reason.
        $membership = Membership::query()->where('user_id', $observer->id)->sole();
        $this->actAsMember($owner, $tenant)
            ->postJson("/stages/{$weld->id}/assign", ['assignee_id' => $membership->id])
            ->assertOk();

        $this->assertSame(0, Notification::query()->where('event_code', 'stage.assigned')->count());
    }

    /** The subscription «off» silences the stage events for the member (§15.4). */
    public function test_the_member_with_the_mode_off_gets_nothing(): void
    {
        [$owner, $tenant, $worker, $painter, $order, $weld] = $this->shop();

        app(NotificationPrefsService::class)->set(
            $painter,
            $tenant,
            NotificationEvents::STAGE_READY,
            NotificationPref::MODE_OFF,
        );

        $actor = $this->actAsMember($owner, $tenant);
        $actor->postJson("/stages/{$weld->id}/start")->assertOk();
        $actor->postJson("/stages/{$weld->id}/complete")->assertOk();

        // The welding was announced on the creation, the painting stays quiet.
        $this->assertSame([$worker->id], Notification::query()->where('event_code', 'stage.ready')->pluck('user_id')->all());
    }

    /**
     * The shop of two centers and a member on each: the order of one position
     * routed Сварка → Покраска, the welding announced on the creation.
     *
     * @return array{0: User, 1: Tenant, 2: User, 3: User, 4: Order, 5: OrderStage, 6: OrderStage}
     */
    protected function shop(): array
    {
        [$owner, $tenant] = $this->createWorkspace();

        $weld = $this->center($tenant, 'Сварка');
        $paint = $this->center($tenant, 'Покраска');

        $worker = $this->addMember($tenant, $this->roleByName($tenant, 'Исполнитель'));
        $worker->update(['telegram_chat_id' => '300']);
        $this->attachCenterMember($weld, $worker);

        $painter = $this->addMember($tenant, $this->roleByName($tenant, 'Исполнитель'));
        $painter->update(['telegram_chat_id' => '400']);
        $this->attachCenterMember($paint, $painter);

        $welding = $this->operation($tenant, $weld, 'Сварка каркаса', 30);
        $painting = $this->operation($tenant, $paint, 'Порошковая покраска', 20);

        $product = Product::factory()->create([
            'tenant_id' => $tenant->id,
            'name' => 'Стол',
            'markup_percent' => 0,
        ]);
        $this->addOperationLine($product, $welding->id, 2, 0);
        $this->addOperationLine($product, $painting->id, 1, 1);

        $order = $this->createOrder($owner, $tenant, [['product_id' => $product->id, 'qty' => 1]]);
        $stages = $order->items()->sole()->stages()->ordered()->get()->keyBy('name');

        return [$owner, $tenant, $worker, $painter, $order, $stages['Сварка'], $stages['Покраска']];
    }
}
