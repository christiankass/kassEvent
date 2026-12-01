<?php

namespace App\Modules\Communication\Support;

use App\Modules\Communication\Channels\ChannelRegistry;
use App\Modules\Communication\Channels\DeliveryFailed;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * SMS des campagnes (contrat publié du module Communication), par Africa's Talking.
 *
 * Mode simulé (sans compte, jamais en production) : rien ne part, le texte va au journal ; un numéro
 * qui finit par 0000 simule un numéro refusé.
 */
final class SmsSender
{
    /** Alphabet GSM 03.38 : un SMS en compte 160 ; un seul autre caractère et il passe à 70 (UCS-2). */
    private const GSM = "@£\$¥èéùìòÇ\nØø\rÅåΔ_ΦΓΛΩΠΨΣΘΞÆæßÉ !\"#¤%&'()*+,-./0123456789:;<=>?¡ABCDEFGHIJKLMNOPQRSTUVWXYZÄÖÑÜ§¿abcdefghijklmnopqrstuvwxyzäöñüà";

    /** Extension GSM : chacun compte pour deux. */
    private const GSM_EXTENDED = '^{}\\[~]|€';

    /**
     * Typographie et accents français absents de l'alphabet GSM, remplacés : un seul « ô » ferait passer
     * tout le SMS à 70 caractères (deux fois plus de SMS facturés).
     */
    private const PLAIN = [
        '’' => "'", '‘' => "'", '“' => '"', '”' => '"', '–' => '-', '—' => '-', '…' => '...', "\u{00A0}" => ' ', "\u{202F}" => ' ',
        'â' => 'a', 'ê' => 'e', 'ë' => 'e', 'î' => 'i', 'ï' => 'i', 'ô' => 'o', 'û' => 'u', 'ü' => 'u', 'ÿ' => 'y', 'ç' => 'c',
        'À' => 'A', 'Â' => 'A', 'È' => 'E', 'Ê' => 'E', 'Ë' => 'E', 'Î' => 'I', 'Ï' => 'I', 'Ô' => 'O', 'Û' => 'U', 'Ù' => 'U',
        'œ' => 'oe', 'Œ' => 'OE',
    ];

    public static function available(): bool
    {
        return ChannelRegistry::enabled('sms');
    }

    public static function simulated(): bool
    {
        return ChannelRegistry::mode('sms') === 'simulated';
    }

    public static function normalize(string $text): string
    {
        // Guillemets français, avec leurs espaces : « ici » → "ici".
        return strtr(preg_replace(['/«\s*/u', '/\s*»/u'], '"', $text), self::PLAIN);
    }

    /** Nombre de SMS facturés pour ce texte (déjà normalisé) : 160/153 caractères en GSM, 70/67 sinon. */
    public static function segments(string $text): int
    {
        $length = 0;
        foreach (mb_str_split($text) as $char) {
            if (str_contains(self::GSM_EXTENDED, $char)) {
                $length += 2;
            } elseif (str_contains(self::GSM, $char)) {
                $length++;
            } else {
                // UCS-2 : compté en unités UTF-16 (un emoji en vaut deux).
                return self::split(intdiv(strlen(mb_convert_encoding($text, 'UTF-16BE', 'UTF-8')), 2), 70, 67);
            }
        }

        return self::split($length, 160, 153);
    }

    private static function split(int $length, int $single, int $part): int
    {
        return $length <= $single ? 1 : (int) ceil($length / $part);
    }

    /**
     * Envoie le SMS ; rend l'identifiant du prestataire. Numéro refusé (invalide, liste noire…) :
     * DeliveryFailed ; panne, clé refusée ou crédit épuisé : autre exception.
     *
     * @param  string  $phone  format international sans « + » (comme les numéros WhatsApp)
     */
    public function send(string $phone, string $text): string
    {
        $text = self::normalize($text);
        if (self::simulated()) {
            if (str_ends_with($phone, (string) config('messaging.simulated_failure_suffix'))) {
                throw new DeliveryFailed('invalid_phone_number');
            }
            Log::info('[sms simulé]', ['to' => $phone, 'text' => $text, 'segments' => self::segments($text)]);

            return 'sim-'.Str::uuid();
        }
        if (! self::available()) {
            throw new DeliveryFailed('channel_disabled');
        }

        $username = (string) config('messaging.sms.username') ?: throw new RuntimeException('AFRICASTALKING_USERNAME manquant.');
        $recipient = Http::baseUrl($username === 'sandbox' ? 'https://api.sandbox.africastalking.com' : 'https://api.africastalking.com')
            ->withHeaders(['apiKey' => (string) config('messaging.sms.api_key') ?: throw new RuntimeException('AFRICASTALKING_API_KEY manquant.')])
            ->acceptJson()->asForm()->timeout(15)->connectTimeout(5)
            ->post('/version1/messaging', array_filter([
                'username' => $username,
                'to' => '+'.$phone,
                'message' => $text,
                'from' => config('messaging.sms.sender_id'),
            ]))
            ->throw()->json('SMSMessageData.Recipients.0');

        // 100 traité, 101 envoyé, 102 en file : parti. 401 (contrôle), 402 (nom d'expéditeur), 405 (crédit) :
        // notre compte, à corriger puis retenter. Le reste (numéro invalide, liste noire, route…) : refus.
        return match ((int) ($recipient['statusCode'] ?? 0)) {
            100, 101, 102 => (string) $recipient['messageId'],
            401, 402, 405 => throw new RuntimeException("Africa's Talking : ".($recipient['status'] ?? 'refus')),
            default => throw new DeliveryFailed(Str::snake((string) ($recipient['status'] ?? 'rejected'))),
        };
    }
}
