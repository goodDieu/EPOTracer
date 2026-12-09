<?php

namespace App\Contracts;

/**
 * Objet désigné en clair dans le journal d'audit (« Département · Génie Logiciel »).
 */
interface Libellable
{
    public function libelleAudit(): string;
}
