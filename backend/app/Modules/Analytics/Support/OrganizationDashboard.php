<?php

namespace App\Modules\Analytics\Support;

use App\Modules\Analytics\Models\EventVisit;
use App\Modules\Campaigns\Models\Campaign;
use App\Modules\Events\Models\Event;
use App\Modules\Payouts\Models\LedgerEntry;
use App\Modules\Social\Models\SocialPost;
use App\Modules\Ticketing\Models\Order;
use App\Modules\Ticketing\Models\OrderItem;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Tableau de bord de l'organisation courante, tous événements confondus, sur une période (7, 30 ou
 * 90 jours) comparée à la précédente : ventes par devise (les montants USD et CDF ne s'additionnent
 * pas), visites, courbe jour par jour, sources, prochains événements, campagnes et publications qui
 * ont fait vendre. Mêmes règles que EventStatistics : ventes = commandes payées de la page publique.
 */
final class OrganizationDashboard
{
    public const PERIODS = [7, 30, 90];

    /** Jours comptés à l'heure de la plupart des événements publiés, Kinshasa à défaut. */
    private const DEFAULT_TIMEZONE = 'Africa/Kinshasa';

    private const UPCOMING = 5;

    private const MARKETING = 5;

    private readonly string $timezone;

    private readonly CarbonImmutable $from;

    private readonly CarbonImmutable $previousFrom;

    public function __construct(private readonly int $days)
    {
        $this->timezone = Event::query()->where('status', Event::PUBLISHED)->groupBy('timezone')
            ->orderByRaw('count(*) desc')->orderBy('timezone')->value('timezone') ?? self::DEFAULT_TIMEZONE;
        $today = CarbonImmutable::now($this->timezone)->startOfDay();
        $this->from = $today->subDays($days - 1);
        $this->previousFrom = $this->from->subDays($days);
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        // Organisation sans événement : rien à compter (l'écran propose le premier).
        if (! Event::query()->exists()) {
            return ['period' => ['days' => $this->days], 'has_events' => false];
        }
        $visits = EventVisit::query()->toBase()->where('day', '>=', $this->previousFrom->toDateString())
            ->selectRaw("to_char(day, 'YYYY-MM-DD') as day, source, sum(visits) as visits")->groupBy('day', 'source')->get();
        [$current, $previous] = $visits->partition(fn ($row) => $row->day >= $this->from->toDateString());

        return [
            'period' => ['days' => $this->days],
            'has_events' => true,
            'sales' => $this->sales(),
            'visits' => (int) $current->sum('visits'),
            'previous_visits' => (int) $previous->sum('visits'),
            'daily' => $this->daily($current),
            'sources' => $this->sources($current),
            'upcoming' => $this->upcoming(),
            'marketing' => $this->marketing(),
        ];
    }

    /** @return Builder<Order> */
    private function paidSince(CarbonImmutable $from): Builder
    {
        return Order::query()->paidSales()->where('paid_at', '>=', $from->utc());
    }

    /**
     * Par devise : période et période précédente, commission kassEvent déduite (net).
     *
     * @return list<array<string, int|string>>
     */
    private function sales(): array
    {
        $rows = $this->paidSince($this->previousFrom)->toBase()
            ->selectRaw('currency, paid_at >= ? as current, count(*) as orders, sum(total) as revenue, coalesce(sum('.EventStatistics::ORDER_TICKETS.'), 0) as tickets', [$this->from->utc()])
            ->groupBy('currency', 'current')->get();
        $commissions = LedgerEntry::where('type', LedgerEntry::COMMISSION)
            ->join('orders', 'orders.id', '=', 'ledger_entries.order_id')
            ->whereIn('ledger_entries.order_id', $this->paidSince($this->from)->select('id'))
            ->groupBy('orders.currency')->selectRaw('orders.currency, -sum(ledger_entries.amount) as commission')
            ->pluck('commission', 'currency');

        return $rows->groupBy('currency')->map(function (Collection $byPeriod, string $currency) use ($commissions) {
            $now = $byPeriod->firstWhere('current', true);
            $before = $byPeriod->firstWhere('current', false);
            $revenue = (int) ($now->revenue ?? 0);

            return [
                'currency' => $currency,
                'revenue' => $revenue,
                'net' => $revenue - (int) ($commissions[$currency] ?? 0),
                'orders' => (int) ($now->orders ?? 0),
                'tickets' => (int) ($now->tickets ?? 0),
                'previous_revenue' => (int) ($before->revenue ?? 0),
                'previous_tickets' => (int) ($before->tickets ?? 0),
            ];
        })->sortByDesc('revenue')->values()->all();
    }

    /**
     * Chaque jour de la période, même sans vente : billets, visites, montant par devise.
     *
     * @param  Collection<int, object>  $visits
     * @return list<array<string, mixed>>
     */
    private function daily(Collection $visits): array
    {
        $sales = $this->paidSince($this->from)->toBase()
            ->selectRaw("to_char(paid_at AT TIME ZONE 'UTC' AT TIME ZONE ?, 'YYYY-MM-DD') as day, currency, sum(total) as revenue, sum(".EventStatistics::ORDER_TICKETS.') as tickets', [$this->timezone])
            ->groupBy('day', 'currency')->get()->groupBy('day');
        $visitsByDay = $visits->groupBy('day')->map(fn (Collection $rows) => (int) $rows->sum('visits'));

        $series = [];
        for ($index = 0; $index < $this->days; $index++) {
            $day = $this->from->addDays($index)->toDateString();
            $rows = $sales[$day] ?? collect();
            $series[] = [
                'date' => $day,
                'tickets' => (int) $rows->sum('tickets'),
                'visits' => $visitsByDay[$day] ?? 0,
                'revenue' => $rows->mapWithKeys(fn ($row) => [$row->currency => (int) $row->revenue])->all(),
            ];
        }

        return $series;
    }

