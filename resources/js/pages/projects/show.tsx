import { Head, router, useForm, usePoll } from '@inertiajs/react';
import {
    ArrowRight,
    CheckCircle2,
    ChevronDown,
    Download,
    FileText,
    Pencil,
    UserPlus,
} from 'lucide-react';
import type { FormEvent } from 'react';
import { useEffect, useState } from 'react';
import InputError from '@/components/input-error';
import { PeoplePicker } from '@/components/ownlabel/people-picker';
import { PersonAvatar } from '@/components/ownlabel/avatar-stack';
import { StageStrip } from '@/components/ownlabel/stage-strip';
import { StatusBadge } from '@/components/ownlabel/status-badge';
import { OverdueFlag, WaitingFlag } from '@/components/ownlabel/waiting-flag';
import { BriefView } from '@/components/project/brief-view';
import { DesignStudio } from '@/components/project/design-studio';
import { Discussion } from '@/components/project/discussion';
import type { Comment } from '@/components/project/discussion';
import { ProductionPack } from '@/components/project/production-pack';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { Textarea } from '@/components/ui/textarea';
import { formatBytes, formatDate, formatDateTime, fromNow } from '@/lib/format';
import actionItems from '@/routes/action-items';
import projects from '@/routes/projects';
import type {
    AttachmentSummary,
    BriefItem,
    Option,
    ProjectStatus,
    Stage,
    Studio,
    UserSummary,
} from '@/types';

type Props = {
    project: {
        id: number;
        reference: string;
        name: string;
        status: ProjectStatus;
        status_label: string;
        target_date: string | null;
        created_at: string | null;
        creator: UserSummary | null;
        journey: { id: number; name: string } | null;
        stage: Stage | null;
        stage_entered_at: string | null;
        stage_due_at: string | null;
        overdue: boolean;
        next_stage: Stage | null;
    };
    stages: Stage[];
    brief: BriefItem[];
    members: UserSummary[];
    waiting: {
        id: number;
        user: UserSummary | null;
        reason: string;
        type: string;
        due_at: string | null;
        overdue: boolean;
        mine: boolean;
    }[];
    blockers: string[];
    can: {
        manage: boolean;
        advance: boolean;
        move_to: number[];
        comment: boolean;
        design: boolean;
        approve_design: boolean;
        production: boolean;
    };
    comments: Comment[];
    files: (AttachmentSummary & { source: string; uploader: string | null })[];
    activity: {
        id: number;
        type: string;
        description: string;
        user: string | null;
        meta: Record<string, string> | null;
        created_at: string | null;
    }[];
    studio: Studio;
    people: UserSummary[];
    statuses: Option[];
};

