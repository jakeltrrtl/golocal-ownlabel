<?php

namespace App\Http\Controllers\Admin;

use App\Enums\FieldType;
use App\Enums\MediaCategory;
use App\Http\Controllers\Controller;
use App\Models\BriefForm;
use App\Models\BriefFormField;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Directors design the brief form people fill in to start a project.
 */
class BriefFormController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('admin/forms/index', [
            'forms' => BriefForm::query()
                ->withCount(['fields', 'projects'])
                ->orderByDesc('is_default')
                ->orderBy('name')
                ->get()
                ->map(fn (BriefForm $form) => [
                    'id' => $form->id,
                    'name' => $form->name,
                    'description' => $form->description,
                    'is_default' => $form->is_default,
                    'is_active' => $form->is_active,
                    'fields_count' => $form->fields_count,
                    'projects_count' => $form->projects_count,
                    'updated_at' => $form->updated_at?->toIso8601String(),
                ]),
        ]);
    }

    public function create(): Response
    {
        return $this->editor(null);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);

        $form = DB::transaction(function () use ($data, $request) {
            $form = BriefForm::create([
                ...collect($data)->only(['name', 'description', 'is_default', 'is_active'])->all(),
                'created_by' => $request->user()->id,
            ]);
            $this->syncFields($form, $data['fields']);
            $this->keepSingleDefault($form);

            return $form;
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => "\"{$form->name}\" created."]);

        return to_route('admin.forms.edit', $form);
    }

    public function edit(BriefForm $form): Response
    {
        return $this->editor($form);
    }

    public function update(Request $request, BriefForm $form): RedirectResponse
    {
        $data = $this->validated($request);

        DB::transaction(function () use ($form, $data) {
            $form->update(collect($data)->only(['name', 'description', 'is_default', 'is_active'])->all());
            $this->syncFields($form, $data['fields']);
            $this->keepSingleDefault($form);
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Brief form saved. New projects will use it straight away.']);

        return back();
    }

    public function destroy(BriefForm $form): RedirectResponse
    {
        if ($form->projects()->exists()) {
            $form->update(['is_active' => false, 'is_default' => false]);
            Inertia::flash('toast', ['type' => 'info', 'message' => 'This form has projects, so it was switched off instead of deleted.']);

            return to_route('admin.forms.index');
        }

        $form->delete();
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Brief form deleted.']);

        return to_route('admin.forms.index');
    }

    private function editor(?BriefForm $form): Response
    {
        return Inertia::render('admin/forms/edit', [
            'form' => $form ? [
                'id' => $form->id,
                'name' => $form->name,
                'description' => $form->description,
                'is_default' => $form->is_default,
                'is_active' => $form->is_active,
                'projects_count' => $form->projects()->count(),
                'fields' => $form->fields()->get()->map(fn (BriefFormField $field) => [...$field->toSchema(), 'id' => $field->id])->values(),
            ] : null,
            'fieldTypes' => FieldType::options(),
            'mediaCategories' => MediaCategory::options(),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request): array
    {
        $optionTypes = [FieldType::Select->value, FieldType::Multiselect->value];

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:1000'],
            'is_default' => ['boolean'],
            'is_active' => ['boolean'],
            'fields' => ['required', 'array', 'min:1', 'max:80'],
            'fields.*.id' => ['nullable', 'integer'],
            'fields.*.label' => ['required', 'string', 'max:150'],
            'fields.*.key' => ['nullable', 'string', 'max:60', 'regex:/^[a-z][a-z0-9_]*$/', 'distinct'],
            'fields.*.type' => ['required', Rule::enum(FieldType::class)],
            'fields.*.help_text' => ['nullable', 'string', 'max:300'],
            'fields.*.options' => ['nullable', 'array', 'max:50'],
            'fields.*.options.*' => ['string', 'max:100'],
            'fields.*.media_category' => ['nullable', Rule::enum(MediaCategory::class)],
            'fields.*.required' => ['boolean'],
            'fields.*.director_only' => ['boolean'],
        ], [
            'fields.*.key.regex' => 'Keys use lower-case letters, numbers and underscores, starting with a letter.',
            'fields.*.key.distinct' => 'Each field needs a different key.',
        ], [
            'fields.*.label' => 'field label',
            'fields.*.key' => 'field key',
        ]);

        // validated() rebuilds nested arrays rule by rule, so a new question (with
        // no id) would otherwise drift to the end. Restore the submitted order.
        ksort($data['fields']);
        $data['fields'] = array_values($data['fields']);

        $errors = [];
        foreach ($data['fields'] as $index => $field) {
            $options = array_values(array_filter(array_map('trim', $field['options'] ?? []), 'strlen'));
            if (in_array($field['type'], $optionTypes, true) && $options === []) {
                $errors["fields.$index.options"] = 'Add at least one option for a choice field.';
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return $data;
    }

    /**
     * @param  list<array<string, mixed>>  $fields
     */
    private function syncFields(BriefForm $form, array $fields): void
    {
        $existing = $form->fields()->get()->keyBy('id');
        $used = [];

        // Free up keys first so fields can swap keys without hitting the unique index.
        foreach ($existing as $field) {
            $field->updateQuietly(['key' => '__tmp_'.$field->id]);
        }

        $keep = [];

        foreach (array_values($fields) as $position => $input) {
            $type = FieldType::from($input['type']);
            $key = $input['key'] ?? null ?: Str::limit(Str::snake(preg_replace('/[^A-Za-z0-9 ]/', ' ', $input['label'])), 50, '');
            $key = preg_match('/^[a-z]/', $key) ? $key : 'field_'.$key;
            $base = $key;
            $n = 2;
            while (in_array($key, $used, true)) {
                $key = $base.'_'.$n++;
            }
            $used[] = $key;

            $attributes = [
                'key' => $key,
                'label' => trim($input['label']),
                'type' => $type,
                'help_text' => $input['help_text'] ?? null,
                'options' => $type->hasOptions()
                    ? array_values(array_unique(array_filter(array_map('trim', $input['options'] ?? []), 'strlen')))
                    : null,
                'media_category' => $type === FieldType::Claims ? ($input['media_category'] ?? null) : null,
                'required' => (bool) ($input['required'] ?? false),
                'director_only' => (bool) ($input['director_only'] ?? false),
                'position' => $position,
            ];

            $field = isset($input['id']) ? $existing->get((int) $input['id']) : null;

            if ($field !== null) {
                $field->update($attributes);
            } else {
                $field = $form->fields()->create($attributes);
            }

            $keep[] = $field->id;
        }

        $form->fields()->whereNotIn('id', $keep)->delete();
    }

    private function keepSingleDefault(BriefForm $form): void
    {
        if ($form->is_default) {
            BriefForm::query()->whereKeyNot($form->id)->update(['is_default' => false]);
        }
    }
}