    /**
     * Sources sur la période, tous événements : visites, commandes, montant par devise.
     *
     * @param  Collection<int, object>  $visits
     * @return list<array<string, mixed>>
     */
    private function sources(Collection $visits): array
    {
        $visitsBySource = $visits->groupBy('source')->map(fn (Collection $rows) => (int) $rows->sum('visits'));
        $orders = $this->paidSince($this->from)->toBase()
            ->selectRaw("coalesce(referral, 'direct') as channel, currency, count(*) as orders, sum(total) as revenue")
            ->groupBy('channel', 'currency')->get()->groupBy('channel');

        return $visitsBySource->keys()->merge($orders->keys())->unique()
            ->map(fn (string $source) => [
                'source' => $source,
                'visits' => $visitsBySource[$source] ?? 0,
                'orders' => (int) ($orders[$source] ?? collect())->sum('orders'),
                'sales' => self::byCurrency($orders[$source] ?? collect()),
            ])
            ->sortBy([['orders', 'desc'], ['visits', 'desc']])->values()->all();
    }

    /**
     * Événements publiés en cours ou à venir : remplissage et ventes depuis l'ouverture.
     *
     * @return list<array<string, mixed>>
     */
    private function upcoming(): array
    {
        $events = Event::query()->where('status', Event::PUBLISHED)->whereRaw('coalesce(ends_at, starts_at) >= ?', [now()])
            ->withSum('ticketTypes', 'quantity')->orderBy('starts_at')->limit(self::UPCOMING)->get();
        $sold = OrderItem::query()->toBase()->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->whereIn('order_items.order_id', Order::query()->paidSales()->whereIn('event_id', $events->modelKeys())->select('id'))
            ->groupBy('orders.event_id')->selectRaw('orders.event_id, sum(order_items.quantity) as tickets, sum(order_items.quantity * order_items.unit_price) as revenue')
            ->get()->keyBy('event_id');

        return $events->map(fn (Event $event) => [
            'id' => $event->id,
            'title' => $event->title,
            'starts_at' => $event->starts_at->setTimezone($event->timezone)->format('Y-m-d\TH:i'),
            'city' => $event->city,
            'currency' => $event->currency,
            'tickets_sold' => (int) ($sold[$event->id]->tickets ?? 0),
            'capacity' => $event->capacity ?? (int) $event->ticket_types_sum_quantity,
            'revenue' => (int) ($sold[$event->id]->revenue ?? 0),
        ])->all();
    }

    /**
     * Campagnes parties et publications sur la période, celles qui ont le plus fait vendre d'abord.
     *
     * @return list<array<string, mixed>>
     */
    private function marketing(): array
    {
        $campaigns = Campaign::query()->whereIn('status', [Campaign::SENDING, Campaign::SENT])
            ->where('sent_at', '>=', $this->from->utc())->latest('sent_at')->limit(50)->get(['id', 'channel', 'subject', 'sent_at']);
        $posts = SocialPost::query()->with(['event:id,title', 'targets:id,social_post_id,network'])->whereNotNull('published_at')
            ->where('published_at', '>=', $this->from->utc())->latest('published_at')->limit(50)->get();
        $ids = [...$campaigns->modelKeys(), ...$posts->modelKeys()];
        // Une vente compte pour la campagne si elle est venue par son canal, pour la publication par un réseau.
        $sales = $ids === [] ? collect() : Order::query()->paidSales()->whereIn('campaign_id', $ids)->toBase()
            ->selectRaw('campaign_id, referral, currency, count(*) as orders, sum(total) as revenue')
            ->groupBy('campaign_id', 'referral', 'currency')->get()->groupBy('campaign_id');

        $rows = $campaigns->map(function (Campaign $campaign) use ($sales) {
            $own = ($sales[$campaign->id] ?? collect())->where('referral', $campaign->channel);

            return ['kind' => 'campaign', 'id' => $campaign->id, 'title' => $campaign->subject, 'channels' => [$campaign->channel],
                'date' => $campaign->sent_at->toIso8601String(), 'orders' => (int) $own->sum('orders'), 'sales' => self::byCurrency($own)];
        })->concat($posts->map(function (SocialPost $post) use ($sales) {
            $own = ($sales[$post->id] ?? collect())->whereIn('referral', $post->targets->pluck('network')->all());

            return ['kind' => 'social', 'id' => $post->id, 'title' => $post->event->title ?? '', 'channels' => $post->targets->pluck('network')->all(),
                'date' => $post->published_at->toIso8601String(), 'orders' => (int) $own->sum('orders'), 'sales' => self::byCurrency($own)];
        }));

        return $rows->sortBy([['orders', 'desc'], ['date', 'desc']])->take(self::MARKETING)->values()->all();
    }

    /**
     * @param  Collection<int, object>  $rows  lignes avec currency, orders, revenue
     * @return list<array{currency: string, orders: int, revenue: int}>
     */
    private static function byCurrency(Collection $rows): array
    {
        return $rows->groupBy('currency')->map(fn (Collection $group, string $currency) => [
            'currency' => $currency, 'orders' => (int) $group->sum('orders'), 'revenue' => (int) $group->sum('revenue'),
        ])->sortByDesc('revenue')->values()->all();
    }
}
