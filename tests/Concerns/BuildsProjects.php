<?php

namespace Tests\Concerns;

use App\Enums\CompanyType;
use App\Models\BriefForm;
use App\Models\Company;
use App\Models\MediaAsset;
use App\Models\Project;
use App\Models\User;
use App\Services\ProjectCreator;
use Database\Seeders\PlatformSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/**
 * Sets up the default brief form, journey and placeholder icons, and makes users
 * and projects the way the app does (so flags, members and AI concepts are real).
 */
trait BuildsProjects
{
    protected function setUpPlatform(): void
    {
        Storage::fake('local');
        config(['ownlabel.ai.driver' => 'fake', 'ownlabel.ai.auto_generate' => true]);

        $this->seed(PlatformSeeder::class);
    }

    protected function director(string $name = 'Dana Director'): User
    {
        return User::factory()->director()->create(['name' => $name]);
    }

    protected function supplier(string $name = 'Sam Supplier', ?Company $company = null): User
    {
        $company ??= Company::create(['name' => $name.' Ltd', 'type' => CompanyType::Supplier]);

        return User::factory()->supplier()->create(['name' => $name, 'company_id' => $company->id]);
    }

    protected function mngp(string $name = 'Morgan MNGP'): User
    {
        $company = Company::create(['name' => 'MNGP', 'type' => CompanyType::Mngp]);

        return User::factory()->mngp()->create(['name' => $name, 'company_id' => $company->id]);
    }

    /**
     * A complete, valid set of brief answers, including director-only ones.
     *
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    protected function briefAnswers(array $overrides = []): array
    {
        return [
            'product_category' => 'Energy drinks',
            'product_description' => 'A tropical energy drink for students, sold in multipacks.',
            'brand_name' => 'Volt',
            'pack_format' => 'Can',
            'pack_size' => '500ml',
            'positioning' => 'Value',
            'design_notes' => 'Bright, but not neon.',
            'claims' => [$this->claim('Vegan (placeholder)')->id],
            'target_rsp' => 1.25,
            'budget' => 25000,
            'target_cost' => 0.41,
            'internal_notes' => 'Margin target 38%, do not share.',
            ...$overrides,
        ];
    }

    protected function claim(string $name): MediaAsset
    {
        return MediaAsset::query()->where('name', $name)->firstOrFail();
    }

    /**
     * @param  list<User>  $members
     * @param  array<string, mixed>  $answers
     */
    protected function makeProject(User $creator, array $members = [], array $answers = [], string $name = 'Tropical Energy Drink 500ml'): Project
    {
        return app(ProjectCreator::class)->create(
            creator: $creator,
            form: BriefForm::defaultForm(),
            name: $name,
            answers: $this->briefAnswers($answers),
            files: ['example_products' => [UploadedFile::fake()->image('competitor.jpg', 400, 600)]],
            memberIds: array_map(fn (User $user) => $user->id, $members),
        );
    }

    /**
     * The open flags on a project, as "Name [type]" strings.
     *
     * @return list<string>
     */
    protected function openFlags(Project $project): array
    {
        return $project->actionItems()->open()->with('user')->get()
            ->map(fn ($item) => "{$item->user->name} [{$item->type}]")
            ->sort()->values()->all();
    }
}
