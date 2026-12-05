<?php

namespace App\Modules\Analytics\Http\Controllers;

use App\Modules\Analytics\Support\OrganizationDashboard;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Tableau de bord de l'organisation (reports.view, double authentification pour les rôles argent). */
final class DashboardController
{
    public function show(Request $request): JsonResponse
    {
        $days = (int) ($request->validate(['days' => ['nullable', 'integer', Rule::in(OrganizationDashboard::PERIODS)]])['days'] ?? 30);

        return response()->json(['data' => (new OrganizationDashboard($days))->toArray()]);
    }
}
