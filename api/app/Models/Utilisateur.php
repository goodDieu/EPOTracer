<?php

namespace App\Models;

use App\Contracts\Libellable;
use App\Enums\StatutCompte;
use App\Enums\TypeProfil;
use App\Notifications\ReinitialisationMotDePasse;
use App\Notifications\VerificationAdresseEmail;
use Database\Factories\UtilisateurFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $nom
 * @property string $prenom
 * @property string $email
 * @property string|null $telephone
 * @property string $password
 * @property TypeProfil $type_profil
 * @property StatutCompte $statut
 * @property Carbon|null $email_verified_at
 * @property bool $doit_changer_mot_de_passe
 * @property Carbon|null $mot_de_passe_expire_le
 * @property int $tentatives_connexion_echouees
 * @property Carbon|null $verrouille_jusqu_au
 * @property Carbon|null $derniere_connexion
 * @property array<string, mixed>|null $preferences
 * @property Carbon|null $deleted_at
 * @property Carbon $created_at
 * @property-read string $nom_complet
 * @property-read Etudiant|null $etudiant
 * @property-read Enseignant|null $enseignant
 * @property-read Administrateur|null $administrateur
 * @property-read RepresentantEntreprise|null $representant
 * @property-read ChefDepartement|null $chefferie
 * @property-read Collection<int, Laboratoire> $laboratoires
 */
class Utilisateur extends Authenticatable implements Libellable, MustVerifyEmail
{
    /** @use HasFactory<UtilisateurFactory> */
    use HasFactory, HasUuids, Notifiable, SoftDeletes;

    protected $table = 'utilisateurs';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'nom',
        'prenom',
        'email',
        'telephone',
        'password',
        'type_profil',
        'statut',
        'doit_changer_mot_de_passe',
        'mot_de_passe_expire_le',
    ];

    /**
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'type_profil' => TypeProfil::class,
            'statut' => StatutCompte::class,
            'doit_changer_mot_de_passe' => 'boolean',
            'mot_de_passe_expire_le' => 'datetime',
            'tentatives_connexion_echouees' => 'integer',
            'verrouille_jusqu_au' => 'datetime',
            'derniere_connexion' => 'datetime',
            'preferences' => 'array',
        ];
    }

    /**
     * L'e-mail est toujours stocké en minuscules, sans espaces.
     *
     * @return Attribute<string, string>
     */
    protected function email(): Attribute
    {
        return Attribute::make(set: fn (string $value): string => mb_strtolower(trim($value)));
    }

    /**
     * @return Attribute<string, never>
     */
    protected function nomComplet(): Attribute
    {
        return Attribute::get(fn (): string => trim($this->prenom.' '.$this->nom));
    }

    public function estVerrouille(): bool
    {
        return $this->verrouille_jusqu_au !== null && $this->verrouille_jusqu_au->isFuture();
    }

    public function doitChangerMotDePasse(): bool
    {
        return $this->doit_changer_mot_de_passe;
    }

    /** Mot de passe par défaut (compte créé par l'admin) non changé à temps. */
    public function motDePasseParDefautExpire(): bool
    {
        return $this->doit_changer_mot_de_passe
            && $this->mot_de_passe_expire_le !== null
            && $this->mot_de_passe_expire_le->isPast();
    }

    public function aLeProfil(TypeProfil ...$profils): bool
    {
        return in_array($this->type_profil, $profils, true);
    }

    public function estAdministrateur(): bool
    {
        return $this->type_profil === TypeProfil::Administrateur;
    }

    /** Département dont l'utilisateur est le chef actuel, s'il y en a un. */
    public function estCsaf(): bool
    {
        return $this->type_profil === TypeProfil::Csaf;
    }

    /** Vrai si l'utilisateur est responsable du laboratoire donné. */
    public function gereLaboratoire(?string $laboratoireId): bool
    {
        return $laboratoireId !== null && $this->type_profil === TypeProfil::ResponsableLaboratoire
            && $this->laboratoires()->whereKey($laboratoireId)->exists();
    }

    /** @return list<string> */
    public function laboratoiresGeres(): array
    {
        if ($this->type_profil !== TypeProfil::ResponsableLaboratoire) {
            return [];
        }

        /** @var list<string> */
        return $this->laboratoires()->pluck('laboratoires.id')->all();
    }

    public function departementDirigeId(): ?string
    {
        if ($this->type_profil !== TypeProfil::Enseignant) {
            return null;
        }

        return $this->chefferie?->departement_id;
    }

    /** Département de rattachement (étudiant ou enseignant). */
    public function departementId(): ?string
    {
        return match ($this->type_profil) {
            TypeProfil::Etudiant => $this->etudiant?->departement_id,
            TypeProfil::Enseignant => $this->enseignant?->departement_id,
            default => null,
        };
    }

    public function libelleAudit(): string
    {
        return $this->type_profil->libelle().' · '.$this->nom_complet;
    }

    /** @return HasOne<Etudiant, $this> */
    public function etudiant(): HasOne
    {
        return $this->hasOne(Etudiant::class);
    }

    /** @return HasOne<Enseignant, $this> */
    public function enseignant(): HasOne
    {
        return $this->hasOne(Enseignant::class);
    }

    /** @return HasOne<Administrateur, $this> */
    public function administrateur(): HasOne
    {
        return $this->hasOne(Administrateur::class);
    }

    /** @return HasOne<RepresentantEntreprise, $this> */
    public function representant(): HasOne
    {
        return $this->hasOne(RepresentantEntreprise::class);
    }

    /**
     * Affectation active comme chef de département.
     *
     * @return HasOne<ChefDepartement, $this>
     */
    public function chefferie(): HasOne
    {
        return $this->hasOne(ChefDepartement::class, 'enseignant_id')->whereNull('date_fin');
    }

    /**
     * Appartenances et invitations aux équipes.
     *
     * @return HasMany<MembreEquipe, $this>
     */
    public function appartenances(): HasMany
    {
        return $this->hasMany(MembreEquipe::class, 'etudiant_id');
    }

    /** @return BelongsToMany<Laboratoire, $this> */
    public function laboratoires(): BelongsToMany
    {
        return $this->belongsToMany(Laboratoire::class, 'laboratoire_responsable');
    }

    public function sendPasswordResetNotification(#[\SensitiveParameter] $token): void
    {
        $this->notify(new ReinitialisationMotDePasse($token));
    }

    public function sendEmailVerificationNotification(): void
    {
        $this->notify(new VerificationAdresseEmail);
    }
}
