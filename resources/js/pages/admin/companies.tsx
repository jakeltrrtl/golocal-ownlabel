import { Head, router, useForm } from '@inertiajs/react';
import { Building2, Pencil, Plus, Trash2 } from 'lucide-react';
import type { FormEvent } from 'react';
import { useState } from 'react';
import InputError from '@/components/input-error';
import { PageHeader } from '@/components/ownlabel/page-header';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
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
import admin from '@/routes/admin';
import type { Option } from '@/types';

type Company = {
    id: number;
    name: string;
    type: string;
    type_label: string;
    contact_email: string | null;
    users_count: number;
};

export default function Companies({
    companies,
    types,
}: {
    companies: Company[];
    types: Option[];
}) {
    const [editing, setEditing] = useState<Company | 'new' | null>(null);

    return (
        <>
            <Head title="Companies" />
            <div className="flex flex-1 flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title="Companies"
                    description="Go Local, your suppliers and MNGP. Use them to filter projects by supplier."
                    actions={
                        <Button onClick={() => setEditing('new')}>
                            <Plus /> Add company
                        </Button>
                    }
                />
                {types.map((type) => {
                    const list = companies.filter(
                        (company) => company.type === type.value,
                    );

                    return (
                        <section
                            key={type.value}
                            className="space-y-2"
                            aria-label={type.label}
                        >
                            <h2 className="font-semibold">{type.label}</h2>
                            {list.length === 0 ? (
                                <p className="text-sm text-muted-foreground">
                                    None yet.
                                </p>
                            ) : (
                                <ul className="divide-y rounded-lg border">
                                    {list.map((company) => (
                                        <li
                                            key={company.id}
                                            className="flex items-center gap-3 px-4 py-2.5"
                                        >
                                            <Building2
                                                className="size-4 text-muted-foreground"
                                                aria-hidden
                                            />
                                            <div className="min-w-0 flex-1">
                                                <p className="font-medium">
                                                    {company.name}
                                                </p>
                                                <p className="text-xs text-muted-foreground">
                                                    {company.users_count}{' '}
                                                    {company.users_count === 1
                                                        ? 'person'
                                                        : 'people'}
                                                    {company.contact_email &&
                                                        `, ${company.contact_email}`}
                                                </p>
                                            </div>
                                            <Button
                                                variant="ghost"
                                                size="icon"
                                                onClick={() =>
                                                    setEditing(company)
                                                }
                                                aria-label={`Edit ${company.name}`}
                                            >
                                                <Pencil />
                                            </Button>
                                            {company.users_count === 0 && (
                                                <Button
                                                    variant="ghost"
                                                    size="icon"
                                                    onClick={() =>
                                                        window.confirm(
                                                            `Remove ${company.name}?`,
                                                        ) &&
                                                        router.delete(
                                                            admin.companies.destroy.url(
                                                                company.id,
                                                            ),
                                                            {
                                                                preserveScroll: true,
                                                            },
                                                        )
                                                    }
                                                    aria-label={`Remove ${company.name}`}
                                                >
                                                    <Trash2 />
                                                </Button>
                                            )}
                                        </li>
                                    ))}
                                </ul>
                            )}
                        </section>
                    );
                })}
            </div>
            {editing && (
                <CompanyDialog
                    key={editing === 'new' ? 'new' : editing.id}
                    company={editing === 'new' ? null : editing}
                    types={types}
                    onClose={() => setEditing(null)}
                />
            )}
        </>
    );
}

function CompanyDialog({
    company,
    types,
    onClose,
}: {
    company: Company | null;
    types: Option[];
    onClose: () => void;
}) {
    const form = useForm({
        name: company?.name ?? '',
        type: company?.type ?? 'supplier',
        contact_email: company?.contact_email ?? '',
    });

    const submit = (event: FormEvent) => {
        event.preventDefault();
        const options = { preserveScroll: true, onSuccess: onClose };

        if (company) {
            form.put(admin.companies.update.url(company.id), options);
        } else {
            form.post(admin.companies.store.url(), options);
        }
    };

    return (
        <Dialog open onOpenChange={(open) => !open && onClose()}>
            <DialogContent>
                <form onSubmit={submit} className="space-y-4">
                    <DialogHeader>
                        <DialogTitle>
                            {company ? `Edit ${company.name}` : 'Add a company'}
                        </DialogTitle>
                    </DialogHeader>
                    <div className="space-y-2">
                        <Label htmlFor="company-name">Name</Label>
                        <Input
                            id="company-name"
                            value={form.data.name}
                            onChange={(event) =>
                                form.setData('name', event.target.value)
                            }
                        />
                        <InputError message={form.errors.name} />
                    </div>
                    <div className="space-y-2">
                        <Label htmlFor="company-type">Type</Label>
                        <Select
                            value={form.data.type}
                            onValueChange={(value) =>
                                form.setData('type', value)
                            }
                        >
                            <SelectTrigger id="company-type" className="w-full">
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                {types.map((type) => (
                                    <SelectItem
                                        key={type.value}
                                        value={type.value}
                                    >
                                        {type.label}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                    </div>
                    <div className="space-y-2">
                        <Label htmlFor="company-email">
                            Contact email (optional)
                        </Label>
                        <Input
                            id="company-email"
                            type="email"
                            value={form.data.contact_email}
                            onChange={(event) =>
                                form.setData(
                                    'contact_email',
                                    event.target.value,
                                )
                            }
                        />
                        <InputError message={form.errors.contact_email} />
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
                            {company ? 'Save changes' : 'Add company'}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

Companies.layout = {
    breadcrumbs: [{ title: 'Companies', href: admin.companies.index() }],
};
