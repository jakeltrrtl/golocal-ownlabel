<?php

namespace App\Models;

use App\Enums\ConceptStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * An AI-generated design: the flat label artwork plus the label shown on a product mockup.
 *
 * @property int $id
 * @property int $project_id
 * @property int|null $parent_id
 * @property int $version
 * @property string $title
 * @property string|null $summary
 * @property array<string, mixed>|null $direction
 * @property string|null $label_svg
 * @property string|null $mockup_svg
 * @property ConceptStatus $status
 * @property int $progress
 * @property string|null $error
 * @property string|null $ai_model
 * @property int|null $created_by
 * @property int|null $approved_by
 * @property Carbon|null $approved_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Project $project
 * @property-read DesignConcept|null $parent
 */
#[Fillable(['parent_id', 'version', 'title', 'summary', 'direction', 'label_svg', 'mockup_svg', 'status', 'progress', 'error', 'ai_model', 'created_by', 'approved_by', 'approved_at'])]
class DesignConcept extends Model
{
    protected function casts(): array
    {
        return [
            'direction' => 'array',
            'status' => ConceptStatus::class,
            'progress' => 'integer',
            'approved_at' => 'datetime',
        ];
    }

    /**
     * The label artwork's viewBox size, in 0.1 mm units.
     *
     * @return array{0: int, 1: int}
     */
    public function labelSize(): array
    {
        $pack = $this->direction['pack'] ?? [];
        $width = (float) ($pack['label_width_mm'] ?? 0);
        $height = (float) ($pack['label_height_mm'] ?? 0);

        if ($width < 10 || $height < 10) {
            [$width, $height] = [80, 100];
        }

        return [(int) round($width * 10), (int) round($height * 10)];
    }

    /** @return BelongsTo<Project, $this> */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /** @return BelongsTo<DesignConcept, $this> */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    /** @return HasMany<DesignConcept, $this> */
    public function revisions(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    /** @return BelongsTo<User, $this> */
    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    /**
     * The first concept in this revision chain.
     */
    public function root(): self
    {
        $concept = $this;

        while ($concept->parent !== null) {
            $concept = $concept->parent;
        }

        return $concept;
    }
}
