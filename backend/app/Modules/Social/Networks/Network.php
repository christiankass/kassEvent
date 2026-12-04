<?php

namespace App\Modules\Social\Networks;

use App\Modules\Social\Models\SocialAccount;

/** Publication sur un réseau. Refus définitif (texte refusé, compte révoqué…) : PublishFailed ; panne : autre exception. */
interface Network
{
    /** @return array{external_id: string, url: ?string} */
    public function publish(SocialAccount $account, string $text, string $link, ?string $image): array;
}
