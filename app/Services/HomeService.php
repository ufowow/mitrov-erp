<?php

namespace App\Services;

use App\Models\Client;
use App\Models\Order;
use App\Models\Permission;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * The data of the «Главная» screen (MITROV §7): the KPI cards and the recent
 * orders. The card is built only for the right the user has (spec §6.3) —
 * there are no fake zeros: no right — no card.
 */
class HomeService
{
    public function __construct(
        private OrderService $orders,
        private StockService $stock,
        private ReportService $reports,
    ) {}

    /**
     * @return array{cards: array<int, array{label: string, value: string, kind: string}>, recent: Collection<int, Order>|null}
     */
    public function home(User $user, Tenant $tenant): array
    {
        $cards = [];

        // Orders: the block is shown with the view right, the 'own' scope is
        // the same as on the list screen (spec §6.3).
        $scope = $user->scopeFor('orders.view');

        if ($scope !== null) {
            $cards = [...$cards, ...$this->orderCards($user, $scope)];
        }

        if ($user->scopeFor('clients.view') !== null) {
            $cards[] = [
                'label' => 'Клиенты',
                'value' => (string) Client::query()->count(),
                'kind' => 'info',
            ];
        }

        // The money is a financial section (spec §6.3): the revenue of the
        // month by the border of the creation dates (DECISIONS of §8.5).
        if ($user->scopeFor('finance.reports') !== null) {
            $revenue = $this->reports
                ->summary($tenant, now()->startOfMonth(), now()->endOfMonth())['revenue'];

            $cards[] = [
                'label' => 'Выручка за месяц',
                'value' => number_format($revenue / 100, 2, ',', ' ').' ₽',
                'kind' => 'success',
            ];
        }

        if ($user->scopeFor('stock.view') !== null) {
            $cards[] = [
                'label' => 'Заканчивается на складе',
                'value' => (string) $this->stock->lowMaterials($tenant)->count(),
                'kind' => 'warning',
            ];
        }

        return [
            'cards' => $cards,
            'recent' => $scope === null ? null : $this->recentOrders($user, $scope),
        ];
    }

    /**
     * Indicators of orders (spec §8.1): «в работе» without ready ones,
     * «к сдаче сегодня» and «просроченные» by the due date.
     *
     * @return array<int, array{label: string, value: string, kind: string}>
     */
    private function orderCards(User $user, string $scope): array
    {
        $today = now()->toDateString();
        $inWork = 0;
        $dueToday = 0;
        $overdue = 0;

        foreach ($this->ordersQuery($user, $scope)->get() as $order) {
            if ((bool) $order->status?->is_final) {
                continue;
            }

            $order->status?->key !== 'ready' && $inWork++;
            $due = $order->due_date?->toDateString();

            $due === $today && $dueToday++;
            $due !== null && $due < $today && $overdue++;
        }

        return [
            ['label' => 'В работе', 'value' => (string) $inWork, 'kind' => 'process'],
            ['label' => 'К сдаче сегодня', 'value' => (string) $dueToday, 'kind' => 'info'],
            ['label' => 'Просроченные', 'value' => (string) $overdue, 'kind' => 'danger'],
        ];
    }

    /**
     * The last orders of the workspace (or own ones) for the short list.
     *
     * @return Collection<int, Order>
     */
    private function recentOrders(User $user, string $scope): Collection
    {
        return $this->ordersQuery($user, $scope)
            ->with(['status', 'client'])
            ->orderByDesc('number')
            ->limit(5)
            ->get();
    }

    private function ordersQuery(User $user, string $scope)
    {
        return Order::query()
            ->when($scope === Permission::SCOPE_OWN, fn ($builder) => $builder->where('assignee_id', $user->id));
    }
}
