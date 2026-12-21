<?php

namespace App\Models;

use App\Enums\FieldType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $brief_form_id
 * @property string $key
 * @property string $label
 * @property FieldType $type
 * @property string|null $help_text
 * @property list<string>|null $options
 * @property string|null $media_category
 * @property bool $required
 * @property bool $director_only
 * @property int $position
 */
#[Fillable(['key', 'label', 'type', 'help_text', 'options', 'media_category', 'required', 'director_only', 'position'])]
class BriefFormField extends Model
{
    use HasFactory;

    protected function casts(): array
    {
        return [
            'type' => FieldType::class,
            'options' => 'array',
            'required' => 'boolean',
            'director_only' => 'boolean',
        ];
    }

    /** @return BelongsTo<BriefForm, $this> */
    public function form(): BelongsTo
    {
        return $this->belongsTo(BriefForm::class, 'brief_form_id');
    }

    /**
     * The field definition as stored in a project's brief snapshot.
     *
     * @return array{key: string, label: string, type: string, help_text: string|null, options: list<string>, media_category: string|null, required: bool, director_only: bool}
     */
    public function toSchema(): array
    {
        return [
            'key' => $this->key,
            'label' => $this->label,
            'type' => $this->type->value,
            'help_text' => $this->help_text,
            'options' => array_values($this->options ?? []),
            'media_category' => $this->media_category,
            'required' => $this->required,
            'director_only' => $this->director_only,
        ];
    }
}
