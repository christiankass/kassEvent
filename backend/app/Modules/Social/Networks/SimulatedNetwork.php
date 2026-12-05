<?php

namespace App\Modules\Social\Networks;

use App\Modules\Social\Models\SocialAccount;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/** Mode démo : rien ne part, la publication va au journal du serveur. */
final class SimulatedNetwork implements Network
{
    public function __construct(private readonly string $network) {}

    public function publish(SocialAccount $account, string $text, string $link, ?string $image): array
    {
        Log::info("[{$this->network} simulé] publication", ['account' => $account->name, 'text' => $text, 'link' => $link, 'image' => $image]);

        return ['external_id' => 'sim-'.Str::uuid(), 'url' => null];
    }
}
