<?php

namespace App\Modules\Tenancy\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Retrouve l'organisation d'un identifiant reçu sans contexte (lien de commande de l'acheteur,
 * notification d'un prestataire de paiement), pour ouvrir ensuite ce contexte et lire la ligne
 * sous les deux verrous habituels. La table ne contient que des identifiants aléatoires.
 */
final class TenantKeys
{
    public static function remember(string $id, string $organizationId): void
    {
        DB::table('tenant_keys')->insert(['id' => $id, 'organization_id' => $organizationId]);
    }

    /** Identifiants admis : UUID, ou code court d'un lien (8 lettres et chiffres, campagnes SMS). */
    public static function organizationOf(?string $id): ?string
    {
        if ($id === null || ! (Str::isUuid($id) || preg_match('/^[A-Za-z0-9]{8}$/', $id) === 1)) {
            return null;
        }

        // Colonne texte (UUID et codes courts) : un UUID se compare en minuscules, comme il est enregistré.
        return DB::table('tenant_keys')->where('id', Str::isUuid($id) ? strtolower($id) : $id)->value('organization_id');
    }

    /**
     * Exécute $callback dans l'organisation de $id ; null si l'identifiant est inconnu.
     *
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T|null
     */
    public static function within(?string $id, callable $callback): mixed
    {
        $organizationId = self::organizationOf($id);

        return $organizationId === null ? null : app(TenantContext::class)->run($organizationId, $callback);
    }
}
