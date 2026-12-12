<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Reprise des comptes déjà supprimés (mêmes règles que App\Actions\Comptes\SuiteSuppressionCompte), rejouable :
 * - chef de département : fonction close à la date de suppression ;
 * - invitations d'équipe en attente annulées, retrait des équipes actives ; chef d'équipe remplacé par le membre
 *   le plus ancien ;
 * - réservations de stock actives annulées ;
 * - retrait des responsables de laboratoire.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('UPDATE chefs_departement c SET date_fin = u.deleted_at::date FROM utilisateurs u
            WHERE c.enseignant_id = u.id AND c.date_fin IS NULL AND u.deleted_at IS NOT NULL');

        $supprimes = 'SELECT id FROM utilisateurs WHERE deleted_at IS NOT NULL';
        DB::statement("UPDATE membres_equipe SET statut = 'ANNULEE' WHERE statut = 'EN_ATTENTE' AND etudiant_id IN ({$supprimes})");

        // Équipes actives dont le chef a un compte supprimé : le rôle passe au membre accepté le plus ancien.
        $equipes = DB::table('membres_equipe as m')->join('equipes as e', 'e.id', '=', 'm.equipe_id')
            ->where('e.statut', 'ACTIVE')->where('m.statut', 'ACCEPTEE')->where('m.role', 'CHEF')
            ->whereIn('m.etudiant_id', DB::table('utilisateurs')->whereNotNull('deleted_at')->select('id'))
            ->pluck('m.equipe_id');
        DB::statement("UPDATE membres_equipe SET statut = 'RETIREE', role = 'MEMBRE' WHERE statut = 'ACCEPTEE'
            AND etudiant_id IN ({$supprimes}) AND equipe_id IN (SELECT id FROM equipes WHERE statut = 'ACTIVE')");
        foreach ($equipes as $equipeId) {
            $successeur = DB::table('membres_equipe')->where('equipe_id', $equipeId)->where('statut', 'ACCEPTEE')->orderBy('created_at')->value('id');
            if ($successeur !== null) {
                DB::table('membres_equipe')->where('id', $successeur)->update(['role' => 'CHEF']);
            }
        }

        DB::statement("UPDATE reservations SET statut = 'ANNULEE', motif_annulation = 'Compte supprimé'
            WHERE statut = 'ACTIVE' AND etudiant_id IN ({$supprimes})");
        DB::statement("DELETE FROM laboratoire_responsable WHERE utilisateur_id IN ({$supprimes})");
    }

    public function down(): void
    {
        // Rien à défaire : la date de fin reflète une suppression bien réelle.
    }
};
