<?php

namespace App\Models;

use App\Enums\StageKind;
use App\Enums\UserRole;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $journey_id
 * @property string $name
 * @property string|null $description
 * @property StageKind $kind
 * @property UserRole $responsible_role
 * @property bool $requires_approval
 * @property int|null $target_days
 * @property string $color
 * @property int $position
 * @property-read Journey $journey
 */
#[Fillable(['name', 'description', 'kind', 'responsible_role', 'requires_approval', 'target_days', 'color', 'position'])]
class JourneyStage extends Model
{
    use HasFactory;

    protected function casts(): array
    {
        return [
            'kind' => StageKind::class,
            'responsible_role' => UserRole::class,
            'requires_approval' => 'boolean',
        ];
    }

    /** @return BelongsTo<Journey, $this> */
    public function journey(): BelongsTo
    {
        return $this->belongsTo(Journey::class);
    }

    /**
     * Projects currently sitting at this stage.
     *
     * @return HasMany<Project, $this>
     */
    public function projects(): HasMany
    {
        return $this->hasMany(Project::class, 'current_stage_id');
    }

    public function next(): ?self
    {
        return static::query()
            ->where('journey_id', $this->journey_id)
            ->where('position', '>', $this->position)
            ->orderBy('position')
            ->first();
    }

    public function previous(): ?self
    {
        return static::query()
            ->where('journey_id', $this->journey_id)
            ->where('position', '<', $this->position)
            ->orderByDesc('position')
            ->first();
    }

    /**
     * @return array<string, mixed>
     */
    public function toSummary(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'description' => $this->description,
            'kind' => $this->kind->value,
            'responsible_role' => $this->responsible_role->value,
            'responsible_label' => $this->responsible_role->label(),
            'requires_approval' => $this->requires_approval,
            'target_days' => $this->target_days,
            'color' => $this->color,
            'position' => $this->position,
        ];
    }
}
