<?php

namespace Tests\Feature\OwnLabel;

use App\Models\BriefForm;
use App\Models\Journey;
use App\Models\JourneyStage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsProjects;
use Tests\TestCase;

class AdminBuildersTest extends TestCase
{
    use BuildsProjects;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPlatform();
    }

    public function test_directors_can_reorder_rename_add_and_remove_brief_questions(): void
    {
        $form = BriefForm::defaultForm();
        $fields = $form->fields()->get()->map(fn ($field) => [...$field->toSchema(), 'id' => $field->id])->values()->all();

        // Swap the first two, drop the last, mark "brand name" directors-only and add a new question.
        [$fields[0], $fields[1]] = [$fields[1], $fields[0]];
        array_pop($fields);
        $fields = array_map(fn ($field) => $field['key'] === 'brand_name' ? [...$field, 'director_only' => true] : $field, $fields);
        array_splice($fields, 2, 0, [['label' => 'Shelf life (months)', 'type' => 'number', 'required' => false, 'director_only' => false]]);

        $this->actingAs($this->director())->put(route('admin.forms.update', $form), [
            'name' => 'Own-label brief v2',
            'is_active' => true,
            'is_default' => true,
            'fields' => $fields,
        ])->assertRedirect()->assertSessionHasNoErrors();

        $saved = $form->fresh()->fields()->get();
        $this->assertSame('product_description', $saved->first()->key);
        $this->assertSame('shelf_life_months', $saved[2]->key);
        $this->assertSame('target_cost', $saved->last()->key);
        $this->assertTrue($saved->firstWhere('key', 'brand_name')->director_only);
        $this->assertNull($saved->firstWhere('key', 'internal_notes'));
    }

    public function test_choice_questions_need_options_and_keys_must_be_unique(): void
    {
        $form = BriefForm::defaultForm();

        $this->actingAs($this->director())->put(route('admin.forms.update', $form), [
            'name' => $form->name,
            'fields' => [
                ['label' => 'Size', 'key' => 'size', 'type' => 'text'],
                ['label' => 'Size again', 'key' => 'size', 'type' => 'text'],
            ],
        ])->assertSessionHasErrors(['fields.1.key']);
        $this->app['session.store']->flush();

        $this->put(route('admin.forms.update', $form), [
            'name' => $form->name,
            'fields' => [['label' => 'Colour', 'type' => 'select', 'options' => []]],
        ])->assertSessionHasErrors(['fields.0.options']);
    }

    public function test_a_form_with_projects_is_switched_off_instead_of_deleted(): void
    {
        $director = $this->director();
        $form = BriefForm::defaultForm();
        $this->makeProject($director);

        $this->actingAs($director)->delete(route('admin.forms.destroy', $form))->assertRedirect();

        $this->assertNotNull($form->fresh());
        $this->assertFalse($form->fresh()->is_active);
    }

    public function test_journey_stages_can_be_edited_but_not_removed_while_projects_sit_on_them(): void
    {
        $director = $this->director();
        $journey = Journey::defaultJourney();
        $project = $this->makeProject($director);
        $stages = $journey->stages()->get();

        $payload = fn (array $stages) => [
            'name' => $journey->name,
            'is_default' => true,
            'stages' => $stages,
        ];
        $toInput = fn (JourneyStage $stage) => [
            'id' => $stage->id,
            'name' => $stage->name,
            'kind' => $stage->kind->value,
            'responsible_role' => $stage->responsible_role->value,
            'requires_approval' => $stage->requires_approval,
            'target_days' => $stage->target_days,
            'color' => $stage->color,
        ];

        $this->actingAs($director);

        // Insert a new stage after the first and rename one.
        $input = $stages->map($toInput)->values()->all();
        $input[1]['name'] = 'Supplier quote';
        array_splice($input, 1, 0, [['name' => 'Legal check', 'kind' => 'standard', 'responsible_role' => 'director', 'requires_approval' => true, 'target_days' => 2, 'color' => 'rose']]);

        $this->put(route('admin.journeys.update', $journey), $payload($input))->assertSessionHasNoErrors();

        $names = $journey->stages()->pluck('name')->all();
        $this->assertSame(['AI concept design', 'Legal check', 'Supplier quote'], array_slice($names, 0, 3));
        $this->assertSame('AI concept design', $project->fresh()->currentStage->name);
        $this->assertSame('Legal check', $project->fresh()->currentStage->next()->name);

        $stages = $journey->stages()->get();

        // Removing the stage the project is on is refused, and nothing else changes.
        $this->put(route('admin.journeys.update', $journey), $payload($stages->skip(1)->map($toInput)->values()->all()))
            ->assertSessionHasErrors('stages');
        $this->assertSame($stages->pluck('name')->all(), $journey->stages()->pluck('name')->all());

        // A "complete" stage has to be last.
        $input = $stages->map($toInput)->values()->all();
        [$input[6], $input[7]] = [$input[7], $input[6]];
        $this->put(route('admin.journeys.update', $journey), $payload($input))->assertSessionHasErrors('stages.6.kind');
        $this->assertSame('Launched', $journey->stages()->get()->last()->name);
    }
}
