<?php

namespace Tests\Feature;

use App\Enums\StatutAnnee;
use App\Enums\TypeProfil;
use App\Models\AnneeAcademique;
use App\Models\Departement;
use App\Models\Etudiant;
use App\Models\Filiere;
use App\Models\Utilisateur;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * Hiérarchie stricte Département → Filière → Classe : inscription, profil, comptes créés par
 * l'administration, création d'équipe et contraintes de la base.
 */
class HierarchieTest extends TestCase
{
    private Departement $gi;

    private Departement $ge;

    protected function setUp(): void
    {
        parent::setUp();
        $this->gi = Departement::create(['nom' => 'Génie Informatique', 'code' => 'GI']);
        $this->ge = Departement::create(['nom' => 'Génie Électrique', 'code' => 'GE']);
    }

    public function test_meme_nom_de_classe_dans_deux_filieres_mais_pas_deux_fois_dans_la_meme(): void
    {
        $gl = $this->classe($this->gi, 'CI1', 'Génie Logiciel');
        $ia = $this->classe($this->gi, 'CI1', 'Intelligence Artificielle');
        $this->assertNotSame($gl->filiere_id, $ia->filiere_id);

        $this->expectException(QueryException::class);
        $this->classe($this->gi, 'CI1', 'Génie Logiciel');
    }

    public function test_la_base_refuse_une_classe_et_une_filiere_incoherentes(): void
    {
        $classe = $this->classe($this->gi, 'CI1 GL', 'Génie Logiciel');
        $autre = Filiere::create(['departement_id' => $this->gi->id, 'nom' => 'Réseaux']);
        $compte = Utilisateur::factory()->profil(TypeProfil::Etudiant)->create();

        // Le modèle déduit la filière et le département de la classe.
        $etudiant = Etudiant::create(['utilisateur_id' => $compte->id, 'ine' => 'N01111111111', 'classe_id' => $classe->id]);
        $this->assertSame($classe->filiere_id, $etudiant->filiere_id);
        $this->assertSame($this->gi->id, $etudiant->departement_id);

        // Sans passer par le modèle, la base refuse le mélange.
        $this->expectException(QueryException::class);
        Etudiant::query()->whereKey($compte->id)->update(['filiere_id' => $autre->id]);
    }

    public function test_inscription_avec_rattachement_facultatif_mais_coherent(): void
    {
        Notification::fake();
        $classe = $this->classe($this->gi, 'CI1 GL', 'Génie Logiciel');
        $filiereGe = Filiere::create(['departement_id' => $this->ge->id, 'nom' => 'Électrotechnique']);
        $base = ['nom' => 'Ouedraogo', 'prenom' => 'Awa', 'password' => 'Etudiant-EPO-2026!', 'password_confirmation' => 'Etudiant-EPO-2026!'];

        // Classe sans filière, filière d'un autre département : refusés.
        $this->postJson('/api/v1/auth/register', [...$base, 'ine' => 'N01111111111', 'email' => 'a@exemple.bf', 'departement_id' => $this->gi->id, 'classe_id' => $classe->id])
            ->assertStatus(422)->assertJsonValidationErrors('filiere_id');
        $this->postJson('/api/v1/auth/register', [...$base, 'ine' => 'N01111111111', 'email' => 'a@exemple.bf', 'departement_id' => $this->gi->id, 'filiere_id' => $filiereGe->id])
            ->assertStatus(422)->assertJsonValidationErrors('filiere_id');

        // Sans rattachement : accepté.
        $this->postJson('/api/v1/auth/register', [...$base, 'ine' => 'N01111111111', 'email' => 'a@exemple.bf'])->assertCreated();
        // Rattachement complet : enregistré.
        $this->postJson('/api/v1/auth/register', [...$base, 'ine' => 'N02222222222', 'email' => 'b@exemple.bf',
            'departement_id' => $this->gi->id, 'filiere_id' => $classe->filiere_id, 'classe_id' => $classe->id])->assertCreated();
        $this->assertDatabaseHas('etudiants', ['ine' => 'N02222222222', 'classe_id' => $classe->id, 'filiere_id' => $classe->filiere_id]);
        $this->assertDatabaseHas('etudiants', ['ine' => 'N01111111111', 'classe_id' => null, 'filiere_id' => null]);
    }

