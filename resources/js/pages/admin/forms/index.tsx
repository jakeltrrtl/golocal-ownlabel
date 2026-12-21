import { Head, Link } from '@inertiajs/react';
import { FileText, Plus } from 'lucide-react';
import { EmptyState } from '@/components/ownlabel/empty-state';
import { PageHeader } from '@/components/ownlabel/page-header';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { fromNow } from '@/lib/format';
import admin from '@/routes/admin';

type Props = {
    forms: {
        id: number;
        name: string;
        description: string | null;
        is_default: boolean;
        is_active: boolean;
        fields_count: number;
        projects_count: number;
        updated_at: string | null;
    }[];
};

export default function BriefForms({ forms }: Props) {
    return (
        <>
            <Head title="Brief forms" />
            <div className="flex flex-1 flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title="Brief forms"
                    description="The questions people answer to start a project. The AI reads every answer except the ones you mark directors-only."
                    actions={
                        <Button asChild>
                            <Link href={admin.forms.create()}>
                                <Plus /> New form
                            </Link>
                        </Button>
                    }
                />
                {forms.length === 0 ? (
                    <EmptyState
                        icon={FileText}
                        title="No brief forms yet"
                        action={
                            <Button asChild>
                                <Link href={admin.forms.create()}>
                                    Create a form
                                </Link>
                            </Button>
                        }
                    />
                ) : (
                    <ul className="divide-y rounded-lg border">
                        {forms.map((form) => (
                            <li key={form.id}>
                                <Link
                                    href={admin.forms.edit(form.id)}
                                    className="flex flex-col gap-1 px-4 py-3 hover:bg-muted/50 sm:flex-row sm:items-center sm:gap-4"
                                >
                                    <div className="min-w-0 flex-1">
                                        <p className="flex flex-wrap items-center gap-2 font-medium">
                                            {form.name}
                                            {form.is_default && (
                                                <Badge>Default</Badge>
                                            )}
                                            {!form.is_active && (
                                                <Badge variant="outline">
                                                    Switched off
                                                </Badge>
                                            )}
                                        </p>
                                        {form.description && (
                                            <p className="truncate text-sm text-muted-foreground">
                                                {form.description}
                                            </p>
                                        )}
                                    </div>
                                    <p className="shrink-0 text-sm text-muted-foreground tabular-nums">
                                        {form.fields_count} questions,{' '}
                                        {form.projects_count} projects, edited{' '}
                                        {fromNow(form.updated_at)}
                                    </p>
                                </Link>
                            </li>
                        ))}
                    </ul>
                )}
            </div>
        </>
    );
}

BriefForms.layout = {
    breadcrumbs: [{ title: 'Brief forms', href: admin.forms.index() }],
};
