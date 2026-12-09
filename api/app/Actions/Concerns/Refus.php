<?php

namespace App\Actions\Concerns;

use App\Enums\CodeErreur;
use App\Exceptions\ApiException;

/** Refus métier uniformes (codes d'erreur stables). */
trait Refus
{
    protected function conflit(string $message): ApiException
    {
        return new ApiException($message, CodeErreur::Conflit, 409);
    }

    protected function invalide(string $message): ApiException
    {
        return new ApiException($message, CodeErreur::Validation, 422);
    }

    protected function interdit(string $message): ApiException
    {
        return new ApiException($message, CodeErreur::AccesRefuse, 403);
    }
}
