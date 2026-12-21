import { Head, Link, usePage } from '@inertiajs/react';
import { Clock, Inbox, Plus } from 'lucide-react';
import { EmptyState } from '@/components/ownlabel/empty-state';
import { PageHeader } from '@/components/ownlabel/page-header';
import { StageBadge } from '@/components/ownlabel/stage-badge';
import { OverdueFlag } from '@/components/ownlabel/waiting-flag';
import { Button } from '@/components/ui/button';
import { formatDate, fromNow } from '@/lib/format';
import { stageColor } from '@/lib/stage-colors';
import { cn } from '@/lib/utils';
import { dashboard, inbox } from '@/routes';
import media from '@/routes/media';
import projects from '@/routes/projects';
import type { ProjectRow } from '@/types';

type Props = {
    stats: {
        active: number;
        waiting_on_me: number;
        overdue: number;
        launched_this_year: number;
        media_pending: number | null;
    };
    actions: {
        id: number;
        reason: string;
        due_at: string | null;
        overdue: boolean;
        project: { id: number; reference: string; name: string };
    }[];
    overdue: ProjectRow[];
    recent: ProjectRow[];
    byStage: {
        id: number;
        name: string;
        color: string | null;
        count: number;
    }[];
    journey: { id: number; name: string } | null;
    activity: {
        id: number;
        description: string;
        user: string | null;
        project: { id: number; reference: string; name: string };
        created_at: string | null;
    }[];
};

function greeting(): string {
    const hour = new Date().getHours();

    return hour < 12
        ? 'Good morning'
        : hour < 18
          ? 'Good afternoon'
          : 'Good evening';
}

