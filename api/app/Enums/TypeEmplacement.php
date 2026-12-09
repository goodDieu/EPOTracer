<?php

namespace App\Enums;

enum TypeEmplacement: string
{
    case EntrepotAnciens = 'ENTREPOT_ANCIENS';
    case StockCourant = 'STOCK_COURANT';
    case Atelier = 'ATELIER';

    public function libelle(): string
    {
        return match ($this) {
            self::EntrepotAnciens => 'Entrepôt des anciens projets',
            self::StockCourant => 'Stock courant',
            self::Atelier => 'Atelier',
        };
    }
}
