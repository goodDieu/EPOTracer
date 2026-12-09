<?php

namespace App\Models\Concerns;

/**
 * Libellé d'audit « Type · nom » pour les modèles possédant un attribut `nom`.
 */
trait LibelleAudit
{
    abstract protected function typeAudit(): string;

    public function libelleAudit(): string
    {
        return $this->typeAudit().' · '.$this->getAttribute('nom');
    }
}
