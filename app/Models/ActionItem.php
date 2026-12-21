<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * "Ball in your court": a flag telling one person that the project is waiting on them.
 *
 * @property int $id
 * @property int $project_id
 * @property int $user_id
 * @property int|null $journey_stage_id
 * @property int|null $raised_by
 * @property string $type
 * @property string $reason
 * @property Carbon|null $due_at
 * @property Carbon|null $reminded_at
 * @property Carbon|null $resolved_at
 * @property Carbon|null $created_at
 * @property-read Project $project
 * @property-read User $user
 */
#[Fillable(['user_id', 'journey_stage_id', 'raised_by', 'type', 'reason', 'due_at', 'reminded_at', 'resolved_at'])]
class ActionItem extends Model
{
    protected function casts(): array
    {
        return [
            'due_at' => 'datetime',
            'reminded_at' => 'datetime',
            'resolved_at' => 'datetime',
        ];
    }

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

    /** @return BelongsTo<User, $this> */
    public function raiser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'raised_by');
    }

    /** @param Builder<ActionItem> $query */
    public function scopeOpen(Builder $query): void
    {
        $query->whereNull('resolved_at');
    }

    public function isOverdue(): bool
    {
        return $this->resolved_at === null && $this->due_at !== null && $this->due_at->isPast();
    }
}
