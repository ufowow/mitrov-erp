<?php

use App\Models\OrderStatus;
use App\Services\OrderStatusService;
use Illuminate\Database\Migrations\Migration;

/*
| The stage flags of the statuses (stage 10, design §7): «Новый» waits in the
| queue, «В работе» loads the workshop and is reached by the first stage
| start, «Готов» — when every stage is done. The preset assigns the flags to
| the new workspaces (OrderStatusService::createDefaults), this migration
| brings them to the existing ones, including the legacy ones — by the key,
| for all the tenants at once. The workspaces with non-standard keys keep
| the false flags: nothing counts in the load and nothing fires (safe, D7).
*/
return new class extends Migration
{
    public function up(): void
    {
        foreach (OrderStatusService::stageFlags() as $key => $flags) {
            OrderStatus::query()->where('key', $key)->update($flags);
        }
    }

    public function down(): void
    {
        // The flags are data, not schema — the rollback does not touch them.
    }
};
