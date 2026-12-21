<?php

namespace App\Http\Requests;

use App\Enums\FieldType;
use App\Enums\MediaStatus;
use App\Models\BriefForm;
use App\Models\BriefFormField;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Validation is built from the brief form the director designed.
 */
class StoreProjectRequest extends FormRequest
{
    private ?BriefForm $form = null;

    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function briefForm(): ?BriefForm
    {
        return $this->form ??= BriefForm::query()
            ->where('is_active', true)
            ->with('fields')
            ->find($this->integer('form_id'));
    }

    /**
     * @return list<BriefFormField>
     */
    public function answerableFields(): array
    {
        $director = $this->user()->isDirector();

        return ($this->briefForm()?->fields ?? collect())
            ->filter(fn (BriefFormField $field) => $director || ! $field->director_only)
            ->values()
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $director = $this->user()->isDirector();
        $uploads = config('ownlabel.uploads');

        $rules = [
            'form_id' => ['required', 'integer', Rule::exists('brief_forms', 'id')->where('is_active', true)],
            'name' => ['required', 'string', 'max:150'],
            'target_date' => ['nullable', 'date'],
            'journey_id' => $director ? ['nullable', 'integer', Rule::exists('journeys', 'id')] : ['prohibited'],
            'members' => $director ? ['nullable', 'array'] : ['prohibited'],
            'members.*' => ['integer', Rule::exists('users', 'id')],
            'brief' => ['nullable', 'array'],
            'files' => ['nullable', 'array'],
        ];

        foreach ($this->answerableFields() as $field) {
            $key = 'brief.'.$field->key;
            $presence = $field->required ? 'required' : 'nullable';
            $options = array_values($field->options ?? []);

            match ($field->type) {
                FieldType::Text => $rules[$key] = [$presence, 'string', 'max:255'],
                FieldType::Textarea => $rules[$key] = [$presence, 'string', 'max:5000'],
                FieldType::Number => $rules[$key] = [$presence, 'numeric'],
                FieldType::Currency => $rules[$key] = [$presence, 'numeric', 'min:0'],
                FieldType::Date => $rules[$key] = [$presence, 'date'],
                FieldType::Select => $rules[$key] = [$presence, 'string', Rule::in($options)],
                FieldType::Boolean => $rules[$key] = $field->required ? ['accepted'] : ['nullable', 'boolean'],
                default => null,
            };

            if ($field->type === FieldType::Multiselect) {
                $rules[$key] = [$presence, 'array'];
                $rules[$key.'.*'] = ['string', Rule::in($options)];
            }

            if ($field->type === FieldType::Claims) {
                $rules[$key] = [$presence, 'array'];
                $rules[$key.'.*'] = ['integer', Rule::exists('media_assets', 'id')->where('status', MediaStatus::Approved->value)];
            }

            if ($field->type === FieldType::Files) {
                $rules['files.'.$field->key] = [$presence, 'array', 'max:10'];
                $rules['files.'.$field->key.'.*'] = ['file', 'max:'.$uploads['max_kb'], 'mimes:'.$uploads['brief_mimes']];
            }
        }

        return $rules;
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        $attributes = ['name' => 'project name', 'target_date' => 'target launch date'];

        foreach ($this->answerableFields() as $field) {
            $label = mb_strtolower($field->label);
            $attributes['brief.'.$field->key] = $label;
            $attributes['brief.'.$field->key.'.*'] = $label;
            $attributes['files.'.$field->key] = $label;
            $attributes['files.'.$field->key.'.*'] = 'file';
        }

        return $attributes;
    }
}
