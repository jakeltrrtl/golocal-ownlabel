<?php

namespace App\Models;

use App\Enums\ProjectStatus;
use App\Enums\UserRole;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * @property int $id
 * @property string|null $reference
 * @property string $name
 * @property ProjectStatus $status
 * @property int|null $brief_form_id
 * @property list<array<string, mixed>>|null $brief_schema
 * @property array<string, mixed>|null $brief
 * @property int|null $journey_id
 * @property int|null $current_stage_id
 * @property Carbon|null $stage_entered_at
 * @property Carbon|null $target_date
 * @property string $ai_status
 * @property string|null $ai_error
 * @property Carbon|null $ai_started_at
 * @property int|null $ai_progress
 * @property int|null $created_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Journey|null $journey
 * @property-read JourneyStage|null $currentStage
 * @property-read User|null $creator
 * @property-read Collection<int, User> $members
 */
#[Fillable(['reference', 'name', 'status', 'brief_form_id', 'brief_schema', 'brief', 'journey_id', 'current_stage_id', 'stage_entered_at', 'target_date', 'ai_status', 'ai_error', 'ai_started_at', 'ai_progress', 'created_by'])]
class Project extends Model
{
    use HasFactory;

    protected function casts(): array
    {
        return [
            'status' => ProjectStatus::class,
            'brief_schema' => 'array',
            'brief' => 'array',
            'stage_entered_at' => 'datetime',
            'target_date' => 'date',
            'ai_started_at' => 'datetime',
            'ai_progress' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::created(function (Project $project) {
            if ($project->reference === null) {
                $project->forceFill(['reference' => sprintf('GL-%04d', $project->id)])->saveQuietly();
            }
        });
    }

    /** @return BelongsTo<Journey, $this> */
    public function journey(): BelongsTo
    {
        return $this->belongsTo(Journey::class);
    }

    /** @return BelongsTo<JourneyStage, $this> */
    public function currentStage(): BelongsTo
    {
        return $this->belongsTo(JourneyStage::class, 'current_stage_id');
    }

    /** @return BelongsTo<BriefForm, $this> */
    public function briefForm(): BelongsTo
    {
        return $this->belongsTo(BriefForm::class);
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return BelongsToMany<User, $this> */
    public function members(): BelongsToMany
    {
        return $this->belongsToMany(User::class)->withPivot('added_by')->withTimestamps();
    }

    /** @return MorphMany<Attachment, $this> */
    public function attachments(): MorphMany
    {
        return $this->morphMany(Attachment::class, 'attachable');
    }

    /** @return HasMany<ProjectComment, $this> */
    public function comments(): HasMany
    {
        return $this->hasMany(ProjectComment::class);
    }

    /** @return HasMany<ProjectActivity, $this> */
    public function activities(): HasMany
    {
        return $this->hasMany(ProjectActivity::class);
    }

    /** @return HasMany<ActionItem, $this> */
    public function actionItems(): HasMany
    {
        return $this->hasMany(ActionItem::class);
    }

    /** @return HasMany<ActionItem, $this> */
    public function openActionItems(): HasMany
    {
        return $this->hasMany(ActionItem::class)->whereNull('resolved_at');
    }

    /** @return HasMany<DesignConcept, $this> */
    public function concepts(): HasMany
    {
        return $this->hasMany(DesignConcept::class);
    }

    /** @return HasMany<AiMessage, $this> */
    public function aiMessages(): HasMany
    {
        return $this->hasMany(AiMessage::class);
    }

    /** @return HasMany<ProductionDocument, $this> */
    public function productionDocuments(): HasMany
    {
        return $this->hasMany(ProductionDocument::class);
    }

    /**
     * Directors see every project; suppliers and MNGP only see projects they are assigned to.
     *
     * @param  Builder<Project>  $query
     */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        if ($user->isDirector()) {
            return;
        }

        $query->whereHas('members', fn (Builder $members) => $members->whereKey($user->id));
    }

    public function hasMember(User $user): bool
    {
        if ($this->relationLoaded('members')) {
            return $this->members->contains('id', $user->id);
        }

        return $this->members()->whereKey($user->id)->exists();
    }

    /**
     * Assigned users with the given role.
     *
     * @return Collection<int, User>
     */
    public function membersWithRole(UserRole $role): Collection
    {
        return $this->members()->where('role', $role)->get();
    }

    public function approvedConcept(): ?DesignConcept
    {
        return $this->concepts()->where('status', 'approved')->latest('approved_at')->first();
    }

    public function isOverdue(): bool
    {
        $days = $this->currentStage?->target_days;

        if ($days === null || $this->stage_entered_at === null || $this->status !== ProjectStatus::Active) {
            return false;
        }

        return $this->stage_entered_at->copy()->addDays($days)->isPast();
    }

    public function stageDueAt(): ?CarbonInterface
    {
        $days = $this->currentStage?->target_days;

        return $days === null || $this->stage_entered_at === null
            ? null
            : $this->stage_entered_at->copy()->addDays($days);
    }

    /**
     * @param  array<string, mixed>  $meta
     */
    public function log(string $type, string $description, ?User $user = null, array $meta = []): ProjectActivity
    {
        return $this->activities()->create([
            'type' => $type,
            'description' => $description,
            'user_id' => $user?->id,
            'meta' => $meta === [] ? null : $meta,
        ]);
    }
}
