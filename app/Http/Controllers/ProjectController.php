<?php

namespace App\Http\Controllers;

use App\Enums\CompanyType;
use App\Enums\ConceptStatus;
use App\Enums\FieldType;
use App\Enums\ProjectStatus;
use App\Http\Requests\StoreProjectRequest;
use App\Models\ActionItem;
use App\Models\AiMessage;
use App\Models\Attachment;
use App\Models\BriefForm;
use App\Models\BriefFormField;
use App\Models\Company;
use App\Models\DesignConcept;
use App\Models\Journey;
use App\Models\JourneyStage;
use App\Models\MediaAsset;
use App\Models\ProductionDocument;
use App\Models\Project;
use App\Models\ProjectActivity;
use App\Models\ProjectComment;
use App\Models\User;
use App\Services\BriefPresenter;
use App\Services\DesignStudio;
use App\Services\ProjectCreator;
use App\Services\ProjectPresenter;
use App\Services\ProjectWorkflow;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class ProjectController extends Controller
{
    /**
     * The list view: every project the user can see, with filters.
     */
    public function index(Request $request, ProjectPresenter $presenter): Response
    {
        $user = $request->user();

        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::in([...array_column(ProjectStatus::cases(), 'value'), 'all'])],
            'journey' => ['nullable', 'integer'],
            'stage' => ['nullable', 'integer'],
            'company' => ['nullable', 'integer'],
            'assignee' => ['nullable', 'integer'],
            'created_from' => ['nullable', 'date'],
            'created_to' => ['nullable', 'date'],
            'target_from' => ['nullable', 'date'],
            'target_to' => ['nullable', 'date'],
            'waiting' => ['nullable', 'boolean'],
            'overdue' => ['nullable', 'boolean'],
            'sort' => ['nullable', Rule::in(['updated', 'created', 'target', 'name', 'reference'])],
            'direction' => ['nullable', Rule::in(['asc', 'desc'])],
        ]);

        $filters['status'] ??= ProjectStatus::Active->value;

        $query = Project::query()->visibleTo($user);
        $this->applyFilters($query, $filters, $user);

        $sort = $filters['sort'] ?? 'updated';
        $direction = $filters['direction'] ?? ($sort === 'name' || $sort === 'target' ? 'asc' : 'desc');
        $column = ['updated' => 'updated_at', 'created' => 'created_at', 'target' => 'target_date', 'name' => 'name', 'reference' => 'id'][$sort];

        $projects = ProjectPresenter::eagerLoad($query)
            ->orderBy($column, $direction)
            ->orderByDesc('id')
            ->paginate(20)
            ->withQueryString()
            ->through(fn (Project $project) => $presenter->row($project, $user));

        return Inertia::render('projects/index', [
            'projects' => $projects,
            'filters' => array_filter($filters, fn ($value) => $value !== null && $value !== ''),
            'options' => $this->filterOptions($user),
        ]);
    }

    public function create(Request $request): Response
    {
        $user = $request->user();

        $forms = BriefForm::query()
            ->where('is_active', true)
            ->with('fields')
            ->orderByDesc('is_default')
            ->orderBy('name')
            ->get();

        $form = $forms->firstWhere('id', $request->integer('form')) ?? $forms->first();

        $fields = ($form?->fields ?? collect())
            ->filter(fn (BriefFormField $field) => $user->isDirector() || ! $field->director_only)
            ->map(fn (BriefFormField $field) => [...$field->toSchema(), 'id' => $field->id])
            ->values();

        return Inertia::render('projects/create', [
            'forms' => $forms->map(fn (BriefForm $item) => ['id' => $item->id, 'name' => $item->name])->values(),
            'form' => $form ? [
                'id' => $form->id,
                'name' => $form->name,
                'description' => $form->description,
                'fields' => $fields,
            ] : null,
            'claimAssets' => MediaAsset::query()
                ->approved()
                ->orderBy('category')
                ->orderBy('name')
                ->get()
                ->map(fn (MediaAsset $asset) => [
                    'id' => $asset->id,
                    'name' => $asset->name,
                    'category' => $asset->category->value,
                    'category_label' => $asset->category->label(),
                    'url' => $asset->url(),
                ])
                ->values(),
            'journeys' => $user->isDirector()
                ? Journey::query()->withCount('stages')->orderByDesc('is_default')->orderBy('name')->get()
                    ->map(fn (Journey $journey) => ['id' => $journey->id, 'name' => $journey->name, 'is_default' => $journey->is_default, 'stages_count' => $journey->stages_count])
                : [],
            'people' => $user->isDirector()
                ? User::query()->with('company')->orderBy('name')->get()->map->toSummary()->values()
                : [],
            'maxUploadKb' => config('ownlabel.uploads.max_kb'),
        ]);
    }

    public function store(StoreProjectRequest $request, ProjectCreator $creator): RedirectResponse
    {
        $form = $request->briefForm();
        $data = $request->validated();

        $files = [];
        foreach ($request->answerableFields() as $field) {
            if ($field->type === FieldType::Files) {
                $files[$field->key] = $request->file('files.'.$field->key, []);
            }
        }

        $project = $creator->create(
            creator: $request->user(),
            form: $form,
            name: $data['name'],
            answers: $data['brief'] ?? [],
            files: $files,
            journey: isset($data['journey_id']) ? Journey::find($data['journey_id']) : null,
            memberIds: array_map('intval', $data['members'] ?? []),
            targetDate: $data['target_date'] ?? null,
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => "{$project->reference} created. The AI is working on design concepts."]);

        return to_route('projects.show', $project);
    }

    public function show(Request $request, Project $project, BriefPresenter $briefs, ProjectWorkflow $workflow, DesignStudio $studio): Response
    {
        Gate::authorize('view', $project);

        $user = $request->user();
        $project->load(['currentStage', 'journey.stages', 'creator', 'members.company', 'openActionItems.user']);
        $stages = $project->journey?->stages ?? collect();
        $current = $project->currentStage;

        return Inertia::render('projects/show', [
            'project' => fn () => [
                'id' => $project->id,
                'reference' => $project->reference,
                'name' => $project->name,
                'status' => $project->status->value,
                'status_label' => $project->status->label(),
                'target_date' => $project->target_date?->toDateString(),
                'created_at' => $project->created_at?->toIso8601String(),
                'creator' => $project->creator?->toSummary(),
                'journey' => $project->journey ? ['id' => $project->journey->id, 'name' => $project->journey->name] : null,
                'stage' => $current?->toSummary(),
                'stage_entered_at' => $project->stage_entered_at?->toIso8601String(),
                'stage_due_at' => $project->stageDueAt()?->toIso8601String(),
                'overdue' => $project->isOverdue(),
                'next_stage' => $current?->next()?->toSummary(),
            ],
            'stages' => fn () => $stages->map->toSummary()->values(),
            'brief' => fn () => $briefs->present($project, $user),
            'members' => fn () => $project->members->map->toSummary()->values(),
            'waiting' => fn () => $project->openActionItems
                ->sortBy('due_at')
                ->map(fn (ActionItem $item) => [
                    'id' => $item->id,
                    'user' => $item->user?->toSummary(),
                    'reason' => $item->reason,
                    'type' => $item->type,
                    'due_at' => $item->due_at?->toIso8601String(),
                    'overdue' => $item->isOverdue(),
                    'mine' => $item->user_id === $user->id,
                ])
                ->values(),
            'blockers' => fn () => $workflow->blockers($project),
            'can' => fn () => [
                'manage' => Gate::allows('manage', $project),
                'advance' => $workflow->canAdvance($user, $project),
                'move_to' => $stages->filter(fn (JourneyStage $stage) => $workflow->canMoveTo($user, $project, $stage))->pluck('id')->values(),
                'comment' => Gate::allows('comment', $project),
                'design' => Gate::allows('design', $project),
                'approve_design' => Gate::allows('approveDesign', $project),
                'production' => Gate::allows('production', $project),
            ],
            'comments' => fn () => $project->comments()
                ->with(['user.company', 'stage', 'attachments'])
                ->latest('id')
                ->limit(200)
                ->get()
                ->map(fn (ProjectComment $comment) => [
                    'id' => $comment->id,
                    'body' => $comment->body,
                    'user' => $comment->user?->toSummary(),
                    'stage' => $comment->stage?->name,
                    'attachments' => $comment->attachments->map->toSummary()->values(),
                    'created_at' => $comment->created_at?->toIso8601String(),
                ])
                ->values(),
            'files' => fn () => $this->projectFiles($project),
            'activity' => fn () => $project->activities()
                ->with('user')
                ->latest('id')
                ->limit(60)
                ->get()
                ->map(fn (ProjectActivity $activity) => [
                    'id' => $activity->id,
                    'type' => $activity->type,
                    'description' => $activity->description,
                    'user' => $activity->user?->name,
                    'meta' => $activity->meta,
                    'created_at' => $activity->created_at?->toIso8601String(),
                ])
                ->values(),
            'studio' => fn () => $this->studio($project, $studio),
            'people' => fn () => $user->isDirector()
                ? User::query()->with('company')->orderBy('name')->get()->map->toSummary()->values()
                : [],
            'statuses' => ProjectStatus::options(),
        ]);
    }

    public function update(Request $request, Project $project): RedirectResponse
    {
        Gate::authorize('manage', $project);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'target_date' => ['nullable', 'date'],
        ]);

        $project->update($data);
        $project->log('updated', 'updated the project details', $request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Project updated.']);

        return back();
    }

    /**
     * @param  Builder<Project>  $query
     * @param  array<string, mixed>  $filters
     */
    private function applyFilters(Builder $query, array $filters, User $user): void
    {
        if ($filters['status'] !== 'all') {
            $query->where('status', $filters['status']);
        }

        if (filled($filters['q'] ?? null)) {
            $term = '%'.trim($filters['q']).'%';

            $query->where(fn (Builder $search) => $search
                ->where('name', 'like', $term)
                ->orWhere('reference', 'like', $term)
                ->orWhereHas('members', fn (Builder $members) => $members->where('name', 'like', $term)->orWhere('email', 'like', $term))
                ->orWhereHas('members.company', fn (Builder $company) => $company->where('name', 'like', $term))
                ->orWhereHas('creator', fn (Builder $creator) => $creator->where('name', 'like', $term)));
        }

        $query
            ->when($filters['journey'] ?? null, fn (Builder $q, $id) => $q->where('journey_id', $id))
            ->when($filters['stage'] ?? null, fn (Builder $q, $id) => $q->where('current_stage_id', $id))
            ->when($filters['company'] ?? null, fn (Builder $q, $id) => $q->whereHas('members', fn (Builder $m) => $m->where('company_id', $id)))
            ->when($filters['assignee'] ?? null, fn (Builder $q, $id) => $q->whereHas('members', fn (Builder $m) => $m->whereKey($id)))
            ->when($filters['created_from'] ?? null, fn (Builder $q, $date) => $q->whereDate('created_at', '>=', $date))
            ->when($filters['created_to'] ?? null, fn (Builder $q, $date) => $q->whereDate('created_at', '<=', $date))
            ->when($filters['target_from'] ?? null, fn (Builder $q, $date) => $q->whereDate('target_date', '>=', $date))
            ->when($filters['target_to'] ?? null, fn (Builder $q, $date) => $q->whereDate('target_date', '<=', $date))
            ->when($filters['waiting'] ?? false, fn (Builder $q) => $q->whereHas('openActionItems', fn (Builder $a) => $a->where('user_id', $user->id)));

        if ($filters['overdue'] ?? false) {
            // Overdue = active and past the current stage's target days. Computed in PHP to stay database-agnostic.
            $ids = (clone $query)->with('currentStage')->get()->filter->isOverdue()->modelKeys();
            $query->whereKey($ids);
        }
    }

    /**
     * Options for the filter bar. Suppliers and MNGP only see people and
     * companies from projects they are on.
     *
     * @return array<string, mixed>
     */
    private function filterOptions(User $user): array
    {
        $visibleIds = $user->isDirector() ? null : $user->projects()->pluck('projects.id');

        $people = User::query()
            ->with('company')
            ->when($visibleIds !== null, fn (Builder $q) => $q->whereHas('projects', fn (Builder $p) => $p->whereIn('projects.id', $visibleIds)))
            ->orderBy('name')
            ->get();

        $companies = Company::query()
            ->whereIn('type', [CompanyType::Supplier, CompanyType::Mngp])
            ->when($visibleIds !== null, fn (Builder $q) => $q->whereIn('id', $people->pluck('company_id')->filter()))
            ->orderBy('name')
            ->get();

        return [
            'statuses' => ProjectStatus::options(),
            'journeys' => Journey::query()->with('stages')->orderByDesc('is_default')->orderBy('name')->get()
                ->map(fn (Journey $journey) => [
                    'id' => $journey->id,
                    'name' => $journey->name,
                    'stages' => $journey->stages->map(fn (JourneyStage $stage) => ['id' => $stage->id, 'name' => $stage->name, 'color' => $stage->color])->values(),
                ])
                ->values(),
            'companies' => $companies->map(fn (Company $company) => ['id' => $company->id, 'name' => $company->name, 'type' => $company->type->value])->values(),
            'people' => $people->map->toSummary()->values(),
        ];
    }

    /**
     * Every file on the project: brief uploads and files shared in the discussion.
     *
     * @return list<array<string, mixed>>
     */
    private function projectFiles(Project $project): array
    {
        $commentIds = $project->comments()->pluck('id');

        return Attachment::query()
            ->where(fn (Builder $q) => $q
                ->where(fn (Builder $own) => $own->where('attachable_type', $project->getMorphClass())->where('attachable_id', $project->id))
                ->orWhere(fn (Builder $comments) => $comments->where('attachable_type', (new ProjectComment)->getMorphClass())->whereIn('attachable_id', $commentIds)))
            ->with('uploader')
            ->latest('id')
            ->get()
            ->map(fn (Attachment $attachment) => [
                ...$attachment->toSummary(),
                'source' => str_starts_with($attachment->collection, 'brief.') ? 'Brief' : 'Discussion',
                'uploader' => $attachment->uploader?->name,
            ])
            ->values()
            ->all();
    }

    /**
     * Everything the design studio tab needs. Polled while the AI is working.
     *
     * @return array<string, mixed>
     */
    /**
     * How far the current set of concepts has got, for the progress bar. Planning
     * the directions counts as one part and each concept as another; the concepts
     * are drawn in parallel, so their parts fill at the same time.
     *
     * @param  Collection<int, DesignConcept>  $concepts
     * @return array{step: string, percent: int, plan_percent: int, ready: int, total: int, concept_ids: list<int>, started_at: string|null}|null
     */
    private function generation(Project $project, Collection $concepts): ?array
    {
        if (! in_array($project->ai_status, ['planning', 'rendering'], true)) {
            return null;
        }

        $startedAt = $project->ai_started_at?->toIso8601String();

        if ($project->ai_status === 'planning') {
            $total = (int) config('ownlabel.ai.concept_count', 3);
            $plan = $project->ai_progress ?? 0;

            return [
                'step' => $project->ai_started_at === null ? 'waiting' : 'planning',
                'percent' => (int) round($plan / ($total + 1)),
                'plan_percent' => $plan,
                'ready' => 0,
                'total' => $total,
                'concept_ids' => [],
                'started_at' => $startedAt,
            ];
        }

        $batch = $concepts->filter(fn (DesignConcept $concept) => $concept->parent_id === null
            && ($project->ai_started_at === null
                ? $concept->status === ConceptStatus::Rendering
                : $concept->created_at >= $project->ai_started_at))->values();

        $drawn = $batch->sum(fn (DesignConcept $concept) => $concept->status === ConceptStatus::Rendering ? $concept->progress : 100);

        return [
            'step' => 'drawing',
            'percent' => (int) min(99, round((100 + $drawn) / ($batch->count() + 1))),
            'plan_percent' => 100,
            'ready' => $batch->where('status', ConceptStatus::Ready)->count(),
            'total' => $batch->count(),
            'concept_ids' => $batch->pluck('id')->all(),
            'started_at' => $startedAt,
        ];
    }

    private function studio(Project $project, DesignStudio $studio): array
    {
        $concepts = $project->concepts()
            ->select(['id', 'project_id', 'parent_id', 'version', 'title', 'summary', 'direction', 'status', 'progress', 'error', 'approved_by', 'approved_at', 'created_at', 'updated_at'])
            ->with('approver:id,name')
            ->orderBy('id')
            ->get();

        $parents = $concepts->pluck('parent_id', 'id');
        $rootOf = function (int $id) use ($parents): int {
            $guard = 0;
            while (($parent = $parents->get($id)) !== null && $guard++ < 100) {
                $id = $parent;
            }

            return $id;
        };

        $hasArtwork = fn (DesignConcept $concept) => in_array($concept->status, [ConceptStatus::Ready, ConceptStatus::Approved], true);

        $production = $project->productionDocuments()
            ->select(['id', 'project_id', 'design_concept_id', 'status', 'print_spec', 'error', 'created_at', 'updated_at'])
            ->latest('id')
            ->get();

        $pendingMessage = $project->aiMessages()->where('status', 'pending')->exists();
        $busy = $studio->isBusy($project)
            || $pendingMessage
            || $concepts->contains('status', ConceptStatus::Rendering)
            || $production->contains('status', 'generating');

        return [
            'ai_status' => $project->ai_status,
            'ai_error' => $project->ai_error,
            'busy' => $busy,
            'setup_problem' => $studio->setupProblem(),
            'queue_stalled' => $busy && $studio->queueStalled(),
            'pending_message' => $pendingMessage,
            'demo_mode' => config('ownlabel.ai.driver') === 'fake',
            'generation' => $this->generation($project, $concepts),
            'concepts' => $concepts->map(fn (DesignConcept $concept) => [
                'id' => $concept->id,
                'root_id' => $rootOf($concept->id),
                'parent_id' => $concept->parent_id,
                'version' => $concept->version,
                'title' => $concept->title,
                'summary' => $concept->summary,
                'direction' => $concept->direction,
                'status' => $concept->status->value,
                'progress' => $concept->progress,
                'error' => $concept->error,
                'label_url' => $hasArtwork($concept) ? ProjectPresenter::labelUrl($concept) : null,
                'mockup_url' => $hasArtwork($concept) ? ProjectPresenter::mockupUrl($concept) : null,
                'approved_at' => $concept->approved_at?->toIso8601String(),
                'approver' => $concept->approver?->name,
                'created_at' => $concept->created_at?->toIso8601String(),
            ])->values(),
            'messages' => $project->aiMessages()
                ->with('user:id,name')
                ->orderBy('id')
                ->get()
                ->map(fn (AiMessage $message) => [
                    'id' => $message->id,
                    'concept_id' => $message->design_concept_id,
                    'result_concept_id' => $message->result_concept_id,
                    'role' => $message->role,
                    'content' => $message->content,
                    'status' => $message->status,
                    'user' => $message->user?->name,
                    'created_at' => $message->created_at?->toIso8601String(),
                ])
                ->values(),
            'production' => $production->map(fn (ProductionDocument $document) => [
                'id' => $document->id,
                'concept_id' => $document->design_concept_id,
                'status' => $document->status,
                'error' => $document->error,
                'print_spec' => $document->print_spec,
                'cutter_guide_url' => $document->status === 'ready'
                    ? route('production.cutter-guide', $document).'?v='.$document->updated_at?->timestamp
                    : null,
                'created_at' => $document->created_at?->toIso8601String(),
            ])->values(),
        ];
    }
}
