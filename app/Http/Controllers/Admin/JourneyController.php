<?php

namespace App\Http\Controllers\Admin;

use App\Enums\StageKind;
use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Models\Journey;
use App\Models\JourneyStage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Directors define project journeys: the ordered stages (board columns) a
 * project moves through, and who is responsible at each one.
 */
class JourneyController extends Controller
{
    public const COLORS = ['slate', 'violet', 'indigo', 'sky', 'teal', 'emerald', 'green', 'amber', 'orange', 'rose', 'pink'];

    public function index(): Response
    {
        return Inertia::render('admin/journeys/index', [
            'journeys' => Journey::query()
                ->with('stages')
                ->withCount('projects')
                ->orderByDesc('is_default')
                ->orderBy('name')
                ->get()
                ->map(fn (Journey $journey) => [
                    'id' => $journey->id,
                    'name' => $journey->name,
                    'description' => $journey->description,
                    'is_default' => $journey->is_default,
                    'projects_count' => $journey->projects_count,
                    'stages' => $journey->stages->map->toSummary()->values(),
                ]),
        ]);
    }

    public function create(): Response
    {
        return $this->editor(null);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);

        $journey = DB::transaction(function () use ($data) {
            $journey = Journey::create(collect($data)->only(['name', 'description', 'is_default'])->all());
            $this->syncStages($journey, $data['stages']);
            $this->keepSingleDefault($journey);

            return $journey;
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => "\"{$journey->name}\" created."]);

        return to_route('admin.journeys.edit', $journey);
    }

    public function edit(Journey $journey): Response
    {
        return $this->editor($journey);
    }

    public function update(Request $request, Journey $journey): RedirectResponse
    {
        $data = $this->validated($request);

        DB::transaction(function () use ($journey, $data) {
            $journey->update(collect($data)->only(['name', 'description', 'is_default'])->all());
            $this->syncStages($journey, $data['stages']);
            $this->keepSingleDefault($journey);
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Journey saved.']);

        return back();
    }

    public function destroy(Journey $journey): RedirectResponse
    {
        if ($journey->projects()->exists()) {
            throw ValidationException::withMessages(['journey' => 'Projects use this journey. Move them to another journey before deleting it.']);
        }

        $journey->delete();
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Journey deleted.']);

        return to_route('admin.journeys.index');
    }

    private function editor(?Journey $journey): Response
    {
        return Inertia::render('admin/journeys/edit', [
            'journey' => $journey ? [
                'id' => $journey->id,
                'name' => $journey->name,
                'description' => $journey->description,
                'is_default' => $journey->is_default,
                'stages' => $journey->stages()->withCount('projects')->get()->map(fn (JourneyStage $stage) => [
                    ...$stage->toSummary(),
                    'projects_count' => $stage->projects_count,
                ])->values(),
            ] : null,
            'kinds' => StageKind::options(),
            'roles' => UserRole::options(),
            'colors' => self::COLORS,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:1000'],
            'is_default' => ['boolean'],
            'stages' => ['required', 'array', 'min:1', 'max:30'],
            'stages.*.id' => ['nullable', 'integer'],
            'stages.*.name' => ['required', 'string', 'max:80'],
            'stages.*.description' => ['nullable', 'string', 'max:500'],
            'stages.*.kind' => ['required', Rule::enum(StageKind::class)],
            'stages.*.responsible_role' => ['required', Rule::enum(UserRole::class)],
            'stages.*.requires_approval' => ['boolean'],
            'stages.*.target_days' => ['nullable', 'integer', 'min:1', 'max:365'],
            'stages.*.color' => ['nullable', Rule::in(self::COLORS)],
        ], [], ['stages.*.name' => 'stage name']);

        // validated() rebuilds nested arrays rule by rule, so a new stage (with no
        // id) would otherwise drift to the end. Restore the submitted order.
        ksort($data['stages']);
        $data['stages'] = $stages = array_values($data['stages']);
        foreach ($stages as $index => $stage) {
            if ($stage['kind'] === StageKind::Complete->value && $index !== count($stages) - 1) {
                throw ValidationException::withMessages(["stages.$index.kind" => 'A "Complete" stage must be the last stage.']);
            }
        }

        return $data;
    }

    /**
     * @param  list<array<string, mixed>>  $stages
     */
    private function syncStages(Journey $journey, array $stages): void
    {
        $existing = $journey->stages()->withCount('projects')->get()->keyBy('id');
        $keep = [];

        foreach (array_values($stages) as $position => $input) {
            $attributes = [
                'name' => trim($input['name']),
                'description' => $input['description'] ?? null,
                'kind' => $input['kind'],
                'responsible_role' => $input['responsible_role'],
                'requires_approval' => (bool) ($input['requires_approval'] ?? false),
                'target_days' => $input['target_days'] ?? null,
                'color' => $input['color'] ?? 'slate',
                'position' => $position,
            ];

            $stage = isset($input['id']) ? $existing->get((int) $input['id']) : null;

            if ($stage !== null) {
                $stage->update($attributes);
            } else {
                $stage = $journey->stages()->create($attributes);
            }

            $keep[] = $stage->id;
        }

        $removed = $existing->except($keep);
        $inUse = $removed->filter(fn (JourneyStage $stage) => $stage->projects_count > 0);

        if ($inUse->isNotEmpty()) {
            throw ValidationException::withMessages([
                'stages' => sprintf('Move the projects at "%s" to another stage before removing it.', $inUse->first()->name),
            ]);
        }

        $journey->stages()->whereKey($removed->keys())->delete();
    }

    private function keepSingleDefault(Journey $journey): void
    {
        if ($journey->is_default) {
            Journey::query()->whereKeyNot($journey->id)->update(['is_default' => false]);
        }
    }
}
