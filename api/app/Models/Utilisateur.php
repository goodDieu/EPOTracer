<?php

namespace App\Models;

use App\Enums\StatutCompte;
use App\Enums\TypeProfil;
use App\Notifications\ReinitialisationMotDePasse;
use App\Notifications\VerificationAdresseEmail;
use Database\Factories\UtilisateurFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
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
 * @property-read string $nom_complet
 */
class Utilisateur extends Authenticatable implements MustVerifyEmail
{
    /** @use HasFactory<UtilisateurFactory> */
    use HasFactory, HasUuids, Notifiable;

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
        return $this->doit_changer_mot_de_passe
            || ($this->mot_de_passe_expire_le !== null && $this->mot_de_passe_expire_le->isPast());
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
