<?php

namespace App\Enums;

enum RoleJury: string
{
    case President = 'PRESIDENT';
    case Examinateur = 'EXAMINATEUR';
    case Encadrant = 'ENCADRANT';
    case Invite = 'INVITE';

    public function libelle(): string
    {
        return match ($this) {
            self::President => 'Président',
            self::Examinateur => 'Examinateur',
            self::Encadrant => 'Encadrant',
            self::Invite => 'Invité',
        };
    }
}
