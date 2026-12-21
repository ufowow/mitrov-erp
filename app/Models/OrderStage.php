<?php

namespace App\Models;

use Database\Factories\OrderStageFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A stage of an order position (stage 10, design §1): the routing through
 * the work centers. The workspace is reached through the order, like the
 * tenant of a document — there is no `tenant_id` of its own.
 */
class OrderStage extends Model
{
    /** @use HasFactory<OrderStageFactory> */
    use HasFactory;

    public const STATUS_WAITING = 'waiting';

    public const STATUS_IN_PROGRESS = 'in_progress';

    public const STATUS_DONE = 'done';

    public const STATUS_SKIPPED = 'skipped';

    /**
     * The status of the fresh stages (design §1): the column defaults to
     * «waiting», the model keeps the same — the just-generated stages report
     * their status without a re-read (the notifications of the generation).
     */
    protected $attributes = [
        'status' => self::STATUS_WAITING,
    ];

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'order_id',
        'order_item_id',
        'work_center_id',
        'name',
        'position',
        'status',
        'is_external',
        'planned_minutes',
        'progress_percent',
        'assignee_id',
        'started_at',
        'finished_at',
        'actual_minutes',
        'actual_source',
        'note',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'position' => 'integer',
            'status' => 'string',
            'is_external' => 'boolean',
            'planned_minutes' => 'integer',
            'progress_percent' => 'integer',
            'actual_minutes' => 'integer',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(OrderItem::class, 'order_item_id');
    }

    public function workCenter(): BelongsTo
    {
        return $this->belongsTo(WorkCenter::class);
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assignee_id');
    }

    /**
     * The routing order of the stages of a position (design §2): the position,
     * the equal ones — by id, the positions repeat after a partial rebuild
     * (the review of the generation task).
     */
    public function scopeOrdered(Builder $query): Builder
    {
        return $query->orderBy('position')->orderBy('id');
    }

    /**
     * The labels of the statuses for the screens (board, «Мои задания», the
     * order card) — one place, like WorkCenter::dayNames().
     *
     * @return array<string, string>
     */
    public static function statusLabels(): array
    {
        return [
            self::STATUS_WAITING => 'Ожидает',
            self::STATUS_IN_PROGRESS => 'В работе',
            self::STATUS_DONE => 'Готов',
            self::STATUS_SKIPPED => 'Пропущен',
        ];
    }

    /**
     * The badge classes of the statuses, in pair with statusLabels().
     *
     * @return array<string, string>
     */
    public static function statusBadges(): array
    {
        return [
            self::STATUS_WAITING => 'bg-surface-hover text-ink',
            self::STATUS_IN_PROGRESS => 'bg-brand-tint text-brand-orange',
            self::STATUS_DONE => 'bg-status-success/10 text-status-success',
            self::STATUS_SKIPPED => 'bg-surface-hover text-ink-secondary',
        ];
    }
}
