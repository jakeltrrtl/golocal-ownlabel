import {
    DndContext,
    DragOverlay,
    KeyboardSensor,
    PointerSensor,
    useDraggable,
    useDroppable,
    useSensor,
    useSensors,
} from '@dnd-kit/core';
import type { DragEndEvent, DragStartEvent } from '@dnd-kit/core';
import { Head, Link, router, usePoll } from '@inertiajs/react';
import { Plus, Search } from 'lucide-react';
import { useMemo, useRef, useState } from 'react';
import { toast } from 'sonner';
import { AvatarStack } from '@/components/ownlabel/avatar-stack';
import { PageHeader } from '@/components/ownlabel/page-header';
import { OverdueFlag, WaitingFlag } from '@/components/ownlabel/waiting-flag';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Switch } from '@/components/ui/switch';
import { fromNow } from '@/lib/format';
import { stageColor } from '@/lib/stage-colors';
import { cn } from '@/lib/utils';
import projects from '@/routes/projects';
import type { ProjectRow, Stage } from '@/types';

/** column_id is the column the card sits in: launched projects go in the "Complete" column. */
type BoardProject = ProjectRow & {
    move_to: number[];
    column_id: number | null;
};

type Props = {
    journeys: { id: number; name: string; is_default: boolean }[];
    journey: { id: number; name: string } | null;
    stages: Stage[];
    projects: BoardProject[];
    launched_hidden: number;
    filters: { q?: string; mine?: string; completed?: string };
};

/** How often the board picks up projects that were started or moved elsewhere. */
const REFRESH_EVERY_MS = 15_000;

