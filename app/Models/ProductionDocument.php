<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * AI-drafted production pack for an approved concept: a cutter guide (dieline) and a print spec.
 *
 * @property int $id
 * @property int $project_id
 * @property int|null $design_concept_id
 * @property string $status
 * @property string|null $cutter_guide_svg
 * @property array<string, mixed>|null $print_spec
 * @property string|null $error
 * @property string|null $ai_model
 * @property-read Project $project
 * @property-read DesignConcept|null $concept
 */
#[Fillable(['design_concept_id', 'status', 'cutter_guide_svg', 'print_spec', 'error', 'ai_model', 'created_by'])]
class ProductionDocument extends Model
{
    protected function casts(): array
    {
        return ['print_spec' => 'array'];
    }

    /** @return BelongsTo<Project, $this> */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /** @return BelongsTo<DesignConcept, $this> */
    public function concept(): BelongsTo
    {
        return $this->belongsTo(DesignConcept::class, 'design_concept_id');
    }
}
