import { useForm } from '@inertiajs/react';
import { FileText, MessagesSquare, Paperclip, Send, X } from 'lucide-react';
import type { FormEvent } from 'react';
import { useRef } from 'react';
import InputError from '@/components/input-error';
import { PersonAvatar } from '@/components/ownlabel/avatar-stack';
import { EmptyState } from '@/components/ownlabel/empty-state';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { Textarea } from '@/components/ui/textarea';
import { formatBytes, formatDateTime, fromNow } from '@/lib/format';
import projects from '@/routes/projects';
import type { AttachmentSummary, UserSummary } from '@/types';

export type Comment = {
    id: number;
    body: string;
    user: UserSummary | null;
    stage: string | null;
    attachments: AttachmentSummary[];
    created_at: string | null;
};

export function Discussion({
    projectId,
    comments,
    canComment,
    nextUp,
}: {
    projectId: number;
    comments: Comment[];
    canComment: boolean;
    nextUp: string | null;
}) {
    return (
        <div className="space-y-6">
            {canComment && <Composer projectId={projectId} nextUp={nextUp} />}
            {comments.length === 0 ? (
                <EmptyState icon={MessagesSquare} title="No messages yet">
                    Use the discussion for questions, artwork, samples and
                    sign-off notes. Posting flags whoever needs to reply next.
                </EmptyState>
            ) : (
                <ol className="space-y-5">
                    {comments.map((comment) => (
                        <li key={comment.id} className="flex gap-3">
                            {comment.user && (
                                <PersonAvatar
                                    person={comment.user}
                                    className="mt-0.5 size-8 ring-0"
                                />
                            )}
                            <div className="min-w-0 flex-1 space-y-2">
                                <p className="text-sm">
                                    <span className="font-semibold">
                                        {comment.user?.name ?? 'Someone'}
                                    </span>
                                    {comment.user?.company && (
                                        <span className="text-muted-foreground">
                                            , {comment.user.company}
                                        </span>
                                    )}
                                    <time
                                        className="ml-2 text-xs text-muted-foreground"
                                        dateTime={
                                            comment.created_at ?? undefined
                                        }
                                        title={formatDateTime(
                                            comment.created_at,
                                        )}
                                    >
                                        {fromNow(comment.created_at)}
                                    </time>
                                    {comment.stage && (
                                        <span className="ml-2 text-xs text-muted-foreground">
                                            at {comment.stage}
                                        </span>
                                    )}
                                </p>
                                {comment.body && (
                                    <p className="max-w-prose text-sm leading-relaxed whitespace-pre-line">
                                        {comment.body}
                                    </p>
                                )}
                                {comment.attachments.length > 0 && (
                                    <AttachmentGrid
                                        files={comment.attachments}
                                    />
                                )}
                            </div>
                        </li>
                    ))}
                </ol>
            )}
        </div>
    );
}

export function AttachmentGrid({ files }: { files: AttachmentSummary[] }) {
    return (
        <ul className="flex flex-wrap gap-2">
            {files.map((file) => (
                <li key={file.id}>
                    <a
                        href={file.url}
                        target="_blank"
                        rel="noreferrer"
                        className="flex w-44 items-center gap-2 rounded-md border p-1.5 text-sm hover:bg-muted/50"
                    >
                        <span className="flex size-10 shrink-0 items-center justify-center overflow-hidden rounded bg-muted">
                            {file.is_image ? (
                                <img
                                    src={file.url}
                                    alt=""
                                    className="size-full object-cover"
                                    loading="lazy"
                                />
                            ) : (
                                <FileText
                                    className="size-4 text-muted-foreground"
                                    aria-hidden
                                />
                            )}
                        </span>
                        <span className="min-w-0">
                            <span className="block truncate">{file.name}</span>
                            <span className="text-xs text-muted-foreground">
                                {formatBytes(file.size)}
                            </span>
                        </span>
                    </a>
                </li>
            ))}
        </ul>
    );
}

function Composer({
    projectId,
    nextUp,
}: {
    projectId: number;
    nextUp: string | null;
}) {
    const form = useForm<{ body: string; files: File[] }>({
        body: '',
        files: [],
    });
    const input = useRef<HTMLInputElement>(null);
    const errors = form.errors as Record<string, string>;
    const fileError =
        errors.files ??
        Object.entries(errors).find(([key]) => key.startsWith('files.'))?.[1];

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post(projects.comments.store.url(projectId), {
            preserveScroll: true,
            forceFormData: true,
            onSuccess: () => form.reset(),
        });
    };

    return (
        <form onSubmit={submit} className="space-y-2 rounded-lg border p-3">
            <Textarea
                value={form.data.body}
                onChange={(event) => form.setData('body', event.target.value)}
                placeholder="Write an update, ask a question or attach artwork"
                aria-label="Message"
                className="min-h-20 border-0 px-1 shadow-none focus-visible:ring-0"
            />
            {form.data.files.length > 0 && (
                <ul className="flex flex-wrap gap-2">
                    {form.data.files.map((file, index) => (
                        <li
                            key={`${file.name}-${index}`}
                            className="flex items-center gap-1.5 rounded-md bg-muted py-1 pr-1 pl-2 text-xs"
                        >
                            <span className="max-w-48 truncate">
                                {file.name}
                            </span>
                            <button
                                type="button"
                                className="rounded p-0.5 hover:bg-background"
                                onClick={() =>
                                    form.setData(
                                        'files',
                                        form.data.files.filter(
                                            (_, i) => i !== index,
                                        ),
                                    )
                                }
                                aria-label={`Remove ${file.name}`}
                            >
                                <X className="size-3" />
                            </button>
                        </li>
                    ))}
                </ul>
            )}
            <InputError message={form.errors.body ?? fileError} />
            <div className="flex flex-wrap items-center justify-between gap-2 border-t pt-2">
                <div className="flex items-center gap-2">
                    <Button
                        type="button"
                        variant="ghost"
                        size="sm"
                        onClick={() => input.current?.click()}
                    >
                        <Paperclip /> Attach files
                    </Button>
                    <input
                        ref={input}
                        type="file"
                        multiple
                        className="sr-only"
                        tabIndex={-1}
                        aria-hidden
                        onChange={(event) => {
                            form.setData(
                                'files',
                                [
                                    ...form.data.files,
                                    ...Array.from(event.target.files ?? []),
                                ].slice(0, 10),
                            );
                            event.target.value = '';
                        }}
                    />
                    {nextUp && (
                        <span className="hidden text-xs text-muted-foreground sm:inline">
                            Posting notifies {nextUp}
                        </span>
                    )}
                </div>
                <Button
                    type="submit"
                    size="sm"
                    disabled={
                        form.processing ||
                        (form.data.body.trim() === '' &&
                            form.data.files.length === 0)
                    }
                >
                    {form.processing ? <Spinner /> : <Send />} Post
                </Button>
            </div>
        </form>
    );
}
