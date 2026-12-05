<?php

namespace App\Modules\Social\Networks;

/** Réseaux proposés et leurs règles (config/social.php). */
final class Networks
{
    public const NAMES = ['facebook', 'instagram', 'linkedin', 'tiktok'];

    /** « simulated » (jamais en production : le réseau est alors coupé) ou « off ». */
    public static function mode(string $network): string
    {
        return config("social.networks.{$network}.mode") === 'simulated' && ! app()->isProduction() ? 'simulated' : 'off';
    }

    public static function available(string $network): bool
    {
        return self::mode($network) !== 'off';
    }

    public static function demo(string $network): bool
    {
        return self::mode($network) === 'simulated';
    }

    public static function maxText(string $network): int
    {
        return (int) config("social.networks.{$network}.max_text");
    }

    public static function needsImage(string $network): bool
    {
        return (bool) config("social.networks.{$network}.needs_image");
    }

    public function for(string $network): Network
    {
        return match (self::mode($network)) {
            'simulated' => new SimulatedNetwork($network),
            default => throw new PublishFailed('network_off'),
        };
    }
}
