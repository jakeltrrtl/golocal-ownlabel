<?php

namespace App\Models;

use App\Enums\CompanyType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property string $name
 * @property CompanyType $type
 * @property string|null $contact_email
 */
#[Fillable(['name', 'type', 'contact_email'])]
class Company extends Model
{
    use HasFactory;

    protected function casts(): array
    {
        return ['type' => CompanyType::class];
    }

    /** @return HasMany<User, $this> */
    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }
}
