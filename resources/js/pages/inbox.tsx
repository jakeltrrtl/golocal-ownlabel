import { Head, Link, router } from '@inertiajs/react';
import { Bell, CheckCheck, Inbox as InboxIcon } from 'lucide-react';
import { EmptyState } from '@/components/ownlabel/empty-state';
import { PageHeader } from '@/components/ownlabel/page-header';
import { OverdueFlag } from '@/components/ownlabel/waiting-flag';
import { Button } from '@/components/ui/button';
import { formatDate, fromNow } from '@/lib/format';
import { cn } from '@/lib/utils';
import { inbox } from '@/routes';
import actionItems from '@/routes/action-items';
import inboxRoutes from '@/routes/inbox';
import projects from '@/routes/projects';

type Props = {
    actions: {
        id: number;
        reason: string;
        type: string;
        due_at: string | null;
        overdue: boolean;
        raised_by: string | null;
        created_at: string | null;
        project: {
            id: number;
            reference: string;
            name: string;
            stage: string | null;
        };
    }[];
    notifications: {
        id: string;
        reason: string;
        url: string | null;
        project: string | null;
        reminder: boolean;
        read: boolean;
        created_at: string | null;
    }[];
};

export default function Inbox({ actions, notifications }: Props) {
    const unread = notifications.filter(
        (notification) => !notification.read,
    ).length;

    return (
        <>
            <Head title="Inbox" />
            <div className="mx-auto flex w-full max-w-4xl flex-1 flex-col gap-8 p-4 md:p-6">
                <PageHeader
                    title="Inbox"
                    description="Projects waiting on you. A flag clears when you reply, upload, approve or move the project on."
                />

                <section aria-labelledby="waiting" className="space-y-3">
                    <h2 id="waiting" className="text-lg font-semibold">
                        Waiting on you{' '}
                        <span className="text-muted-foreground tabular-nums">
                            {actions.length}
                        </span>
                    </h2>
                    {actions.length === 0 ? (
                        <EmptyState
                            icon={InboxIcon}
                            title="Nothing is waiting on you"
                        >
                            You’ll be flagged here, and by email, when a project
                            needs you.
                        </EmptyState>
                    ) : (
                        <ul className="divide-y rounded-lg border">
                            {actions.map((action) => (
                                <li
                                    key={action.id}
                                    className="flex flex-col gap-3 border-l-[3px] border-l-flag px-4 py-3 sm:flex-row sm:items-center"
                                >
                                    <Link
                                        href={projects.show(action.project.id)}
                                        className="min-w-0 flex-1 hover:underline-offset-4"
                                    >
                                        <p className="text-sm font-medium">
                                            {action.reason}
                                        </p>
                                        <p className="mt-0.5 text-xs text-muted-foreground">
                                            <span className="tabular-nums">
                                                {action.project.reference}
                                            </span>
                                            {action.project.stage &&
                                                `, ${action.project.stage}`}
                                            {action.raised_by &&
                                                `, from ${action.raised_by}`}
                                        </p>
                                    </Link>
                                    <div className="flex shrink-0 items-center gap-2">
                                        {action.overdue ? (
                                            <OverdueFlag />
                                        ) : (
                                            <span className="text-xs text-muted-foreground">
                                                Reply by{' '}
                                                {formatDate(action.due_at)}
                                            </span>
                                        )}
                                        <Button
                                            size="sm"
                                            variant="ghost"
                                            onClick={() =>
                                                router.post(
                                                    actionItems.resolve.url(
                                                        action.id,
                                                    ),
                                                    {},
                                                    { preserveScroll: true },
                                                )
                                            }
                                        >
                                            Mark done
                                        </Button>
                                        <Button
                                            size="sm"
                                            variant="outline"
                                            asChild
                                        >
                                            <Link
                                                href={projects.show(
                                                    action.project.id,
                                                )}
                                            >
                                                Open
                                            </Link>
                                        </Button>
                                    </div>
                                </li>
                            ))}
                        </ul>
                    )}
                </section>

                <section aria-labelledby="notifications" className="space-y-3">
                    <div className="flex items-center justify-between">
                        <h2
                            id="notifications"
                            className="text-lg font-semibold"
                        >
                            Notifications
                        </h2>
                        {unread > 0 && (
                            <Button
                                size="sm"
                                variant="ghost"
                                onClick={() =>
                                    router.post(
                                        inboxRoutes.read.url(),
                                        {},
                                        { preserveScroll: true },
                                    )
                                }
                            >
                                <CheckCheck /> Mark all as read
                            </Button>
                        )}
                    </div>
                    {notifications.length === 0 ? (
                        <EmptyState icon={Bell} title="No notifications yet" />
                    ) : (
                        <ul className="space-y-1">
                            {notifications.map((notification) => (
                                <li key={notification.id}>
                                    <Link
                                        href={notification.url ?? inbox()}
                                        className={cn(
                                            'flex gap-3 rounded-md px-3 py-2 hover:bg-muted/50',
                                            !notification.read &&
                                                'bg-accent/60',
                                        )}
                                    >
                                        <span
                                            className={cn(
                                                'mt-1.5 size-2 shrink-0 rounded-full',
                                                notification.read
                                                    ? 'bg-transparent'
                                                    : 'bg-flag',
                                            )}
                                            aria-hidden
                                        />
                                        <span className="min-w-0 flex-1">
                                            <span className="block text-sm">
                                                {notification.reminder && (
                                                    <span className="font-medium">
                                                        Reminder:{' '}
                                                    </span>
                                                )}
                                                {notification.reason}
                                            </span>
                                            <span className="text-xs text-muted-foreground">
                                                {notification.project
                                                    ? `${notification.project}, `
                                                    : ''}
                                                {fromNow(
                                                    notification.created_at,
                                                )}
                                                {!notification.read && (
                                                    <span className="sr-only">
                                                        , unread
                                                    </span>
                                                )}
                                            </span>
                                        </span>
                                    </Link>
                                </li>
                            ))}
                        </ul>
                    )}
                </section>
            </div>
        </>
    );
}

Inbox.layout = {
    breadcrumbs: [{ title: 'Inbox', href: inbox() }],
};
