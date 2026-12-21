<?php

namespace App\Models;

use App\Enums\MediaCategory;
use App\Enums\MediaStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

/**
 * An approved icon or logo (vegan, halal, recycling marks, Go Local brand marks...)
 * that can be ticked on a brief and placed on AI-generated artwork.
 *
 * @property int $id
 * @property string $name
 * @property MediaCategory $category
 * @property string|null $description
 * @property string $disk
 * @property string $path
 * @property string $mime_type
 * @property int $size
 * @property MediaStatus $status
 * @property int|null $uploaded_by
 * @property int|null $company_id
 * @property int|null $reviewed_by
 * @property Carbon|null $reviewed_at
 */
#[Fillable(['name', 'category', 'description', 'disk', 'path', 'mime_type', 'size', 'status', 'uploaded_by', 'company_id', 'reviewed_by', 'reviewed_at'])]
class MediaAsset extends Model
{
    use HasFactory;

    protected function casts(): array
    {
        return [
            'category' => MediaCategory::class,
            'status' => MediaStatus::class,
            'reviewed_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    /** @return BelongsTo<User, $this> */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    /** @return BelongsTo<Company, $this> */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /** @param Builder<MediaAsset> $query */
    public function scopeApproved(Builder $query): void
    {
        $query->where('status', MediaStatus::Approved);
    }

    public function isApproved(): bool
    {
        return $this->status === MediaStatus::Approved;
    }

    public function contents(): string
    {
        return (string) Storage::disk($this->disk)->get($this->path);
    }

    /**
     * The asset as a data: URI, so it can be embedded inside generated SVG artwork
     * (an SVG shown through an <img> tag cannot load any other URL).
     */
    public function toDataUri(): string
    {
        return 'data:'.$this->mime_type.';base64,'.base64_encode($this->contents());
    }

    public function url(): string
    {
        return route('media.file', $this).'?v='.$this->updated_at?->timestamp;
    }
}
