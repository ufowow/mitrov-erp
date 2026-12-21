<?php

namespace Database\Factories;

use App\Models\OrderItem;
use App\Models\OrderStage;
use App\Models\WorkCenter;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * A stage of an order position (stage 10, design §1). The parent is required:
 * the stages always belong to a position of an order, so start with
 * `OrderStage::factory()->forItem($item)`.
 *
 * @extends Factory<OrderStage>
 */
class OrderStageFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => 'Участок',
            'position' => 0,
            'status' => OrderStage::STATUS_WAITING,
            'planned_minutes' => 60,
        ];
    }

    /**
     * The position of the order the stage belongs to.
     */
    public function forItem(OrderItem $item): static
    {
        return $this->state(fn (): array => [
            'order_id' => $item->order_id,
            'order_item_id' => $item->id,
        ]);
    }

    /**
     * The work center of the stage: the name of the stage follows it (design §2).
     */
    public function forCenter(WorkCenter $center): static
    {
        return $this->state(fn (): array => [
            'work_center_id' => $center->id,
            'name' => $center->name,
        ]);
    }
}
