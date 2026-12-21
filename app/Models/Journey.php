<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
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

    public static function defaultJourney(): ?self
    {
        return static::query()->orderByDesc('is_default')->orderBy('id')->first();
    }
}
