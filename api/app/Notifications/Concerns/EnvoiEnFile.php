<?php

namespace App\Notifications\Concerns;

use App\Support\Courriels\Courriel;
use Illuminate\Bus\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Envoi différé : l'e-mail part par la file d'attente (jamais pendant la requête HTTP),
 * seulement après la validation de la transaction, avec plusieurs tentatives espacées.
 * La notification interne (cloche) reste immédiate.
 */
trait EnvoiEnFile
{
    use Queueable;

    /** Nombre de tentatives avant de classer l'envoi parmi les échecs (table failed_jobs). */
    public int $tries = 5;

    /**
     * Délais entre deux tentatives : 1 min, 5 min, 15 min puis 1 h.
     *
     * @return list<int>
     */
    public function backoff(): array
    {
        return [60, 300, 900, 3600];
    }

    /**
     * La cloche de l'application est alimentée tout de suite ; seul l'e-mail passe par la file.
     *
     * @return array<string, string>
     */
    public function viaConnections(): array
    {
        return ['database' => 'sync'];
    }

    /** Dernière tentative échouée : trace claire dans le journal, sans aucun secret. */
    public function failed(Throwable $erreur): void
    {
        Log::error('Courriel non envoyé après plusieurs tentatives.', [
            'notification' => class_basename(static::class),
            'erreur' => Courriel::assainir($erreur->getMessage()),
        ]);
    }
}
