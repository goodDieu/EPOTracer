<?php

namespace App\Models;

use App\Enums\ActionAudit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * Entrée du journal d'audit, en ajout seul (aucune modification ni suppression).
 *
 * @property int $id
 * @property string|null $utilisateur_id
 * @property string|null $acteur_libelle
 * @property string|null $acteur_profil
 * @property ActionAudit $action
 * @property string|null $sujet_type
 * @property string|null $sujet_id
 * @property string|null $sujet_libelle
 * @property array<string, mixed>|null $avant
 * @property array<string, mixed>|null $apres
 * @property string|null $ip
 * @property string|null $user_agent
 * @property Carbon $created_at
 */
class JournalAudit extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'journal_audit';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'utilisateur_id',
        'acteur_libelle',
        'acteur_profil',
        'action',
        'sujet_type',
        'sujet_id',
        'sujet_libelle',
        'avant',
        'apres',
        'ip',
        'user_agent',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'action' => ActionAudit::class,
            'avant' => 'array',
            'apres' => 'array',
            'created_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Le journal d\'audit est en ajout seul.'));
        static::deleting(fn () => throw new LogicException('Le journal d\'audit est en ajout seul.'));
    }

    /**
     * @return BelongsTo<Utilisateur, $this>
     */
    public function utilisateur(): BelongsTo
    {
        return $this->belongsTo(Utilisateur::class)->withTrashed();
    }
}
