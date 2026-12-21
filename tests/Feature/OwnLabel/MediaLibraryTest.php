<?php

namespace Tests\Feature\OwnLabel;

use App\Models\BriefForm;
use App\Models\MediaAsset;
use App\Notifications\MediaAwaitingApproval;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\BuildsProjects;
use Tests\TestCase;

class MediaLibraryTest extends TestCase
{
    use BuildsProjects;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPlatform();
    }

    public function test_supplier_uploads_are_sanitised_and_wait_for_a_director(): void
    {
        Notification::fake();
        $director = $this->director();
        $supplier = $this->supplier();

        $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 100 100"><script>alert(1)</script><circle cx="50" cy="50" r="40" fill="#7b2d8b" onload="alert(2)"/></svg>';

        $this->actingAs($supplier)->post(route('media.store'), [
            'name' => 'Keto friendly',
            'category' => 'dietary',
            'file' => UploadedFile::fake()->createWithContent('keto.svg', $svg),
        ])->assertRedirect();

        $asset = MediaAsset::query()->where('name', 'Keto friendly')->firstOrFail();
        $stored = Storage::disk('local')->get($asset->path);

        $this->assertSame('pending', $asset->status->value);
        $this->assertSame($supplier->company_id, $asset->company_id);
        $this->assertStringNotContainsString('script', $stored);
        $this->assertStringNotContainsString('onload', $stored);
        $this->assertStringContainsString('<circle', $stored);
        Notification::assertSentTo($director, MediaAwaitingApproval::class);
    }

    public function test_pending_icons_are_private_until_approved_and_only_approved_ones_can_be_ticked(): void
    {
        $director = $this->director();
        $uploader = $this->supplier('Sam Supplier');
        $other = $this->supplier('Olly Other');

        $this->actingAs($uploader)->post(route('media.store'), [
            'name' => 'Keto friendly',
            'category' => 'dietary',
            'file' => UploadedFile::fake()->image('keto.png', 200, 200),
        ]);
        $asset = MediaAsset::query()->where('name', 'Keto friendly')->firstOrFail();

        $this->actingAs($other)->get(route('media.file', $asset))->assertNotFound();
        $this->actingAs($other)->get(route('media.index'))
            ->assertInertia(fn (Assert $page) => $page->where('assets', fn ($assets) => ! collect($assets)->contains('id', $asset->id)));
        $this->actingAs($uploader)->get(route('media.file', $asset))->assertOk();

        // An unapproved claim can't be put on a brief.
        $this->actingAs($uploader)->post(route('projects.store'), [
            'form_id' => BriefForm::defaultForm()->id,
            'name' => 'Keto bar',
            'brief' => $this->briefAnswers(['claims' => [$asset->id]]),
        ])->assertSessionHasErrors('brief.claims.0');

        $this->actingAs($uploader)->patch(route('media.update', $asset), ['status' => 'approved'])->assertForbidden();
        $this->actingAs($director)->patch(route('media.update', $asset), ['status' => 'approved'])->assertRedirect();

        $this->assertSame('approved', $asset->fresh()->status->value);
        $this->actingAs($other)->get(route('media.file', $asset))->assertOk();
        $this->actingAs($other)->get(route('projects.create'))
            ->assertInertia(fn (Assert $page) => $page->where('claimAssets', fn ($assets) => collect($assets)->contains('id', $asset->id)));
    }

    public function test_ticked_claims_are_given_to_the_ai_and_embedded_in_the_artwork(): void
    {
        $director = $this->director();
        $vegan = $this->claim('Vegan (placeholder)');
        $project = $this->makeProject($director, answers: ['claims' => [$vegan->id]]);

        $concept = $project->concepts()->firstOrFail();
        $this->assertStringContainsString('#asset-'.$vegan->id, $concept->label_svg);

        $label = $this->actingAs($director)->get(route('concepts.label', $concept))->getContent();
        $this->assertStringNotContainsString('#asset-'.$vegan->id, $label);
        $this->assertStringContainsString('data:image/svg+xml;base64,', $label);
    }

    public function test_director_uploads_go_straight_into_the_library(): void
    {
        $this->actingAs($this->director())->post(route('media.store'), [
            'name' => 'Fairtrade',
            'category' => 'certification',
            'file' => UploadedFile::fake()->image('fairtrade.png'),
        ])->assertRedirect();

        $this->assertSame('approved', MediaAsset::query()->where('name', 'Fairtrade')->value('status')->value);
    }
}