export default function ShowProject(props: Props) {
    const {
        project,
        stages,
        brief,
        members,
        waiting,
        blockers,
        can,
        comments,
        files,
        activity,
        studio,
        people,
        statuses,
    } = props;
    const stage = project.stage;
    const defaultTab =
        stage?.kind === 'ai_design'
            ? 'design'
            : stage?.kind === 'production'
              ? 'production'
              : 'discussion';
    const [tab, setTab] = useState(defaultTab);
    const [advanceOpen, setAdvanceOpen] = useState(false);
    const [editOpen, setEditOpen] = useState(false);
    const [teamOpen, setTeamOpen] = useState(false);

    // Every 2 seconds while the AI works, so the progress bar keeps moving.
    const { start, stop } = usePoll(
        2000,
        {
            only: [
                'studio',
                'activity',
                'waiting',
                'project',
                'can',
                'blockers',
            ],
        },
        { autoStart: false },
    );

    useEffect(() => {
        if (studio.busy) {
            start();
        } else {
            stop();
        }

        return stop;
    }, [studio.busy, start, stop]);

    const approved = studio.concepts.find(
        (concept) => concept.status === 'approved',
    );
    const mine = waiting.find((item) => item.mine);
    const nextUp =
        waiting
            .filter((item) => !item.mine)
            .map((item) => item.user?.name)
            .filter(Boolean)
            .join(', ') || null;

    const moveTo = (stageId: number) =>
        router.post(
            projects.move.url(project.id),
            { stage_id: stageId },
            { preserveScroll: true },
        );

    const setStatus = (status: string) =>
        router.patch(
            projects.status.url(project.id),
            { status },
            { preserveScroll: true },
        );

    return (
        <>
            <Head title={`${project.reference} ${project.name}`} />
            <div className="flex flex-1 flex-col gap-6 p-4 md:p-6">
                <header className="space-y-5">
                    <div className="flex flex-col gap-4 lg:flex-row lg:items-start lg:justify-between">
                        <div className="min-w-0 space-y-1">
                            <div className="flex flex-wrap items-center gap-2 text-sm text-muted-foreground">
                                <span className="font-medium tabular-nums">
                                    {project.reference}
                                </span>
                                <StatusBadge
                                    status={project.status}
                                    label={project.status_label}
                                />
                                {project.overdue && <OverdueFlag />}
                            </div>
                            <h1 className="text-2xl font-semibold tracking-tight text-balance md:text-3xl">
                                {project.name}
                            </h1>
                        </div>
                        <div className="flex flex-wrap items-center gap-2">
                            {can.advance && project.next_stage && (
                                <Button onClick={() => setAdvanceOpen(true)}>
                                    <CheckCircle2 />{' '}
                                    {stage?.requires_approval
                                        ? 'Approve and move on'
                                        : 'Mark stage done'}
                                </Button>
                            )}
                            {can.manage && (
                                <DropdownMenu>
                                    <DropdownMenuTrigger asChild>
                                        <Button variant="outline">
                                            Manage <ChevronDown />
                                        </Button>
                                    </DropdownMenuTrigger>
                                    <DropdownMenuContent
                                        align="end"
                                        className="w-60"
                                    >
                                        <DropdownMenuItem
                                            onSelect={() => setEditOpen(true)}
                                        >
                                            <Pencil /> Edit name and dates
                                        </DropdownMenuItem>
                                        <DropdownMenuItem
                                            onSelect={() => setTeamOpen(true)}
                                        >
                                            <UserPlus /> Assign people
                                        </DropdownMenuItem>
                                        {can.move_to.length > 0 && (
                                            <>
                                                <DropdownMenuSeparator />
                                                <DropdownMenuLabel>
                                                    Move to stage
                                                </DropdownMenuLabel>
                                                {stages
                                                    .filter((item) =>
                                                        can.move_to.includes(
                                                            item.id,
                                                        ),
                                                    )
                                                    .map((item) => (
                                                        <DropdownMenuItem
                                                            key={item.id}
                                                            onSelect={() =>
                                                                moveTo(item.id)
                                                            }
                                                        >
                                                            <ArrowRight />{' '}
                                                            {item.name}
                                                        </DropdownMenuItem>
                                                    ))}
                                            </>
                                        )}
                                        <DropdownMenuSeparator />
                                        <DropdownMenuLabel>
                                            Status
                                        </DropdownMenuLabel>
                                        {statuses
                                            .filter(
                                                (status) =>
                                                    status.value !==
                                                    project.status,
                                            )
                                            .map((status) => (
                                                <DropdownMenuItem
                                                    key={status.value}
                                                    onSelect={() =>
                                                        setStatus(status.value)
                                                    }
                                                >
                                                    Mark as{' '}
                                                    {status.label.toLowerCase()}
                                                </DropdownMenuItem>
                                            ))}
                                    </DropdownMenuContent>
                                </DropdownMenu>
                            )}
                        </div>
                    </div>

                    <StageStrip
                        stages={stages}
                        currentId={stage?.id}
                        complete={project.status === 'completed'}
                        labelled
                    />

                    {(waiting.length > 0 || blockers.length > 0) &&
                        project.status === 'active' && (
                            <div className="space-y-2">
                                {mine && (
                                    <div className="flex flex-wrap items-center gap-3 rounded-lg border border-flag/40 bg-flag/6 px-4 py-3">
                                        <WaitingFlag />
                                        <p className="min-w-0 flex-1 text-sm">
                                            {mine.reason}
                                        </p>
                                        <span className="text-xs text-muted-foreground">
                                            Reply by {formatDate(mine.due_at)}
                                        </span>
                                        <Button
                                            variant="ghost"
                                            size="sm"
                                            onClick={() =>
                                                router.post(
                                                    actionItems.resolve.url(
                                                        mine.id,
                                                    ),
                                                    {},
                                                    { preserveScroll: true },
                                                )
                                            }
                                        >
                                            Nothing needed from me
                                        </Button>
                                    </div>
                                )}
                                {waiting.filter((item) => !item.mine).length >
                                    0 && (
                                    <p className="text-sm text-muted-foreground">
                                        Waiting on{' '}
                                        {waiting
                                            .filter((item) => !item.mine)
                                            .map(
                                                (item) =>
                                                    `${item.user?.name}${item.user?.company ? ` (${item.user.company})` : ''}`,
                                            )
                                            .join(', ')}
                                        {waiting.some(
                                            (item) =>
                                                !item.mine && item.overdue,
                                        ) && (
                                            <span className="text-overdue">
                                                , overdue
                                            </span>
                                        )}
                                    </p>
                                )}
                                {blockers.map((blocker) => (
                                    <p
                                        key={blocker}
                                        className="text-sm text-muted-foreground"
                                    >
                                        {blocker}
                                    </p>
                                ))}
                            </div>
                        )}
                </header>

                <div className="grid gap-8 lg:grid-cols-[minmax(0,1fr)_17rem]">
                    <Tabs
                        value={tab}
                        onValueChange={setTab}
                        className="min-w-0 gap-5"
                    >
                        <TabsList className="w-full justify-start overflow-x-auto sm:w-fit">
                            <TabsTrigger value="design">Design</TabsTrigger>
                            <TabsTrigger value="brief">Brief</TabsTrigger>
                            <TabsTrigger value="discussion">
                                Discussion
                                {comments.length > 0 && (
                                    <span className="text-muted-foreground tabular-nums">
                                        {comments.length}
                                    </span>
                                )}
                            </TabsTrigger>
                            <TabsTrigger value="files">
                                Files
                                {files.length > 0 && (
                                    <span className="text-muted-foreground tabular-nums">
                                        {files.length}
                                    </span>
                                )}
                            </TabsTrigger>
                            <TabsTrigger value="production">
                                Production
                            </TabsTrigger>
                            <TabsTrigger value="activity">Activity</TabsTrigger>
                        </TabsList>
                        <TabsContent value="design">
                            <DesignStudio
                                projectId={project.id}
                                studio={studio}
                                can={can}
                            />
                        </TabsContent>
                        <TabsContent value="brief">
                            <BriefView items={brief} />
                        </TabsContent>
                        <TabsContent value="discussion">
                            <Discussion
                                projectId={project.id}
                                comments={comments}
                                canComment={can.comment}
                                nextUp={nextUp}
                            />
                        </TabsContent>
                        <TabsContent value="files">
                            <FilesTable files={files} />
                        </TabsContent>
                        <TabsContent value="production">
                            <ProductionPack
                                projectId={project.id}
                                documents={studio.production}
                                approved={approved}
                                canGenerate={can.production}
                            />
                        </TabsContent>
                        <TabsContent value="activity">
                            <ol className="space-y-4 border-l pl-5">
                                {activity.map((entry) => (
                                    <li
                                        key={entry.id}
                                        className="relative text-sm"
                                    >
                                        <span
                                            className="absolute top-1.5 -left-[1.4rem] size-2 rounded-full bg-border"
                                            aria-hidden
                                        />
                                        <p>
                                            <span className="font-medium">
                                                {entry.user ?? 'The AI'}
                                            </span>{' '}
                                            {entry.description}
                                        </p>
                                        {entry.meta?.note && (
                                            <p className="mt-1 max-w-prose text-muted-foreground">
                                                “{entry.meta.note}”
                                            </p>
                                        )}
                                        <time
                                            className="text-xs text-muted-foreground"
                                            title={formatDateTime(
                                                entry.created_at,
                                            )}
                                        >
                                            {fromNow(entry.created_at)}
                                        </time>
                                    </li>
                                ))}
                            </ol>
                        </TabsContent>
                    </Tabs>

                    <aside className="space-y-6 text-sm">
                        <section className="space-y-3" aria-labelledby="team">
                            <div className="flex items-center justify-between">
                                <h2 id="team" className="font-semibold">
                                    Team
                                </h2>
                                {can.manage && (
                                    <Button
                                        variant="ghost"
                                        size="sm"
                                        onClick={() => setTeamOpen(true)}
                                    >
                                        <UserPlus /> Assign
                                    </Button>
                                )}
                            </div>
                            <ul className="space-y-2.5">
                                {members.map((member) => (
                                    <li
                                        key={member.id}
                                        className="flex items-center gap-2.5"
                                    >
                                        <PersonAvatar
                                            person={member}
                                            className="ring-0"
                                        />
                                        <span className="min-w-0">
                                            <span className="block truncate font-medium">
                                                {member.name}
                                            </span>
                                            <span className="block truncate text-xs text-muted-foreground">
                                                {member.company ??
                                                    member.role_label}
                                            </span>
                                        </span>
                                    </li>
                                ))}
                                {members.length === 0 && (
                                    <li className="text-muted-foreground">
                                        Nobody assigned yet.
                                    </li>
                                )}
                            </ul>
                        </section>
                        <section className="space-y-2" aria-labelledby="dates">
                            <h2 id="dates" className="font-semibold">
                                Dates
                            </h2>
                            <dl className="space-y-1.5">
                                <Row
                                    label="Target launch"
                                    value={formatDate(project.target_date)}
                                />
                                <Row
                                    label="At this stage since"
                                    value={formatDate(project.stage_entered_at)}
                                />
                                {project.stage_due_at && (
                                    <Row
                                        label="Stage due"
                                        value={formatDate(project.stage_due_at)}
                                    />
                                )}
                                <Row
                                    label="Started"
                                    value={formatDate(project.created_at)}
                                />
                            </dl>
                        </section>
                        {stage && (
                            <section
                                className="space-y-1"
                                aria-labelledby="this-stage"
                            >
                                <h2 id="this-stage" className="font-semibold">
                                    {stage.name}
                                </h2>
                                {stage.description && (
                                    <p className="text-muted-foreground">
                                        {stage.description}
                                    </p>
                                )}
                                <p className="text-muted-foreground">
                                    Responsible:{' '}
                                    {stage.responsible_role === 'director'
                                        ? 'Go Local directors'
                                        : stage.responsible_label}
                                    {stage.requires_approval &&
                                        '. A director approves it.'}
                                </p>
                            </section>
                        )}
                        {project.creator && (
                            <p className="text-xs text-muted-foreground">
                                Started by {project.creator.name},{' '}
                                {project.journey?.name}
                            </p>
                        )}
                    </aside>
                </div>
            </div>

            <AdvanceDialog
                open={advanceOpen}
                onOpenChange={setAdvanceOpen}
                projectId={project.id}
                current={stage}
                next={project.next_stage}
                blockers={blockers}
            />
            {can.manage && (
                <>
                    <EditDialog
                        open={editOpen}
                        onOpenChange={setEditOpen}
                        project={project}
                    />
                    <TeamDialog
                        open={teamOpen}
                        onOpenChange={setTeamOpen}
                        projectId={project.id}
                        people={people}
                        members={members}
                    />
                </>
            )}
        </>
    );
}

