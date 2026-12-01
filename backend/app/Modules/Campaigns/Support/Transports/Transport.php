<?php

namespace App\Modules\Campaigns\Support\Transports;

use App\Modules\Audience\Models\Contact;
use App\Modules\Campaigns\Models\Campaign;
use App\Modules\Campaigns\Models\CampaignMessage;
use Throwable;

/** Canal d'envoi d'une campagne : ce qu'il permet, et l'envoi d'un message à un contact. */
interface Transport
{
    /** Proposé aux organisateurs (service branché, ou simulé hors production). */
    public function available(): bool;

    /** Simulé : rien ne part vraiment, l'écran le signale. */
    public function demo(): bool;

    /** Longueur maximale du texte de l'organisateur. */
    public function maxBody(): int;

    /** Le message porte toujours un lien vers l'événement : il en faut un. */
    public function needsEvent(): bool;

    /** Envoie ; DeliveryFailed : refus du destinataire (compté en échec, sans nouvel essai). */
    public function send(Campaign $campaign, Contact $contact, CampaignMessage $message): void;

    /** Après une autre erreur : vrai si rien n'est parti et que le message peut attendre le prochain essai. */
    public function mayRetry(Throwable $e): bool;
}
