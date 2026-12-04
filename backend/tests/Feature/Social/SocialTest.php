<?php

namespace Tests\Feature\Social;

use App\Models\User;
use App\Modules\Events\Models\Event;
use App\Modules\Social\Models\SocialPost;
use App\Modules\Social\Models\SocialTarget;
use App\Modules\Tenancy\Models\Organization;
use App\Modules\Tenancy\Support\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class SocialTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Organization $organization;

    private array $event;

    private string $free;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        Storage::fake('public');
        $this->owner = User::factory()->create();
        $this->owner->forceFill(['two_factor_secret' => 'SECRET', 'two_factor_confirmed_at' => now()])->save();
        $this->organization = $this->createOrganization($this->owner);
        Sanctum::actingAs($this->owner);
        $this->event = $this->postJson('/api/v1/events', [
            'title' => 'Concert du Fleuve', 'starts_at' => now()->addWeek()->format('Y-m-d').'T19:00',
            'venue_name' => 'Salle du Fleuve', 'city' => 'Kinshasa',
        ], $this->headers())->json('data');
        $this->free = $this->postJson("/api/v1/events/{$this->event['id']}/ticket-types", ['name' => 'Entrée', 'price' => '0', 'quantity' => 100], $this->headers())->json('data.id');
        $this->postJson("/api/v1/events/{$this->event['id']}/publish", [], $this->headers())->assertOk();
    }

    private function headers(?Organization $organization = null): array
    {
        return ['X-Organization-Id' => ($organization ?? $this->organization)->id];
    }

    private function connect(string $network): string
    {
        return $this->postJson('/api/v1/social/accounts', ['network' => $network], $this->headers())->assertCreated()->json('data.id');
    }

    public function test_a_post_goes_to_each_connected_network_with_a_tracked_link(): void
    {
        Log::spy();
        $this->getJson('/api/v1/social', $this->headers())->assertOk()
            ->assertJsonPath('networks.facebook.demo', true)->assertJsonPath('networks.facebook.account', null)
            ->assertJsonPath('networks.instagram.needs_image', true);

        $facebook = $this->connect('facebook');
        $this->connect('linkedin');
        $this->postJson('/api/v1/social/accounts', ['network' => 'facebook'], $this->headers())->assertUnprocessable();
        $this->getJson('/api/v1/social', $this->headers())->assertJsonPath('networks.facebook.account.id', $facebook)
            ->assertJsonPath('networks.facebook.account.name', $this->organization->name);

        // Réseau non connecté, ou qui demande une image absente : refusé.
        $post = ['event_id' => $this->event['id'], 'text' => 'Le concert approche !'];
        $this->postJson('/api/v1/social/posts', [...$post, 'networks' => ['tiktok']], $this->headers())->assertJsonValidationErrors('networks');
        $this->connect('instagram');
        $this->postJson('/api/v1/social/posts', [...$post, 'networks' => ['instagram']], $this->headers())->assertJsonValidationErrors('networks');
        // Le texte tient dans la limite du réseau le plus court (LinkedIn : 3000).
        $this->postJson('/api/v1/social/posts', [...$post, 'text' => str_repeat('a', 3001), 'networks' => ['facebook', 'linkedin']], $this->headers())
            ->assertJsonValidationErrors('text');

        $created = $this->postJson('/api/v1/social/posts', [...$post, 'networks' => ['facebook', 'linkedin']], $this->headers())
            ->assertCreated()->assertJsonPath('data.status', 'published')
            ->assertJsonPath('data.targets.0.network', 'facebook')->assertJsonPath('data.targets.0.status', 'published')
            ->json('data');
        $link = config('app.frontend_url')."/e/{$this->event['slug']}?src=facebook&cmp={$created['id']}";
        $this->assertSame($link, $created['results']['facebook']['link']);
        Log::shouldHaveReceived('info')->withArgs(fn ($text, $context = []) => $text === '[facebook simulé] publication' && $context['link'] === $link);

        // Une vente venue du lien Facebook revient à la publication.
        app(TenantContext::class)->clear();
        auth()->forgetGuards();
        $this->postJson("/api/v1/public/events/{$this->event['slug']}/visits", ['source' => 'facebook'])->assertSuccessful();
        $this->postJson("/api/v1/public/events/{$this->event['slug']}/orders", [
            'items' => [['ticket_type_id' => $this->free, 'quantity' => 1]], 'name' => 'Grace', 'email' => 'grace@example.com',
            'referral' => 'facebook', 'campaign_id' => $created['id'],
        ])->assertCreated();
        Sanctum::actingAs($this->owner);
        $this->getJson("/api/v1/social/posts/{$created['id']}", $this->headers())->assertOk()
            ->assertJsonPath('data.results.facebook.visits', 1)->assertJsonPath('data.results.facebook.sales.0.orders', 1)
            ->assertJsonPath('data.results.linkedin.sales', []);

        // Une publication partie ne s'annule plus.
        $this->deleteJson("/api/v1/social/posts/{$created['id']}", [], $this->headers())->assertUnprocessable();
    }

    public function test_a_scheduled_post_waits_for_its_time_and_can_be_cancelled(): void
    {
        $this->connect('facebook');
        $this->post("/api/v1/events/{$this->event['id']}/cover", ['cover' => UploadedFile::fake()->image('affiche.jpg', 1200, 630)], [...$this->headers(), 'Accept' => 'application/json'])->assertOk();
        $this->connect('tiktok');
        $later = now()->addHour()->toIso8601String();
        $first = $this->postJson('/api/v1/social/posts', ['event_id' => $this->event['id'], 'text' => 'Bientôt', 'networks' => ['facebook', 'tiktok'], 'scheduled_at' => $later], $this->headers())
            ->assertCreated()->assertJsonPath('data.status', 'scheduled')->json('data.id');
        $second = $this->postJson('/api/v1/social/posts', ['event_id' => $this->event['id'], 'text' => 'Annulée', 'networks' => ['facebook'], 'scheduled_at' => $later], $this->headers())
            ->assertCreated()->json('data.id');
        $this->deleteJson("/api/v1/social/posts/{$second}", [], $this->headers())->assertNoContent();

        // Compte TikTok déconnecté avant l'heure : ce réseau échoue, Facebook part quand même.
        $tiktok = $this->getJson('/api/v1/social', $this->headers())->json('networks.tiktok.account.id');
        $this->deleteJson("/api/v1/social/accounts/{$tiktok}", [], $this->headers())->assertNoContent();
        $this->travel(2)->hours();
        $this->artisan('social:dispatch')->assertSuccessful();

        $this->getJson("/api/v1/social/posts/{$first}", $this->headers())->assertJsonPath('data.status', 'partial')
            ->assertJsonPath('data.targets.1.status', 'failed')->assertJsonPath('data.targets.1.error', 'Account disconnected before publishing');
        $this->getJson("/api/v1/social/posts/{$second}", $this->headers())->assertNotFound();
    }

    public function test_a_post_whose_event_was_withdrawn_fails_without_a_publication_date(): void
    {
        $this->connect('facebook');
        $post = $this->postJson('/api/v1/social/posts', [
            'event_id' => $this->event['id'], 'text' => 'Bientôt', 'networks' => ['facebook'], 'scheduled_at' => now()->addHour()->toIso8601String(),
        ], $this->headers())->assertCreated()->json('data.id');

        // Événement dépublié avant l'heure : la publication échoue, sans date de publication.
        $this->postJson("/api/v1/events/{$this->event['id']}/unpublish", [], $this->headers())->assertOk();
        $this->travel(2)->hours();
        $this->artisan('social:dispatch')->assertSuccessful();

        $this->getJson("/api/v1/social/posts/{$post}", $this->headers())->assertOk()
            ->assertJsonPath('data.status', 'failed')->assertJsonPath('data.published_at', null)
            ->assertJsonPath('data.targets.0.error', 'Event unpublished before publishing');

        // Événement mis à la corbeille : la publication reste lisible, sans lien.
        app(TenantContext::class)->run($this->organization->id, fn () => Event::findOrFail($this->event['id'])->delete());
        $this->getJson("/api/v1/social/posts/{$post}", $this->headers())->assertOk()->assertJsonPath('data.results.facebook.link', null);
    }

    public function test_posts_and_accounts_are_isolated_and_need_the_permission(): void
    {
        $account = $this->connect('facebook');
        $post = $this->postJson('/api/v1/social/posts', ['event_id' => $this->event['id'], 'text' => 'x', 'networks' => ['facebook']], $this->headers())->json('data.id');

        $other = User::factory()->create();
        $other->forceFill(['two_factor_secret' => 'SECRET', 'two_factor_confirmed_at' => now()])->save();
        $otherOrganization = $this->createOrganization($other);
        Sanctum::actingAs($other);
        $this->getJson("/api/v1/social/posts/{$post}", $this->headers($otherOrganization))->assertNotFound();
        $this->deleteJson("/api/v1/social/accounts/{$account}", [], $this->headers($otherOrganization))->assertNotFound();
        $this->getJson('/api/v1/social', $this->headers($otherOrganization))->assertJsonPath('data', [])->assertJsonPath('networks.facebook.account', null);
        // Événement d'une autre organisation : invisible.
        $this->postJson('/api/v1/social/accounts', ['network' => 'facebook'], $this->headers($otherOrganization))->assertCreated();
        $this->postJson('/api/v1/social/posts', ['event_id' => $this->event['id'], 'text' => 'x', 'networks' => ['facebook']], $this->headers($otherOrganization))
            ->assertJsonValidationErrors('event_id');

        app(TenantContext::class)->run($this->organization->id, fn () => $this->assertSame(1, SocialTarget::count()) || $this->assertSame(1, SocialPost::count()));
    }
}