function Row({ label, value }: { label: string; value: string }) {
    return (
        <div className="flex justify-between gap-3">
            <dt className="text-muted-foreground">{label}</dt>
            <dd className="tabular-nums">{value}</dd>
        </div>
    );
}

function FilesTable({ files }: { files: Props['files'] }) {
    if (files.length === 0) {
        return (
            <p className="text-sm text-muted-foreground">
                No files yet. Example products from the brief and anything
                shared in the discussion appear here.
            </p>
        );
    }

    return (
        <div className="rounded-lg border">
            <Table>
                <TableHeader>
                    <TableRow className="hover:bg-transparent">
                        <TableHead className="pl-4">File</TableHead>
                        <TableHead>From</TableHead>
                        <TableHead>Uploaded</TableHead>
                        <TableHead className="pr-4 text-right">Size</TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    {files.map((file) => (
                        <TableRow key={file.id}>
                            <TableCell className="pl-4">
                                <a
                                    href={file.url}
                                    target="_blank"
                                    rel="noreferrer"
                                    className="flex items-center gap-2 font-medium hover:underline"
                                >
                                    {file.is_image ? (
                                        <img
                                            src={file.url}
                                            alt=""
                                            className="size-8 rounded object-cover"
                                        />
                                    ) : (
                                        <FileText
                                            className="size-4 text-muted-foreground"
                                            aria-hidden
                                        />
                                    )}
                                    <span className="max-w-72 truncate">
                                        {file.name}
                                    </span>
                                </a>
                            </TableCell>
                            <TableCell className="text-muted-foreground">
                                {file.uploader}, {file.source.toLowerCase()}
                            </TableCell>
                            <TableCell className="text-muted-foreground">
                                {formatDate(file.uploaded_at)}
                            </TableCell>
                            <TableCell className="pr-4 text-right tabular-nums">
                                <a
                                    href={`${file.url}?download=1`}
                                    className="inline-flex items-center gap-1 text-muted-foreground hover:text-foreground"
                                    aria-label={`Download ${file.name}`}
                                >
                                    {formatBytes(file.size)}{' '}
                                    <Download className="size-3.5" />
                                </a>
                            </TableCell>
                        </TableRow>
                    ))}
                </TableBody>
            </Table>
        </div>
    );
}

