<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Configurable statuses of the workspace orders (spec §4.3, §7).
 */
class OrderStatus extends Model
{
    use BelongsToTenant, HasFactory, SoftDeletes;

    public const TRIGGER_WRITEOFF_MATERIALS = 'writeoff_materials';

    public const TRIGGER_ISSUE_RECEIPT = 'issue_receipt';

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'tenant_id',
        'key',
        'name',
        'color',
        'position',
        'is_initial',
        'is_final',
        'triggers',
        'notify',
        'counts_for_load', // stage 10 (D7): the load of the workshop counts the orders in this status
        'in_queue', // stage 10 (D7): the orders in this status stand in the queue of a work center
        'auto_on_first_stage_start', // stage 10 (D7): the first stage start moves the order here
        'auto_on_all_stages_done', // stage 10 (D7): all the stages done/skipped move the order here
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
            'is_initial' => 'boolean',
            'is_final' => 'boolean',
            'notify' => 'boolean',
            'counts_for_load' => 'boolean',
            'in_queue' => 'boolean',
            'auto_on_first_stage_start' => 'boolean',
            'auto_on_all_stages_done' => 'boolean',
            'triggers' => 'array',
        ];
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    public function hasTrigger(string $trigger): bool
    {
        return in_array($trigger, $this->triggers ?? [], true);
    }
}
