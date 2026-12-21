<?php

namespace Tests\Feature\OwnLabel;

use App\Jobs\PlanDesignConcepts;
use App\Models\Project;
use App\Services\Ai\ClaudeClient;
use App\Services\Ai\ClaudeDesignAi;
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

    /** @var list<array{system: string, content: array, schema: array, effort: string}> */
    private array $calls = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPlatform();
        config(['ownlabel.ai.auto_generate' => false, 'ownlabel.ai.driver' => 'claude']);

        $calls = &$this->calls;
        $this->app->instance(ClaudeClient::class, new class($calls) extends ClaudeClient
        {
            public function __construct(private array &$calls) {}

            public function structured(string $system, array $content, array $schema, string $effort, int $maxTokens = 64000): array
            {
                $this->calls[] = compact('system', 'content', 'schema', 'effort');

                return ['model' => 'test-model', 'data' => [
                    'pack' => ['format' => 'can', 'description' => '500ml aluminium can', 'label_width_mm' => 210, 'label_height_mm' => 115],
                    'concepts' => [
                        ['title' => 'Sunrise', 'summary' => 'Warm.', 'palette' => [['name' => 'Mango', 'hex' => '#FFA62B']], 'typography' => 'Bold grotesque', 'layout' => 'Diagonal band', 'imagery' => 'Fruit slice'],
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
        $this->assertSame(config('ownlabel.ai.effort'), $call['effort']);
        $this->assertContains('concepts', $call['schema']['required']);
    }

    public function test_the_project_job_records_which_model_drew_the_concepts(): void
    {
        $project = $this->makeProject($this->director());

        dispatch_sync(new PlanDesignConcepts($project));

        /** @var Project $project */
        $project = $project->fresh();
        $this->assertSame(['Sunrise'], $project->concepts()->pluck('title')->all());
        $this->assertSame('test-model', $project->concepts()->value('ai_model'));
    }
}
