<?php

namespace App\Services;

use App\Enums\FieldType;
use App\Models\Attachment;
use App\Models\BriefFormField;
use App\Models\MediaAsset;
use App\Models\Project;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Turns a project's stored brief into something safe to show or send:
 * director-only fields (budget, margins...) never leave the server for anyone else,
 * and they are never sent to the AI either.
 */
class BriefPresenter
{
    /**
     * The field definitions captured when the brief was submitted. A field is
     * director-only if it was at submission time OR is now on the live form,
     * so tightening a field later also hides it on older projects.
     *
     * @return list<array<string, mixed>>
     */
    public function schema(Project $project): array
    {
        $schema = $project->brief_schema ?? [];

        if ($project->brief_form_id === null) {
            return $schema;
        }

        $liveDirectorOnly = BriefFormField::query()
            ->where('brief_form_id', $project->brief_form_id)
            ->where('director_only', true)
            ->pluck('key')
            ->all();

        return array_map(function (array $field) use ($liveDirectorOnly) {
            $field['director_only'] = ($field['director_only'] ?? false) || in_array($field['key'], $liveDirectorOnly, true);

            return $field;
        }, $schema);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function visibleSchema(Project $project, ?User $user): array
    {
        $canSeePrivate = $user?->isDirector() ?? false;

        return array_values(array_filter(
            $this->schema($project),
            fn (array $field) => $canSeePrivate || ! ($field['director_only'] ?? false),
        ));
    }

    /**
     * Brief answers for display in the UI.
     *
     * @return list<array<string, mixed>>
     */
    public function present(Project $project, ?User $user): array
    {
        $answers = $project->brief ?? [];
        $files = $this->briefFiles($project);
        $assets = $this->claimAssets($project);

        return array_map(function (array $field) use ($answers, $files, $assets) {
            $type = FieldType::tryFrom($field['type']) ?? FieldType::Text;
            $value = $answers[$field['key']] ?? null;

            $item = [
                'key' => $field['key'],
                'label' => $field['label'],
                'type' => $type->value,
                'director_only' => (bool) ($field['director_only'] ?? false),
                'value' => $value,
                'display' => $this->displayValue($type, $value, $assets),
            ];

            if ($type === FieldType::Files) {
                $item['files'] = ($files->get($field['key']) ?? collect())->map->toSummary()->values()->all();
            }

            if ($type === FieldType::Claims) {
                $item['assets'] = collect((array) $value)
                    ->map(fn ($id) => $assets->get((int) $id))
                    ->filter()
                    ->map(fn (MediaAsset $asset) => [
                        'id' => $asset->id,
                        'name' => $asset->name,
                        'url' => $asset->url(),
                        'approved' => $asset->isApproved(),
                    ])
                    ->values()
                    ->all();
            }

            return $item;
        }, $this->visibleSchema($project, $user));
    }

    /**
     * The brief as plain "Label: value" lines for the AI. Director-only fields are left out.
     *
     * @return list<array{label: string, value: string}>
     */
    public function forAi(Project $project): array
    {
        $answers = $project->brief ?? [];
        $assets = $this->claimAssets($project);
        $lines = [];

        foreach ($this->visibleSchema($project, null) as $field) {
            $type = FieldType::tryFrom($field['type']) ?? FieldType::Text;

            if ($type === FieldType::Files) {
                continue; // files are sent as images/documents separately
            }

            $display = $this->displayValue($type, $answers[$field['key']] ?? null, $assets);

            if ($display !== '') {
                $lines[] = ['label' => $field['label'], 'value' => $display];
            }
        }

        return $lines;
    }

    /**
     * Approved logos/claims ticked on the brief, keyed by id.
     *
     * @return Collection<int, MediaAsset>
     */
    public function claimAssets(Project $project, bool $approvedOnly = false): Collection
    {
        $ids = [];

        foreach ($this->schema($project) as $field) {
            if (($field['type'] ?? null) === FieldType::Claims->value) {
                foreach ((array) (($project->brief ?? [])[$field['key']] ?? []) as $id) {
                    $ids[] = (int) $id;
                }
            }
        }

        if ($ids === []) {
            return collect();
        }

        return MediaAsset::query()
            ->whereIn('id', array_unique($ids))
            ->when($approvedOnly, fn ($query) => $query->approved())
            ->get()
            ->keyBy('id');
    }

    /**
     * Files uploaded against the brief's file fields, grouped by field key.
     *
     * @return Collection<string, Collection<int, Attachment>>
     */
    public function briefFiles(Project $project): Collection
    {
        return $project->attachments()
            ->where('collection', 'like', 'brief.%')
            ->orderBy('id')
            ->get()
            ->groupBy(fn (Attachment $attachment) => substr($attachment->collection, strlen('brief.')));
    }

    /**
     * @param  Collection<int, MediaAsset>  $assets
     */
    private function displayValue(FieldType $type, mixed $value, Collection $assets): string
    {
        if ($value === null || $value === '' || $value === []) {
            return '';
        }

        return match ($type) {
            FieldType::Boolean => $value ? 'Yes' : 'No',
            FieldType::Currency => '£'.number_format((float) $value, 2),
            FieldType::Multiselect => implode(', ', (array) $value),
            FieldType::Claims => collect((array) $value)
                ->map(fn ($id) => $assets->get((int) $id)?->name)
                ->filter()
                ->implode(', '),
            FieldType::Files => '',
            default => is_scalar($value) ? (string) $value : json_encode($value),
        };
    }
}
