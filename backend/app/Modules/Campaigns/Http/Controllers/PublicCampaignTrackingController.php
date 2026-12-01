<?php

namespace App\Modules\Campaigns\Http\Controllers;

use App\Modules\Campaigns\Models\Campaign;
use App\Modules\Campaigns\Models\CampaignMessage;
use App\Modules\Campaigns\Support\CampaignLinks;
use App\Modules\Campaigns\Support\CampaignSender;
use App\Modules\Tenancy\Support\TenantKeys;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Response;

/**
 * Suivi d'une campagne, sans compte : ouverture (image invisible), clic sur le bouton et liens courts des SMS. Identifiants
 * aléatoires de la campagne et de l'envoi ; le clic ne mène qu'à la page de l'événement de la campagne.
 */
final class PublicCampaignTrackingController
{
    /** GIF transparent de 1 × 1 pixel. */
    private const PIXEL = 'R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7';

    public function __construct(private readonly CampaignSender $sender) {}

    public function open(string $campaign, string $message): Response
    {
        TenantKeys::within($campaign, function () use ($campaign, $message) {
            $found = $this->find($campaign, $message);
            if ($found !== null) {
                $this->sender->opened($found);
            }
        });

        // Toujours la même image, même pour un lien inconnu : rien à apprendre en la demandant.
        return response(base64_decode(self::PIXEL), 200, [
            'Content-Type' => 'image/gif',
            'Cache-Control' => 'no-store, private',
        ]);
    }

    public function click(string $campaign, string $message): RedirectResponse
    {
        $url = TenantKeys::within($campaign, function () use ($campaign, $message) {
            $found = $this->find($campaign, $message);
            if ($found === null) {
                return null;
            }
            $this->sender->clicked($found);

            return CampaignLinks::eventUrl($found->campaign->load('event'));
        });

        return $this->away($url);
    }

    /**
     * Lien court d'un SMS ({app}/s/{code}, que le site renvoie ici) : clic noté, puis page de
     * l'événement. Code inconnu : l'accueil du site.
     */
    public function link(string $code): RedirectResponse
    {
        return $this->away(TenantKeys::withinCode($code, function () use ($code) {
            $found = $this->byCode($code, ['campaign.event']);
            if ($found === null) {
                return null;
            }
            $this->sender->clicked($found);

            return CampaignLinks::eventUrl($found->campaign);
        }));
    }

    /** « STOP » d'un SMS ({app}/s/{code}/stop) : la page de désinscription du contact, qui demande confirmation. */
    public function stop(string $code): RedirectResponse
    {
        return $this->away(TenantKeys::withinCode($code, fn () => $this->byCode($code, ['campaign', 'contact'])?->contact?->unsubscribeUrl()));
    }

    /** Lien inconnu : l'accueil du site. */
    private function away(?string $url): RedirectResponse
    {
        return redirect()->away($url ?? (string) config('app.frontend_url'));
    }

    /** @param  list<string>  $with */
    private function byCode(string $code, array $with): ?CampaignMessage
    {
        return $this->sent(CampaignMessage::with($with)->where('short_code', $code)->first());
    }

    private function find(string $campaign, string $message): ?CampaignMessage
    {
        return $this->sent(CampaignMessage::with('campaign')->where('campaign_id', $campaign)->find($message));
    }

    /** Seulement l'envoi d'une campagne partie. */
    private function sent(?CampaignMessage $found): ?CampaignMessage
    {
        return in_array($found?->campaign->status, [Campaign::SENDING, Campaign::SENT], true) ? $found : null;
    }
}
