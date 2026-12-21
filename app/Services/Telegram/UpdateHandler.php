<?php

namespace App\Services\Telegram;

use App\Models\Membership;
use App\Models\Order;
use App\Models\OrderStage;
use App\Models\Task;
use App\Models\User;
use App\Support\MemberAccess;
use App\Support\TenantSettings;
use Illuminate\Support\Collection;

/**
 * The commands of the bot (spec §15.6): /start with the token, /stop, /help,
 * /today and /stock. The answers go through the same transport as the
 * notifications; the rights are resolved by the role of the member, not by
 * the name of the role (§15.1.2).
 */
class UpdateHandler
{
    public function __construct(
        protected TelegramTransport $transport,
        protected TelegramLinkService $links,
        protected TenantSettings $settings,
    ) {}

    /**
     * One update of the webhook (or of the polling). Everything is answered,
     * the unknown text gets the short reference.
     *
     * @param  array<string, mixed>  $update
     */
    public function handle(array $update): void
    {
        $message = is_array($update['message'] ?? null) ? $update['message'] : null;
        $chatId = (string) ($message['chat']['id'] ?? '');
        $text = trim((string) ($message['text'] ?? ''));

        if ($chatId === '' || $text === '') {
            return;
        }

        $user = User::query()->where('telegram_chat_id', $chatId)->first();

        try {
            $this->dispatch($chatId, $text, $user);
        } catch (TelegramTransportException $error) {
            // 403 — the bot is blocked: unlink (§15.5.4). The other errors of
            // the sending do not affect the webhook answer.
            if ($error->isForbidden() && $user !== null) {
                $this->links->unlink($user);
            }
        }
    }

    protected function dispatch(string $chatId, string $text, ?User $user): void
    {
        $parts = preg_split('/\s+/', $text) ?: [];

        $command = mb_strtolower((string) ($parts[0] ?? ''));
        $argument = (string) ($parts[1] ?? '');

        // Telegram sends «/start@botname» in the groups; here the personal
        // chats only, but the suffix is cut off all the same.
        $command = explode('@', $command)[0];

        match (true) {
            $command === '/start' => $this->start($chatId, $argument),
            $command === '/stop' => $this->stop($chatId, $user),
            $command === '/today' => $this->today($chatId, $user),
            $command === '/stock' => $this->stock($chatId, $user),
            default => $this->send($chatId, __('telegram.help')),
        };
    }

    protected function start(string $chatId, string $token): void
    {
        if ($token === '') {
            $this->send($chatId, __('telegram.help'));

            return;
        }

        $result = $this->links->consume($token, $chatId);

        $this->send($chatId, match ($result->status) {
            TelegramLinkResult::LINKED => __('telegram.linked', ['tenant' => $this->tenantNameOf($result->user)]),
            TelegramLinkResult::USED => __('telegram.token_used'),
            TelegramLinkResult::EXPIRED => __('telegram.token_expired'),
            default => __('telegram.token_invalid'),
        });
    }

    protected function stop(string $chatId, ?User $user): void
    {
        if ($user === null) {
            $this->send($chatId, __('telegram.not_linked'));

            return;
        }

        $this->links->unlink($user);

        $this->send($chatId, __('telegram.unlinked'));
    }