export default function Board({
    journeys,
    journey,
    stages,
    projects: items,
    launched_hidden: launchedHidden,
    filters,
}: Props) {
    const [activeId, setActiveId] = useState<number | null>(null);
    const [moved, setMoved] = useState<Record<number, number>>({});
    const [search, setSearch] = useState(filters.q ?? '');
    const searchTimer = useRef<ReturnType<typeof setTimeout> | null>(null);

    const sensors = useSensors(
        useSensor(PointerSensor, { activationConstraint: { distance: 6 } }),
        useSensor(KeyboardSensor),
    );

    // New projects (yours from another tab, or anyone else's) and moves made by
    // other people show up without a reload. It waits while the tab is hidden and
    // catches up as soon as you come back.
    const refreshCancel = useRef<(() => void) | null>(null);
    const { start: resumeRefresh, stop: stopRefresh } = usePoll(
        REFRESH_EVERY_MS,
        {
            only: ['stages', 'projects', 'launched_hidden'],
            onCancelToken: (token) => {
                refreshCancel.current = token.cancel;
            },
            onFinish: () => {
                refreshCancel.current = null;
            },
        },
        { background: 'pause', mode: 'rest' },
    );

    /** Stop refreshing, and drop a refresh on its way, so it can't undo a drag or a filter change. */
    const pauseRefresh = () => {
        stopRefresh();
        refreshCancel.current?.();
        refreshCancel.current = null;
    };

    const placed = useMemo(
        () =>
            items.map((project) =>
                moved[project.id]
                    ? { ...project, column_id: moved[project.id] }
                    : project,
            ),
        [items, moved],
    );

    const active = placed.find((project) => project.id === activeId) ?? null;

    const reload = (changes: Record<string, string | number | undefined>) => {
        const query: Record<string, string | number> = {};
        Object.entries({
            journey: journey?.id,
            ...filters,
            ...changes,
        }).forEach(([key, value]) => {
            if (value !== undefined && value !== '' && value !== 0) {
                query[key] = value;
            }
        });
        pauseRefresh();
        router.get(projects.board.url(), query, {
            preserveState: true,
            replace: true,
            onFinish: resumeRefresh,
        });
    };

    const onDragStart = (event: DragStartEvent) => {
        pauseRefresh();
        setActiveId(Number(event.active.id));
    };

    const onDragEnd = (event: DragEndEvent) => {
        setActiveId(null);
        lastDragEndedAt = Date.now();
        const project = placed.find(
            (item) => item.id === Number(event.active.id),
        );
        const stageId = event.over ? Number(event.over.id) : null;

        if (!project || stageId === null || stageId === project.stage?.id) {
            resumeRefresh();

            return;
        }

        const target = stages.find((stage) => stage.id === stageId);

        if (!project.move_to.includes(stageId)) {
            toast.error(
                `You can’t move ${project.reference} to “${target?.name}”.`,
            );
            resumeRefresh();

            return;
        }

        setMoved((current) => ({ ...current, [project.id]: stageId }));

        router.post(
            projects.move.url(project.id),
            { stage_id: stageId },
            {
                preserveScroll: true,
                preserveState: true,
                onError: (errors) => {
                    toast.error(
                        errors.stage ?? 'That move didn’t work. Try again.',
                    );
                },
                onFinish: () => {
                    setMoved((current) => {
                        const next = { ...current };
                        delete next[project.id];

                        return next;
                    });
                    resumeRefresh();
                },
            },
        );
    };

    return (
        <>
            <Head title="Board" />
            <div className="flex min-h-0 flex-1 flex-col gap-5 p-4 md:p-6">
                <PageHeader
                    title={journey ? journey.name : 'Board'}
                    description="Drag a project to the next stage once its work is done. Columns you can’t move it to are greyed out."
                    actions={
                        <Button asChild>
                            <Link href={projects.create()}>
                                <Plus /> New project
                            </Link>
                        </Button>
                    }
                />

                <div className="flex flex-wrap items-center gap-2">
                    {journeys.length > 1 && (
                        <Select
                            value={String(journey?.id ?? '')}
                            onValueChange={(value) =>
                                reload({ journey: Number(value) })
                            }
                        >
                            <SelectTrigger
                                className="w-auto min-w-56"
                                aria-label="Journey"
                            >
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                {journeys.map((item) => (
                                    <SelectItem
                                        key={item.id}
                                        value={String(item.id)}
                                    >
                                        {item.name}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                    )}
                    <div className="relative w-full sm:w-64">
                        <Search
                            className="pointer-events-none absolute top-1/2 left-2.5 size-4 -translate-y-1/2 text-muted-foreground"
                            aria-hidden
                        />
                        <Input
                            value={search}
                            onChange={(event) => {
                                const value = event.target.value;
                                setSearch(value);
                                if (searchTimer.current) {
                                    clearTimeout(searchTimer.current);
                                }
                                searchTimer.current = setTimeout(
                                    () => reload({ q: value || undefined }),
                                    300,
                                );
                            }}
                            placeholder="Search projects or people"
                            className="pl-8"
                            aria-label="Search the board"
                        />
                    </div>
                    <label className="flex items-center gap-2 px-2 text-sm">
                        <Switch
                            checked={Boolean(filters.mine)}
                            onCheckedChange={(checked) =>
                                reload({ mine: checked ? 1 : undefined })
                            }
                        />
                        Waiting on me
                    </label>
                    <label className="flex items-center gap-2 px-2 text-sm">
                        <Switch
                            checked={Boolean(filters.completed)}
                            onCheckedChange={(checked) =>
                                reload({ completed: checked ? 1 : undefined })
                            }
                        />
                        Show launched
                    </label>
                </div>

                <DndContext
                    sensors={sensors}
                    onDragStart={onDragStart}
                    onDragEnd={onDragEnd}
                    onDragCancel={() => {
                        setActiveId(null);
                        lastDragEndedAt = Date.now();
                        resumeRefresh();
                    }}
                >
                    <div className="-mx-4 flex min-h-[28rem] flex-1 gap-3 overflow-x-auto px-4 pb-4 md:-mx-6 md:px-6">
                        {stages.map((stage) => (
                            <Column
                                key={stage.id}
                                stage={stage}
                                projects={placed.filter(
                                    (project) => project.column_id === stage.id,
                                )}
                                dragging={active}
                                launchedHidden={
                                    stage.kind === 'complete'
                                        ? launchedHidden
                                        : 0
                                }
                                onShowLaunched={() => reload({ completed: 1 })}
                            />
                        ))}
                    </div>
                    <DragOverlay dropAnimation={null}>
                        {active ? <Card project={active} overlay /> : null}
                    </DragOverlay>
                </DndContext>
            </div>
        </>
    );
}

function Column({
    stage,
    projects: cards,
    dragging,
    launchedHidden,
    onShowLaunched,
}: {
    stage: Stage;
    projects: BoardProject[];
    dragging: BoardProject | null;
    /** Launched projects the "Show launched" switch is hiding from this column. */
    launchedHidden: number;
    onShowLaunched: () => void;
}) {
    const { setNodeRef, isOver } = useDroppable({ id: stage.id });
    const color = stageColor(stage.color);
    const allowed = dragging
        ? dragging.move_to.includes(stage.id) || dragging.stage?.id === stage.id
        : true;

    return (
        <section
            ref={setNodeRef}
            aria-label={stage.name}
            className={cn(
                'flex w-72 shrink-0 flex-col rounded-lg bg-muted/60 transition-opacity',
                dragging && !allowed && 'opacity-40',
                isOver && allowed && 'ring-2 ring-ring',
            )}
        >
            <div
                className={cn('h-1.5 rounded-t-lg', color.swatch)}
                aria-hidden
            />
            <header className="px-3 pt-2.5 pb-2">
                <div className="flex items-baseline justify-between gap-2">
                    <h2 className="truncate text-sm font-semibold">
                        {stage.name}
                    </h2>
                    <span className="text-xs text-muted-foreground tabular-nums">
                        {cards.length}
                    </span>
                </div>
                <p className="text-xs text-muted-foreground">
                    {stage.kind === 'complete'
                        ? 'Finished projects'
                        : `${stage.responsible_role === 'director' ? 'Go Local' : stage.responsible_label}${stage.target_days ? `, ${stage.target_days} days` : ''}`}
                </p>
            </header>
            <div className="flex flex-1 flex-col gap-2 px-2 pb-2">
                {cards.map((project) => (
                    <Card key={project.id} project={project} />
                ))}
                {launchedHidden > 0 ? (
                    <div className="rounded-md border border-dashed border-foreground/10 px-3 py-4 text-center text-xs text-muted-foreground">
                        <p>
                            {launchedHidden === 1
                                ? '1 launched project is hidden.'
                                : `${launchedHidden} launched projects are hidden.`}
                        </p>
                        <Button
                            variant="link"
                            size="sm"
                            className="h-auto p-0 text-xs"
                            onClick={onShowLaunched}
                        >
                            Show launched
                        </Button>
                    </div>
                ) : (
                    cards.length === 0 && (
                        <p className="rounded-md border border-dashed border-foreground/10 px-3 py-6 text-center text-xs text-muted-foreground">
                            Nothing here
                        </p>
                    )
                )}
            </div>
        </section>
    );
}

/** When the last drag finished, so the click that can follow a drop doesn't navigate. */
let lastDragEndedAt = 0;

function Card({
    project,
    overlay = false,
}: {
    project: BoardProject;
    overlay?: boolean;
}) {
    const draggable = project.move_to.length > 0;
    const { attributes, listeners, setNodeRef, isDragging } = useDraggable({
        id: project.id,
        disabled: !draggable || overlay,
    });

    return (
        <article
            ref={overlay ? undefined : setNodeRef}
            {...(overlay ? {} : attributes)}
            {...(overlay ? {} : listeners)}
            className={cn(
                'rounded-md border bg-card p-3 text-left shadow-xs outline-none focus-visible:ring-[3px] focus-visible:ring-ring/50',
                draggable && 'cursor-grab active:cursor-grabbing',
                isDragging && 'opacity-30',
                overlay && 'rotate-1 shadow-lg',
                project.waiting_on_me && 'border-l-[3px] border-l-flag',
            )}
            aria-roledescription={draggable ? 'Draggable project' : undefined}
        >
            <div className="flex gap-3">
                <div className="min-w-0 flex-1">
                    <p className="text-xs text-muted-foreground tabular-nums">
                        {project.reference}
                    </p>
                    <Link
                        href={projects.show(project.id)}
                        className="line-clamp-2 text-sm font-medium hover:underline"
                        draggable={false}
                        onClick={(event) => {
                            // A drop can end with a click on the title: don't open the project then.
                            if (Date.now() - lastDragEndedAt < 300) {
                                event.preventDefault();
                            }
                        }}
                    >
                        {project.name}
                    </Link>
                </div>
                {project.thumbnail && (
                    <img
                        src={project.thumbnail}
                        alt=""
                        className="size-11 shrink-0 rounded-sm border object-contain"
                        loading="lazy"
                    />
                )}
            </div>
            <div className="mt-3 flex items-center justify-between gap-2">
                <AvatarStack people={project.members} max={3} />
                <span
                    className="text-xs text-muted-foreground"
                    title="Time at this stage"
                >
                    {fromNow(project.stage_entered_at).replace(' ago', '')}
                </span>
            </div>
            {(project.waiting_on_me ||
                project.overdue ||
                project.status === 'on_hold' ||
                project.ai_status === 'planning' ||
                project.ai_status === 'rendering') && (
                <div className="mt-2 flex flex-wrap gap-1.5">
                    {project.waiting_on_me && <WaitingFlag />}
                    {project.overdue && <OverdueFlag />}
                    {project.status === 'on_hold' && (
                        <span className="rounded-full border px-2 py-0.5 text-xs text-muted-foreground">
                            On hold
                        </span>
                    )}
                    {(project.ai_status === 'planning' ||
                        project.ai_status === 'rendering') && (
                        <span className="rounded-full bg-sky-500/12 px-2 py-0.5 text-xs text-sky-700 dark:text-sky-300">
                            AI designing
                        </span>
                    )}
                </div>
            )}
            {!project.waiting_on_me && project.waiting_on.length > 0 && (
                <p className="mt-2 truncate text-xs text-muted-foreground">
                    Waiting on {project.waiting_on.join(', ')}
                </p>
            )}
        </article>
    );
}

Board.layout = {
    breadcrumbs: [{ title: 'Board', href: projects.board() }],
};
