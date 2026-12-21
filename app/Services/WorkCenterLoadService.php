<?php

namespace App\Services;

use App\Models\OrderStage;
use App\Models\Tenant;
use App\Models\WorkCenter;
use App\Support\NotificationEvents;
use App\Support\TenantSettings;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * The load of the workshop (stage 10, design §4, spec addendum §4): for every
 * active center — the open minutes, the load against the horizon and the date
 * the queue clears. The calculation is by request, cached for a minute; the
 * overload of a center (above 100 %) goes out once a day (design §4).
 */
class WorkCenterLoadService
{
    /** The cache of the calculation (spec §4.3): the recalculation is not more often than a minute. */
    protected const CACHE_SECONDS = 60;

    /** The day guard of the overload message: the date in the key decides, the hour covers the repeats. */
    protected const OVERLOAD_TTL_SECONDS = 3600;

    /** The thresholds (spec §4.2): below — the reserve, up to — nearly full, above — the overload. */
    public const THRESHOLD_WARNING = 70;

    public const THRESHOLD_OVERLOAD = 100;

    public function __construct(
        protected NotificationService $notifications,
        protected TenantSettings $settings,
    ) {}

    /**
     * The payload of every active center of the workspace. The plain arrays
     * go into the cache — no models inside (the serialization of the models
     * in the cache would drag the connections along).
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function forTenant(Tenant $tenant): Collection
    {
        $horizon = $this->settings->loadHorizonDays($tenant);

        return Cache::remember(
            "wc-load:{$tenant->id}:{$horizon}",
            self::CACHE_SECONDS,
            fn (): Collection => $this->calculate($tenant, $horizon),
        );
    }

    /**
     * The color of the load (spec §4.2): 'ok', 'warning', 'danger' — null
     * when the capacity is not set and there is nothing to compare against.
     */
    public static function levelOf(?int $percent): ?string
    {
        if ($percent === null) {
            return null;
        }

        return match (true) {
            $percent > self::THRESHOLD_OVERLOAD => 'danger',
            $percent >= self::THRESHOLD_WARNING => 'warning',
            default => 'ok',
        };
    }

    /**
     * The calculation itself: the centers of the workspace in the routing
     * order, the minutes and the queue dates over them.
     *
     * @return Collection<int, array<string, mixed>>
     */
    protected function calculate(Tenant $tenant, int $horizon): Collection
    {
        $centers = $tenant->workCenters()
            ->where('is_active', true)
            ->orderBy('position')
            ->orderBy('id')
            ->withCount('memberships')
            ->get();

        if ($centers->isEmpty()) {
            return Collection::make();
        }

        $minutes = $this->openMinutes($tenant, $centers->modelKeys());
        $today = $this->settings->now($tenant)->startOfDay();

        $payload = $centers
            ->map(function (WorkCenter $center) use ($minutes, $today, $horizon): array {
                $daily = $center->dailyCapacityMinutes();
                $remaining = $minutes['remaining'][$center->id] ?? 0;
                // The queued orders do not load the center yet, but they
                // stand in its queue (spec §4.1, «load with queue») — the
                // date of the queue is counted over them too.
                $queued = $remaining + ($minutes['queue'][$center->id] ?? 0);

                // The load against the horizon (spec §4.1): the capacity of
                // the horizon is the daily one times its working days. The
                // percent above 100 is shown as it is.
                $percent = $daily > 0 ? (int) round($remaining / ($daily * $horizon) * 100) : null;

                return [
                    'id' => $center->id,
                    'name' => $center->name,
                    'color' => $center->color,
                    'members_count' => (int) $center->memberships_count,
                    'workers_count' => (int) $center->workers_count,
                    'hours_per_day' => (float) $center->hours_per_day,
                    'working_days' => $center->workingDays(),
                    'days_label' => $center->daysLabel(),
                    'daily_capacity_minutes' => $daily,
                    'remaining_minutes' => $remaining,
                    // The work under the load only: the queued orders stand in
                    // the queue below, they do not make the center busy.
                    'stages_count' => $minutes['stages'][$center->id] ?? 0,
                    'load_percent' => $percent,
                    'level' => self::levelOf($percent),
                    'queue_until' => $daily > 0 && $queued > 0
                        ? $this->workingDayFrom($today, (int) ceil($queued / $daily), $center->workingDays())->toDateString()
                        : null,
                    // The stages behind the minutes (spec addendum §5.2): the
                    // queue of the center by the term of the order.
                    'stages' => $minutes['list'][$center->id] ?? [],
                ];
            })
            ->values();

        // The overload goes out on the fresh calculation only: the cached
        // read is the same minute as the previous one (design §4, once a day).
        $payload->each(function (array $center) use ($tenant, $today): void {
            if ($center['load_percent'] !== null && $center['load_percent'] > self::THRESHOLD_OVERLOAD) {
                $this->notifyOverload($tenant, $center, $today);
            }
        });

        return $payload;
    }