function AdvanceDialog({
    open,
    onOpenChange,
    projectId,
    current,
    next,
    blockers,
}: {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    projectId: number;
    current: Stage | null;
    next: Stage | null;
    blockers: string[];
}) {
    const form = useForm({ note: '' });

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post(projects.advance.url(projectId), {
            preserveScroll: true,
            onSuccess: () => {
                form.reset();
                onOpenChange(false);
            },
        });
    };

    const errors = form.errors as Record<string, string>;

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent>
                <form onSubmit={submit} className="space-y-4">
                    <DialogHeader>
                        <DialogTitle>Move to “{next?.name}”?</DialogTitle>
                        <DialogDescription>
                            This signs off “{current?.name}”.{' '}
                            {next && next.kind !== 'complete'
                                ? `${next.responsible_role === 'director' ? 'Go Local directors' : `The assigned ${next.responsible_label}`} will be flagged to pick it up.`
                                : 'The project will be marked as launched.'}
                        </DialogDescription>
                    </DialogHeader>
                    {blockers.length > 0 && (
                        <p className="rounded-md bg-muted px-3 py-2 text-sm">
                            {blockers[0]}
                        </p>
                    )}
                    <div className="space-y-2">
                        <Label htmlFor="advance-note">
                            Note for the next person (optional)
                        </Label>
                        <Textarea
                            id="advance-note"
                            value={form.data.note}
                            onChange={(event) =>
                                form.setData('note', event.target.value)
                            }
                            placeholder="For example: approved concept 2, please quote for 10,000 units"
                        />
                        <InputError message={errors.stage ?? errors.note} />
                    </div>
                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            onClick={() => onOpenChange(false)}
                        >
                            Cancel
                        </Button>
                        <Button
                            type="submit"
                            disabled={form.processing || blockers.length > 0}
                        >
                            {form.processing && <Spinner />} Move to{' '}
                            {next?.name}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

