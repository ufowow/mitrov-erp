<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ResolvesWorkspace;
use App\Http\Controllers\Concerns\SearchesLists;
use App\Models\Client;
use App\Models\Material;
use App\Models\Order;
use App\Models\Permission;
use App\Models\Product;
use App\Support\TenantContext;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Global search (MITROV §5): one line «orders, clients, products», the results
 * are grouped by the entity types. The match is partial and case-insensitive —
 * the same engine as on the lists (stage 13). The group appears only with the
 * matching view right (spec §6.3) — the executor without stock.view does not
 * see materials at all, not an empty group.
 */
class SearchController extends Controller
{
    use ResolvesWorkspace, SearchesLists;

    public function __construct(protected TenantContext $context) {}

    /**
     * The right of viewing → the search section of the type.
     */
    private const GROUPS = [
        ['right' => 'orders.view', 'title' => 'Заказы'],
        ['right' => 'clients.view', 'title' => 'Клиенты'],
        ['right' => 'products.view', 'title' => 'Изделия'],
        ['right' => 'stock.view', 'title' => 'Материалы'],
    ];

    public function index(Request $request): View
    {
        $this->requireTenant();

        $q = $this->searchTerm($request);

        return view('search.index', [
            'q' => $q,
            'groups' => $q === null ? [] : $this->search($this->likePattern($q)),
        ]);
    }

    /**
     * The results of every available group, up to 5 entries per one.
     *
     * @return array<int, array{title: string, items: array<int, array{href: string, primary: string, secondary: string}>}>
     */
    private function search(string $like): array
    {
        $user = Auth::user();
        $groups = [];

        foreach (self::GROUPS as ['right' => $right, 'title' => $title]) {
            if ($user->scopeFor($right) === null) {
                continue;
            }

            $items = match ($right) {
                'orders.view' => $this->orders($like, $user),
                'clients.view' => $this->clients($like),
                'products.view' => $this->products($like),
                default => $this->materials($like),
            };

            $groups[] = ['title' => $title, 'items' => $items];
        }

        return $groups;
    }

    /**
     * Orders by the number or the client name; the 'own' scope is the same as
     * on the list screen (spec §6.3).
     *
     * @return array<int, array{href: string, primary: string, secondary: string}>
     */
    private function orders(string $like, $user): array
    {
        $scope = $user->scopeFor('orders.view');

        return Order::query()
            ->with('status')
            ->where(fn ($builder) => $this->applySearch($builder, 'number', $like)
                ->orWhereHas('client', fn ($client) => $this->applySearch($client, 'name', $like)))
            ->when($scope === Permission::SCOPE_OWN, fn ($builder) => $builder->where('assignee_id', $user->id))
            ->orderByDesc('number')
            ->limit(5)
            ->get()
            ->map(fn (Order $order) => [
                'href' => route('orders.show', $order),
                'primary' => __('Заказ').' №'.$order->number,
                'secondary' => trim(($order->client?->name ?? '').' · '.$order->status?->name),
            ])
            ->all();
    }

    /**
     * @return array<int, array{href: string, primary: string, secondary: string}>
     */
    private function clients(string $like): array
    {
        return Client::query()
            ->where(fn ($builder) => $this->applySearch($builder, 'name', $like)
                ->orWhere(fn ($builder) => $this->applySearch($builder, 'phone', $like)))
            ->orderBy('name')
            ->limit(5)
            ->get()
            ->map(fn (Client $client) => [
                'href' => route('clients.index'),
                'primary' => $client->name,
                'secondary' => (string) $client->phone,
            ])
            ->all();
    }

    /**
     * @return array<int, array{href: string, primary: string, secondary: string}>
     */
    private function products(string $like): array
    {
        return Product::query()
            ->where(fn ($builder) => $this->applySearch($builder, 'name', $like))
            ->orderBy('name')
            ->limit(5)
            ->get()
            ->map(fn (Product $product) => [
                'href' => route('products.index'),
                'primary' => $product->name,
                'secondary' => '',
            ])
            ->all();
    }

    /**
     * @return array<int, array{href: string, primary: string, secondary: string}>
     */
    private function materials(string $like): array
    {
        return Material::query()
            ->where(fn ($builder) => $this->applySearch($builder, 'name', $like))
            ->orderBy('name')
            ->limit(5)
            ->get()
            ->map(fn (Material $material) => [
                'href' => route('materials.index'),
                'primary' => $material->name,
                'secondary' => trim(($material->unit ?? '').' · остаток '.$material->stock_qty),
            ])
            ->all();
    }
}
