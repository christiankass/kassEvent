<?php

namespace App\Modules\Campaigns\Support\Transports;

use App\Modules\Audience\Models\Contact;
use App\Modules\Campaigns\Models\Campaign;
use App\Modules\Campaigns\Models\CampaignMessage;
use App\Modules\Campaigns\Support\CampaignLinks;
use App\Modules\Communication\Support\ProviderErrors;
use App\Modules\Communication\Support\SmsSender;
use App\Modules\Tenancy\Support\TenantKeys;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * SMS : « Organisation : texte », puis un lien court vers l'événement (suivi des clics) et un lien
 * court de désinscription. Pas d'accusé de lecture.
 */
final class SmsTransport implements Transport
{
    /** Texte de l'organisateur : deux ou trois SMS au plus avec le nom et les liens. */
    public const MAX_TEXT = 320;

    public function __construct(private readonly SmsSender $sms) {}

    public function available(): bool
    {
        return SmsSender::available();
    }

    public function demo(): bool
    {
        return SmsSender::simulated();
    }

    public function maxBody(): int
    {
        return self::MAX_TEXT;
    }

    public function needsEvent(): bool
    {
        return true;
    }

    public function send(Campaign $campaign, Contact $contact, CampaignMessage $message): void
    {
        $link = CampaignLinks::shortUrl($message->short_code ?? $this->shortCode($campaign, $message));
        $this->sms->send($contact->phone, self::text($campaign->organization->name, $campaign->personalizedBody($contact->name), $link, $contact->locale));
    }

    /** Le SMS tel qu'il part (aussi pour l'aperçu) ; les retours à la ligne du texte deviennent des espaces. */
    public static function text(string $organization, string $body, string $link, ?string $locale = null): string
    {
        return __('campaigns.sms.text', [
            'organization' => $organization,
            'text' => trim(preg_replace('/\s+/u', ' ', $body)),
            'link' => $link,
            'stop' => $link.'/stop',
        ], $locale);
    }

    public function mayRetry(Throwable $e): bool
    {
        return ! ProviderErrors::mayHaveDelivered($e);
    }

    /** Code du lien court, unique sur la plateforme et rattaché à l'organisation (le lien arrive sans elle). */
    private function shortCode(Campaign $campaign, CampaignMessage $message): string
    {
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $code = Str::random(8);
            try {
                TenantKeys::remember($code, $campaign->organization_id);
            } catch (UniqueConstraintViolationException) {
                continue;
            }
            CampaignMessage::whereKey($message->id)->update(['short_code' => $code]);

            return $message->short_code = $code;
        }

        throw new RuntimeException('Aucun code de lien court libre.');
    }
}
