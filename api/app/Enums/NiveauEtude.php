<?php

namespace App\Enums;

enum NiveauEtude: string
{
    case Licence1 = 'LICENCE_1';
    case Licence2 = 'LICENCE_2';
    case Licence3 = 'LICENCE_3';
    case CycleIngenieur1 = 'CYCLE_INGENIEUR_1';
    case CycleIngenieur2 = 'CYCLE_INGENIEUR_2';
    case CycleIngenieur3 = 'CYCLE_INGENIEUR_3';
    case Master1 = 'MASTER_1';
    case Master2 = 'MASTER_2';

    public function libelle(): string
    {
        return match ($this) {
            self::Licence1 => 'Licence 1',
            self::Licence2 => 'Licence 2',
            self::Licence3 => 'Licence 3',
            self::CycleIngenieur1 => 'Première année – Cycle Ingénieur',
            self::CycleIngenieur2 => 'Deuxième année – Cycle Ingénieur',
            self::CycleIngenieur3 => 'Troisième année – Cycle Ingénieur',
            self::Master1 => 'Master 1',
            self::Master2 => 'Master 2',
        };
    }
}
