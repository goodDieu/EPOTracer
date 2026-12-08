<?php

namespace App\Enums;

enum StatutCompte: string
{
    case EnAttenteConfirmation = 'EN_ATTENTE_CONFIRMATION';
    case EnAttenteActivation = 'EN_ATTENTE_ACTIVATION';
    case Actif = 'ACTIF';
    case Desactive = 'DESACTIVE';

    public function libelle(): string
    {
        return match ($this) {
            self::EnAttenteConfirmation => 'En attente de confirmation',
            self::EnAttenteActivation => 'En attente d\'activation',
            self::Actif => 'Actif',
            self::Desactive => 'Désactivé',
        };
    }
}