    /**
     * «/today»: the orders with the term today and the open tasks of the
     * user. Without the right of orders.view — the tasks only.
     */
    protected function today(string $chatId, ?User $user): void
    {
        $member = $this->membershipOf($user);

        if ($member === null) {
            $this->send($chatId, __('telegram.not_linked'));

            return;
        }

        $tenant = $member->tenant;
        $today = $this->settings->now($tenant)->toDateString();
        $scope = MemberAccess::scope($member->role, 'orders.view');

        $lines = [];

        if ($scope !== null) {
            $orders = Order::query()
                ->where('tenant_id', $tenant->id)
                ->whereDate('due_date', $today)
                ->whereHas('status', fn ($query) => $query->where('is_final', false))
                ->when($scope === 'own', fn ($query) => $query->where('assignee_id', $user->id))
                ->orderBy('number')
                ->get();

            foreach ($orders as $order) {
                $lines[] = '№'.$order->number.($order->client?->name !== null ? ' — '.$order->client->name : '');
            }
        }

        $tasks = Task::query()
            ->whereHas('order', fn ($query) => $query->where('orders.tenant_id', $tenant->id))
            ->where('assignee_id', $user->id)
            ->where('status', '!=', Task::STATUS_DONE)
            ->orderBy('id')
            ->get();

        $text = $lines === [] ? __('telegram.today_empty') : __('telegram.today_header')."\n".implode("\n", $lines);

        if ($tasks->isNotEmpty()) {
            $text .= "\n\n".__('telegram.tasks_header')."\n".$tasks->map(fn (Task $task) => '- '.$task->title)->implode("\n");
        }

        $stages = $this->stagesOf($member, $user);

        if ($stages->isNotEmpty()) {
            $text .= "\n\n".__('telegram.stages_header')."\n".$stages
                ->map(fn (OrderStage $stage) => '- '.($stage->workCenter?->name ?? $stage->name)
                    .': '.($stage->item?->product?->name ?? $stage->name)
                    .' × '.rtrim(rtrim(number_format((float) $stage->item?->qty, 3, '.', ''), '0'), '.'))
                ->implode("\n");
        }

        $this->send($chatId, $text);
    }

    /**
     * The stages of the user's day (stage 10, design §7): the assigned ones
     * and the waiting ones of the centers of his membership — the 'own'
     * predicate of the board. The shipped orders leave the message with the
     * board: only the orders outside a final status. Without stages.view —
     * nothing.
     *
     * @return Collection<int, OrderStage>
     */
    protected function stagesOf(Membership $member, User $user): Collection
    {
        if (MemberAccess::scope($member->role, 'stages.view') === null) {
            return Collection::make();
        }

        $tenant = $member->tenant;

        $centerIds = $tenant->workCenters()
            ->whereHas('memberships', fn ($query) => $query->where('memberships.user_id', $user->id))
            ->pluck('id');

        return OrderStage::query()
            ->with(['workCenter', 'item.product'])
            ->whereHas('order', fn ($query) => $query
                ->where('orders.tenant_id', $tenant->id)
                ->whereHas('status', fn ($inner) => $inner->where('is_final', false)))
            ->where(fn ($query) => $query
                ->where('assignee_id', $user->id)
                ->orWhereIn('work_center_id', $centerIds))
            ->whereIn('status', [OrderStage::STATUS_WAITING, OrderStage::STATUS_IN_PROGRESS])
            ->ordered()
            ->get();
    }

    /**
     * «/stock»: the materials below the minimum — only with `stock.view`
     * (spec §15.6).
     */
    protected function stock(string $chatId, ?User $user): void
    {
        $member = $this->membershipOf($user);

        if ($member === null) {
            $this->send($chatId, __('telegram.not_linked'));

            return;
        }

        if (MemberAccess::scope($member->role, 'stock.view') === null) {
            $this->send($chatId, __('telegram.no_access'));

            return;
        }

        $materials = $member->tenant->materials()
            ->whereColumn('stock_qty', '<', 'min_stock_qty')
            ->orderBy('name')
            ->get();

        if ($materials->isEmpty()) {
            $this->send($chatId, __('telegram.stock_empty'));

            return;
        }

        $lines = $materials->map(fn ($material) => '- '.htmlspecialchars((string) $material->name, ENT_QUOTES, 'UTF-8')
            .' — '.rtrim(rtrim(number_format((float) $material->stock_qty, 3, '.', ''), '0'), '.')
            .' '.$material->unit);

        $this->send($chatId, __('telegram.stock_header')."\n".$lines->implode("\n"));
    }

    protected function send(string $chatId, string $html): void
    {
        $this->transport->send($chatId, $html);
    }

    /**
     * The active membership of the user; a member of several workspaces gets
     * the first one (see DECISIONS).
     */
    protected function membershipOf(?User $user): ?Membership
    {
        return $user?->memberships()
            ->where('status', Membership::STATUS_ACTIVE)
            ->with(['tenant', 'role.rolePermissions'])
            ->first();
    }

    protected function tenantNameOf(?User $user): string
    {
        return (string) ($this->membershipOf($user)?->tenant?->name ?? '');
    }
}
