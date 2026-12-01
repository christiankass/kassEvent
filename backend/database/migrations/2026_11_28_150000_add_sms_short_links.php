<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Campagnes SMS : chaque envoi porte un lien court (app.kassevent.com/s/{code}), 8 caractères
 * aléatoires au lieu de deux UUID.
 *
 * tenant_codes : comme tenant_keys (UUID), index global « code court → organisation » pour les
 * liens qui arrivent sans organisation ; séparé pour garder tenant_keys en uuid.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tenant_codes', function (Blueprint $table) {
            $table->string('code', 8)->primary();
            $table->foreignUuid('organization_id')->constrained()->cascadeOnDelete();
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::table('campaign_messages', function (Blueprint $table) {
            $table->string('short_code', 8)->nullable()->unique();
        });
    }

    public function down(): void
    {
        Schema::table('campaign_messages', function (Blueprint $table) {
            $table->dropColumn('short_code');
        });
        Schema::dropIfExists('tenant_codes');
    }
};
