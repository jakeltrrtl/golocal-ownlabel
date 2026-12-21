<?php

namespace Tests\Feature\OwnLabel;

use App\Enums\ProjectStatus;
use App\Enums\StageKind;
use App\Enums\UserRole;
use App\Models\BriefForm;
use App\Models\Journey;
use App\Models\JourneyStage;
use App\Models\Project;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\BuildsProjects;
use Tests\TestCase;

class BoardTest extends TestCase
{
    use BuildsProjects;
    use RefreshDatabase;

    private User $dana;

    private Journey $journey;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPlatform();

        $this->dana = $this->director();
        $this->journey = Journey::query()->sole();
    }

    public function test_a_project_started_from_the_brief_form_appears_in_the_first_column(): void
    {
        $sam = $this->supplier();

        foreach ([$this->dana, $sam] as $user) {
            $this->actingAs($user)->post(route('projects.store'), [
                'form_id' => BriefForm::defaultForm()->id,
                'name' => "{$user->name}'s cola",
                'brief' => $this->briefAnswers(['claims' => []]),
            ])->assertRedirect();

            $project = Project::query()->where('name', "{$user->name}'s cola")->sole();

            $this->assertSame([$project->id => $this->stage('AI concept design')->id], $this->columns($user));
        }
    }

    public function test_each_project_sits_in_the_column_for_its_stage(): void
    {
        $waiting = $this->makeProject($this->dana, name: 'Cola');
        $moved = $this->makeProject($this->dana, name: 'Gin');
        $this->approveAndAdvance($moved);

        $this->assertSame([
            $waiting->id => $this->stage('AI concept design')->id,
            $moved->id => $this->stage('Supplier introduction')->id,
        ], $this->columns($this->dana));
    }

    public function test_a_project_marked_completed_belongs_in_the_launched_column(): void
    {
        $project = $this->makeProject($this->dana);
        $this->approveAndAdvance($project);

        $this->actingAs($this->dana)
            ->patch(route('projects.status', $project), ['status' => ProjectStatus::Completed->value])
            ->assertRedirect();

        // Hidden by default, and the board says so.
        $this->actingAs($this->dana)->get(route('projects.board'))
            ->assertInertia(fn (Assert $page) => $page->has('projects', 0)->where('launched_hidden', 1));

        $this->assertSame(
            [$project->id => $this->stage('Launched')->id],
            $this->columns($this->dana, ['completed' => 1]),
        );

        // Reopening it puts it back where it was.
        $this->patch(route('projects.status', $project), ['status' => ProjectStatus::Active->value]);

        $this->assertSame([$project->id => $this->stage('Supplier introduction')->id], $this->columns($this->dana));
    }

    public function test_on_hold_projects_keep_their_column_and_cancelled_ones_leave_the_board(): void
    {
        $held = $this->makeProject($this->dana, name: 'Held');
        $cancelled = $this->makeProject($this->dana, name: 'Dropped');

        $this->actingAs($this->dana);
        $this->patch(route('projects.status', $held), ['status' => ProjectStatus::OnHold->value]);
        $this->patch(route('projects.status', $cancelled), ['status' => ProjectStatus::Cancelled->value]);

        $this->assertSame([$held->id => $this->stage('AI concept design')->id], $this->columns($this->dana, ['completed' => 1]));
    }

    public function test_a_project_without_a_stage_still_shows_in_the_first_column(): void
    {
        $project = $this->makeProject($this->dana);
        $project->forceFill(['current_stage_id' => null])->saveQuietly();

        $this->assertSame([$project->id => $this->stage('AI concept design')->id], $this->columns($this->dana));
    }

    public function test_new_projects_land_on_the_journey_the_board_opens_with_when_none_is_the_default(): void
    {
        // Alphabetically first but created second, and no journey is marked as the default.
        $household = Journey::create(['name' => 'A household journey', 'is_default' => false]);
        $household->stages()->create(['name' => 'Samples', 'kind' => StageKind::Standard, 'responsible_role' => UserRole::Director, 'position' => 0]);
        $this->journey->update(['is_default' => false]);

        $sam = $this->supplier();
        $project = $this->makeProject($sam);

        $this->actingAs($sam)->get(route('projects.board'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('journey.id', $project->journey_id)
                ->has('projects', 1)
                ->where('projects.0.id', $project->id));
    }

    private function stage(string $name): JourneyStage
    {
        return $this->journey->stages()->where('name', $name)->sole();
    }

    private function approveAndAdvance(Project $project): void
    {
        $this->actingAs($this->dana)->post(route('projects.concepts.approve', [$project, $project->concepts()->firstOrFail()]));
        $this->post(route('projects.advance', $project))->assertSessionHasNoErrors();
    }

    /**
     * Which column each project on the board is shown in, keyed by project id.
     *
     * @param  array<string, mixed>  $query
     * @return array<int, int|null>
     */
    private function columns(User $viewer, array $query = []): array
    {
        $projects = $this->actingAs($viewer)->get(route('projects.board', $query))
            ->assertOk()
            ->inertiaProps('projects');

        return collect($projects)->sortBy('id')->pluck('column_id', 'id')->all();
    }
}
