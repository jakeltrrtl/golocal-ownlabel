<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A project journey: the ordered stages (board columns) a project moves through.
 *
 * @property int $id
 * @property string $name
 * @property string|null $description
 * @property bool $is_default
 */
#[Fillable(['name', 'description', 'is_default'])]
class Journey extends Model
{
    use HasFactory;

    protected function casts(): array
    {
        return ['is_default' => 'boolean'];
    }

    /** @return HasMany<JourneyStage, $this> */
    public function stages(): HasMany
    {
        return $this->hasMany(JourneyStage::class)->orderBy('position');
    }

    /** @return HasMany<Project, $this> */
    public function projects(): HasMany
    {
        return $this->hasMany(Project::class);
    }

    /**
     * Journeys in the order the board and the brief form list them. The first one
     * is the default: new projects start on it and the board opens on it. Both
     * use this order, so a new project never lands on a board nobody is looking at.
     *
     * @return Builder<Journey>
     */
    public static function inDefaultOrder(): Builder
    {
        return static::query()->orderByDesc('is_default')->orderBy('name')->orderBy('id');
    }

    public static function defaultJourney(): ?self
    {
        return static::inDefaultOrder()->first();
    }
}
