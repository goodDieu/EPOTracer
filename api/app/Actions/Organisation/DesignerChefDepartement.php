<?php

namespace App\Actions\Organisation;

use App\Enums\ActionAudit;
use App\Enums\StatutCompte;
use App\Enums\TypeProfil;
use App\Models\ChefDepartement;
use App\Models\Departement;
use App\Models\Utilisateur;
use App\Services\JournalAuditService;
use App\Support\LibellesAudit;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Désigne un enseignant du département comme chef. L'affectation précédente est close à la même date.
 */
class DesignerChefDepartement
{
    public function __construct(private readonly JournalAuditService $journal) {}

    public function __invoke(Departement $departement, string $enseignantId, ?string $dateDebut, Utilisateur $acteur): ChefDepartement
    {
        $enseignant = Utilisateur::with('enseignant')->find($enseignantId);

        if ($enseignant === null || $enseignant->type_profil !== TypeProfil::Enseignant || $enseignant->statut !== StatutCompte::Actif) {
            throw ValidationException::withMessages(['enseignant_id' => 'Choisissez un enseignant dont le compte est actif.']);
        }

        if ($enseignant->enseignant?->departement_id !== $departement->id) {
            throw ValidationException::withMessages(['enseignant_id' => 'Cet enseignant n\'est pas rattaché à ce département.']);
        }

        $debut = $dateDebut !== null ? Carbon::parse($dateDebut)->startOfDay() : today();

        return DB::transaction(function () use ($departement, $enseignant, $debut, $acteur): ChefDepartement {
            DB::select('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))', [$departement->id]);

            $actuel = ChefDepartement::with('enseignant')->where('departement_id', $departement->id)->whereNull('date_fin')->first();
            $avant = $actuel?->enseignant->nom_complet;

            // Un enseignant ne dirige qu'un seul département à la fois.
            ChefDepartement::where('enseignant_id', $enseignant->id)->whereNull('date_fin')->update(['date_fin' => $debut]);
            $actuel?->forceFill(['date_fin' => $debut])->save();

            $chef = ChefDepartement::create([
                'departement_id' => $departement->id,
                'enseignant_id' => $enseignant->id,
                'date_debut' => $debut,
            ]);

            $this->journal->enregistrer(ActionAudit::DesignationChefDepartement, $acteur, $departement,
                avant: ['chef' => $avant ?? LibellesAudit::AUCUN], apres: ['chef' => $enseignant->nom_complet, 'date_debut' => $debut->toDateString()]);

            return $chef;
        });
    }
}
