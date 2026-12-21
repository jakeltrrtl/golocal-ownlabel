import { router, useForm } from '@inertiajs/react';
import {
    AlertTriangle,
    Check,
    Download,
    MessageSquare,
    RefreshCw,
    Send,
    Sparkles,
    Wand2,
} from 'lucide-react';
import type { FormEvent } from 'react';
import { useEffect, useMemo, useRef, useState } from 'react';
import { toast } from 'sonner';
import InputError from '@/components/input-error';
import { EmptyState } from '@/components/ownlabel/empty-state';
import { GenerationProgress } from '@/components/project/generation-progress';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { Textarea } from '@/components/ui/textarea';
import { ToggleGroup, ToggleGroupItem } from '@/components/ui/toggle-group';
import { fromNow } from '@/lib/format';
import { cn } from '@/lib/utils';
import projects from '@/routes/projects';
import type { Concept, Studio } from '@/types';

type Can = { manage: boolean; design: boolean; approve_design: boolean };

export function DesignStudio({
    projectId,
    studio,
    can,
}: {
    projectId: number;
    studio: Studio;
    can: Can;
}) {
    // One lineage per original concept; each chat revision adds a version.
    const lineages = useMemo(() => {
        const map = new Map<number, Concept[]>();
        studio.concepts.forEach((concept) => {
            map.set(concept.root_id, [
                ...(map.get(concept.root_id) ?? []),
                concept,
            ]);
        });

        // Newest set of concepts first, keeping each set in the order it was planned.
        const setOf = (versions: Concept[]) =>
            (versions[0].created_at ?? '').slice(0, 19);

        return Array.from(map.values())
            .map((versions) =>
                versions.sort((a, b) => a.version - b.version || a.id - b.id),
            )
            .sort(
                (a, b) =>
                    setOf(b).localeCompare(setOf(a)) ||
                    a[0].root_id - b[0].root_id,
            );
    }, [studio.concepts]);

    const approved = studio.concepts.find(
        (concept) => concept.status === 'approved',
    );
    const latestIds = lineages.map(
        (versions) => versions[versions.length - 1].id,
    );
    const [selectedId, setSelectedId] = useState<number | null>(
        approved?.id ?? latestIds[0] ?? null,
    );
    const selected =
        studio.concepts.find((concept) => concept.id === selectedId) ??
        studio.concepts.find((concept) => concept.id === latestIds[0]) ??
        null;
    const lineage =
        lineages.find((versions) =>
            versions.some((concept) => concept.id === selected?.id),
        ) ?? [];

    // Jump to the first concept of a new set as soon as it's planned, and to a
    // new version when the AI finishes a revision of the concept being viewed.
    const seen = useRef(new Set(studio.concepts.map((concept) => concept.id)));
    useEffect(() => {
        const fresh = studio.concepts.filter(
            (concept) => !seen.current.has(concept.id),
        );
        fresh.forEach((concept) => seen.current.add(concept.id));
        const newSet = fresh.find((concept) => concept.parent_id === null);

        if (newSet) {
            setSelectedId(newSet.id);

            return;
        }

        const revision = fresh.find(
            (concept) =>
                concept.parent_id !== null &&
                lineage.some((item) => item.id === concept.parent_id),
        );

        if (revision) {
            setSelectedId(revision.id);
        }
    }, [studio.concepts, lineage]);

    const planning = studio.ai_status === 'planning';
    const generating = planning || studio.ai_status === 'rendering';

    const stalled = studio.queue_stalled;

    const generate = () =>
        router.post(
            projects.concepts.generate.url(projectId),
            {},
            {
                preserveScroll: true,
                onError: (errors) => {
                    toast.error(
                        errors.ai ??
                            'The concepts couldn’t be started. Try again.',
                    );
                },
            },
        );

    return (
        <div className="space-y-6">
            <div className="flex flex-wrap items-start justify-between gap-3">
                <div className="space-y-1">
                    <h2 className="text-lg font-semibold">Design concepts</h2>
                    <p className="max-w-prose text-sm text-muted-foreground">
                        The AI turns the brief into label artwork and shows it
                        on the pack. Chat to change a concept: each change makes
                        a new version, so nothing is lost.
                    </p>
                </div>
                {can.design && (
                    <Button
                        variant="outline"
                        onClick={generate}
                        disabled={generating || studio.setup_problem !== null}
                    >
                        {generating ? <Spinner /> : <RefreshCw />}
                        {studio.concepts.length === 0
                            ? 'Generate concepts'
                            : 'New set of concepts'}
                    </Button>
                )}
            </div>

            {studio.demo_mode && (
                <p className="rounded-md border border-sky-500/30 bg-sky-500/8 px-3 py-2 text-sm text-sky-800 dark:text-sky-200">
                    Demo mode: designs are simple placeholders. Set{' '}
                    <code className="text-xs">DESIGN_AI_DRIVER=claude</code> and
                    an Anthropic API key for real artwork.
                </p>
            )}

            {studio.setup_problem && (
                <div
                    role="alert"
                    className="flex gap-3 rounded-md border border-destructive/40 px-3 py-2 text-sm"
                >
                    <AlertTriangle
                        className="mt-0.5 size-4 shrink-0 text-destructive"
                        aria-hidden
                    />
                    <div>
                        <p className="font-medium">
                            The design AI isn’t set up
                        </p>
                        <p className="text-muted-foreground">
                            {can.manage
                                ? studio.setup_problem
                                : 'Concepts can’t be generated until a director finishes setting up the design AI.'}
                        </p>
                    </div>
                </div>
            )}

            {stalled && (
                <div
                    role="alert"
                    className="flex gap-3 rounded-md border border-overdue/50 bg-overdue/6 px-3 py-2 text-sm"
                >
                    <AlertTriangle
                        className="mt-0.5 size-4 shrink-0 text-overdue"
                        aria-hidden
                    />
                    <div className="space-y-1">
                        <p className="font-medium">
                            Waiting for the background worker
                        </p>
                        {can.manage ? (
                            <p className="text-muted-foreground">
                                This work is queued, but no queue worker is
                                running, so it hasn’t started. Run{' '}
                                <code className="text-xs">composer dev</code> on
                                your own machine, or{' '}
                                <code className="text-xs">
                                    php artisan queue:work
                                </code>{' '}
                                on a server. It starts by itself once a worker
                                is running.
                            </p>
                        ) : (
                            <p className="text-muted-foreground">
                                This work is queued, but the background worker
                                isn’t running, so it hasn’t started. Ask a
                                director to check it. Nothing is lost: it starts
                                by itself once the worker runs.
                            </p>
                        )}
                    </div>
                </div>
            )}

            {studio.ai_status === 'failed' && studio.ai_error && (
                <div
                    role="alert"
                    className="flex gap-3 rounded-md border border-destructive/40 px-3 py-2 text-sm"
                >
                    <AlertTriangle
                        className="mt-0.5 size-4 shrink-0 text-destructive"
                        aria-hidden
                    />
                    <div>
                        <p className="font-medium">
                            The concepts couldn’t be generated
                        </p>
                        <p className="text-muted-foreground">
                            {studio.ai_error}
                        </p>
                    </div>
                </div>
            )}

            {studio.generation && !stalled && (
                <GenerationProgress
                    generation={studio.generation}
                    concepts={studio.concepts}
                />
            )}

            {studio.concepts.length === 0 && !planning ? (
                <EmptyState
                    icon={Wand2}
                    title="No concepts yet"
                    action={
                        can.design ? (
                            <Button onClick={generate}>
                                <Sparkles /> Generate concepts
                            </Button>
                        ) : undefined
                    }
                >
                    The AI drafts design directions from the brief, with artwork
                    for each.
                </EmptyState>
            ) : null}

            {lineages.length > 0 && (
                <>
                    <div
                        className="flex gap-3 overflow-x-auto pb-1"
                        role="tablist"
                        aria-label="Concepts"
                    >
                        {lineages.map((versions) => {
                            const latest = versions[versions.length - 1];
                            const isSelected = versions.some(
                                (concept) => concept.id === selected?.id,
                            );
                            const isApproved = versions.some(
                                (concept) => concept.status === 'approved',
                            );

                            return (
                                <button
                                    key={latest.root_id}
                                    type="button"
                                    role="tab"
                                    aria-selected={isSelected}
                                    onClick={() =>
                                        setSelectedId(
                                            (
                                                versions.find(
                                                    (concept) =>
                                                        concept.status ===
                                                        'approved',
                                                ) ?? latest
                                            ).id,
                                        )
                                    }
                                    className={cn(
                                        'flex w-56 shrink-0 items-center gap-3 rounded-lg border p-2 text-left outline-none focus-visible:ring-[3px] focus-visible:ring-ring/50',
                                        isSelected
                                            ? 'border-primary bg-accent'
                                            : 'hover:bg-muted/50',
                                    )}
                                >
                                    <span className="flex size-14 shrink-0 items-center justify-center overflow-hidden rounded-md border bg-muted">
                                        {latest.mockup_url ? (
                                            <img
                                                src={latest.mockup_url}
                                                alt=""
                                                className="size-full object-contain"
                                            />
                                        ) : latest.status === 'rendering' ? (
                                            <Spinner />
                                        ) : (
                                            <AlertTriangle
                                                className="size-4 text-destructive"
                                                aria-hidden
                                            />
                                        )}
                                    </span>
                                    <span className="min-w-0">
                                        <span className="line-clamp-2 text-sm leading-tight font-medium">
                                            {latest.title}
                                        </span>
                                        <span className="mt-1 flex items-center gap-1.5 text-xs text-muted-foreground">
                                            {isApproved && (
                                                <Check
                                                    className="size-3 text-primary"
                                                    aria-label="Approved"
                                                />
                                            )}
                                            {versions.length > 1
                                                ? `${versions.length} versions`
                                                : statusText(latest)}
                                        </span>
                                    </span>
                                </button>
                            );
                        })}
                    </div>

                    {selected && (
                        <div className="grid gap-6 xl:grid-cols-[minmax(0,1fr)_24rem]">
                            <ConceptView
                                concept={selected}
                                versions={lineage}
                                onSelect={setSelectedId}
                                projectId={projectId}
                                canApprove={can.approve_design}
                            />
                            <ConceptChat
                                projectId={projectId}
                                concept={selected}
                                lineage={lineage}
                                studio={studio}
                                canChat={can.design}
                                onSelect={setSelectedId}
                            />
                        </div>
                    )}
                </>
            )}
        </div>
    );
}

