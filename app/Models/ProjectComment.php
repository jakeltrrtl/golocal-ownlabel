<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * @property int $id
 * @property int $project_id
 * @property int|null $user_id
 * @property int|null $journey_stage_id
 * @property string $body
 * @property-read Project $project
 * @property-read User|null $user
 */
#[Fillable(['user_id', 'journey_stage_id', 'body'])]
class ProjectComment extends Model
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

    /** @return BelongsTo<JourneyStage, $this> */
    public function stage(): BelongsTo
    {
        return $this->belongsTo(JourneyStage::class, 'journey_stage_id');
    }

    /** @return MorphMany<Attachment, $this> */
    public function attachments(): MorphMany
    {
        return $this->morphMany(Attachment::class, 'attachable');
    }
}
