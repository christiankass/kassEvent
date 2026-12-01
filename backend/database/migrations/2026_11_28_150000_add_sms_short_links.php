<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Campagnes SMS : chaque envoi porte un lien court (app.kassevent.com/s/{code}), 8 caractères
 * aléatoires au lieu de deux UUID. tenant_keys accepte donc aussi ces codes (index global
 * « identifiant → organisation » pour les liens qui arrivent sans organisation).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tenant_keys', function (Blueprint $table) {
            $table->string('id', 36)->change();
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
        DB::table('tenant_keys')->whereRaw('length(id) <> 36')->delete();
        Schema::table('tenant_keys', function (Blueprint $table) {
            $table->uuid('id')->using('id::uuid')->change();
        });
    }
};
