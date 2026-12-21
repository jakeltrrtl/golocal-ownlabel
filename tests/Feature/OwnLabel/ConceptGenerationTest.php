<?php

namespace Tests\Feature\OwnLabel;

use App\Contracts\DesignAi;
use App\Enums\ConceptStatus;
use App\Models\DesignConcept;
use App\Services\Ai\AiException;
use App\Services\Ai\FakeDesignAi;
use App\Services\BriefPresenter;
use App\Support\PackShot;
use App\Support\ThrottledProgress;
use Closure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\BuildsProjects;
use Tests\TestCase;

/**
 * Generating a set of concepts: planned once, drawn together, with progress for the bar.
 */
class ConceptGenerationTest extends TestCase
{
    use BuildsProjects;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPlatform();
    }

    public function test_a_set_is_planned_then_drawn_in_one_go_with_code_drawn_pack_shots(): void
    {
        $project = $this->makeProject($this->director());

        $concepts = $project->concepts()->orderBy('id')->get();
        $this->assertCount(3, $concepts);
        $this->assertTrue($concepts->every(fn (DesignConcept $concept) => $concept->status === ConceptStatus::Ready && $concept->progress === 100));

        // Each pack shot is the planned pack in that direction's colours, with the label wrapped on.
        $this->assertStringContainsString('#label-artwork', $concepts[0]->mockup_svg);
        $this->assertStringContainsString('clip-path', $concepts[0]->mockup_svg);
        $this->assertStringContainsString('#cfd9d4', $concepts[0]->mockup_svg);
        $this->assertStringContainsString('#3a5a40', $concepts[1]->mockup_svg);

        $activity = $project->activities()->where('type', 'ai_concepts_ready')->sole();
        $this->assertMatchesRegularExpression('/^finished 3 design concepts in \d+ seconds?$/', $activity->description);
    }

    public function test_one_concept_failing_does_not_stop_the_others(): void
    {
        $this->app->bind(DesignAi::class, fn ($app) => new class($app->make(BriefPresenter::class)) extends FakeDesignAi
        {
            public function renderConcept(DesignConcept $concept, ?Closure $progress = null): array
            {
                if ($concept->title === 'Crafted Heritage') {
                    throw new AiException('The AI service is overloaded right now. Please try again shortly.');
                }

                return parent::renderConcept($concept, $progress);
            }
        });

        $director = $this->director();
        $project = $this->makeProject($director);

        $this->assertSame(
            ['Bold Shelf Stopper' => 'ready', 'Crafted Heritage' => 'failed', 'Clean Modern' => 'ready'],
            $project->concepts()->orderBy('id')->get()->mapWithKeys(fn (DesignConcept $c) => [$c->title => $c->status->value])->all(),
        );
        $this->assertSame('idle', $project->fresh()->ai_status);
        $this->assertStringStartsWith('finished 2 of 3 design concepts', $project->activities()->where('type', 'ai_concepts_ready')->sole()->description);

        $this->actingAs($director)->get(route('projects.show', $project))
            ->assertInertia(fn (Assert $page) => $page
                ->where('studio.generation', null)
                ->where('studio.concepts.1.error', 'The AI service is overloaded right now. Please try again shortly.'));
    }

    public function test_when_every_concept_fails_the_studio_says_why(): void
    {
        $this->app->bind(DesignAi::class, fn ($app) => new class($app->make(BriefPresenter::class)) extends FakeDesignAi
        {
            public function renderConcept(DesignConcept $concept, ?Closure $progress = null): array
            {
                throw new AiException('The AI service rejected our credentials. Check ANTHROPIC_API_KEY.');
            }
        });

        $project = $this->makeProject($this->director())->fresh();

        $this->assertSame('failed', $project->ai_status);
        $this->assertSame('The AI service rejected our credentials. Check ANTHROPIC_API_KEY.', $project->ai_error);
        $this->assertFalse($project->activities()->where('type', 'ai_concepts_ready')->exists());
    }

    public function test_the_studio_reports_progress_for_planning_and_for_each_concept(): void
    {
        config(['ownlabel.ai.auto_generate' => false]);
        $director = $this->director();
        $project = $this->makeProject($director);
        $show = fn () => $this->actingAs($director)->get(route('projects.show', $project));

        // Queued, not started.
        $project->update(['ai_status' => 'planning', 'ai_started_at' => null, 'ai_progress' => 0]);
        $show()->assertInertia(fn (Assert $page) => $page
            ->where('studio.generation.step', 'waiting')
            ->where('studio.generation.percent', 0));

        // Planning half done: one part of four (the plan, then three concepts).
        $project->update(['ai_started_at' => now()->subSeconds(5), 'ai_progress' => 60]);
        $show()->assertInertia(fn (Assert $page) => $page
            ->where('studio.generation.step', 'planning')
            ->where('studio.generation.plan_percent', 60)
            ->where('studio.generation.percent', 15)
            ->where('studio.generation.total', 3));

        // Drawing: concepts fill in parallel, finished ones count in full.
        $make = fn (string $title, ConceptStatus $status, int $progress) => $project->concepts()->create([
            'title' => $title, 'version' => 1, 'status' => $status, 'progress' => $progress,
            'direction' => ['pack' => ['format' => 'bottle']],
        ]);
        $ready = $make('One', ConceptStatus::Ready, 100);
        $half = $make('Two', ConceptStatus::Rendering, 50);
        $started = $make('Three', ConceptStatus::Rendering, 10);
        $project->update(['ai_status' => 'rendering', 'ai_progress' => 100]);

        $show()->assertInertia(fn (Assert $page) => $page
            ->where('studio.generation.step', 'drawing')
            ->where('studio.generation.percent', 65) // (100 + 100 + 50 + 10) / 4
            ->where('studio.generation.ready', 1)
            ->where('studio.generation.total', 3)
            ->where('studio.generation.concept_ids', [$ready->id, $half->id, $started->id]));
    }

    public function test_pack_shots_use_the_planned_shape_and_keep_the_label_in_proportion(): void
    {
        $svg = (new PackShot)->draw([
            'format' => 'can',
            'material' => 'aluminium',
            'body_path' => 'M380 200 H620 V900 H380 Z',
            'closure_path' => '',
            'body_box' => ['x' => 380, 'y' => 200, 'width' => 240, 'height' => 700],
            'label_box' => ['x' => 380, 'y' => 300, 'width' => 240, 'height' => 500],
        ], 660, 1150);

        $this->assertStringContainsString('d="M380 200 H620 V900 H380 Z"', $svg);
        // A 66 × 115 mm label in a 240 × 500 box: full width, height kept in proportion, centred.
        $this->assertStringContainsString('x="380" y="340.9" width="240" height="418.2"', $svg);
    }

    public function test_unusable_pack_shapes_fall_back_to_the_standard_shape_for_the_format(): void
    {
        $standard = PackShot::standardShape('jar');

        foreach ([
            'markup in the path' => ['body_path' => 'M0 0" onload="alert(1)'],
            'box off the canvas' => ['label_box' => ['x' => 900, 'y' => 900, 'width' => 400, 'height' => 400]],
            'no shape at all' => ['body_path' => null],
        ] as $case => $override) {
            $svg = (new PackShot)->draw([
                'format' => 'jar',
                'body_path' => 'M300 300 H700 V900 H300 Z',
                'body_box' => ['x' => 300, 'y' => 300, 'width' => 400, 'height' => 600],
                'label_box' => ['x' => 320, 'y' => 450, 'width' => 360, 'height' => 300],
                ...$override,
            ], 1000, 700, 'not-a-colour');

            $this->assertStringContainsString('d="'.$standard['body_path'].'"', $svg, $case);
            $this->assertStringNotContainsString('onload', $svg, $case);
            $this->assertStringNotContainsString('not-a-colour', $svg, $case);
        }
    }

    public function test_progress_is_saved_occasionally_and_never_goes_backwards(): void
    {
        $saved = [];
        $progress = ThrottledProgress::make(function (int $percent) use (&$saved) {
            $saved[] = $percent;
        });

        foreach ([0.05, 0.06, 0.07, 0.2, 0.15, 0.31, 0.32, 0.98] as $fraction) {
            $progress($fraction);
        }

        // Small steps inside a second are skipped; jumps of 10 points or more are saved.
        $this->assertSame([5, 20, 31, 98], $saved);
    }

    public function test_a_failed_progress_write_does_not_stop_the_work(): void
    {
        $progress = ThrottledProgress::make(fn () => throw new \RuntimeException('database is locked'));

        $progress(0.5);

        $this->addToAssertionCount(1);
    }
}
