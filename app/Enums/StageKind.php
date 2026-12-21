<?php

namespace App\Enums;

enum StageKind: string
{
    /** A normal step: work happens, then someone moves it on. */
    case Standard = 'standard';

    /** The AI design studio: concepts are generated and one must be approved to move on. */
    case AiDesign = 'ai_design';

    /** Production artwork: the AI can draft a cutter guide and print spec for the approved concept. */
    case Production = 'production';

    /** Final column: entering it marks the project completed. */
    case Complete = 'complete';

    public function label(): string
    {
        return match ($this) {
            self::Standard => 'Standard step',
            self::AiDesign => 'AI design studio',
            self::Production => 'Production artwork',
            self::Complete => 'Complete',
        };
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(fn (self $kind) => ['value' => $kind->value, 'label' => $kind->label()], self::cases());
    }
}
