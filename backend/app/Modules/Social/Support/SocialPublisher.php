<?php

namespace App\Modules\Social\Support;

use App\Modules\Campaigns\Support\CampaignLinks;
use App\Modules\Communication\Support\ProviderErrors;
use App\Modules\Social\Jobs\PublishSocialPost;
use App\Modules\Social\Models\SocialAccount;
use App\Modules\Social\Models\SocialPost;
use App\Modules\Social\Models\SocialTarget;
use App\Modules\Social\Networks\Networks;
use App\Modules\Social\Networks\PublishFailed;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Départ et publication d'une publication sur ses réseaux. Chaque réseau est réservé avant l'envoi :
 * une publication relancée après une panne ne repart jamais deux fois sur le même réseau.
 */
final class SocialPublisher
{
    public function __construct(private readonly Networks $networks) {}

    /** Programmée (ou à publier tout de suite) : passe en cours et part dans la file ; faux si elle est déjà partie. */
    public function start(SocialPost $post): bool
    {
        $started = DB::transaction(function () use ($post) {
            $post = SocialPost::lockForUpdate()->find($post->id);
            if ($post?->status !== SocialPost::SCHEDULED) {
                return null;
            }
            $post->forceFill(['status' => SocialPost::PUBLISHING])->save();

            return $post;
        });
        if ($started !== null) {
            PublishSocialPost::dispatch($started->organization_id, $started->id)->afterCommit();
        }

        return $started !== null;
    }

    public function publish(SocialPost $post): void
    {
        $post->loadMissing('event');
        // Événement dépublié (ou supprimé) depuis la programmation : son lien mènerait à une page fermée.
        if ($post->event === null || ! $post->event->isPublished()) {
            $this->abandon($post, error: 'event_unpublished');

            return;
        }
        // Réservés par un essai interrompu en plein envoi : comptés en échec, jamais republiés.
        $this->fail($post, [SocialTarget::PUBLISHING], 'provider_unavailable');
        $accounts = SocialAccount::all()->keyBy('network');

        foreach ($post->targets()->where('status', SocialTarget::QUEUED)->get() as $target) {
            if (! $this->move($target, SocialTarget::QUEUED, SocialTarget::PUBLISHING)) {
                continue;
            }
            try {
                $account = $accounts[$target->network] ?? throw new PublishFailed('not_connected');
                $result = $this->networks->for($target->network)->publish($account, $post->text, (string) self::link($post, $target->network), $post->event->coverUrl());
            } catch (PublishFailed $e) {
                SocialTarget::whereKey($target->id)->update(['status' => SocialTarget::FAILED, 'error' => $e->getMessage()]);

                continue;
            } catch (Throwable $e) {
                if (! ProviderErrors::mayHaveDelivered($e)) {
                    // Refus net (limite de débit…) : rien n'est parti, ce réseau attend le prochain essai.
                    $this->move($target, SocialTarget::PUBLISHING, SocialTarget::QUEUED);

                    throw $e;
                }
                // Coupure : le réseau a peut-être publié ; jamais republié (pas de doublon sur la page).
                report($e);
                SocialTarget::whereKey($target->id)->update(['status' => SocialTarget::FAILED, 'error' => 'unknown']);

                continue;
            }
            // Parti : hors du try, pour qu'un échec ici ne remette jamais le réseau en file (il resterait
            // « en cours », puis compté en échec par l'essai suivant, sans republier).
            SocialTarget::whereKey($target->id)->update([
                'status' => SocialTarget::PUBLISHED,
                'external_id' => mb_substr((string) $result['external_id'], 0, 100),
                'url' => $result['url'] !== null && strlen($result['url']) <= 500 ? $result['url'] : null,
                'published_at' => now(),
            ]);
        }

        $this->finish($post);
    }

    /**
     * Essais épuisés : les réseaux encore en file ou réservés passent en échec.
     *
     * @param  list<string>  $statuses
     */
    public function abandon(SocialPost $post, string $error = 'provider_unavailable'): void
    {
        $this->fail($post, [SocialTarget::QUEUED, SocialTarget::PUBLISHING], $error);
        $this->finish($post);
    }

    /** @param  list<string>  $statuses */
    private function fail(SocialPost $post, array $statuses, string $error): void
    {
        $post->targets()->whereIn('status', $statuses)->update(['status' => SocialTarget::FAILED, 'error' => $error]);
    }

    /** Lien de l'événement sur ce réseau : visites et ventes reviennent à la publication. */
    public static function link(SocialPost $post, string $network): ?string
    {
        return $post->event === null ? null : CampaignLinks::tracked($post->event, $network, $post->id);
    }

    private function move(SocialTarget $target, string $from, string $to): bool
    {
        return SocialTarget::whereKey($target->id)->where('status', $from)->update(['status' => $to]) === 1;
    }

    /** Tous les réseaux traités : publiée, en partie, ou en échec. */
    private function finish(SocialPost $post): void
    {
        $counts = $post->targets()->toBase()->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status');
        if (($counts[SocialTarget::QUEUED] ?? 0) + ($counts[SocialTarget::PUBLISHING] ?? 0) > 0) {
            return;
        }
        $published = (int) ($counts[SocialTarget::PUBLISHED] ?? 0);
        $status = match (true) {
            $published === 0 => SocialPost::FAILED,
            ($counts[SocialTarget::FAILED] ?? 0) > 0 => SocialPost::PARTIAL,
            default => SocialPost::PUBLISHED,
        };
        // Date de publication seulement si un réseau au moins a publié.
        SocialPost::whereKey($post->id)->where('status', SocialPost::PUBLISHING)
            ->update(['status' => $status, 'published_at' => $published > 0 ? now() : null]);
    }
}
