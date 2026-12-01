<?php

namespace App\Modules\Communication\Support;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Throwable;

/** Lecture des erreurs d'un prestataire d'envoi (Meta, Africa's Talking…). */
final class ProviderErrors
{
    /**
     * Coupure ou erreur serveur : le prestataire a peut-être reçu (et facturé) le message, il ne faut
     * pas le renvoyer. Un refus net (limite de débit, clé refusée) n'a rien envoyé : il peut être retenté.
     */
    public static function mayHaveDelivered(Throwable $e): bool
    {
        return $e instanceof ConnectionException || ($e instanceof RequestException && $e->response->serverError());
    }
}