function statusText(concept: Concept): string {
    return {
        rendering: `Drawing… ${concept.progress}%`,
        ready: 'Ready to review',
        approved: 'Approved',
        rejected: 'Not chosen',
        failed: 'Artwork failed',
    }[concept.status];
}

function ConceptView({
    concept,
    versions,
    onSelect,
    projectId,
    canApprove,
}: {
    concept: Concept;
    versions: Concept[];
    onSelect: (id: number) => void;
    projectId: number;
    canApprove: boolean;
}) {
    const [view, setView] = useState<'mockup' | 'label'>('mockup');
    const [approving, setApproving] = useState(false);
    const direction = concept.direction ?? {};
    const pack = direction.pack;

    const approve = () =>
        router.post(
            projects.concepts.approve.url({
                project: projectId,
                concept: concept.id,
            }),
            {},
            {
                preserveScroll: true,
                onStart: () => setApproving(true),
                onFinish: () => setApproving(false),
            },
        );

    const image = view === 'mockup' ? concept.mockup_url : concept.label_url;

    return (
        <div className="@container space-y-5">
            <div className="flex flex-wrap items-center justify-between gap-3">
                <div className="flex items-center gap-2">
                    <ToggleGroup
                        type="single"
                        value={view}
                        onValueChange={(value) =>
                            value && setView(value as 'mockup' | 'label')
                        }
                        variant="outline"
                        size="sm"
                    >
                        <ToggleGroupItem value="mockup">
                            On the pack
                        </ToggleGroupItem>
                        <ToggleGroupItem value="label">
                            Flat label
                        </ToggleGroupItem>
                    </ToggleGroup>
                    {versions.length > 1 && (
                        <div
                            className="flex items-center gap-1"
                            role="group"
                            aria-label="Versions"
                        >
                            {versions.map((version) => (
                                <Button
                                    key={version.id}
                                    size="sm"
                                    variant={
                                        version.id === concept.id
                                            ? 'secondary'
                                            : 'ghost'
                                    }
                                    onClick={() => onSelect(version.id)}
                                    aria-pressed={version.id === concept.id}
                                    className="tabular-nums"
                                >
                                    v{version.version}
                                </Button>
                            ))}
                        </div>
                    )}
                </div>
                {concept.status === 'approved' ? (
                    <Badge className="gap-1">
                        <Check /> Approved
                        {concept.approver ? ` by ${concept.approver}` : ''}
                    </Badge>
                ) : canApprove && concept.status === 'ready' ? (
                    <Button onClick={approve} disabled={approving}>
                        {approving ? <Spinner /> : <Check />} Approve this
                        design
                    </Button>
                ) : null}
            </div>

            <div className="relative flex aspect-[4/3] items-center justify-center overflow-hidden rounded-lg border bg-[repeating-conic-gradient(var(--muted)_0_25%,transparent_0_50%)] bg-[length:24px_24px]">
                {concept.status === 'rendering' ? (
                    <div
                        className="flex flex-col items-center gap-2 text-sm text-muted-foreground"
                        aria-live="polite"
                    >
                        <Spinner />
                        Drawing the label… {concept.progress}%
                    </div>
                ) : concept.status === 'failed' ? (
                    <div className="max-w-sm px-6 text-center text-sm">
                        <AlertTriangle
                            className="mx-auto mb-2 size-5 text-destructive"
                            aria-hidden
                        />
                        <p className="font-medium">
                            The artwork for this concept didn’t finish
                        </p>
                        <p className="text-muted-foreground">
                            {concept.error ??
                                'Ask for a new set of concepts, or describe the change you want in the chat.'}
                        </p>
                    </div>
                ) : image ? (
                    <img
                        src={image}
                        alt={`${concept.title}, ${view === 'mockup' ? 'shown on the pack' : 'flat label artwork'}`}
                        className="size-full object-contain p-4"
                    />
                ) : null}
            </div>

            <div className="grid gap-6 @2xl:grid-cols-[minmax(0,1fr)_14rem]">
                <div className="space-y-2">
                    <h3 className="text-xl font-semibold tracking-tight">
                        {concept.title}
                    </h3>
                    {concept.summary && (
                        <p className="max-w-prose text-sm leading-relaxed">
                            {concept.summary}
                        </p>
                    )}
                    <dl className="grid gap-x-6 gap-y-3 pt-2 text-sm @sm:grid-cols-2">
                        {direction.typography && (
                            <Spec
                                label="Typography"
                                value={direction.typography}
                            />
                        )}
                        {direction.layout && (
                            <Spec label="Layout" value={direction.layout} />
                        )}
                        {direction.imagery && (
                            <Spec label="Imagery" value={direction.imagery} />
                        )}
                        {pack?.description && (
                            <Spec
                                label="Pack"
                                value={`${pack.description}${pack.label_width_mm ? `, label ${pack.label_width_mm} × ${pack.label_height_mm} mm` : ''}`}
                            />
                        )}
                    </dl>
                </div>
                <div className="grid gap-4 @sm:grid-cols-2 @2xl:grid-cols-1 @2xl:content-start">
                    {direction.palette && direction.palette.length > 0 && (
                        <div className="space-y-2">
                            <h4 className="text-sm font-medium">Palette</h4>
                            <ul className="flex flex-col gap-1.5">
                                {direction.palette.map((swatch) => (
                                    <li
                                        key={swatch.hex + swatch.name}
                                        className="flex items-center gap-2 text-sm"
                                    >
                                        <span
                                            className="size-5 shrink-0 rounded-sm border"
                                            style={{
                                                backgroundColor: swatch.hex,
                                            }}
                                            aria-hidden
                                        />
                                        <span className="min-w-0 flex-1 truncate">
                                            {swatch.name}
                                        </span>
                                        <span className="text-xs text-muted-foreground uppercase tabular-nums">
                                            {swatch.hex}
                                        </span>
                                    </li>
                                ))}
                            </ul>
                        </div>
                    )}
                    {concept.label_url && (
                        <div className="flex flex-col gap-1.5">
                            <Button variant="outline" size="sm" asChild>
                                <a href={`${concept.label_url}&download=1`}>
                                    <Download /> Label artwork (SVG)
                                </a>
                            </Button>
                            <Button variant="outline" size="sm" asChild>
                                <a href={`${concept.mockup_url}&download=1`}>
                                    <Download /> Pack shot (SVG)
                                </a>
                            </Button>
                        </div>
                    )}
                </div>
            </div>
        </div>
    );
}