export default function Dashboard({
    stats,
    actions,
    overdue,
    recent,
    byStage,
    journey,
    activity,
}: Props) {
    const { auth } = usePage().props;
    const firstName = auth.user.name.split(' ')[0];
    const maxCount = Math.max(1, ...byStage.map((stage) => stage.count));

    const figures = [
        {
            label: 'Waiting on you',
            value: stats.waiting_on_me,
            href: inbox(),
            tone: stats.waiting_on_me > 0 ? 'text-flag' : '',
        },
        {
            label: 'Active projects',
            value: stats.active,
            href: projects.index(),
        },
        {
            label: 'Past their stage target',
            value: stats.overdue,
            href: projects.index({ query: { overdue: 1 } }),
            tone: stats.overdue > 0 ? 'text-overdue' : '',
        },
        {
            label: 'Launched this year',
            value: stats.launched_this_year,
            href: projects.index({ query: { status: 'completed' } }),
        },
    ];

    return (
        <>
            <Head title="Dashboard" />
            <div className="flex flex-1 flex-col gap-8 p-4 md:p-6">
                <PageHeader
                    title={`${greeting()}, ${firstName}`}
                    description={
                        stats.waiting_on_me > 0
                            ? `${stats.waiting_on_me} ${stats.waiting_on_me === 1 ? 'project needs' : 'projects need'} something from you.`
                            : 'Nothing is waiting on you right now.'
                    }
                    actions={
                        <Button asChild>
                            <Link href={projects.create()}>
                                <Plus /> New project
                            </Link>
                        </Button>
                    }
                />

                <dl className="grid grid-cols-2 divide-x divide-y rounded-lg border sm:grid-cols-4 sm:divide-y-0">
                    {figures.map((figure) => (
                        <Link
                            key={figure.label}
                            href={figure.href}
                            className="group px-4 py-3 outline-none first:rounded-l-lg last:rounded-r-lg hover:bg-muted/50 focus-visible:ring-[3px] focus-visible:ring-ring/50"
                        >
                            <dt className="text-sm text-muted-foreground">
                                {figure.label}
                            </dt>
                            <dd
                                className={cn(
                                    'text-3xl font-semibold tracking-tight tabular-nums',
                                    figure.tone,
                                )}
                            >
                                {figure.value}
                            </dd>
                        </Link>
                    ))}
                </dl>

                {stats.media_pending ? (
                    <p className="-mt-4 text-sm">
                        <Link
                            href={media.index({ query: { status: 'pending' } })}
                            className="font-medium text-primary underline-offset-4 hover:underline"
                        >
                            {stats.media_pending} media{' '}
                            {stats.media_pending === 1
                                ? 'upload is'
                                : 'uploads are'}{' '}
                            waiting for approval
                        </Link>
                    </p>
                ) : null}

                <div className="grid gap-8 lg:grid-cols-[minmax(0,1.4fr)_minmax(0,1fr)]">
                    <section aria-labelledby="your-turn" className="space-y-3">
                        <div className="flex items-baseline justify-between">
                            <h2
                                id="your-turn"
                                className="text-lg font-semibold"
                            >
                                Your turn
                            </h2>
                            <Link
                                href={inbox()}
                                className="text-sm text-muted-foreground hover:text-foreground"
                            >
                                Open inbox
                            </Link>
                        </div>
                        {actions.length === 0 ? (
                            <EmptyState
                                icon={Inbox}
                                title="You’re all caught up"
                            >
                                When a project needs your reply, approval or
                                artwork it shows up here and in your inbox.
                            </EmptyState>
                        ) : (
                            <ul className="divide-y rounded-lg border">
                                {actions.map((action) => (
                                    <li key={action.id}>
                                        <Link
                                            href={projects.show(
                                                action.project.id,
                                            )}
                                            className="flex gap-3 border-l-[3px] border-l-flag px-4 py-3 hover:bg-muted/50"
                                        >
                                            <div className="min-w-0 flex-1">
                                                <p className="text-sm font-medium">
                                                    {action.reason}
                                                </p>
                                                <p className="mt-0.5 text-xs text-muted-foreground tabular-nums">
                                                    {action.project.reference}
                                                </p>
                                            </div>
                                            <div className="shrink-0 text-right text-xs">
                                                {action.overdue ? (
                                                    <OverdueFlag />
                                                ) : (
                                                    <span className="text-muted-foreground">
                                                        Reply by{' '}
                                                        {formatDate(
                                                            action.due_at,
                                                        )}
                                                    </span>
                                                )}
                                            </div>
                                        </Link>
                                    </li>
                                ))}
                            </ul>
                        )}

                        {overdue.length > 0 && (
                            <div className="space-y-3 pt-4">
                                <h2 className="text-lg font-semibold">
                                    Running late
                                </h2>
                                <ul className="divide-y rounded-lg border">
                                    {overdue.map((project) => (
                                        <li key={project.id}>
                                            <Link
                                                href={projects.show(project.id)}
                                                className="flex items-center gap-3 px-4 py-3 hover:bg-muted/50"
                                            >
                                                <Clock
                                                    className="size-4 shrink-0 text-overdue"
                                                    aria-hidden
                                                />
                                                <div className="min-w-0 flex-1">
                                                    <p className="truncate text-sm font-medium">
                                                        {project.name}
                                                    </p>
                                                    <p className="text-xs text-muted-foreground">
                                                        Due at this stage{' '}
                                                        {formatDate(
                                                            project.stage_due_at,
                                                        )}
                                                        {project.waiting_on
                                                            .length > 0 &&
                                                            `, waiting on ${project.waiting_on.join(', ')}`}
                                                    </p>
                                                </div>
                                                {project.stage && (
                                                    <StageBadge
                                                        name={
                                                            project.stage.name
                                                        }
                                                        color={
                                                            project.stage.color
                                                        }
                                                    />
                                                )}
                                            </Link>
                                        </li>
                                    ))}
                                </ul>
                            </div>
                        )}
                    </section>

                    <section aria-labelledby="pipeline" className="space-y-3">
                        <div className="flex items-baseline justify-between">
                            <h2 id="pipeline" className="text-lg font-semibold">
                                Pipeline
                            </h2>
                            {journey && (
                                <Link
                                    href={projects.board({
                                        query: { journey: journey.id },
                                    })}
                                    className="text-sm text-muted-foreground hover:text-foreground"
                                >
                                    Open board
                                </Link>
                            )}
                        </div>
                        <ul className="space-y-2 rounded-lg border p-4">
                            {byStage.map((stage) => (
                                <li key={stage.id}>
                                    <Link
                                        href={projects.index({
                                            query: { stage: stage.id },
                                        })}
                                        className="grid grid-cols-[minmax(0,10rem)_1fr_2rem] items-center gap-3 rounded-sm text-sm hover:text-primary"
                                    >
                                        <span className="truncate">
                                            {stage.name}
                                        </span>
                                        <span className="h-3 overflow-hidden rounded-[2px] bg-muted">
                                            <span
                                                className={cn(
                                                    'block h-full rounded-[2px]',
                                                    stageColor(stage.color)
                                                        .swatch,
                                                )}
                                                style={{
                                                    width: `${(stage.count / maxCount) * 100}%`,
                                                }}
                                            />
                                        </span>
                                        <span className="text-right tabular-nums">
                                            {stage.count}
                                        </span>
                                    </Link>
                                </li>
                            ))}
                            {byStage.length === 0 && (
                                <li className="text-sm text-muted-foreground">
                                    No journey set up yet.
                                </li>
                            )}
                        </ul>

                        <h2 className="pt-4 text-lg font-semibold">
                            Recent activity
                        </h2>
                        <ol className="space-y-3">
                            {activity.map((entry) => (
                                <li key={entry.id} className="text-sm">
                                    <p>
                                        <span className="font-medium">
                                            {entry.user ?? 'The AI'}
                                        </span>{' '}
                                        {entry.description}{' '}
                                        <Link
                                            href={projects.show(
                                                entry.project.id,
                                            )}
                                            className="text-primary hover:underline"
                                        >
                                            {entry.project.name}
                                        </Link>
                                    </p>
                                    <p className="text-xs text-muted-foreground">
                                        {fromNow(entry.created_at)}
                                    </p>
                                </li>
                            ))}
                            {activity.length === 0 && (
                                <li className="text-sm text-muted-foreground">
                                    No activity yet.
                                </li>
                            )}
                        </ol>

                        {recent.length > 0 && (
                            <>
                                <h2 className="pt-4 text-lg font-semibold">
                                    Recently updated
                                </h2>
                                <ul className="space-y-1">
                                    {recent.map((project) => (
                                        <li key={project.id}>
                                            <Link
                                                href={projects.show(project.id)}
                                                className="flex items-center gap-3 rounded-md px-1 py-1.5 text-sm hover:bg-muted/50"
                                            >
                                                <span className="w-16 shrink-0 text-xs text-muted-foreground tabular-nums">
                                                    {project.reference}
                                                </span>
                                                <span className="min-w-0 flex-1 truncate">
                                                    {project.name}
                                                </span>
                                                <span className="shrink-0 text-xs text-muted-foreground">
                                                    {fromNow(
                                                        project.updated_at,
                                                    )}
                                                </span>
                                            </Link>
                                        </li>
                                    ))}
                                </ul>
                            </>
                        )}
                    </section>
                </div>
            </div>
        </>
    );
}

Dashboard.layout = {
    breadcrumbs: [{ title: 'Dashboard', href: dashboard() }],
};
