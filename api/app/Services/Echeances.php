<?php

namespace App\Services;

use App\Enums\CodeErreur;
use App\Enums\TypeProjet;
use App\Exceptions\ApiException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Contrôle des échéances fixées par le département (choix du sujet, soumission d'idée…).
 * Sans échéance fixée, l'action est permise.
 */
class Echeances
{
    public function verifier(string $departementId, TypeProjet $type, string $anneeId, string $nature): void
    {
        if (! Schema::hasTable('echeances')) {
            return;
        }
        $limite = DB::table('echeances')
            ->where('departement_id', $departementId)->where('annee_id', $anneeId)
            ->where('type_projet', $type->value)->where('nature', $nature)
            ->value('date_limite');

        if ($limite !== null && now()->greaterThan(Carbon::parse((string) $limite)->endOfDay())) {
            throw new ApiException('L\'échéance fixée par le département est dépassée ('.Carbon::parse((string) $limite)->format('d/m/Y').').', CodeErreur::Conflit, 409);
        }
    }
}
