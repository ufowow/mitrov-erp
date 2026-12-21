<?php

namespace App\Services;

use App\Models\Membership;
use App\Models\Order;
use App\Models\OrderStage;
use App\Models\OrderStatus;
use App\Models\User;
use App\Support\AuditLogger;
use App\Support\TenantSettings;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The lifecycle of a stage (stage 10, design §3): the start, the completion,
 * the skip, the reopen and the assignment. The stages of a position open in
 * order (the setting stages.strict_order, the manage right bypasses it), the
 * completion records the facts of the operations (D4) and the order follows
 * the flags of the workspace statuses (D7).
 */
class StageService
{
    public function __construct(
        protected OrderService $orders,
        protected TenantSettings $settings,
        protected AuditLogger $audit,
    ) {}

    /**
     * The start of the work: waiting → in_progress, the moment of the start
     * and — on a free stage — the taker as the assignee (design §3).
     */
    public function start(OrderStage $stage, User $user): OrderStage
    {
        if ($stage->status !== OrderStage::STATUS_WAITING) {
            throw ValidationException::withMessages([
                'stage' => __('Этап уже начат.'),
            ]);
        }

        $this->assertPreviousClosed($stage, $user);

        $firstStart = $this->isFirstExit($stage->order, $stage);

        DB::transaction(function () use ($stage, $user, $firstStart): void {
            $stage->update([
                'status' => OrderStage::STATUS_IN_PROGRESS,
                'started_at' => now(),
                'assignee_id' => $stage->assignee_id ?? $user->getKey(),
            ]);

            $this->audit->log('stage.started', 'order_stage', $stage->id, $this->payload($stage));

            if ($firstStart) {
                $this->moveOnFlag($stage->order, 'auto_on_first_stage_start', $user);
            }
        });

        return $stage;
    }

    /**
     * «Взять себе» — the start of a free stage of the own center (design §5):
     * a stage assigned to somebody else is not free.
     */
    public function take(OrderStage $stage, User $user): OrderStage
    {
        if ($stage->assignee_id !== null && (int) $stage->assignee_id !== (int) $user->getKey()) {
            throw ValidationException::withMessages([
                'stage' => __('Этап уже назначен другому исполнителю.'),
            ]);
        }

        return $this->start($stage, $user);
    }

    /**
     * The acceptance of the work (design §3): the actual minutes between the
     * start and the finish, capped at three plans, and the facts of the
     * operations of the center. Without the started_at (the stage was put in
     * work by hand) the plan stands in for the measurement — the accepted
     * work never leaves the position without the facts (D4).
     */
    public function complete(OrderStage $stage, User $user, ?string $note = null): OrderStage
    {
        if ($stage->status !== OrderStage::STATUS_IN_PROGRESS) {
            throw ValidationException::withMessages([
                'stage' => __('Завершить можно только этап в работе.'),
            ]);
        }

        $this->assertPreviousClosed($stage, $user);

        $minutes = $stage->started_at === null
            ? $stage->planned_minutes
            : $this->actualMinutes($stage);

        // The transition by the first exit goes BEFORE the facts (the review
        // of T5): the write-off trigger of «В работе» looks at the recorded
        // facts — the stage ones must not stand in for the materials.
        $firstExit = $this->isFirstExit($stage->order, $stage);

        DB::transaction(function () use ($stage, $user, $note, $minutes, $firstExit): void {
            $stage->update([
                'status' => OrderStage::STATUS_DONE,
                'finished_at' => now(),
                'actual_minutes' => $minutes,
                'actual_source' => $stage->started_at === null ? 'manual' : 'timer',
                'note' => $note ?? $stage->note,
            ]);

            if ($firstExit) {
                $this->moveOnFlag($stage->order, 'auto_on_first_stage_start', $user);
            }

            $this->orders->recordStageFacts($stage, (float) $minutes, $user);

            $this->audit->log('stage.completed', 'order_stage', $stage->id, $this->payload($stage));

            $this->moveWhenClosed($stage->order, $user);
        });

        return $stage;
    }

    /**
     * The stage is not done (design §3): the facts of the operations go by
     * the planned minutes — the cost of the position must not sink because
     * the work happened elsewhere or turned out unnecessary.
     */
    public function skip(OrderStage $stage, User $user, ?string $note = null): OrderStage
    {
        if (! in_array($stage->status, [OrderStage::STATUS_WAITING, OrderStage::STATUS_IN_PROGRESS], true)) {
            throw ValidationException::withMessages([
                'stage' => __('Пропустить можно только незавершённый этап.'),
            ]);
        }

        $this->assertPreviousClosed($stage, $user);

        // The skip is the first exit of the position into work as much as the
        // start is (the review of T5): without it the all-skipped order goes
        // «Готов» past the write-off — the materials stay on the stock. The
        // transition goes BEFORE the facts: the write-off trigger looks at
        // the recorded facts, the stage ones must not stand in for them.
        $firstExit = $this->isFirstExit($stage->order, $stage);

        DB::transaction(function () use ($stage, $user, $note, $firstExit): void {
            $stage->update([
                'status' => OrderStage::STATUS_SKIPPED,
                'finished_at' => now(),
                'note' => $note ?? $stage->note,
            ]);

            if ($firstExit) {
                $this->moveOnFlag($stage->order, 'auto_on_first_stage_start', $user);
            }

            // The planned minutes instead of the measured ones (D4): the
            // stage without a norm gives no facts, like on the completion.
            $this->orders->recordStageFacts($stage, (float) $stage->planned_minutes, $user);

            $this->audit->log('stage.skipped', 'order_stage', $stage->id, $this->payload($stage));

            $this->moveWhenClosed($stage->order, $user);
        });

        return $stage;
    }

