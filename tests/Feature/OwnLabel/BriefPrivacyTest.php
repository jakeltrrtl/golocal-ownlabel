<?php

namespace Tests\Feature\OwnLabel;

use App\Models\BriefForm;
use App\Models\Project;
use App\Services\BriefPresenter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\BuildsProjects;
use Tests\TestCase;

class BriefPrivacyTest extends TestCase
{
    use BuildsProjects;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPlatform();
    }

    public function test_director_only_answers_are_hidden_from_suppliers_and_mngp(): void
    {
        $director = $this->director();
        $supplier = $this->supplier();
        $project = $this->makeProject($director, [$supplier]);

        $this->assertSame(25000, $project->brief['budget']);

        $this->actingAs($director)->get(route('projects.show', $project))
            ->assertInertia(fn (Assert $page) => $page->where('brief', fn ($brief) => collect($brief)->contains('key', 'budget')));

        $response = $this->actingAs($supplier)->get(route('projects.show', $project));

        $response->assertInertia(fn (Assert $page) => $page
            ->where('brief', fn ($brief) => collect($brief)->pluck('key')->intersect(['budget', 'target_cost', 'internal_notes'])->isEmpty()));

        // ... and the values are nowhere in the page payload.
        $this->assertStringNotContainsString('25000', $response->getContent());
        $this->assertStringNotContainsString('Margin target', $response->getContent());
    }

    public function test_director_only_fields_are_not_on_the_form_for_suppliers(): void
    {
        $this->actingAs($this->supplier())->get(route('projects.create'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('form.fields', fn ($fields) => collect($fields)->where('director_only', true)->isEmpty())
                ->where('journeys', [])
                ->where('people', []));
    }

    public function test_suppliers_cannot_set_director_only_answers_journey_or_team(): void
    {
        $supplier = $this->supplier();
        $form = BriefForm::defaultForm();

        $this->actingAs($supplier)->post(route('projects.store'), [
            'form_id' => $form->id,
            'name' => 'Sneaky project',
            'brief' => $this->briefAnswers(),
            'members' => [$supplier->id],
        ])->assertSessionHasErrors('members');

        $this->post(route('projects.store'), [
            'form_id' => $form->id,
            'name' => 'Sneaky project',
            'brief' => $this->briefAnswers(['budget' => 999999, 'internal_notes' => 'Pay me more']),
            'files' => ['example_products' => [UploadedFile::fake()->image('example.png')]],
        ])->assertRedirect();

        $project = Project::query()->where('name', 'Sneaky project')->firstOrFail();

        $this->assertArrayNotHasKey('budget', $project->brief);
        $this->assertArrayNotHasKey('internal_notes', $project->brief);
        $this->assertTrue($project->hasMember($supplier));
    }

    public function test_the_ai_never_receives_director_only_answers(): void
    {
        $project = $this->makeProject($this->director());

        $lines = collect(app(BriefPresenter::class)->forAi($project));

        $this->assertTrue($lines->contains('label', 'Describe the product idea'));
        $this->assertFalse($lines->contains('label', 'Project budget'));
        $this->assertFalse($lines->contains('label', 'Internal notes'));
        $this->assertStringNotContainsString('Margin target', $lines->toJson());
    }
}
