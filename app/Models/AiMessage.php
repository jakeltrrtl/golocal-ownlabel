<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One turn in a project's design-studio chat.
 *
 * @property int $id
 * @property int $project_id
 * @property int|null $design_concept_id
 * @property int|null $result_concept_id
 * @property int|null $user_id
 * @property string $role
 * @property string $content
 * @property string $status
 */
#[Fillable(['design_concept_id', 'result_concept_id', 'user_id', 'role', 'content', 'status'])]
class AiMessage extends Model
{
    /** @return BelongsTo<Project, $this> */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<DesignConcept, $this> */
    public function concept(): BelongsTo
    {
        return $this->belongsTo(DesignConcept::class, 'design_concept_id');
    }

    /** @return BelongsTo<DesignConcept, $this> */
    public function resultConcept(): BelongsTo
    {
        return $this->belongsTo(DesignConcept::class, 'result_concept_id');
    }
}
