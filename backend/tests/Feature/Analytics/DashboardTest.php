<?php

namespace Tests\Feature\Analytics;

use App\Models\User;
use App\Modules\Tenancy\Models\Organization;
use App\Modules\Tenancy\Support\TenantContext;
use App\Modules\Ticketing\Models\Order;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Organization $organization;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->owner = User::factory()->create();
        $this->owner->forceFill(['two_factor_secret' => 'SECRET', 'two_factor_confirmed_at' => now()])->save();
        $this->organization = $this->createOrganization($this->owner);
    }

    private function headers(?Organization $organization = null): array
    {
        return ['X-Organization-Id' => ($organization ?? $this->organization)->id];
    }

    /** Événement publié avec un billet à 20 (USD) ou 20 000 (CDF). @return array{0: array, 1: string} */
    private function event(string $title, string $currency, ?Organization $organization = null, int $inDays = 7, ?User $as = null): array
    {
        Sanctum::actingAs($as ?? $this->owner);
        $event = $this->postJson('/api/v1/events', [
            'title' => $title, 'starts_at' => now()->addDays($inDays)->format('Y-m-d').'T19:00', 'currency' => $currency,
            'venue_name' => 'Salle du Fleuve', 'city' => 'Kinshasa', 'capacity' => 100,
        ], $this->headers($organization))->assertCreated()->json('data');
        $ticket = $this->postJson("/api/v1/events/{$event['id']}/ticket-types", ['name' => 'Standard', 'price' => $currency === 'CDF' ? '20000' : '20', 'quantity' => 100], $this->headers($organization))->json('data.id');
        $this->postJson("/api/v1/events/{$event['id']}/publish", [], $this->headers($organization))->assertOk();
        $this->leave();

        return [$event, $ticket];
    }

    private function leave(): void
    {
        app(TenantContext::class)->clear();
        auth()->forgetGuards();
    }

    private function buy(array $event, string $ticket, int $quantity, ?string $referral = null, ?string $campaign = null): string
    {
        $order = $this->postJson("/api/v1/public/events/{$event['slug']}/orders", [
            'items' => [['ticket_type_id' => $ticket, 'quantity' => $quantity]], 'name' => 'Acheteur', 'email' => 'a@example.com',
            'payment' => ['method' => 'mobile_money', 'operator' => 'orange', 'phone' => '0841234567'], 'referral' => $referral, 'campaign_id' => $campaign,
        ])->assertCreated();
        $this->travel(10)->seconds();
        $this->getJson("/api/v1/public/orders/{$order->json('data.id')}?key={$order->json('access_key')}")->assertJsonPath('data.status', 'paid');

        return $order->json('data.id');
    }

    private function dashboard(int $days = 30)
    {
        Sanctum::actingAs($this->owner);

        return $this->getJson("/api/v1/dashboard?days={$days}", $this->headers())->assertOk();
    }

    public function test_the_dashboard_adds_up_every_event_per_currency_and_compares_with_the_previous_period(): void
    {
        [$concert, $standard] = $this->event('Concert du Fleuve', 'USD');
        [$gala, $place] = $this->event('Gala', 'CDF', inDays: 20);
        $this->postJson("/api/v1/public/events/{$concert['slug']}/visits", ['source' => 'whatsapp'])->assertNoContent();
        $this->postJson("/api/v1/public/events/{$gala['slug']}/visits", ['source' => 'facebook'])->assertNoContent();

        $this->buy($concert, $standard, 2, 'whatsapp');
        $this->buy($gala, $place, 1, 'facebook');
        // Vente d'il y a 40 jours : dans la période précédente des 30 jours, hors des 7 jours.
        $old = $this->buy($concert, $standard, 1);
        app(TenantContext::class)->run($this->organization->id, fn () => Order::whereKey($old)->update(['paid_at' => now()->subDays(40)]));

        $data = $this->dashboard()->assertJsonPath('data.period.days', 30)->assertJsonPath('data.has_events', true)
            ->assertJsonPath('data.visits', 2)->assertJsonCount(30, 'data.daily')->json('data');

        $sales = collect($data['sales'])->keyBy('currency');
        $this->assertSame(4000, $sales['USD']['revenue']);
        $this->assertSame(2, $sales['USD']['tickets']);
        $this->assertSame(2000, $sales['USD']['previous_revenue']);
        $this->assertLessThan(4000, $sales['USD']['net']);
        $this->assertSame(2000000, $sales['CDF']['revenue']);
        $this->assertSame(0, $sales['CDF']['previous_revenue']);

        $today = end($data['daily']);
        $this->assertSame(['tickets' => 3, 'visits' => 2], collect($today)->only(['tickets', 'visits'])->all());
        $this->assertEqualsCanonicalizing(['USD' => 4000, 'CDF' => 2000000], $today['revenue']);

        $sources = collect($data['sources'])->keyBy('source');
        $this->assertSame(1, $sources['whatsapp']['orders']);
        $this->assertSame([['currency' => 'USD', 'orders' => 1, 'revenue' => 4000]], $sources['whatsapp']['sales']);

        $this->assertSame(['Concert du Fleuve', 'Gala'], array_column($data['upcoming'], 'title'));
        $this->assertSame(3, $data['upcoming'][0]['tickets_sold']);
        $this->assertSame(100, $data['upcoming'][0]['capacity']);

        // Sur 7 jours, l'ancienne vente sort de la comparaison.
        $this->assertSame(0, collect($this->dashboard(7)->json('data.sales'))->firstWhere('currency', 'USD')['previous_revenue']);
        $this->getJson('/api/v1/dashboard?days=12', $this->headers())->assertJsonValidationErrors('days');
    }

    public function test_campaigns_and_posts_are_ranked_by_the_sales_they_brought(): void
    {
        [$concert, $standard] = $this->event('Concert du Fleuve', 'USD');
        Sanctum::actingAs($this->owner);
        $this->postJson('/api/v1/social/accounts', ['network' => 'facebook'], $this->headers())->assertCreated();
        $post = $this->postJson('/api/v1/social/posts', ['event_id' => $concert['id'], 'text' => 'Venez !', 'networks' => ['facebook']], $this->headers())
            ->assertCreated()->json('data.id');
        $this->leave();
        $this->buy($concert, $standard, 1, 'facebook', $post);
        // Un réseau où la publication n'est pas partie : ne lui compte pas.
        $this->buy($concert, $standard, 1, 'instagram', $post);

        $marketing = $this->dashboard()->json('data.marketing');
        $this->assertSame('social', $marketing[0]['kind']);
        $this->assertSame(['facebook'], $marketing[0]['channels']);
        $this->assertSame(1, $marketing[0]['orders']);
        $this->assertSame('Concert du Fleuve', $marketing[0]['title']);
    }

    public function test_another_organization_is_never_counted(): void
    {
        $stranger = User::factory()->create();
        $other = $this->createOrganization($stranger, 'Autre');
        [$foreign, $ticket] = $this->event('Ailleurs', 'USD', $other, as: $stranger);
        $this->buy($foreign, $ticket, 3);

        // Sans événement : rien n'est calculé, l'écran propose le premier.
        $this->dashboard()->assertJsonPath('data.has_events', false)->assertJsonMissingPath('data.sales');

        $this->event('Chez nous', 'USD');
        $this->dashboard()->assertJsonPath('data.has_events', true)->assertJsonPath('data.sales', [])
            ->assertJsonPath('data.upcoming.0.title', 'Chez nous')->assertJsonCount(1, 'data.upcoming')->assertJsonPath('data.visits', 0);
    }
}
