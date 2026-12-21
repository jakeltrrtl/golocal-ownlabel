<?php

namespace Tests\Feature\OwnLabel;

use App\Contracts\DesignAi;
use App\Models\DesignConcept;
use App\Services\Ai\AiException;
use App\Services\Ai\FakeDesignAi;
use App\Services\BriefPresenter;
use Closure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\BuildsProjects;
use Tests\TestCase;

class DesignStudioTest extends TestCase
{
    use BuildsProjects;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPlatform();
    }

    public function test_submitting_a_brief_produces_label_and_pack_concepts(): void
    {
        $director = $this->director();
        $project = $this->makeProject($director);

        $concepts = $project->concepts()->get();
        $this->assertCount(3, $concepts);
        $this->assertSame('idle', $project->fresh()->ai_status);

        foreach ($concepts as $concept) {
            $this->assertSame('ready', $concept->status->value);
            $this->assertStringContainsString('<svg', $concept->label_svg);
            $this->assertStringContainsString('#label-artwork', $concept->mockup_svg);
        }

        $this->assertSame(1, $project->activities()->where('type', 'ai_concepts_ready')->count());

        $this->actingAs($director)->get(route('projects.show', $project))
            ->assertInertia(fn (Assert $page) => $page
                ->where('studio.busy', false)
                ->where('studio.demo_mode', true)
                ->has('studio.concepts', 3));
    }

    public function test_artwork_is_served_as_locked_down_svg_with_the_label_and_logos_embedded(): void
    {
        $director = $this->director();
        $project = $this->makeProject($director);
        $concept = $project->concepts()->firstOrFail();

        $this->actingAs($director);

        $label = $this->get(route('concepts.label', $concept));
        $label->assertOk()
            ->assertHeader('Content-Type', 'image/svg+xml')
            ->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertStringContainsString("default-src 'none'", $label->headers->get('Content-Security-Policy'));
        $this->assertStringContainsString('sandbox', $label->headers->get('Content-Security-Policy'));

        $mockup = $this->get(route('concepts.mockup', $concept))->assertOk()->getContent();
        $this->assertStringContainsString('data:image/svg+xml;base64,', $mockup);
        $this->assertStringNotContainsString('#label-artwork', $mockup);

        $download = $this->get(route('concepts.label', $concept).'?download=1');
        $this->assertStringStartsWith('attachment;', $download->headers->get('Content-Disposition'));
    }

    public function test_generated_svg_is_sanitised_before_it_is_stored(): void
    {
        $this->app->bind(DesignAi::class, fn ($app) => new class($app->make(BriefPresenter::class)) extends FakeDesignAi
        {
            public function renderConcept(DesignConcept $concept, ?Closure $progress = null): array
            {
                return [
                    ...parent::renderConcept($concept, $progress),
                    'label_svg' => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 800 1000"><script>alert(1)</script><rect width="800" height="1000" fill="#fff" onclick="alert(2)"/><image href="https://evil.test/x.png"/></svg>',
                ];
            }
        });

        $concept = $this->makeProject($this->director())->concepts()->firstOrFail();

        $this->assertStringNotContainsString('<script', $concept->label_svg);
        $this->assertStringNotContainsString('onclick', $concept->label_svg);
        $this->assertStringNotContainsString('evil.test', $concept->label_svg);
        $this->assertStringContainsString('<rect', $concept->label_svg);
    }

    public function test_chatting_about_a_concept_makes_a_new_version_and_keeps_the_old_one(): void
    {
        $director = $this->director();
        $supplier = $this->supplier();
        $project = $this->makeProject($director, [$supplier]);
        $concept = $project->concepts()->firstOrFail();

        $this->actingAs($supplier)
            ->post(route('projects.concepts.chat', [$project, $concept]), ['message' => 'Make the brand name bigger'])
            ->assertRedirect();

        $revision = $project->concepts()->where('parent_id', $concept->id)->firstOrFail();
        $this->assertSame(2, $revision->version);
        $this->assertSame('ready', $revision->status->value);
        $this->assertSame('ready', $concept->fresh()->status->value);

        $messages = $project->aiMessages()->orderBy('id')->get();
        $this->assertSame(['user', 'assistant'], $messages->pluck('role')->all());
        $this->assertSame($revision->id, $messages->last()->result_concept_id);
    }

    public function test_a_failed_ai_call_is_shown_in_the_chat_instead_of_breaking_the_page(): void
    {
        $this->app->bind(DesignAi::class, fn ($app) => new class($app->make(BriefPresenter::class)) extends FakeDesignAi
        {
            public function reviseConcept(DesignConcept $concept, string $message, array $history): array
            {
                throw new AiException('The AI service is busy (rate limited). Please try again in a minute.');
            }
        });

        $director = $this->director();
        $project = $this->makeProject($director);
        $concept = $project->concepts()->firstOrFail();

        $this->actingAs($director)->post(route('projects.concepts.chat', [$project, $concept]), ['message' => 'Darker please']);

        $reply = $project->aiMessages()->where('role', 'assistant')->firstOrFail();
        $this->assertStringContainsString('rate limited', $reply->content);
        $this->assertSame('failed', $project->aiMessages()->where('role', 'user')->value('status'));
        $this->assertSame(0, $project->concepts()->where('parent_id', $concept->id)->count());
    }

    public function test_only_directors_or_the_projects_own_creator_can_approve_a_design(): void
    {
        $director = $this->director();
        $supplier = $this->supplier();
        $project = $this->makeProject($director, [$supplier]);
        $concept = $project->concepts()->firstOrFail();

        $this->actingAs($supplier)->post(route('projects.concepts.approve', [$project, $concept]))->assertForbidden();

        $own = $this->makeProject($supplier, name: 'Supplier idea');
        $ownConcept = $own->concepts()->firstOrFail();
        $this->post(route('projects.concepts.approve', [$own, $ownConcept]))->assertRedirect();
        $this->assertSame('approved', $ownConcept->fresh()->status->value);

        // A concept from another project can't be approved through this one.
        $this->actingAs($director)->post(route('projects.concepts.approve', [$project, $ownConcept]))->assertNotFound();
    }

    public function test_approving_a_second_concept_replaces_the_first(): void
    {
        $director = $this->director();
        $project = $this->makeProject($director);
        [$first, $second] = $project->concepts()->orderBy('id')->take(2)->get()->all();

        $this->actingAs($director);
        $this->post(route('projects.concepts.approve', [$project, $first]));
        $this->post(route('projects.concepts.approve', [$project, $second]));

        $this->assertSame('ready', $first->fresh()->status->value);
        $this->assertSame('approved', $second->fresh()->status->value);
        $this->assertTrue($project->approvedConcept()->is($second));
    }

    public function test_directors_can_draft_a_cutter_guide_and_print_spec_from_the_approved_design(): void
    {
        $director = $this->director();
        $project = $this->makeProject($director);

        $this->actingAs($director)->post(route('projects.production.store', $project))->assertSessionHasErrors();

        $this->post(route('projects.concepts.approve', [$project, $project->concepts()->firstOrFail()]));
        $this->post(route('projects.production.store', $project))->assertRedirect();

        $document = $project->productionDocuments()->firstOrFail();
        $this->assertSame('ready', $document->status);
        $this->assertStringContainsString('<svg', $document->cutter_guide_svg);
        $this->assertArrayHasKey('bleed_mm', $document->print_spec);
        $this->assertArrayHasKey('artwork_checklist', $document->print_spec);

        $this->get(route('production.cutter-guide', $document))->assertOk()->assertHeader('Content-Type', 'image/svg+xml');
    }
}
