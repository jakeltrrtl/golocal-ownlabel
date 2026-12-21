import { Head, router, useForm, usePage } from '@inertiajs/react';
import { Copy, MailPlus, Pencil, Search, Trash2, UserPlus } from 'lucide-react';
import type { FormEvent } from 'react';
import { useEffect, useRef, useState } from 'react';
import InputError from '@/components/input-error';
import { PersonAvatar } from '@/components/ownlabel/avatar-stack';
import { PageHeader } from '@/components/ownlabel/page-header';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Spinner } from '@/components/ui/spinner';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { useClipboard } from '@/hooks/use-clipboard';
import admin from '@/routes/admin';
import type { Role, UserSummary } from '@/types';

type Person = UserSummary & {
    company_id: number | null;
    job_title: string | null;
    projects_count: number;
    open_flags_count: number;
};

type Props = {
    users: Person[];
    filters: { q?: string; role?: string };
    roles: { value: Role; label: string; description: string }[];
    companies: { id: number; name: string; type: string }[];
};

const NONE = 'none';

export default function People({ users, filters, roles, companies }: Props) {
    const page = usePage();
    const { auth } = page.props;
    const flash = page.flash;
    const [editing, setEditing] = useState<Person | 'new' | null>(null);
    const [invite, setInvite] = useState<{
        name: string;
        email: string;
        url: string;
    } | null>(null);
    const [search, setSearch] = useState(filters.q ?? '');
    const timer = useRef<ReturnType<typeof setTimeout> | null>(null);

    useEffect(() => {
        if (flash.invite) {
            setInvite(flash.invite);
        }
    }, [flash.invite]);

    const apply = (changes: Record<string, string | undefined>) => {
        const query: Record<string, string> = {};
        Object.entries({ ...filters, ...changes }).forEach(([key, value]) => {
            if (value && value !== 'all') {
                query[key] = value;
            }
        });
        router.get(admin.users.index.url(), query, {
            preserveState: true,
            replace: true,
        });
    };

    return (
        <>
            <Head title="People" />
            <div className="flex flex-1 flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title="People"
                    description="Invite directors, suppliers and MNGP. There’s no public sign-up: each person gets an email to set their password."
                    actions={
                        <Button onClick={() => setEditing('new')}>
                            <UserPlus /> Invite someone
                        </Button>
                    }
                />

                <div className="flex flex-wrap gap-2">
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
                                if (timer.current) {
                                    clearTimeout(timer.current);
                                }
                                timer.current = setTimeout(
                                    () => apply({ q: value || undefined }),
                                    300,
                                );
                            }}
                            placeholder="Search name or email"
                            className="pl-8"
                            aria-label="Search people"
                        />
                    </div>
                    <Select
                        value={filters.role ?? 'all'}
                        onValueChange={(value) => apply({ role: value })}
                    >
                        <SelectTrigger
                            className="w-auto min-w-36"
                            aria-label="Role"
                        >
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="all">Every role</SelectItem>
                            {roles.map((role) => (
                                <SelectItem key={role.value} value={role.value}>
                                    {role.label}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                </div>

                <div className="rounded-lg border">
                    <Table>
                        <TableHeader>
                            <TableRow className="hover:bg-transparent">
                                <TableHead className="pl-4">Person</TableHead>
                                <TableHead>Role</TableHead>
                                <TableHead>Company</TableHead>
                                <TableHead className="text-right">
                                    Projects
                                </TableHead>
                                <TableHead className="text-right">
                                    Waiting on them
                                </TableHead>
                                <TableHead className="pr-4">
                                    <span className="sr-only">Actions</span>
                                </TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {users.map((user) => (
                                <TableRow key={user.id}>
                                    <TableCell className="pl-4">
                                        <div className="flex items-center gap-3">
                                            <PersonAvatar
                                                person={user}
                                                className="ring-0"
                                            />
                                            <div className="min-w-0">
                                                <p className="truncate font-medium">
                                                    {user.name}
                                                </p>
                                                <p className="truncate text-xs text-muted-foreground">
                                                    {user.email}
                                                </p>
                                            </div>
                                        </div>
                                    </TableCell>
                                    <TableCell>{user.role_label}</TableCell>
                                    <TableCell className="text-muted-foreground">
                                        {user.company ?? '—'}
                                    </TableCell>
                                    <TableCell className="text-right tabular-nums">
                                        {user.projects_count}
                                    </TableCell>
                                    <TableCell className="text-right tabular-nums">
                                        {user.open_flags_count}
                                    </TableCell>
                                    <TableCell className="pr-4">
                                        <div className="flex justify-end">
                                            <Button
                                                variant="ghost"
                                                size="icon"
                                                onClick={() =>
                                                    router.post(
                                                        admin.users.invite.url(
                                                            user.id,
                                                        ),
                                                        {},
                                                        {
                                                            preserveScroll: true,
                                                        },
                                                    )
                                                }
                                                aria-label={`Resend invite to ${user.name}`}
                                                title="Resend invite"
                                            >
                                                <MailPlus />
                                            </Button>
                                            <Button
                                                variant="ghost"
                                                size="icon"
                                                onClick={() => setEditing(user)}
                                                aria-label={`Edit ${user.name}`}
                                            >
                                                <Pencil />
                                            </Button>
                                            {user.id !== auth.user.id && (
                                                <Button
                                                    variant="ghost"
                                                    size="icon"
                                                    onClick={() =>
                                                        window.confirm(
                                                            `Remove ${user.name}? They lose access straight away.`,
                                                        ) &&
                                                        router.delete(
                                                            admin.users.destroy.url(
                                                                user.id,
                                                            ),
                                                            {
                                                                preserveScroll: true,
                                                            },
                                                        )
                                                    }
                                                    aria-label={`Remove ${user.name}`}
                                                >
                                                    <Trash2 />
                                                </Button>
                                            )}
                                        </div>
                                    </TableCell>
                                </TableRow>
                            ))}
                        </TableBody>
                    </Table>
                </div>
            </div>

            {editing && (
                <PersonDialog
                    key={editing === 'new' ? 'new' : editing.id}
                    person={editing === 'new' ? null : editing}
                    roles={roles}
                    companies={companies}
                    onClose={() => setEditing(null)}
                />
            )}
            <InviteDialog invite={invite} onClose={() => setInvite(null)} />
        </>
    );
}

function PersonDialog({
    person,
    roles,
    companies,
    onClose,
}: {
    person: Person | null;
    roles: Props['roles'];
    companies: Props['companies'];
    onClose: () => void;
}) {
    const form = useForm({
        name: person?.name ?? '',
        email: person?.email ?? '',
        role: (person?.role ?? 'supplier') as Role,
        company_id: person?.company_id ? String(person.company_id) : NONE,
        job_title: person?.job_title ?? '',
    });

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.transform((data) => ({
            ...data,
            company_id:
                data.company_id === NONE ? null : Number(data.company_id),
        }));
        const options = { preserveScroll: true, onSuccess: onClose };

        if (person) {
            form.put(admin.users.update.url(person.id), options);
        } else {
            form.post(admin.users.store.url(), options);
        }
    };

    const selectedRole = roles.find((role) => role.value === form.data.role);

    return (
        <Dialog open onOpenChange={(open) => !open && onClose()}>
            <DialogContent>
                <form onSubmit={submit} className="space-y-4">
                    <DialogHeader>
                        <DialogTitle>
                            {person ? `Edit ${person.name}` : 'Invite someone'}
                        </DialogTitle>
                        {!person && (
                            <DialogDescription>
                                They’ll get an email with a link to set their
                                password.
                            </DialogDescription>
                        )}
                    </DialogHeader>
                    <div className="grid gap-4 sm:grid-cols-2">
                        <div className="space-y-2">
                            <Label htmlFor="person-name">Name</Label>
                            <Input
                                id="person-name"
                                value={form.data.name}
                                onChange={(event) =>
                                    form.setData('name', event.target.value)
                                }
                            />
                            <InputError message={form.errors.name} />
                        </div>
                        <div className="space-y-2">
                            <Label htmlFor="person-email">Email</Label>
                            <Input
                                id="person-email"
                                type="email"
                                value={form.data.email}
                                onChange={(event) =>
                                    form.setData('email', event.target.value)
                                }
                            />
                            <InputError message={form.errors.email} />
                        </div>
                        <div className="space-y-2">
                            <Label htmlFor="person-role">Role</Label>
                            <Select
                                value={form.data.role}
                                onValueChange={(value) =>
                                    form.setData('role', value as Role)
                                }
                            >
                                <SelectTrigger
                                    id="person-role"
                                    className="w-full"
                                >
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    {roles.map((role) => (
                                        <SelectItem
                                            key={role.value}
                                            value={role.value}
                                        >
                                            {role.label}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                            <InputError message={form.errors.role} />
                        </div>
                        <div className="space-y-2">
                            <Label htmlFor="person-company">Company</Label>
                            <Select
                                value={form.data.company_id}
                                onValueChange={(value) =>
                                    form.setData('company_id', value)
                                }
                            >
                                <SelectTrigger
                                    id="person-company"
                                    className="w-full"
                                >
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value={NONE}>
                                        No company
                                    </SelectItem>
                                    {companies.map((company) => (
                                        <SelectItem
                                            key={company.id}
                                            value={String(company.id)}
                                        >
                                            {company.name}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        </div>
                        {selectedRole && (
                            <p className="text-sm text-muted-foreground sm:col-span-2">
                                {selectedRole.description}
                            </p>
                        )}
                        <div className="space-y-2 sm:col-span-2">
                            <Label htmlFor="person-title">
                                Job title (optional)
                            </Label>
                            <Input
                                id="person-title"
                                value={form.data.job_title}
                                onChange={(event) =>
                                    form.setData(
                                        'job_title',
                                        event.target.value,
                                    )
                                }
                            />
                        </div>
                    </div>
                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            onClick={onClose}
                        >
                            Cancel
                        </Button>
                        <Button type="submit" disabled={form.processing}>
                            {form.processing && <Spinner />}{' '}
                            {person ? 'Save changes' : 'Send invite'}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

function InviteDialog({
    invite,
    onClose,
}: {
    invite: { name: string; email: string; url: string } | null;
    onClose: () => void;
}) {
    const [copiedText, copy] = useClipboard();

    return (
        <Dialog
            open={invite !== null}
            onOpenChange={(open) => !open && onClose()}
        >
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>Invite sent to {invite?.name}</DialogTitle>
                    <DialogDescription>
                        We emailed {invite?.email} a link to set their password.
                        If email isn’t set up yet, send them this link yourself.
                        It expires in an hour.
                    </DialogDescription>
                </DialogHeader>
                <div className="flex gap-2">
                    <Input
                        readOnly
                        value={invite?.url ?? ''}
                        aria-label="Invite link"
                        onFocus={(event) => event.target.select()}
                    />
                    <Button
                        type="button"
                        variant="outline"
                        onClick={() => invite && copy(invite.url)}
                    >
                        <Copy />{' '}
                        {copiedText === invite?.url ? 'Copied' : 'Copy'}
                    </Button>
                </div>
                <DialogFooter>
                    <Button onClick={onClose}>Done</Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}

People.layout = {
    breadcrumbs: [{ title: 'People', href: admin.users.index() }],
};
