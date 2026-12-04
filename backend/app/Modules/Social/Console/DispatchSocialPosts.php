<?php

namespace App\Modules\Social\Console;

use App\Modules\Social\Models\SocialPost;
use App\Modules\Social\Support\SocialPublisher;
use App\Modules\Tenancy\Support\TenantContext;
use Illuminate\Console\Command;

/** Lance les publications programmées dont l'heure est venue (planifié chaque minute). */
final class DispatchSocialPosts extends Command
{
    protected $signature = 'social:dispatch';

    protected $description = 'Publie sur les réseaux les publications programmées arrivées à leur heure';

    public function handle(TenantContext $context, SocialPublisher $publisher): int
    {
        $context->eachOrganization(fn () => SocialPost::where('status', SocialPost::SCHEDULED)->where('scheduled_at', '<=', now())
            ->get()->each(fn (SocialPost $post) => $publisher->start($post)));

        return self::SUCCESS;
    }
}
