<?php

namespace App\Services;

use App\Models\Order;
use App\Support\PurchaseNeed;
use App\Support\PurchaseNeedRow;

/**
 * Потребность в материалах под заказ (этап 16, discovery §2.4): агрегация по
 * составу — `OrderService::requiredMaterials`, вычет текущего склада (минимум
 * 0, без мягкого резерва), перевод в закупочные единицы без округления.
 * Материалы без закупочной пары попадают в `unconvertible` — в заявку не идут.
 */
class PurchaseNeedService
{
    public function __construct(protected OrderService $orders) {}

    public function forOrder(Order $order): PurchaseNeed
    {
        $rows = [];
        $unconvertible = [];

        foreach ($this->orders->requiredMaterials($order) as [$material, $need]) {
            $toBuy = max($need - (float) $material->stock_qty, 0.0);

            if ($toBuy <= 0.0) {
                continue;
            }

            if ($material->canConvert()) {
                $rows[] = new PurchaseNeedRow(
                    $material,
                    $need,
                    (float) $material->stock_qty,
                    $material->toPurchase($toBuy),
                    (string) $material->purchase_unit,
                );
            } else {
                $unconvertible[] = [$material, $toBuy];
            }
        }

        return new PurchaseNeed($rows, $unconvertible);
    }
}
