<?php

namespace App\Modules\Campaigns\Support;

use App\Modules\Campaigns\Models\Campaign;
use App\Modules\Events\Models\Event;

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

        return self::tracked($event, $campaign->channel, $campaign->id);
    }

    /** Lien suivi : la source (canal ou réseau) et la campagne ou publication qui l'a envoyé. */
    public static function tracked(Event $event, string $source, string $id): string
    {
        return $event->publicUrl().'?'.http_build_query(['src' => $source, 'cmp' => $id]);
    }

    /** Lien court d'un SMS, sans « https:// » (les téléphones le reconnaissent quand même) : {app}/s/{code}. */
    public static function shortUrl(string $code): string
    {
        return preg_replace('#^https?://#', '', rtrim((string) config('app.frontend_url'), '/')).'/s/'.$code;
    }
}
