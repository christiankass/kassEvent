<?php

use App\Modules\Tenancy\Database\RowLevelSecurity;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Publications sur les réseaux sociaux (module Social).
 *
 * - social_accounts : la page ou le compte de l'organisation sur chaque réseau (un par réseau),
 *   avec son jeton chiffré. En mode démo, le compte est simulé.
 * - social_posts : un texte qui met en avant un événement, publié tout de suite ou à une date choisie.
 * - social_targets : la publication sur chaque réseau choisi (publiée, ou en échec avec sa raison).
 *   Le lien de chaque réseau porte ?src=<réseau>&cmp=<publication> : visites et ventes lui reviennent.
 * - Même permission que les campagnes (campaigns.manage).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('social_accounts', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('organization_id')->constrained()->cascadeOnDelete();
            $table->string('network', 20);
            $table->string('name', 150);
            $table->string('external_id', 100)->nullable();
            $table->text('token')->nullable();
            $table->timestamp('token_expires_at')->nullable();
            $table->foreignUuid('connected_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['organization_id', 'network']);
        });
        RowLevelSecurity::enable('social_accounts');

        Schema::create('social_posts', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('event_id')->constrained()->cascadeOnDelete();
            $table->text('text');
            $table->string('status', 20)->default('scheduled'); // scheduled, publishing, published, partial, failed
            $table->timestamp('scheduled_at')->nullable();
            $table->timestamp('published_at')->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['organization_id', 'created_at']);
            $table->index(['status', 'scheduled_at']);
        });
        RowLevelSecurity::enable('social_posts');

        Schema::create('social_targets', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('social_post_id')->constrained()->cascadeOnDelete();
            $table->string('network', 20);
            $table->string('status', 20)->default('queued'); // queued, publishing, published, failed
            $table->string('external_id', 100)->nullable();
            $table->string('url', 500)->nullable();
            $table->string('error', 60)->nullable();
            $table->timestamp('published_at')->nullable();

            $table->unique(['social_post_id', 'network']);
        });
        RowLevelSecurity::enable('social_targets');
    }

    public function down(): void
    {
        Schema::dropIfExists('social_targets');
        Schema::dropIfExists('social_posts');
        Schema::dropIfExists('social_accounts');
    }
};