    /**
     * The open minutes of the centers (spec §4.1): the waiting and the
     * started stages of the orders. The external stages (the contractor) are
     * filtered out on the SQL level — the foreign capacity is not ours. The
     * minutes count only for the statuses with `counts_for_load`, the queued
     * ones (`in_queue`) add to the queue; the list keeps the stages behind
     * the minutes — the queue of the center on «Цех» (spec addendum §5.2).
     *
     * @param  list<int>  $centerIds
     * @return array{remaining: array<int, int>, queue: array<int, int>, stages: array<int, int>, list: array<int, list<array<string, mixed>>>}
     */
    protected function openMinutes(Tenant $tenant, array $centerIds): array
    {
        $stages = OrderStage::query()
            ->with(['order.status', 'item.product'])
            ->where('is_external', false)
            ->whereIn('status', [OrderStage::STATUS_WAITING, OrderStage::STATUS_IN_PROGRESS])
            ->whereIn('work_center_id', $centerIds)
            ->whereHas('order', fn (Builder $query) => $query->where('tenant_id', $tenant->id))
            ->get();

        $minutes = ['remaining' => [], 'queue' => [], 'stages' => [], 'list' => []];

        foreach ($stages as $stage) {
            $status = $stage->order?->status;

            if ($status === null) {
                continue;
            }

            $centerId = (int) $stage->work_center_id;
            $value = max(0, (int) $stage->planned_minutes);

            if ($status->counts_for_load) {
                $minutes['remaining'][$centerId] = ($minutes['remaining'][$centerId] ?? 0) + $value;
                $minutes['stages'][$centerId] = ($minutes['stages'][$centerId] ?? 0) + 1;
            } elseif ($status->in_queue) {
                $minutes['queue'][$centerId] = ($minutes['queue'][$centerId] ?? 0) + $value;
            } else {
                continue;
            }

            // The stage behind the minutes (spec addendum §5.2): the queue
            // of the center, sorted by the term of the order on return.
            $minutes['list'][$centerId][] = [
                'order_id' => $stage->order_id,
                'order_number' => (string) $stage->order?->number,
                'order_due_date' => $stage->order?->due_date?->toDateString(),
                'item_name' => $stage->item?->product?->name,
                'name' => $stage->name,
                'status' => $stage->status,
                'planned_minutes' => $value,
            ];
        }

        $lists = collect($minutes['list'])
            ->map(fn (array $stages): array => collect($stages)
                ->sortBy(fn (array $stage): string => $stage['order_due_date'] ?? '9999-12-31')
                ->values()
                ->all())
            ->all();

        $minutes['list'] = $lists;

        return $minutes;
    }

    /**
     * The date of the Nth working day of the center, counting from the given
     * one (spec §4.1): today is the first when it is a working one, the
     * non-working days are skipped — the week borders included.
     */
    protected function workingDayFrom(Carbon $from, int $days, array $workingDays): Carbon
    {
        $date = $from->copy();

        for ($left = max(1, $days); $left > 0;) {
            if (in_array((int) $date->isoWeekday(), $workingDays, true)) {
                $left--;
            }

            if ($left > 0) {
                $date->addDay();
            }
        }

        return $date;
    }

    /**
     * The overload of a center (design §4): one message a day — the cache
     * key keeps the repeated recalculations quiet, the dedup key of the
     * event is the second line of the idempotency (the cache is short-lived,
     * the rows of the notifications are not). The key goes down for the sent
     * message only: the attempt without recipients (nobody to tell) must not
     * burn the guard of the day.
     *
     * @param  array<string, mixed>  $center
     */
    protected function notifyOverload(Tenant $tenant, array $center, Carbon $today): void
    {
        $date = $today->toDateString();
        $key = 'wc-overload:'.$center['id'].':'.$date;

        if (Cache::has($key)) {
            return;
        }

        $created = $this->notifications->notify(
            $tenant,
            NotificationEvents::WORKCENTER_OVERLOAD,
            [
                'name' => (string) $center['name'],
                'percent' => (int) $center['load_percent'],
                'horizon' => $this->settings->loadHorizonDays($tenant),
                'queue_date' => $center['queue_until'] !== null
                    ? Carbon::parse($center['queue_until'])->translatedFormat('j F')
                    : '—',
            ],
            dedupKey: 'workcenter.overload:'.$center['id'].':'.$date,
            url: route('workshop.index'),
        );

        if ($created > 0) {
            Cache::put($key, true, self::OVERLOAD_TTL_SECONDS);
        }
    }
}
