<?php

namespace App\Enums;

enum MediaCategory: string
{
    case Logo = 'logo';
    case Dietary = 'dietary';
    case Certification = 'certification';
    case Recycling = 'recycling';
    case Allergen = 'allergen';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Logo => 'Brand logos',
            self::Dietary => 'Dietary (vegan, vegetarian…)',
            self::Certification => 'Certifications (halal, kosher, organic…)',
            self::Recycling => 'Recycling & sustainability',
            self::Allergen => 'Allergen & free-from',
            self::Other => 'Other',
        };
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(fn (self $category) => ['value' => $category->value, 'label' => $category->label()], self::cases());
    }
}
