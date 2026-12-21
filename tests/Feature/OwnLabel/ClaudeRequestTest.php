<?php

namespace Tests\Feature\OwnLabel;

use App\Enums\ConceptStatus;
use App\Jobs\PlanDesignConcepts;
use App\Models\Project;
use App\Services\Ai\ClaudeClient;
use App\Services\Ai\ClaudeDesignAi;
use Closure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsProjects;
use Tests\TestCase;

/**
 * What the Claude driver actually sends, using a recording stand-in for the API client.
 */
class ClaudeRequestTest extends TestCase
{
    use BuildsProjects;
    use RefreshDatabase;

    /** @var list<array{system: string, content: array, schema: array, effort: string, purpose: string}> */
    private array $calls = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPlatform();
        config([
            'ownlabel.ai.auto_generate' => false,
            'ownlabel.ai.driver' => 'claude',
            'services.anthropic.key' => 'test-key',
        ]);

        $calls = &$this->calls;
        $this->app->instance(ClaudeClient::class, new class($calls) extends ClaudeClient
        {
            public function __construct(private array &$calls) {}

            public function structured(string $system, array $content, array $schema, string $effort, int $maxTokens = 64000, ?Closure $onProgress = null, string $purpose = 'request'): array
            {
                $this->calls[] = compact('system', 'content', 'schema', 'effort', 'purpose');

                // Stream like the real client: thinking first, then the answer in chunks.
                if ($onProgress !== null) {
                    $onProgress('thinking', 0);

                    foreach ([2000, 6000, 12000, 30000] as $chars) {
                        $onProgress('writing', $chars);
                    }
                }

                if ($purpose === 'drawing') {
                    return ['model' => 'test-model', 'data' => [
                        'label_svg' => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 2100 1150"><rect width="2100" height="1150" fill="#FFA62B"/></svg>',
                        'notes' => 'Net quantity is a placeholder.',
                    ]];
                }

                return ['model' => 'test-model', 'data' => [
                    'pack' => [
                        'format' => 'can',
                        'description' => '500ml aluminium can',
                        'label_width_mm' => 210,
                        'label_height_mm' => 115,
                        'material' => 'aluminium',
                        'body_path' => 'M380 200 H620 V900 H380 Z',
                        'closure_path' => 'M390 180 H610 V200 H390 Z',
                        'body_box' => ['x' => 380, 'y' => 200, 'width' => 240, 'height' => 700],
                        'label_box' => ['x' => 380, 'y' => 300, 'width' => 240, 'height' => 500],
                    ],
                    'concepts' => [
                        ['title' => 'Sunrise', 'summary' => 'Warm.', 'palette' => [['name' => 'Mango', 'hex' => '#FFA62B']], 'typography' => 'Bold grotesque', 'layout' => 'Diagonal band', 'imagery' => 'Fruit slice', 'pack_colour' => '#d9dde2', 'closure_colour' => '#333333'],
                    ],
                ]];
            }
        });
    }

    public function test_planning_sends_the_brief_example_photos_and_approved_logos_but_no_director_only_answers(): void
    {
        $project = $this->makeProject($this->director());

        $plan = app(ClaudeDesignAi::class)->planConcepts($project);

        $this->assertSame('test-model', $plan['model']);
        $this->assertCount(1, $this->calls);

        $call = $this->calls[0];
        $text = collect($call['content'])->where('type', 'text')->pluck('text')->implode("\n");
        $images = collect($call['content'])->where('type', 'image');

        $this->assertStringContainsString('A tropical energy drink for students', $text);
        $this->assertStringContainsString('Vegan (placeholder)', $text);
        $this->assertStringNotContainsString('25000', $text);
        $this->assertStringNotContainsString('Margin target', $text);
        $this->assertStringNotContainsString('Project budget', $text);
        $this->assertCount(1, $images, 'the uploaded example product photo is sent for vision');
        $this->assertSame('medium', $call['effort']);
        $this->assertContains('concepts', $call['schema']['required']);
        $this->assertContains('body_path', $call['schema']['properties']['pack']['required'], 'the plan describes the pack shape once for every concept');
    }

    public function test_concepts_are_drawn_label_only_at_the_artwork_effort_and_wrapped_onto_the_planned_pack(): void
    {
        $project = $this->makeProject($this->director());

        dispatch_sync(new PlanDesignConcepts($project));

        /** @var Project $project */
        $project = $project->fresh();
        $concept = $project->concepts()->firstOrFail();

        $this->assertSame(['planning', 'drawing'], array_column($this->calls, 'purpose'));
        $drawing = $this->calls[1];
        $this->assertSame('low', $drawing['effort']);
        $this->assertSame(['label_svg', 'notes'], $drawing['schema']['required'], 'the AI draws the label only; the app draws the pack shot');

        $this->assertSame('Sunrise', $concept->title);
        $this->assertSame(ConceptStatus::Ready, $concept->status);
        $this->assertSame(100, $concept->progress);
        $this->assertSame('test-model', $concept->ai_model);
        $this->assertStringContainsString('M380 200 H620 V900 H380 Z', $concept->mockup_svg, 'the planned pack shape is used');
        $this->assertStringContainsString('#label-artwork', $concept->mockup_svg);
        $this->assertStringContainsString('#d9dde2', $concept->mockup_svg, 'the direction picks the pack colour');
        $this->assertSame('idle', $project->ai_status);
        $this->assertSame(100, $project->ai_progress);
        $this->assertNotNull($project->ai_started_at);
    }

    public function test_streamed_output_moves_the_progress_forward_without_reaching_the_end_early(): void
    {
        $project = $this->makeProject($this->director());
        $fractions = [];

        app(ClaudeDesignAi::class)->planConcepts($project, function (float $fraction) use (&$fractions) {
            $fractions[] = $fraction;
        });

        $this->assertSame(0.05, $fractions[0], 'thinking shows the work has started');
        $sorted = $fractions;
        sort($sorted);
        $this->assertSame($sorted, $fractions, 'progress only moves forward');
        $this->assertLessThan(1.0, end($fractions), 'only a finished answer reaches 100%');
        $this->assertGreaterThan(0.9, end($fractions));
    }
}
