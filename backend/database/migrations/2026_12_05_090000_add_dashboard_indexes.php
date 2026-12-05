<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Tableau de bord : ventes et visites d'une organisation sur une période (paid_at, day). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', fn (Blueprint $table) => $table->index(['organization_id', 'paid_at']));
        Schema::table('event_visits', fn (Blueprint $table) => $table->index(['organization_id', 'day']));
    }

    public function down(): void
    {
        Schema::table('orders', fn (Blueprint $table) => $table->dropIndex(['organization_id', 'paid_at']));
        Schema::table('event_visits', fn (Blueprint $table) => $table->dropIndex(['organization_id', 'day']));
    }
};
