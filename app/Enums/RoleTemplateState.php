<?php

namespace App\Enums;

enum RoleTemplateState: string
{
    case Auto = 'auto';
    case Edited = 'edited';
    case Retired = 'retired';

    /**
     * Get the translation key for the template state label.
     */
    public function label(): string
    {
        return match ($this) {
            self::Auto => 'Auto',
            self::Edited => 'Edited',
            self::Retired => 'Retired',
        };
    }
}
