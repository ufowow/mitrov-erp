<?php

namespace App\Services;

use App\Models\OrderItem;
use App\Models\OrderStage;
use App\Models\ProductLine;
use App\Models\WorkCenter;
use App\Support\AuditLogger;
use Illuminate\Support\Facades\DB;

/**
 * The stages of an order position (stage 10, design §2): the operation lines
 * of the plan snapshot with a work center are grouped by the center, the norm
 * of the line and the qty of the position give the planned minutes. The
 * snapshot rules: a tech card edited later never moves an accepted order —
 * the stages are rebuilt only by the recalculation (criterion 3).
 */
class StageGenerationService
{
    /** The stages started or closed: they survive the recalculation (design §2). */
    protected const KEPT = [
        OrderStage::STATUS_IN_PROGRESS,
        OrderStage::STATUS_DONE,
        OrderStage::STATUS_SKIPPED,
    ];

    public function __construct(protected AuditLogger $audit) {}

    /**
     * The stages of one position by the snapshot, not saved: `planned_minutes`
     * = Σ(qty of the line × the norm) × qty of the position, rounded once at
     * the end; the order of the stages follows the first line of a group.
     *
     * @return list<OrderStage>
     */
    public function forItem(OrderItem $item): array
    {
        return $this->resolve($item)['stages'];
    }

    /**
     * Recreates the stages of the position (design §2): a position without
     * started stages is rebuilt from the snapshot, the started one keeps its
     * stages and loses only the waiting ones (criterion 12).
     *
     * @return string `rebuilt` | `partial`
     */
    public function regenerate(OrderItem $item): string
    {
        $result = DB::transaction(function () use ($item): array {
            $existing = $item->stages()->get();
            $kept = $existing->filter(fn (OrderStage $stage) => in_array($stage->status, self::KEPT, true));
            $mode = $kept->isEmpty() ? 'rebuilt' : 'partial';

            // Only the waiting stages go: the history of the started ones stays.
            $waiting = $existing->filter(fn (OrderStage $stage) => ! in_array($stage->status, self::KEPT, true));
            $waiting->each->delete();

            $known = $kept->pluck('work_center_id')->filter()->map(fn (mixed $id) => (int) $id)->all();
            $created = [];

            $resolved = $this->resolve($item);

            foreach ($resolved['stages'] as $stage) {
                // The unique (order, item, work center): a center with a kept
                // stage of the position gets no second stage.
                if (in_array((int) $stage->work_center_id, $known, true)) {
                    continue;
                }

                $stage->save();

                $created[] = $stage;
            }

            return [
                'mode' => $mode,
                'created' => $created,
                'removed' => $waiting->count(),
                'skipped' => $resolved['skipped'],
            ];
        });

        // The workspaces without work centers generate nothing for the position
        // — no entry into the journal per every order (they see all as before).
        // A partial rebuild is always logged: it is an explicit recalculation
        // of a position with the stages already on the shop floor. The
        // skipped groups (the dangling centers of the snapshot) are logged
        // even when nothing else changed — the counter exists for that case.
        if ($result['mode'] === 'partial' || $result['created'] !== [] || $result['removed'] > 0 || $result['skipped'] > 0) {
            $this->audit->log('order.stages_regenerated', 'order', $item->order_id, [
                'item_id' => $item->id,
                'mode' => $result['mode'],
                'work_centers' => array_map(fn (OrderStage $stage) => $stage->name, $result['created']),
                'skipped_unknown_centers' => $result['skipped'],
            ]);
        }

        // The stages the position starts with (stage 10, design §7): the
        // members of the centers learn about the new work. Resolved lazily:
        // StageService works through OrderService, which already holds this
        // service — the constructor injection would be circular. The creation
        // of the order calls this inside its transaction — the announcements
        // wait for the commit there, like every notification (§15.7.1);
        // without one the callback runs at once.
        if ($result['created'] !== []) {
            $created = $result['created'];

            DB::afterCommit(function () use ($created): void {
                $lifecycle = app(StageService::class);

                foreach ($created as $stage) {
                    $lifecycle->notifyReady($stage);
                }
            });
        }

        return $result['mode'];
    }

    /**
     * The groups of the snapshot turned into the stages of the existing work
     * centers: a line without a center or without a norm gives nothing, a
     * center deleted after the acceptance is counted into `skipped` — its
     * group does not turn into a stage with a dangling id.
     *
     * @return array{stages: list<OrderStage>, skipped: int}
     */
    protected function resolve(OrderItem $item): array
    {
        $groups = $this->groups($item);

        if ($groups === []) {
            return ['stages' => [], 'skipped' => 0];
        }

        $centers = WorkCenter::query()->where('tenant_id', $this->tenantId($item))->get()->keyBy('id');

        $stages = [];
        $skipped = 0;

        foreach ($groups as $centerId => $group) {
            $center = $centers->get($centerId);

            if ($center === null) {
                $skipped++;

                continue;
            }

            $stages[] = new OrderStage([
                'order_id' => $item->order_id,
                'order_item_id' => $item->id,
                'work_center_id' => $centerId,
                'name' => $group['name'] !== '' ? $group['name'] : $center->name,
                'position' => $group['position'],
                'planned_minutes' => (int) round($group['minutes']),
            ]);
        }

        return ['stages' => $stages, 'skipped' => $skipped];
    }

    /**
     * The operation lines of the snapshot grouped by the work center of the
     * position (design §2). The numbers of the PostgreSQL jsonb come back as
     * strings and integers — everything goes through the float cast.
     *
     * @return array<int, array{position: int, minutes: float, name: string}>
     */
    protected function groups(OrderItem $item): array
    {
        $groups = [];

        foreach ($item->plan_lines ?? [] as $index => $line) {
            if (($line['line_type'] ?? '') !== ProductLine::TYPE_OPERATION) {
                continue;
            }

            $centerId = $line['work_center_id'] ?? null;
            $minutes = $line['minutes_per_unit'] ?? null;

            // A line without a center or without a norm gives no minutes, a
            // group with a single unnormalized line is not created at all.
            if ($centerId === null || $minutes === null) {
                continue;
            }

            // The position of the stage is the first line of its group.
            $groups[(int) $centerId] ??= [
                'position' => $index,
                'minutes' => 0.0,
                'name' => (string) ($line['work_center_name'] ?? ''),
            ];

            $groups[(int) $centerId]['minutes'] += (float) $line['qty'] * (float) $minutes * (float) $item->qty;
        }

        uasort($groups, fn (array $a, array $b): int => $a['position'] <=> $b['position']);

        return $groups;
    }

    /**
     * The workspace of the stage comes through the order (design §1): the
     * stages have no tenant of their own, like the tasks.
     */
    protected function tenantId(OrderItem $item): int
    {
        return (int) $item->order->tenant_id;
    }
}
