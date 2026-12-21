<?php

namespace Tests\Feature\OwnLabel;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\BuildsProjects;
use Tests\TestCase;

class AccessTest extends TestCase
{
    use BuildsProjects;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPlatform();
    }

    public function test_directors_see_every_project_and_others_only_their_own(): void
    {
        $director = $this->director();
        $supplier = $this->supplier();
        $otherSupplier = $this->supplier('Olly Other');
        $mngp = $this->mngp();

        $mine = $this->makeProject($director, [$supplier, $mngp], name: 'Highland Whisky 70cl');
        $this->makeProject($director, [$otherSupplier], name: 'London Gin 70cl');
        $this->makeProject($director, name: 'Lemon Washing-Up Liquid');

        $this->actingAs($director)->get(route('projects.index'))
            ->assertInertia(fn (Assert $page) => $page->component('projects/index')->has('projects.data', 3));

        foreach ([$supplier, $mngp] as $user) {
            $this->actingAs($user)->get(route('projects.index'))
                ->assertInertia(fn (Assert $page) => $page
                    ->has('projects.data', 1)
                    ->where('projects.data.0.id', $mine->id));
        }

        $this->actingAs($supplier)->get(route('projects.board'))
            ->assertInertia(fn (Assert $page) => $page->has('projects', 1));
    }

    public function test_people_cannot_open_projects_they_are_not_assigned_to(): void
    {
        $director = $this->director();
        $supplier = $this->supplier();
        $project = $this->makeProject($director);
        $concept = $project->concepts()->firstOrFail();
        $attachment = $project->attachments()->firstOrFail();

        $this->actingAs($supplier);

        $this->get(route('projects.show', $project))->assertForbidden();
        $this->get(route('concepts.label', $concept))->assertForbidden();
        $this->get(route('concepts.mockup', $concept))->assertForbidden();
        $this->get(route('attachments.show', $attachment))->assertForbidden();
        $this->post(route('projects.comments.store', $project), ['body' => 'Hello'])->assertForbidden();
        $this->post(route('projects.concepts.chat', [$project, $concept]), ['message' => 'Bigger'])->assertForbidden();

        $project->members()->attach($supplier->id);

        $this->get(route('projects.show', $project))->assertOk();
        $this->get(route('attachments.show', $attachment))->assertOk();
    }

    public function test_only_directors_can_use_the_set_up_pages_or_manage_projects(): void
    {
        $director = $this->director();
        $supplier = $this->supplier();
        $project = $this->makeProject($director, [$supplier]);

        $this->actingAs($supplier);

        foreach (['admin.forms.index', 'admin.journeys.index', 'admin.users.index', 'admin.companies.index'] as $route) {
            $this->get(route($route))->assertForbidden();
        }

        $this->put(route('projects.members.update', $project), ['members' => []])->assertForbidden();
        $this->patch(route('projects.status', $project), ['status' => 'on_hold'])->assertForbidden();
        $this->post(route('projects.production.store', $project))->assertForbidden();

        $this->actingAs($director);

        foreach (['admin.forms.index', 'admin.journeys.index', 'admin.users.index', 'admin.companies.index'] as $route) {
            $this->get(route($route))->assertOk();
        }
    }

    public function test_the_list_filters_by_search_supplier_and_person(): void
    {
        $director = $this->director();
        $sam = $this->supplier('Sam Supplier');
        $olly = $this->supplier('Olly Other');

        $whisky = $this->makeProject($director, [$sam], name: 'Highland Whisky 70cl');
        $gin = $this->makeProject($director, [$olly], name: 'London Gin 70cl');

        $this->actingAs($director);

        $this->get(route('projects.index', ['q' => 'gin']))
            ->assertInertia(fn (Assert $page) => $page->has('projects.data', 1)->where('projects.data.0.id', $gin->id));

        $this->get(route('projects.index', ['q' => 'Sam Supp']))
            ->assertInertia(fn (Assert $page) => $page->has('projects.data', 1)->where('projects.data.0.id', $whisky->id));

        $this->get(route('projects.index', ['company' => $olly->company_id]))
            ->assertInertia(fn (Assert $page) => $page->has('projects.data', 1)->where('projects.data.0.id', $gin->id));

        $this->get(route('projects.index', ['assignee' => $sam->id]))
            ->assertInertia(fn (Assert $page) => $page->has('projects.data', 1)->where('projects.data.0.id', $whisky->id));

        $this->get(route('projects.index', ['waiting' => 1]))
            ->assertInertia(fn (Assert $page) => $page->has('projects.data', 2));
    }

    public function test_the_first_director_can_be_created_from_the_command_line(): void
    {
        $this->artisan('ownlabel:create-director', ['email' => 'owner@golocal.test', 'name' => 'Olive Owner'])
            ->expectsOutputToContain('is a director')
            ->assertSuccessful();

        $user = User::query()->where('email', 'owner@golocal.test')->firstOrFail();
        $this->assertTrue($user->isDirector());
        $this->assertNotNull($user->email_verified_at);
        $this->assertSame('go_local', $user->company->type->value);

        $this->artisan('ownlabel:create-director', ['email' => 'owner@golocal.test', 'name' => 'Again'])->assertFailed();
    }
}
