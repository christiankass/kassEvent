<?php

namespace App\Modules\Campaigns\Support\Transports;

use App\Modules\Audience\Models\Contact;
use App\Modules\Campaigns\Models\Campaign;
use App\Modules\Campaigns\Models\CampaignMessage;
use App\Modules\Communication\Support\ProviderErrors;
use App\Modules\Communication\Support\WhatsAppAnnouncer;
use Throwable;

/** Annonce WhatsApp (modèle « kassevent_annonce ») : accusés et bouton « Ne plus recevoir » reviennent par le webhook de Meta. */
final class WhatsAppTransport implements Transport
{
    /** Préfixes des références : accusés (biz_opaque_callback_data) et bouton « Ne plus recevoir ». */
    public const CALLBACK = 'cmp:';

    public const STOP = 'stop:';

    public function __construct(private readonly WhatsAppAnnouncer $announcer) {}

    public function available(): bool
    {
        return WhatsAppAnnouncer::available();
    }

    public function demo(): bool
    {
        return WhatsAppAnnouncer::simulated();
    }

    public function maxBody(): int
    {
        return WhatsAppAnnouncer::MAX_TEXT;
    }

    public function needsEvent(): bool
    {
        return true;
    }

    public function send(Campaign $campaign, Contact $contact, CampaignMessage $message): void
    {
        $ref = $campaign->id.':'.$message->id;
        $this->announcer->send(
            $contact->phone,
            $contact->locale,
            ['name' => $contact->name, 'organization' => $campaign->organization->name, 'text' => $campaign->personalizedBody($contact->name)],
            self::CALLBACK.$ref,
            // Bouton « Voir l'événement » : {API}/public/campaigns/{{1}} → suivi du clic, puis page de l'événement.
            $campaign->id.'/messages/'.$message->id.'/click',
            self::STOP.$ref,
        );
    }

    public function mayRetry(Throwable $e): bool
    {
        return ! ProviderErrors::mayHaveDelivered($e);
    }
}