    public function test_l_etudiant_complete_son_rattachement_puis_seule_l_administration_le_change(): void
    {
        AnneeAcademique::create(['libelle' => '2025-2026', 'date_debut' => '2025-10-01', 'date_fin' => '2026-07-31', 'statut' => StatutAnnee::Ouverte]);
        $classe = $this->classe($this->gi, 'CI1 GL', 'Génie Logiciel');
        $compte = Utilisateur::factory()->profil(TypeProfil::Etudiant)->create();
        Etudiant::create(['utilisateur_id' => $compte->id, 'ine' => 'N01111111111']);
        $this->connecter($compte);

        $this->getJson('/api/v1/me')->assertOk()->assertJsonPath('data.rattachement.complet', false);
        $this->getJson('/api/v1/equipes')->assertOk()->assertJsonPath('meta.creation.possible', false)
            ->assertJsonPath('meta.creation.raison', 'Complétez votre rattachement (département, filière puis classe) dans votre profil avant de créer une équipe.');
        $this->postJson('/api/v1/equipes', ['nom' => 'Les Pionniers', 'type_projet' => 'PFA'])->assertStatus(409);

        // Étape par étape : département, puis filière, puis classe.
        $this->patchJson('/api/v1/me', ['departement_id' => $this->gi->id])->assertOk()->assertJsonPath('data.rattachement.departement.nom', 'Génie Informatique');
        $this->patchJson('/api/v1/me', ['classe_id' => $classe->id])->assertStatus(422)->assertJsonValidationErrors('filiere_id');
        $this->patchJson('/api/v1/me', ['departement_id' => $this->gi->id, 'filiere_id' => $classe->filiere_id, 'classe_id' => $classe->id])
            ->assertOk()->assertJsonPath('data.rattachement.classe.nom', 'CI1 GL')->assertJsonPath('data.rattachement.complet', true);

        $this->getJson('/api/v1/equipes')->assertOk()->assertJsonPath('meta.creation.possible', true);
        // Classe fixée : l'étudiant ne peut plus la changer lui-même.
        $this->patchJson('/api/v1/me', ['departement_id' => $this->ge->id, 'filiere_id' => null, 'classe_id' => null])
            ->assertStatus(422)->assertJsonValidationErrors('classe_id');
    }

    public function test_compte_etudiant_cree_par_l_administration(): void
    {
        $this->connecterAdmin();
        $classe = $this->classe($this->gi, 'CI1 GL', 'Génie Logiciel');
        $autre = $this->classe($this->gi, 'CI1 IA', 'Intelligence Artificielle');
        $base = ['nom' => 'Zongo', 'prenom' => 'Paul', 'type_profil' => 'ETUDIANT', 'password' => 'Provisoire-2026!'];

        // Sans rattachement : accepté (complété plus tard).
        $this->postJson('/api/v1/admin/comptes', [...$base, 'email' => 'p1@exemple.bf', 'ine' => 'N01111111111'])->assertCreated()
            ->assertJsonPath('data.etudiant.classe', null);
        // Classe d'une autre filière : refusée.
        $this->postJson('/api/v1/admin/comptes', [...$base, 'email' => 'p2@exemple.bf', 'ine' => 'N02222222222',
            'departement_id' => $this->gi->id, 'filiere_id' => $classe->filiere_id, 'classe_id' => $autre->id])
            ->assertStatus(422)->assertJsonValidationErrors('classe_id');
        $this->postJson('/api/v1/admin/comptes', [...$base, 'email' => 'p2@exemple.bf', 'ine' => 'N02222222222',
            'departement_id' => $this->gi->id, 'filiere_id' => $classe->filiere_id, 'classe_id' => $classe->id])
            ->assertCreated()->assertJsonPath('data.etudiant.filiere.nom', 'Génie Logiciel')->assertJsonPath('data.etudiant.classe.nom', 'CI1 GL');

        // Enseignant : département obligatoire, filière facultative.
        $this->postJson('/api/v1/admin/comptes', [...$base, 'type_profil' => 'ENSEIGNANT', 'email' => 'e@exemple.bf'])
            ->assertStatus(422)->assertJsonValidationErrors('departement_id');
    }
}