function Spec({ label, value }: { label: string; value: string }) {
    return (
        <div>
            <dt className="text-muted-foreground">{label}</dt>
            <dd>{value}</dd>
        </div>
    );
}

function ConceptChat({
    projectId,
    concept,
    lineage,
    studio,
    canChat,
    onSelect,
}: {
    projectId: number;
    concept: Concept;
    lineage: Concept[];
    studio: Studio;
    canChat: boolean;
    onSelect: (id: number) => void;
}) {
    const ids = new Set(lineage.map((item) => item.id));
    const messages = studio.messages.filter(
        (message) => message.concept_id !== null && ids.has(message.concept_id),
    );
    const form = useForm({ message: '' });
    const list = useRef<HTMLOListElement>(null);

    useEffect(() => {
        list.current?.scrollTo({ top: list.current.scrollHeight });
    }, [messages.length]);

    const send = (event: FormEvent) => {
        event.preventDefault();
        form.post(
            projects.concepts.chat.url({
                project: projectId,
                concept: concept.id,
            }),
            {
                preserveScroll: true,
                onSuccess: () => form.reset(),
            },
        );
    };

    const ready = concept.status === 'ready' || concept.status === 'approved';
    const suggestions = [
        'Make the brand name bigger',
        'Try a darker background',
        'Give it a more premium feel',
        'What would make it stand out on shelf?',
    ];

    return (
        <aside
            className="flex max-h-[44rem] min-h-80 flex-col rounded-lg border"
            aria-label="Chat with the AI about this concept"
        >
            <div className="flex items-center gap-2 border-b px-4 py-3">
                <MessageSquare
                    className="size-4 text-muted-foreground"
                    aria-hidden
                />
                <h3 className="text-sm font-semibold">Ask for changes</h3>
            </div>
            <ol
                ref={list}
                className="flex-1 space-y-3 overflow-y-auto p-4"
                aria-live="polite"
            >
                {messages.length === 0 && (
                    <li className="text-sm text-muted-foreground">
                        Describe what you’d change about “{concept.title}”. Ask
                        a question if you just want the AI’s view: only change
                        requests make a new version.
                    </li>
                )}
                {messages.map((message) => (
                    <li
                        key={message.id}
                        className={cn(
                            'flex flex-col gap-1',
                            message.role === 'user'
                                ? 'items-end'
                                : 'items-start',
                        )}
                    >
                        <div
                            className={cn(
                                'max-w-[90%] rounded-lg px-3 py-2 text-sm whitespace-pre-line',
                                message.role === 'user'
                                    ? 'bg-primary text-primary-foreground'
                                    : 'bg-muted',
                                message.status === 'failed' &&
                                    'border border-destructive/40 bg-transparent',
                            )}
                        >
                            {message.content}
                        </div>
                        <span className="text-xs text-muted-foreground">
                            {message.role === 'user' ? message.user : 'AI'},{' '}
                            {fromNow(message.created_at)}
                            {message.result_concept_id && (
                                <>
                                    {' '}
                                    <button
                                        type="button"
                                        onClick={() =>
                                            onSelect(message.result_concept_id!)
                                        }
                                        className="font-medium text-primary hover:underline"
                                    >
                                        View new version
                                    </button>
                                </>
                            )}
                        </span>
                    </li>
                ))}
                {studio.pending_message && (
                    <li className="flex items-center gap-2 text-sm text-muted-foreground">
                        <Spinner /> Working on it…
                    </li>
                )}
            </ol>
            {canChat && (
                <form onSubmit={send} className="space-y-2 border-t p-3">
                    {messages.length === 0 && ready && (
                        <div className="flex flex-wrap gap-1.5">
                            {suggestions.map((text) => (
                                <button
                                    key={text}
                                    type="button"
                                    onClick={() =>
                                        form.setData('message', text)
                                    }
                                    className="rounded-full border px-2.5 py-1 text-xs hover:bg-muted"
                                >
                                    {text}
                                </button>
                            ))}
                        </div>
                    )}
                    <Textarea
                        value={form.data.message}
                        onChange={(event) =>
                            form.setData('message', event.target.value)
                        }
                        onKeyDown={(event) => {
                            if (
                                event.key === 'Enter' &&
                                (event.metaKey || event.ctrlKey)
                            ) {
                                send(event);
                            }
                        }}
                        placeholder={
                            ready
                                ? 'For example: make the flavour name larger and use a deeper orange'
                                : 'Wait for the artwork to finish first'
                        }
                        disabled={!ready || studio.pending_message}
                        aria-label="Message to the AI"
                        className="max-h-40 min-h-16"
                    />
                    <InputError message={form.errors.message} />
                    <div className="flex items-center justify-between gap-2">
                        <span className="text-xs text-muted-foreground">
                            Ctrl + Enter to send
                        </span>
                        <Button
                            type="submit"
                            size="sm"
                            disabled={
                                !ready ||
                                studio.pending_message ||
                                form.processing ||
                                form.data.message.trim() === ''
                            }
                        >
                            <Send /> Send
                        </Button>
                    </div>
                </form>
            )}
        </aside>
    );
}
