<?php

namespace App\Enums;

enum UserRole: string
{
    case Director = 'director';
    case Supplier = 'supplier';
    case Mngp = 'mngp';

    public function label(): string
    {
        return match ($this) {
            self::Director => 'Director',
            self::Supplier => 'Supplier',
            self::Mngp => 'MNGP',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::Director => 'Go Local director: sees every project and every field, manages forms, journeys and users.',
            self::Supplier => 'Supplier: sees only the projects they are assigned to.',
            self::Mngp => 'MNGP quality control and back-of-pack: sees only the projects they are assigned to.',
        };
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(fn (self $role) => ['value' => $role->value, 'label' => $role->label()], self::cases());
    }
}
