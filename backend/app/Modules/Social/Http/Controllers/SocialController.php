<?php

namespace App\Modules\Social\Http\Controllers;

use App\Modules\Analytics\Models\EventVisit;
use App\Modules\Events\Models\Event;
use App\Modules\Social\Models\SocialAccount;
use App\Modules\Social\Models\SocialPost;
use App\Modules\Social\Models\SocialTarget;
use App\Modules\Social\Networks\Networks;
use App\Modules\Social\Support\SocialPublisher;
use App\Modules\Tenancy\Models\Organization;
use App\Modules\Tenancy\Support\TenantContext;
use App\Modules\Ticketing\Models\Order;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Réseaux sociaux de l'organisation courante (campaigns.manage) : comptes connectés et publications.
 * Compte ou publication d'une autre organisation : 404.
 */
final class SocialController
{
    public function __construct(private readonly SocialPublisher $publisher) {}

    public function index(): JsonResponse
    {
        $accounts = SocialAccount::all()->keyBy('network');
        $posts = SocialPost::with(['event:id,title', 'targets'])->latest()->limit(50)->get();

        return response()->json([
            'networks' => collect(Networks::NAMES)->mapWithKeys(fn (string $network) => [$network => [
                'available' => Networks::available($network),
                'demo' => Networks::demo($network),
                'max_text' => Networks::maxText($network),
                'needs_image' => Networks::needsImage($network),
                'account' => ($account = $accounts[$network] ?? null) ? ['id' => $account->id, 'name' => $account->name] : null,
            ]]),
            'data' => $posts->map(fn (SocialPost $post) => $this->summary($post)),
        ]);
    }

    /** Connexion d'un compte. En mode démo : un compte simulé au nom de l'organisation. */
    public function connect(Request $request, TenantContext $context): JsonResponse
    {
        $network = $request->validate(['network' => ['required', Rule::in(Networks::NAMES)]])['network'];
        if (! Networks::demo($network)) {
            throw ValidationException::withMessages(['network' => __('social.unavailable')]);
        }
        // createOrFirst : deux clics rapprochés butent sur l'index unique, sans erreur serveur.
        $account = SocialAccount::createOrFirst(['network' => $network], [
            'name' => Organization::findOrFail($context->id())->name,
            'external_id' => 'sim-'.Str::uuid(),
            'connected_by' => $request->user()->id,
        ]);
        if (! $account->wasRecentlyCreated) {
            throw ValidationException::withMessages(['network' => __('social.already_connected')]);
        }

        return response()->json(['data' => ['id' => $account->id, 'network' => $network, 'name' => $account->name]], 201);
    }

    public function disconnect(string $id): Response
    {
        SocialAccount::findOrFail($id)->delete();

        return response()->noContent();
    }

    /** Publication tout de suite, ou programmée (scheduled_at). */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'event_id' => ['required', 'uuid'],
            'networks' => ['required', 'array', 'min:1'],
            'networks.*' => ['distinct', Rule::in(Networks::NAMES)],
            'text' => ['required', 'string'],
            'scheduled_at' => ['nullable', 'date', 'after:now'],
        ]);
        // Événement de l'organisation seulement (le scope ne voit pas ceux des autres), et publié.
        $event = Event::find($data['event_id']) ?? throw ValidationException::withMessages(['event_id' => __('validation.exists', ['attribute' => 'event'])]);
        if (! $event->isPublished()) {
            throw ValidationException::withMessages(['event_id' => __('social.event_unpublished')]);
        }
        $connected = SocialAccount::pluck('network')->all();
        foreach ($data['networks'] as $network) {
            $error = match (true) {
                ! Networks::available($network) => 'social.unavailable',
                ! in_array($network, $connected, true) => 'social.not_connected',
                Networks::needsImage($network) && $event->coverUrl() === null => 'social.needs_image',
                default => null,
            };
            if ($error !== null) {
                throw ValidationException::withMessages(['networks' => __($error, ['network' => __("analytics.source.{$network}")])]);
            }
        }
        // Le même texte part partout : il tient dans la limite du réseau le plus court.
        $max = min(array_map(Networks::maxText(...), $data['networks']));
        $request->validate(['text' => ["max:{$max}"]]);

        $post = DB::transaction(function () use ($data, $request) {
            $post = SocialPost::create([
                'event_id' => $data['event_id'],
                'text' => trim($data['text']),
                'scheduled_at' => $data['scheduled_at'] ?? now(),
                'created_by' => $request->user()->id,
            ]);
            foreach ($data['networks'] as $network) {
                $post->targets()->create(['network' => $network]);
            }

            return $post;
        });
        if (($data['scheduled_at'] ?? null) === null) {
            $this->publisher->start($post);
        }

        return response()->json(['data' => $this->detail($post->refresh())], 201);
    }

    public function show(string $id): JsonResponse
    {
        return response()->json(['data' => $this->detail(SocialPost::findOrFail($id))]);
    }

    /** Une publication programmée s'annule (elle disparaît) ; une publication partie reste. */
    public function destroy(string $id): Response
    {
        DB::transaction(function () use ($id) {
            $post = SocialPost::lockForUpdate()->findOrFail($id);
            if ($post->status !== SocialPost::SCHEDULED) {
                throw ValidationException::withMessages(['status' => __('social.already_published')]);
            }
            $post->delete();
        });

        return response()->noContent();
    }

    /** @return array<string, mixed> */
    private function summary(SocialPost $post): array
    {
        return [
            'id' => $post->id,
            'text' => $post->text,
            'status' => $post->status,
            'event' => $post->event ? ['id' => $post->event->id, 'title' => $post->event->title] : null,
            'scheduled_at' => $post->scheduled_at?->toIso8601String(),
            'published_at' => $post->published_at?->toIso8601String(),
            'targets' => $post->targets->sortBy(fn (SocialTarget $target) => array_search($target->network, Networks::NAMES, true))->values()
                ->map(fn (SocialTarget $target) => [
                    'network' => $target->network,
                    'status' => $target->status,
                    'url' => $target->url,
                    'error' => $target->error ? __("social.errors.{$target->error}") : null,
                ]),
        ];
    }

    /** @return array<string, mixed> */
    private function detail(SocialPost $post): array
    {
        $post->loadMissing(['event', 'targets']);
        $networks = $post->targets->pluck('network')->all();
        // Visites venues de chaque réseau (tous liens confondus) depuis le jour de la publication, jour
        // compté à l'heure du lieu comme event_visits.
        $visits = $post->published_at === null || $post->event === null ? collect() : EventVisit::where('event_id', $post->event_id)
            ->whereIn('source', $networks)->where('day', '>=', $post->published_at->copy()->setTimezone($post->event->timezone)->toDateString())
            ->groupBy('source')->selectRaw('source, sum(visits) as visits')->pluck('visits', 'source');
        // Ventes : commandes payées arrivées par le lien de la publication, par réseau et par devise.
        $sales = Order::paidSales()->where('campaign_id', $post->id)
            ->selectRaw('referral, currency, count(*) as orders, sum(total) as revenue')->groupBy('referral', 'currency')->get();

        return [
            ...$this->summary($post),
            'results' => collect($networks)->mapWithKeys(fn (string $network) => [$network => [
                'link' => SocialPublisher::link($post, $network),
                'visits' => (int) ($visits[$network] ?? 0),
                'sales' => $sales->where('referral', $network)->values()
                    ->map(fn ($row) => ['currency' => $row->currency, 'orders' => (int) $row->orders, 'revenue' => (int) $row->revenue]),
            ]]),
        ];
    }
}
