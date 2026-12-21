<?php

namespace App\Enums;

enum CompanyType: string
{
    case GoLocal = 'go_local';
    case Supplier = 'supplier';
    case Mngp = 'mngp';

    public function label(): string
    {
        return match ($this) {
            self::GoLocal => 'Go Local Wholesale',
            self::Supplier => 'Supplier',
            self::Mngp => 'MNGP',
        };
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(fn (self $type) => ['value' => $type->value, 'label' => $type->label()], self::cases());
    }
}