    /**
     * The way back (design §3 D5): waiting again, the marks are reset and the
     * facts of the stage are gone — the next completion records them once more.
     */
    public function reopen(OrderStage $stage, User $user): OrderStage
    {
        if ($stage->status === OrderStage::STATUS_WAITING) {
            throw ValidationException::withMessages([
                'stage' => __('Этап ещё не начат.'),
            ]);
        }

        DB::transaction(function () use ($stage): void {
            $stage->update([
                'status' => OrderStage::STATUS_WAITING,
                'started_at' => null,
                'finished_at' => null,
                'actual_minutes' => null,
                'actual_source' => null,
                // The stage is free again: the executor is taken off with the marks.
                'assignee_id' => null,
            ]);

            $this->orders->deleteStageFacts($stage);

            $this->audit->log('stage.reopened', 'order_stage', $stage->id, $this->payload($stage));
        });

        return $stage;
    }

    /**
     * The assignment of the executor (design §5): a membership of the own
     * workspace, the controller rejects the foreign ones.
     */
    public function assign(OrderStage $stage, User $user, Membership $assignee): OrderStage
    {
        $stage->update(['assignee_id' => $assignee->user_id]);

        $this->audit->log('stage.assigned', 'order_stage', $stage->id, $this->payload($stage) + [
            'assignee_id' => $assignee->user_id,
        ]);

        return $stage;
    }

    /**
     * The measured minutes of the work, capped at the three plans (design §3):
     * the cap protects the cost from a forgotten stage. The caller checks
     * started_at first — here it is always set.
     */
    protected function actualMinutes(OrderStage $stage): int
    {
        return min((int) round(abs(now()->diffInMinutes($stage->started_at))), $stage->planned_minutes * 3);
    }

    /**
     * The strict order of the stages of a position (design §3): the previous
     * ones (by position) must be done or skipped; the manage right bypasses
     * the rule, the setting switches it off.
     */
    protected function assertPreviousClosed(OrderStage $stage, User $user): void
    {
        $previous = $this->previousOpen($stage);

        if ($previous === null
            || $user->can('stages.manage', $stage)
            || ! $this->settings->stagesStrictOrder($stage->order->tenant)
        ) {
            return;
        }

        throw ValidationException::withMessages([
            'stage' => __('Сначала завершите этап «:name».', ['name' => $previous->name]),
        ]);
    }

    /**
     * The strict rule for the lists («Мои задания», design §6, criterion 11):
     * the free stage of the own center is offered only when the routing order
     * lets it start — the same check the start itself makes. With the strict
     * order off the rule is gone, the whole queue is startable.
     */
    public function previousClosed(OrderStage $stage): bool
    {
        if (! $this->settings->stagesStrictOrder($stage->order->tenant)) {
            return true;
        }

        return $this->previousOpen($stage) === null;
    }

    /**
     * The stage before this one in the routing order that is not closed yet.
     */
    protected function previousOpen(OrderStage $stage): ?OrderStage
    {
        if ($stage->order_item_id === null) {
            return null;
        }

        return OrderStage::query()
            ->where('order_item_id', $stage->order_item_id)
            ->whereKeyNot($stage->getKey())
            ->whereNotIn('status', [OrderStage::STATUS_DONE, OrderStage::STATUS_SKIPPED])
            ->where(fn (Builder $query) => $query
                ->where('position', '<', $stage->position)
                ->orWhere(fn (Builder $inner) => $inner
                    ->where('position', $stage->position)
                    ->where('id', '<', $stage->getKey())))
            ->ordered()
            ->first();
    }

    /** True when no stage of the order left the waiting before this one. */
    protected function isFirstExit(Order $order, OrderStage $stage): bool
    {
        return ! OrderStage::query()
            ->where('order_id', $order->id)
            ->whereKeyNot($stage->getKey())
            ->whereIn('status', [OrderStage::STATUS_IN_PROGRESS, OrderStage::STATUS_DONE, OrderStage::STATUS_SKIPPED])
            ->exists();
    }

    /**
     * The last stage of the order is closed (design §3, D7): the flag of the
     * workspace statuses decides — «Готов» in the preset.
     */
    protected function moveWhenClosed(Order $order, User $user): void
    {
        $open = OrderStage::query()
            ->where('order_id', $order->id)
            ->whereNotIn('status', [OrderStage::STATUS_DONE, OrderStage::STATUS_SKIPPED])
            ->exists();

        if (! $open) {
            $this->moveOnFlag($order, 'auto_on_all_stages_done', $user);
        }
    }

    /**
     * The auto transition by the flag of a workspace status (stage 10, D7):
     * the target is the status with the flag on. Nothing moves without the
     * target, when the order stands there already, or from a final status —
     * the shipped and the cancelled orders are not touched.
     */
    protected function moveOnFlag(Order $order, string $flag, User $user): void
    {
        $current = $order->status;

        if ($current === null || $current->is_final) {
            return;
        }

        $target = OrderStatus::query()
            ->where('tenant_id', $order->tenant_id)
            ->where($flag, true)
            ->orderBy('position')
            ->orderBy('id')
            ->first();

        if ($target === null || (int) $target->getKey() === (int) $current->getKey()) {
            return;
        }

        // All the triggers of the status fire, as on a manual transition:
        // «В работе» writes off the materials (design §3, criterion 4).
        $this->orders->changeStatus($order, $target, $user);
    }

    /**
     * @return array{order_id: int, item_id: int|null, name: string, status: string}
     */
    protected function payload(OrderStage $stage): array
    {
        return [
            'order_id' => $stage->order_id,
            'item_id' => $stage->order_item_id,
            'name' => $stage->name,
            'status' => $stage->status,
        ];
    }
}
