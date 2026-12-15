<?php

use App\Models\Tenant;
use App\Services\OrderStatusService;
use Illuminate\Database\Migrations\Migration;

/*
| Мастерские, созданные до этапа статусов заказов, остались без строк в
| order_statuses: пресеты дают статусы только новым мастерским. Такой
| workspace не мог создать ни одного заказа («В мастерской нет статусов
| заказов.») — досылаем набор по умолчанию тем, у кого статусов нет.
*/
return new class extends Migration
{
    public function up(): void
    {
        $statuses = app(OrderStatusService::class);

        Tenant::query()
            ->doesntHave('orderStatuses')
            ->withTrashed()
            ->get()
            ->each(fn (Tenant $tenant) => $statuses->createDefaults($tenant));
    }

    public function down(): void
    {
        // Данные, а не схема — откат не трогает досланные статусы.
    }
};
