<?php

namespace App\Exceptions;

use App\Enums\CodeErreur;
use Illuminate\Http\JsonResponse;
use RuntimeException;

/**
 * Erreur métier rendue en JSON : { message, code, ...details }.
 */
class ApiException extends RuntimeException
{
    /**
     * @param  array<string, mixed>  $details
     */
    public function __construct(
        string $message,
        public readonly CodeErreur $codeErreur,
        public readonly int $status = 400,
        public readonly array $details = [],
    ) {
        parent::__construct($message);
    }

    public function render(): JsonResponse
    {
        return response()->json([
            'message' => $this->getMessage(),
            'code' => $this->codeErreur->value,
            ...$this->details,
        ], $this->status);
    }
}
