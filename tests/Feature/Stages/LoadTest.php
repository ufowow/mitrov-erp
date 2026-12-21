<?php

namespace Tests\Feature\Stages;

use App\Models\Notification;
use App\Models\OrderStage;
use App\Models\Product;
use App\Models\Tenant;
use App\Models\User;
use App\Models\WorkCenter;
use App\Services\WorkCenterLoadService;
use App\Support\TenantSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Tests\Concerns\CreatesOrders;
use Tests\Concerns\CreatesStages;
use Tests\Concerns\CreatesWorkspace;
use Tests\TestCase;

/**
 * The load of the work centers (stage 10, design §4, criterion 7): the
 * example of the spec (Сварка 2 × 8 h, horizon 5 — 4 080 minutes is 85 %,
 * the queue clears on the 5th working day), the thresholds and the overload
 * event once a day, the external stages and the flags of the statuses, the
 * cache of a minute, the workshop screen and the settings.
 */
class LoadTest extends TestCase
{
    use CreatesOrders, CreatesStages, CreatesWorkspace, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Monday: the five working days of the example end on Friday, and
        // the queue date is stable regardless of the day of the run.
        $this->travelTo(Carbon::parse('2026-12-14 10:00'));
    }

    /** Criterion 7, the example §4.4: 960 min/day × 5 = 4 800, 4 080 → 85 %. */
    public function test_the_example_of_the_design_shows_85_percent_and_the_queue_on_the_fifth_day(): void
    {
        [$owner, $tenant, $weld] = $this->exampleShop();

        $center = $this->load($tenant)->first();

        $this->assertSame('Сварка', $center['name']);
        $this->assertSame(2, $center['workers_count']);
        $this->assertSame(960, $center['daily_capacity_minutes']);
        $this->assertSame(4080, $center['remaining_minutes']);
        // 4 080 / 4 800 (the capacity of the horizon) = 85 % — orange.
        $this->assertSame(85, $center['load_percent']);
        $this->assertSame('warning', $center['level']);
        // ceil(4 080 / 960) = 5 working days: Mon 14 → Fri 18 December.
        $this->assertSame('2026-12-18', $center['queue_until']);
    }

    /** The thresholds (spec §4.2): green below 70, orange to 100, red above. */
    public function test_the_thresholds_color_the_levels(): void
    {
        [$owner, $tenant] = $this->createWorkspace();

        // 1 worker × 8 h: 480 min a day, 2 400 on the horizon of 5 days.
        $weld = $this->center($tenant, 'Сварка');

        $this->stageOn($owner, $tenant, $weld, 1656, 'in_progress'); // 69 % — the reserve
        $this->assertSame('ok', $this->load($tenant)->first()['level']);

        $this->stageOn($owner, $tenant, $weld, 480, 'in_progress'); // 89 % — nearly full
        $this->assertSame('warning', $this->reload($tenant)->first()['level']);

        $this->stageOn($owner, $tenant, $weld, 264, 'in_progress'); // 2 400 / 2 400 — the border is orange yet
        $this->assertSame('warning', $this->reload($tenant)->first()['level']);

        $this->stageOn($owner, $tenant, $weld, 24, 'in_progress'); // 2 424 / 2 400 = 101 % — the overload
        $this->assertSame('danger', $this->reload($tenant)->first()['level']);
    }

    /** The queue date skips the non-working days over the week borders. */
    public function test_the_queue_date_skips_the_weekend_of_the_center(): void
    {
        [$owner, $tenant] = $this->createWorkspace();

        // Friday: three working days of a five-day week end on Tuesday.
        $this->travelTo(Carbon::parse('2026-12-18 10:00'));

        $weld = $this->center($tenant, 'Сварка');
        $this->stageOn($owner, $tenant, $weld, 1440, 'in_progress'); // ceil(1440 / 480) = 3

        $this->assertSame('2026-12-22', $this->load($tenant)->first()['queue_until']);

        // A seven-day center counts the weekend: the same work ends on Sunday.
        $weld->update(['working_days' => [1, 2, 3, 4, 5, 6, 7]]);

        $this->assertSame('2026-12-20', $this->reload($tenant)->first()['queue_until']);
    }

    /** The overload above 100 %: red and one message a day (design §4). */
    public function test_the_overload_sends_the_event_once_per_day(): void
    {
        [$owner, $tenant] = $this->createWorkspace();
        $owner->update(['telegram_chat_id' => '100']);

        $weld = $this->center($tenant, 'Сварка');
        $this->stageOn($owner, $tenant, $weld, 2424, 'in_progress'); // 2 424 / 2 400 = 101 %

        $center = $this->load($tenant)->first();

        $this->assertSame(101, $center['load_percent']);
        $this->assertSame('danger', $center['level']);

        $overloads = Notification::query()->where('event_code', 'workcenter.overload');

        $this->assertSame(1, $overloads->count());
        $this->assertSame('Сварка', $overloads->sole()->payload['name']);
        // The message speaks the human language: the horizon and the date
        // «19 декабря», not the ISO line (the review of T7).
        $this->assertSame(5, $overloads->sole()->payload['horizon']);
        $this->assertSame('21 декабря', $overloads->sole()->payload['queue_date']);

        // The recalculation of the same day (even after the minute of the
        // cache is out) stays quiet — one message per day (criterion 7).
        $this->travel(61)->seconds();
        $this->load($tenant);
        $this->assertSame(1, Notification::query()->where('event_code', 'workcenter.overload')->count());

        // Tomorrow the guard of the day is a new one: the message goes again.
        $this->travelTo(Carbon::parse('2026-12-15 10:00'));
        $this->load($tenant);
        $this->assertSame(2, Notification::query()->where('event_code', 'workcenter.overload')->count());
    }

    /** The external stages belong to the contractor — not to our capacity. */
    public function test_the_external_stages_do_not_count(): void
    {
        [$owner, $tenant] = $this->exampleShop();

        // The same center with a huge foreign stage (its own order: the
        // center and the position must not repeat): the minutes are filtered
        // out on the SQL level, the load stays 85 %.
        $foreign = $this->stageOn($owner, $tenant, $this->centerOf($tenant, 'Сварка'), 40000, 'in_progress');
        $foreign->update(['is_external' => true]);

        $center = $this->load($tenant)->first();

        $this->assertSame(4080, $center['remaining_minutes']);
        $this->assertSame(85, $center['load_percent']);
    }

    /** The queued order («Новый», in_queue) extends the queue, not the load. */
    public function test_the_queued_order_extends_the_queue_without_the_load(): void
    {
        [$owner, $tenant] = $this->exampleShop();

        // A fresh order: its stage adds to the queue of the center, not to
        // the load — the statuses of the queue carry no counts_for_load.
        $this->stageOn($owner, $tenant, $this->centerOf($tenant, 'Сварка'), 480, 'new');

        $center = $this->load($tenant)->first();

        // The load is untouched: 4 080 / 4 800 = 85 %.
        $this->assertSame(4080, $center['remaining_minutes']);
        $this->assertSame(85, $center['load_percent']);

        // The queue counts it: 4 080 + 480 = 4 560, ceil / 960 = 5 — still
        // the fifth day, one more order would push it over.
        $this->assertSame('2026-12-18', $center['queue_until']);

        // A center with the queued work only: free of the load, but the
        // queue date is there (ceil(120 / 480) = 1 — today).
        $paint = $this->center($tenant, 'Покраска');
        $this->stageOn($owner, $tenant, $paint, 120, 'new');

        $paintPayload = $this->reload($tenant)->last();

        $this->assertSame(0, $paintPayload['remaining_minutes']);
        $this->assertSame(0, $paintPayload['load_percent']);
        $this->assertSame('2026-12-14', $paintPayload['queue_until']);
    }

    /** The orders of the statuses without the flags give neither load nor queue. */
    public function test_the_status_without_the_flags_gives_no_minutes(): void
    {
        [$owner, $tenant] = $this->createWorkspace();

        $weld = $this->center($tenant, 'Сварка');
        $paused = $tenant->orderStatuses()->create([
            'key' => 'paused', 'name' => 'Пауза', 'color' => '#999999', 'position' => 9,
        ]);

        $this->stageOn($owner, $tenant, $weld, 5000, $paused->getKey());

        $center = $this->load($tenant)->first();

        $this->assertSame(0, $center['remaining_minutes']);
        $this->assertSame(0, $center['load_percent']);
        $this->assertNull($center['queue_until']);
        // The status is neither the load nor the queue: the center is free
        // and the stage does not reach the queue list (the review of T7).
        $this->assertSame(0, $center['stages_count']);
        $this->assertCount(0, $center['stages']);
    }

    /** The zero capacity («Мощность не задана»): no division by zero. */
    public function test_the_center_without_capacity_shows_no_load(): void
    {
        [$owner, $tenant] = $this->createWorkspace();

        $weld = $this->center($tenant, 'Сварка');
        $weld->update(['workers_count' => 0, 'hours_per_day' => 0]);

        $this->stageOn($owner, $tenant, $weld, 4080, 'in_progress');

        $center = $this->load($tenant)->first();

        $this->assertSame(0, $center['daily_capacity_minutes']);
        $this->assertSame(4080, $center['remaining_minutes']);
        $this->assertNull($center['load_percent']);
        $this->assertNull($center['level']);
        $this->assertNull($center['queue_until']);
    }

    /** The cache of a minute (spec §4.3): the recalculation is not immediate. */
    public function test_the_calculation_is_cached_for_a_minute(): void
    {
        [$owner, $tenant] = $this->exampleShop();

        $this->assertSame(85, $this->load($tenant)->first()['load_percent']);

        // New work arrives: the minute of the cache keeps the old picture.
        $this->stageOn($owner, $tenant, $this->centerOf($tenant, 'Сварка'), 480, 'in_progress');
        $this->assertSame(85, $this->load($tenant)->first()['load_percent']);

        // After the minute: 4 560 / 4 800 = 95 %.
        $this->travel(61)->seconds();
        $this->assertSame(95, $this->load($tenant)->first()['load_percent']);
    }

    /** The workspaces do not see each other — neither the data, nor the cache. */
    public function test_the_workspaces_are_isolated(): void
    {
        [$ownerA, $tenantA] = $this->createWorkspace();
        [$ownerB, $tenantB] = $this->createWorkspace();

        $weldA = $this->center($tenantA, 'Сварка');
        $this->stageOn($ownerA, $tenantA, $weldA, 4080, 'in_progress');

        // The same name and the same horizon: only the tenant id differs in
        // the cache key — B starts from its own (empty) picture. The context
        // follows the workspace of the direct model access.
        $weldB = $this->center($tenantB, 'Сварка');
        $this->setTenantContext($ownerB, $tenantB);
        $this->stageOn($ownerB, $tenantB, $weldB, 480, 'in_progress');

        // The calculation follows the context like every workspace query:
        // A sees its minutes, B — its own.
        $this->setTenantContext($ownerA, $tenantA);
        $this->assertSame(4080, $this->load($tenantA)->first()['remaining_minutes']);

        $this->setTenantContext($ownerB, $tenantB);
        $this->assertSame(480, $this->load($tenantB)->first()['remaining_minutes']);
    }

    /** The horizon of the settings widens the capacity (settings → service). */
    public function test_the_horizon_setting_feeds_the_calculation(): void
    {
        [$owner, $tenant] = $this->exampleShop();

        $tenant->update(['settings' => ['stages.load_horizon_days' => 10]]);

        // 4 080 / (960 × 10) = 43 %, and the cache key follows the horizon.
        $this->assertSame(43, $this->load($tenant)->first()['load_percent']);
    }

    /** The workshop screen: the cards of the centers and the rights. */
    public function test_the_workshop_screen_shows_the_cards(): void
    {
        [$owner, $tenant] = $this->exampleShop();

        $this->actAsMember($owner, $tenant)
            ->get('/workshop')
            ->assertOk()
            ->assertSee('Загрузка участков')
            ->assertSee('Сварка')
            ->assertSee('85 %')
            ->assertSee('Очередь до 18.12')
            ->assertSee('Остаток: 68 ч')
            ->assertSee('bg-status-warning', false)
            // The way to the shop floor work (design §6).
            ->assertSee(route('stages.index'), false);

        // The «Менеджер» of the preset holds capacity.view, the «Исполнитель»
        // does not — the screen is for the planners.
        $manager = $this->addMember($tenant, $this->roleByName($tenant, 'Менеджер'));
        $this->actAsMember($manager, $tenant)->get('/workshop')->assertOk();

        $worker = $this->addMember($tenant, $this->roleByName($tenant, 'Исполнитель'));
        $this->actAsMember($worker, $tenant)->get('/workshop')->assertForbidden();

        // The point of the navigation sits next to «Производство».
        $this->actAsMember($owner, $tenant)->get('/orders')->assertOk()
            ->assertSee('href="'.route('workshop.index').'"', false);
    }

    /** The empty center is free, the loaded one is not. */
    public function test_the_workshop_screen_marks_the_free_center(): void
    {
        [$owner, $tenant] = $this->createWorkspace();

        $this->center($tenant, 'Покраска');
        $weld = $this->center($tenant, 'Сварка');
        $weld->update(['workers_count' => 2]);
        $this->stageOn($owner, $tenant, $weld, 4080, 'in_progress');

        $this->actAsMember($owner, $tenant)
            ->get('/workshop')
            ->assertOk()
            ->assertSee('Свободен')
            ->assertSee('85 %');
    }

    /**
     * The queue of the stages of a center on the screen (spec addendum
     * §5.2) and the warning of the stages without the norm (§4.3) — the
     * review of T7: zero minutes load nothing but cry for the norm.
     */
    public function test_the_workshop_screen_lists_the_stages_and_the_missing_norms(): void
    {
        [$owner, $tenant] = $this->exampleShop();

        // The stage without the norm: not into the load, but into the
        // warning counter (the criterion of the norm, §10.8).
        $paint = $this->center($tenant, 'Покраска');
        $zero = $this->stageOn($owner, $tenant, $paint, 0, 'in_progress');

        $page = $this->actAsMember($owner, $tenant)->get('/workshop')->assertOk();

        // The counter of the missing norms over the cards (the stage is one).
        $page->assertSee('У 1 этапа не задана норма времени');

        // The queue of the center: the orders behind the minutes.
        $page->assertSee('открытый этап')
            ->assertSee('план 0 мин')
            ->assertSee('Заказ '.$zero->order->number);

        // The load is untouched by the zero stage: 4 080 / 4 800 = 85 %.
        $this->assertSame(0, $this->reload($tenant)->last()['remaining_minutes']);
        $this->assertSame(85, $this->reload($tenant)->firstWhere('name', 'Сварка')['load_percent']);
    }

    /** The zero capacity is announced on the screen, not crashed on. */
    public function test_the_workshop_screen_shows_the_missing_capacity(): void
    {
        [$owner, $tenant] = $this->createWorkspace();

        $weld = $this->center($tenant, 'Сварка');
        $weld->update(['workers_count' => 0, 'hours_per_day' => 0]);
        $this->stageOn($owner, $tenant, $weld, 4080, 'in_progress');

        $this->actAsMember($owner, $tenant)
            ->get('/workshop')
            ->assertOk()
            ->assertSee('Мощность не задана');
    }

    /** The settings of the production: the horizon and the strict order. */
    public function test_the_settings_store_the_horizon_and_the_strict_order(): void
    {
        [$owner, $tenant] = $this->createWorkspace();

        $this->actAsMember($owner, $tenant)
            ->patch('/settings/stages', ['load_horizon_days' => 12, 'strict_order' => 1])
            ->assertRedirect(route('settings.edit'))
            ->assertSessionHas('success');

        $tenant = $tenant->fresh();
        $settings = $tenant->settings;

        $this->assertSame(12, $settings['stages.load_horizon_days']);
        $this->assertTrue($settings['stages.strict_order']);
        $this->assertSame(12, app(TenantSettings::class)->loadHorizonDays($tenant));

        // The unchecked box stores the off: the default (on) is only for the
        // workspaces without the key (design §3).
        $this->actAsMember($owner, $tenant)
            ->patch('/settings/stages', ['load_horizon_days' => 3])
            ->assertRedirect(route('settings.edit'));

        $this->assertFalse($tenant->fresh()->settings['stages.strict_order']);
        $this->assertFalse(app(TenantSettings::class)->stagesStrictOrder($tenant->fresh()));

        // The bounds of the horizon (design §6): 1..30.
        $this->actAsMember($owner, $tenant)
            ->patch('/settings/stages', ['load_horizon_days' => 31])
            ->assertSessionHasErrors('load_horizon_days');
        $this->actAsMember($owner, $tenant)
            ->patch('/settings/stages', ['load_horizon_days' => 0])
            ->assertSessionHasErrors('load_horizon_days');

        // The block sits on the settings screen.
        $this->actAsMember($owner, $tenant)->get('/settings')->assertOk()
            ->assertSee('Производство')
            ->assertSee('Горизонт загрузки')
            ->assertSee('Строгий порядок этапов');
    }

    /** The settings of the production need settings.manage. */
    public function test_the_settings_of_the_production_need_the_right(): void
    {
        [$owner, $tenant] = $this->createWorkspace();
        $manager = $this->addMember($tenant, $this->roleByName($tenant, 'Менеджер'));

        $this->actAsMember($manager, $tenant)
            ->patch('/settings/stages', ['load_horizon_days' => 10])
            ->assertForbidden();
    }

    /**
     * The shop of the example §4.4: «Сварка» of two welders over 8 hours, the
     * five-day week, the order «В работе» with 4 080 planned minutes.
     *
     * @return array{0: User, 1: Tenant, 2: WorkCenter}
     */
    protected function exampleShop(): array
    {
        [$owner, $tenant] = $this->createWorkspace();

        $weld = $this->center($tenant, 'Сварка');
        $weld->update(['workers_count' => 2, 'hours_per_day' => 8]);

        $this->stageOn($owner, $tenant, $weld, 4080, 'in_progress');

        return [$owner, $tenant, $weld];
    }

    /**
     * The order with one stage of the center, put into the status by id or
     * by the preset key («in_progress» carries counts_for_load, «new» —
     * in_queue, the flags of the defaults).
     */
    protected function stageOn(User $user, Tenant $tenant, WorkCenter $center, int $minutes, int|string $status): OrderStage
    {
        $statusId = is_int($status)
            ? $status
            : $tenant->orderStatuses()->where('key', $status)->firstOrFail()->getKey();

        $order = $this->createOrder($user, $tenant, [
            ['product_id' => Product::factory()->create(['tenant_id' => $tenant->id])->id, 'qty' => 1],
        ]);

        $order->update(['status_id' => $statusId]);

        return OrderStage::factory()
            ->forItem($order->items()->sole())
            ->forCenter($center)
            ->create(['planned_minutes' => $minutes]);
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    protected function load(Tenant $tenant): Collection
    {
        return app(WorkCenterLoadService::class)->forTenant($tenant);
    }

    /**
     * The load after the minute of the cache is out — for the steps that
     * changed the data on the shop floor.
     *
     * @return Collection<int, array<string, mixed>>
     */
    protected function reload(Tenant $tenant): Collection
    {
        $this->travel(61)->seconds();

        return $this->load($tenant);
    }

    protected function centerOf(Tenant $tenant, string $name): WorkCenter
    {
        return $tenant->workCenters()->where('name', $name)->sole();
    }
}
