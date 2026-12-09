<?php

namespace App\Models;

use App\Contracts\Libellable;
use App\Enums\StatutAnnee;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $libelle
 * @property Carbon $date_debut
 * @property Carbon $date_fin
 * @property StatutAnnee $statut
 */
class AnneeAcademique extends Model implements Libellable
{
    use HasUuids;

    protected $table = 'annees_academiques';

    /** @var list<string> */
    protected $fillable = ['libelle', 'date_debut', 'date_fin', 'statut'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['date_debut' => 'date', 'date_fin' => 'date', 'statut' => StatutAnnee::class];
    }

    public static function ouverte(): ?self
    {
        return self::where('statut', StatutAnnee::Ouverte)->first();
    }

    public function libelleAudit(): string
    {
        return 'Année universitaire · '.$this->libelle;
    }
}
