<?php

namespace Tests\Feature\OwnLabel;

use App\Jobs\PlanDesignConcepts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\BuildsProjects;
use Tests\TestCase;

/**
 * The design AI must never fail silently: a missing API key or a queue with
 * no worker shows up in the studio instead of an endless spinner.
 */
class AiReadinessTest extends TestCase
{
    use BuildsProjects;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPlatform();
    }

    public function test_without_an_api_key_generating_is_refused_with_a_reason_and_nothing_is_queued(): void
    {
        config(['ownlabel.ai.driver' => 'claude', 'services.anthropic.key' => null]);
        Queue::fake();

        $director = $this->director();
        $project = $this->makeProject($director);

        // Entering the AI stage doesn't queue work that is bound to fail.
        Queue::assertNotPushed(PlanDesignConcepts::class);
        $this->assertSame('idle', $project->fresh()->ai_status);

        $this->actingAs($director)
            ->from(route('projects.show', $project))
            ->post(route('projects.concepts.generate', $project))
            ->assertRedirect(route('projects.show', $project))
            ->assertSessionHasErrors(['ai' => 'No Anthropic API key is set. Add ANTHROPIC_API_KEY to the .env file, then restart the queue worker.']);

        Queue::assertNotPushed(PlanDesignConcepts::class);

        $this->get(route('projects.show', $project))
            ->assertInertia(fn (Assert $page) => $page
                ->where('studio.setup_problem', 'No Anthropic API key is set. Add ANTHROPIC_API_KEY to the .env file, then restart the queue worker.')
                ->where('studio.queue_stalled', false));
    }

    public function test_with_a_key_set_there_is_no_setup_problem(): void
    {
        config(['ownlabel.ai.driver' => 'claude', 'services.anthropic.key' => 'test-key', 'ownlabel.ai.auto_generate' => false]);

        $director = $this->director();
        $project = $this->makeProject($director);

        $this->actingAs($director)->get(route('projects.show', $project))
            ->assertInertia(fn (Assert $page) => $page->where('studio.setup_problem', null));
    }

    public function test_work_left_waiting_in_the_queue_is_reported_as_stalled_until_a_worker_takes_it(): void
    {
        config(['queue.default' => 'database']);

        $director = $this->director();
        $project = $this->makeProject($director);

        $this->assertSame('planning', $project->fresh()->ai_status);
        $this->assertSame(1, DB::table('jobs')->count());

        $stalled = fn () => $this->actingAs($director)->get(route('projects.show', $project));

        // Just queued: a worker would normally pick it up in a moment.
        $stalled()->assertInertia(fn (Assert $page) => $page
            ->where('studio.busy', true)
            ->where('studio.queue_stalled', false));

        $this->travel(30)->seconds();

        $stalled()->assertInertia(fn (Assert $page) => $page->where('studio.queue_stalled', true));

        // A worker reserves the job: it's running, not stalled.
        DB::table('jobs')->update(['reserved_at' => now()->getTimestamp(), 'attempts' => 1]);

        $stalled()->assertInertia(fn (Assert $page) => $page->where('studio.queue_stalled', false));
    }

    public function test_an_expired_session_comes_back_with_a_toast(): void
    {
        Route::post('/_test/expired', fn () => throw new TokenMismatchException)->middleware('web');

        $director = $this->director();

        $this->actingAs($director)
            ->from(route('dashboard'))
            ->post('/_test/expired')
            ->assertRedirect(route('dashboard'));

        $this->get(route('dashboard'))
            ->assertInertia(fn (Assert $page) => $page->hasFlash('toast', ['type' => 'error', 'message' => 'Your session expired. Please try again.']));
    }
}
