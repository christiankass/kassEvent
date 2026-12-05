<?php

namespace App\Modules\Social\Jobs;

use App\Modules\Social\Models\SocialPost;
use App\Modules\Social\Support\SocialPublisher;
use App\Modules\Tenancy\Support\TenantContext;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Publie une publication sur ses réseaux. Relancée après une panne, elle ne republie pas sur un réseau déjà fait. */
final class PublishSocialPost implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** Sous le retry_after de la file (90 s). */
    public int $timeout = 80;

    /** @var list<int> */
    public array $backoff = [60, 300];

    public function __construct(public readonly string $organizationId, public readonly string $postId)
    {
        $this->onQueue('notifications');
    }

    public function handle(TenantContext $context, SocialPublisher $publisher): void
    {
        $context->run($this->organizationId, function () use ($publisher) {
            $post = SocialPost::find($this->postId);
            if ($post?->status === SocialPost::PUBLISHING) {
                $publisher->publish($post);
            }
        });
    }

    public function failed(): void
    {
        app(TenantContext::class)->run($this->organizationId, function () {
            $post = SocialPost::find($this->postId);
            if ($post !== null) {
                app(SocialPublisher::class)->abandon($post);
            }
        });
    }
}
