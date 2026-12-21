<?php

namespace Tests\Feature\OwnLabel;

use App\Models\Journey;
use App\Models\Project;
use App\Models\User;
use App\Notifications\ProjectNeedsAttention;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\BuildsProjects;
use Tests\TestCase;

class WorkflowTest extends TestCase
{
    use BuildsProjects;
    use RefreshDatabase;

    private User $dana;

    private User $chris;

    private User $sam;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPlatform();

        $this->dana = $this->director('Dana Director');
        $this->chris = $this->director('Chris Cole');
        $this->sam = $this->supplier('Sam Supplier');
    }

    public function test_a_new_brief_waits_on_directors_to_review_the_ai_concepts(): void
    {
        Notification::fake();

        $project = $this->makeProject($this->sam);

        $this->assertSame('AI concept design', $project->currentStage->name);
        $this->assertSame(3, $project->concepts()->where('status', 'ready')->count());
        $this->assertSame(['Chris Cole [stage]', 'Dana Director [stage]'], $this->openFlags($project));
        Notification::assertSentTo([$this->dana, $this->chris], ProjectNeedsAttention::class);
        Notification::assertNotSentTo($this->sam, ProjectNeedsAttention::class);
    }

    public function test_the_ai_stage_cannot_be_signed_off_until_a_concept_is_approved(): void
    {
        $project = $this->makeProject($this->dana);

        $this->actingAs($this->dana)
            ->post(route('projects.advance', $project))
            ->assertSessionHasErrors(['stage' => 'Approve one of the design concepts before moving on.']);

        $this->assertSame('AI concept design', $project->fresh()->currentStage->name);
    }

    public function test_approving_a_concept_then_moving_on_brings_in_the_supplier(): void
    {
        $project = $this->makeProject($this->dana);
        $concept = $project->concepts()->firstOrFail();

        $this->actingAs($this->dana)->post(route('projects.concepts.approve', [$project, $concept]))->assertRedirect();

        $this->assertSame('approved', $concept->fresh()->status->value);
        $this->assertStringContainsString('is approved: move it on', $project->actionItems()->open()->where('user_id', $this->dana->id)->value('reason'));

        $this->post(route('projects.advance', $project), ['note' => 'Over to you, Sam'])->assertRedirect();

        $project->refresh();
        $this->assertSame('Supplier introduction', $project->currentStage->name);
        // Nobody to hand over to yet, so the director who owns the project is asked to assign a supplier.
        $this->assertSame(['Dana Director [assign]'], $this->openFlags($project));
        $this->assertTrue($project->comments()->where('body', 'Over to you, Sam')->exists());

        $this->put(route('projects.members.update', $project), ['members' => [$this->sam->id]])->assertRedirect();

        $this->assertSame(['Sam Supplier [stage]'], $this->openFlags($project->fresh()));
    }

    public function test_replies_pass_the_ball_between_supplier_and_directors(): void
    {
        $project = $this->atSupplierIntroduction();

        $this->actingAs($this->sam)
            ->post(route('projects.comments.store', $project), ['body' => 'We can do this in our 70cl bottle.'])
            ->assertRedirect();

        // Sam replied, so Sam's flag clears and the project's director is asked to approve the stage.
        $this->assertSame(['Dana Director [reply]'], $this->openFlags($project));
        $this->assertStringContainsString('approve the "Supplier introduction" stage', $project->actionItems()->open()->value('reason'));

        $this->actingAs($this->dana)
            ->post(route('projects.comments.store', $project), ['body' => 'Great, what is the lead time?'])
            ->assertRedirect();

        $this->assertSame(['Sam Supplier [reply]'], $this->openFlags($project));
    }

    public function test_projects_started_by_suppliers_are_routed_to_every_director(): void
    {
        $project = $this->makeProject($this->sam);

        $this->assertSame(['Chris Cole [stage]', 'Dana Director [stage]'], $this->openFlags($project));
    }

    public function test_a_director_replying_on_a_stage_directors_own_keeps_it_on_their_list(): void
    {
        $project = $this->makeProject($this->dana, [$this->sam]);

        $this->actingAs($this->sam)->post(route('projects.comments.store', $project), ['body' => 'Love concept 2']);
        $this->actingAs($this->dana)->post(route('projects.comments.store', $project), ['body' => 'Thanks, reviewing now']);

        $this->assertContains('Dana Director [stage]', $this->openFlags($project));
    }

    public function test_people_can_clear_their_own_flag_and_directors_can_clear_anyones(): void
    {
        $project = $this->atSupplierIntroduction();
        $other = $this->supplier('Olly Other');
        $project->members()->attach($other->id);
        $item = $project->actionItems()->open()->where('user_id', $this->sam->id)->firstOrFail();

        $this->actingAs($other)->post(route('action-items.resolve', $item))->assertForbidden();
        $this->actingAs($this->sam)->post(route('action-items.resolve', $item))->assertRedirect();
        $this->assertNotNull($item->fresh()->resolved_at);

        $danaItem = $project->actionItems()->create(['user_id' => $this->dana->id, 'type' => 'reply', 'reason' => 'Reply to Sam', 'due_at' => now()->addDay()]);
        $this->actingAs($this->chris)->post(route('action-items.resolve', $danaItem))->assertRedirect();

        $this->assertNotNull($danaItem->fresh()->resolved_at);
        $this->assertTrue($project->activities()->where('user_id', $this->chris->id)->where('description', 'like', 'cleared the flag%')->exists());
    }

    public function test_suppliers_cannot_sign_off_a_stage_that_needs_director_approval(): void
    {
        $project = $this->atSupplierIntroduction();

        $this->actingAs($this->sam)->post(route('projects.advance', $project))->assertSessionHasErrors('stage');
        $this->assertSame('Supplier introduction', $project->fresh()->currentStage->name);
    }

    public function test_the_responsible_supplier_can_complete_a_stage_without_director_approval(): void
    {
        $project = $this->atSupplierIntroduction();
        $project->currentStage->update(['requires_approval' => false]);

        $next = $project->currentStage->next();

        // Suppliers can only move to the very next stage, not jump ahead.
        $later = $next->next();
        $this->actingAs($this->sam)->post(route('projects.move', $project), ['stage_id' => $later->id])->assertSessionHasErrors('stage');

        $this->post(route('projects.advance', $project))->assertRedirect();
        $this->assertSame($next->id, $project->fresh()->current_stage_id);
    }

    public function test_directors_can_send_a_project_back_but_not_to_another_journeys_stage(): void
    {
        $project = $this->atSupplierIntroduction();
        $other = Journey::create(['name' => 'Reformulation', 'is_default' => false]);
        $foreign = $other->stages()->create(['name' => 'Elsewhere', 'position' => 1, 'kind' => 'standard', 'responsible_role' => 'director', 'requires_approval' => true, 'color' => 'slate']);

        $this->actingAs($this->dana)->post(route('projects.move', $project), ['stage_id' => $foreign->id])->assertSessionHasErrors('stage_id');

        $first = $project->journey->stages()->firstOrFail();
        $this->post(route('projects.move', $project), ['stage_id' => $first->id])->assertRedirect();

        $this->assertSame($first->id, $project->fresh()->current_stage_id);
        $this->assertTrue($project->activities()->where('description', 'sent the project back to AI concept design')->exists());
    }

    public function test_removing_someone_from_the_team_clears_their_flags(): void
    {
        $project = $this->atSupplierIntroduction();
        $this->assertSame(['Sam Supplier [stage]'], $this->openFlags($project));

        $this->actingAs($this->dana)->put(route('projects.members.update', $project), ['members' => []])->assertRedirect();

        $this->assertSame(['Dana Director [assign]'], $this->openFlags($project->fresh()));
        $this->actingAs($this->sam)->get(route('projects.show', $project))->assertForbidden();
    }

    public function test_reaching_the_last_stage_completes_the_project_and_clears_flags(): void
    {
        $project = $this->atSupplierIntroduction();
        $last = $project->journey->stages()->get()->last();

        $this->actingAs($this->dana)->post(route('projects.move', $project), ['stage_id' => $last->id])->assertRedirect();

        $project->refresh();
        $this->assertSame('completed', $project->status->value);
        $this->assertSame([], $this->openFlags($project));
    }

    public function test_overdue_flags_get_one_reminder_a_day(): void
    {
        $project = $this->atSupplierIntroduction();
        Notification::fake();

        $this->travel(10)->days();
        $this->artisan('projects:send-reminders')->assertSuccessful();
        Notification::assertSentToTimes($this->sam, ProjectNeedsAttention::class, 1);

        $this->artisan('projects:send-reminders')->assertSuccessful();
        Notification::assertSentToTimes($this->sam, ProjectNeedsAttention::class, 1);

        $this->travel(2)->days();
        $this->artisan('projects:send-reminders')->assertSuccessful();
        Notification::assertSentToTimes($this->sam, ProjectNeedsAttention::class, 2);
        $this->assertTrue($project->fresh()->isOverdue());
    }

    private function atSupplierIntroduction(): Project
    {
        $project = $this->makeProject($this->dana, [$this->sam]);
        $concept = $project->concepts()->firstOrFail();

        $this->actingAs($this->dana)->post(route('projects.concepts.approve', [$project, $concept]));
        $this->post(route('projects.advance', $project));

        $project->refresh();
        $this->assertSame('Supplier introduction', $project->currentStage->name);

        return $project;
    }
}