function EditDialog({
    open,
    onOpenChange,
    project,
}: {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    project: Props['project'];
}) {
    const form = useForm({
        name: project.name,
        target_date: project.target_date ?? '',
    });

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.patch(projects.update.url(project.id), {
            preserveScroll: true,
            onSuccess: () => onOpenChange(false),
        });
    };

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent>
                <form onSubmit={submit} className="space-y-4">
                    <DialogHeader>
                        <DialogTitle>Edit project</DialogTitle>
                    </DialogHeader>
                    <div className="space-y-2">
                        <Label htmlFor="edit-name">Project name</Label>
                        <Input
                            id="edit-name"
                            value={form.data.name}
                            onChange={(event) =>
                                form.setData('name', event.target.value)
                            }
                        />
                        <InputError message={form.errors.name} />
                    </div>
                    <div className="space-y-2">
                        <Label htmlFor="edit-target">Target launch date</Label>
                        <Input
                            id="edit-target"
                            type="date"
                            value={form.data.target_date}
                            onChange={(event) =>
                                form.setData('target_date', event.target.value)
                            }
                            className="max-w-56"
                        />
                        <InputError message={form.errors.target_date} />
                    </div>
                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            onClick={() => onOpenChange(false)}
                        >
                            Cancel
                        </Button>
                        <Button type="submit" disabled={form.processing}>
                            Save changes
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

function TeamDialog({
    open,
    onOpenChange,
    projectId,
    people,
    members,
}: {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    projectId: number;
    people: UserSummary[];
    members: UserSummary[];
}) {
    const form = useForm({ members: members.map((member) => member.id) });

    useEffect(() => {
        if (open) {
            form.setData(
                'members',
                members.map((member) => member.id),
            );
        }
        // Only reset when the dialog opens.
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [open]);

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.put(projects.members.update.url(projectId), {
            preserveScroll: true,
            onSuccess: () => onOpenChange(false),
        });
    };

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent>
                <form onSubmit={submit} className="space-y-4">
                    <DialogHeader>
                        <DialogTitle>Assign people</DialogTitle>
                        <DialogDescription>
                            Suppliers and MNGP only see projects they’re
                            assigned to. Anyone newly responsible for the
                            current stage is flagged straight away.
                        </DialogDescription>
                    </DialogHeader>
                    <PeoplePicker
                        people={people}
                        value={form.data.members}
                        onChange={(value) => form.setData('members', value)}
                    />
                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            onClick={() => onOpenChange(false)}
                        >
                            Cancel
                        </Button>
                        <Button type="submit" disabled={form.processing}>
                            Save team
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

ShowProject.layout = (props: Props) => ({
    breadcrumbs: [
        { title: 'Projects', href: projects.index() },
        {
            title: props.project.reference,
            href: projects.show(props.project.id),
        },
    ],
});
