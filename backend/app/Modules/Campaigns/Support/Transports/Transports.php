<?php

namespace App\Modules\Campaigns\Support\Transports;

use App\Modules\Campaigns\Models\Campaign;

/** Canal d'envoi de chaque campagne, selon Campaign::channel. */
final class Transports
{
    private const CLASSES = [
        Campaign::EMAIL => EmailTransport::class,
        Campaign::WHATSAPP => WhatsAppTransport::class,
        Campaign::SMS => SmsTransport::class,
    ];

    public function for(string $channel): Transport
    {
        return app(self::CLASSES[$channel]);
    }

    /** @return array<string, Transport> par canal */
    public function all(): array
    {
        return array_map(fn (string $class) => app($class), self::CLASSES);
    }
}
