<?php

namespace App\Modules\Campaigns\Support;

use App\Modules\Campaigns\Models\Campaign;

final class CampaignLinks
{
    /**
     * Page publique de l'événement, marquée de la campagne : la page la retient et la joint à la
     * commande (statistiques par canal : e-mail, WhatsApp ou SMS ; ventes rapportées par la campagne).
     */
    public static function eventUrl(Campaign $campaign): string
    {
        $event = $campaign->event;
        if ($event === null || ! $event->isPublished()) {
            return (string) config('app.frontend_url');
        }

        return $event->publicUrl().'?'.http_build_query(['src' => $campaign->channel, 'cmp' => $campaign->id]);
    }

    /** Lien court d'un SMS, sans « https:// » (les téléphones le reconnaissent quand même) : {app}/s/{code}. */
    public static function shortUrl(string $code): string
    {
        return preg_replace('#^https?://#', '', rtrim((string) config('app.frontend_url'), '/')).'/s/'.$code;
    }
}
