<?php

namespace App\Services;

use App\Enums\FieldType;
use App\Enums\ProjectStatus;
use App\Models\Attachment;
use App\Models\BriefForm;
use App\Models\BriefFormField;
use App\Models\Journey;
use App\Models\Project;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/**
 * Starts a project from a submitted brief.
 */
class ProjectCreator
{
    public function __construct(private ProjectWorkflow $workflow) {}

    /**
     * @param  array<string, mixed>  $answers  brief answers keyed by field key
     * @param  array<string, list<UploadedFile>>  $files  uploads keyed by field key
     * @param  list<int>  $memberIds  users to assign (directors only)
     */
    public function create(
        User $creator,
        BriefForm $form,
        string $name,
        array $answers,
        array $files = [],
        ?Journey $journey = null,
        array $memberIds = [],
        ?string $targetDate = null,
    ): Project {
        $form->loadMissing('fields');
        $journey ??= Journey::defaultJourney();

        $project = DB::transaction(function () use ($creator, $form, $name, $answers, $files, $journey, $memberIds, $targetDate) {
            $project = Project::create([
                'name' => $name,
                'status' => ProjectStatus::Active,
                'brief_form_id' => $form->id,
                'brief_schema' => $form->fields->map->toSchema()->values()->all(),
                'brief' => $this->normalise($form, $answers, $creator),
                'journey_id' => $journey?->id,
                'target_date' => $targetDate,
                'created_by' => $creator->id,
            ]);

            $members = $creator->isDirector() ? $memberIds : [];

            if (! $creator->isDirector()) {
                $members[] = $creator->id; // non-directors only see projects they belong to
            }

            $project->members()->syncWithPivotValues(array_unique($members), ['added_by' => $creator->id]);

            foreach ($form->fields->where('type', FieldType::Files) as $field) {
                foreach ($files[$field->key] ?? [] as $file) {
                    $this->storeFile($project, $file, 'brief.'.$field->key, $creator);
                }
            }

            return $project;
        });

        $this->workflow->start($project, $creator);

        return $project->fresh();
    }

    public function storeFile(Project $project, UploadedFile $file, string $collection, User $uploader, ?Model $owner = null): Attachment
    {
        $owner ??= $project;

        return $owner->attachments()->create([
            'collection' => $collection,
            'disk' => 'local',
            'path' => $file->store('projects/'.$project->id, 'local'),
            'original_name' => mb_strimwidth($file->getClientOriginalName(), 0, 250),
            'mime_type' => $file->getMimeType() ?? 'application/octet-stream',
            'size' => $file->getSize() ?: 0,
            'uploaded_by' => $uploader->id,
        ]);
    }

    /**
     * Keep only answers for known fields, in the right type. Non-directors can't set
     * director-only fields.
     *
     * @param  array<string, mixed>  $answers
     * @return array<string, mixed>
     */
    public function normalise(BriefForm $form, array $answers, User $user): array
    {
        $brief = [];

        /** @var BriefFormField $field */
        foreach ($form->fields as $field) {
            if ($field->type === FieldType::Files || ($field->director_only && ! $user->isDirector())) {
                continue;
            }

            $value = $answers[$field->key] ?? null;

            $brief[$field->key] = match ($field->type) {
                FieldType::Number, FieldType::Currency => is_numeric($value) ? $value + 0 : null,
                FieldType::Boolean => filter_var($value, FILTER_VALIDATE_BOOL),
                FieldType::Multiselect => array_values(array_map('strval', (array) ($value ?? []))),
                FieldType::Claims => array_values(array_map('intval', (array) ($value ?? []))),
                default => is_string($value) ? (trim($value) === '' ? null : trim($value)) : null,
            };
        }

        return $brief;
    }
}
