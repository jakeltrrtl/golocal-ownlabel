<?php

namespace App\Enums;

enum FieldType: string
{
    case Text = 'text';
    case Textarea = 'textarea';
    case Number = 'number';
    case Currency = 'currency';
    case Date = 'date';
    case Select = 'select';
    case Multiselect = 'multiselect';
    case Boolean = 'boolean';
    case Files = 'files';
    case Claims = 'claims';

    public function label(): string
    {
        return match ($this) {
            self::Text => 'Short text',
            self::Textarea => 'Long text',
            self::Number => 'Number',
            self::Currency => 'Currency (£)',
            self::Date => 'Date',
            self::Select => 'Dropdown (pick one)',
            self::Multiselect => 'Checkboxes (pick several)',
            self::Boolean => 'Yes / no',
            self::Files => 'File upload (example products, references)',
            self::Claims => 'Approved logos & claims (from media library)',
        };
    }

    public function hasOptions(): bool
    {
        return in_array($this, [self::Select, self::Multiselect], true);
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(fn (self $type) => ['value' => $type->value, 'label' => $type->label()], self::cases());
    }
}
