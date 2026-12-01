<?php

namespace App\Modules\Campaigns\Support\Transports;

use App\Modules\Audience\Models\Contact;
use App\Modules\Campaigns\Mail\CampaignMail;
use App\Modules\Campaigns\Models\Campaign;
use App\Modules\Campaigns\Models\CampaignMessage;
use Illuminate\Support\Facades\Mail;
use Throwable;

final class EmailTransport implements Transport
{
    public function available(): bool
    {
        return true;
    }

    /** Sans service d'envoi configuré, les e-mails restent dans le journal du serveur. */
    public function demo(): bool
    {
        return in_array(config('mail.default'), ['log', 'array'], true);
    }

    public function maxBody(): int
    {
        return 5000;
    }

    public function needsEvent(): bool
    {
        return false;
    }

    public function send(Campaign $campaign, Contact $contact, CampaignMessage $message): void
    {
        Mail::to($contact->email, $contact->name)->locale($contact->locale)->send(new CampaignMail($campaign, $contact, $message));
    }

    /** Le serveur d'envoi a peut-être accepté l'e-mail : jamais renvoyé. */
    public function mayRetry(Throwable $e): bool
    {
        return false;
    }
}
