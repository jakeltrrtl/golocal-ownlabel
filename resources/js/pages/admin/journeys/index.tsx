import { Head, Link } from '@inertiajs/react';
import { Plus, Route as RouteIcon } from 'lucide-react';
import { EmptyState } from '@/components/ownlabel/empty-state';
import { PageHeader } from '@/components/ownlabel/page-header';
import { StageStrip } from '@/components/ownlabel/stage-strip';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import admin from '@/routes/admin';
import type { Stage } from '@/types';

type Props = {
    journeys: {
        id: number;
        name: string;
        description: string | null;
        is_default: boolean;
        projects_count: number;
        stages: Stage[];
    }[];
};

export default function Journeys({ journeys }: Props) {
    return (
        <>
            <Head title="Journeys" />
            <div className="flex flex-1 flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title="Project journeys"
                    description="The stages a project moves through, who is responsible at each one and how long it should take. Each stage is a column on the board."
                    actions={
                        <Button asChild>
                            <Link href={admin.journeys.create()}>
                                <Plus /> New journey
                            </Link>
                        </Button>
                    }
                />
                {journeys.length === 0 ? (
                    <EmptyState icon={RouteIcon} title="No journeys yet" />
                ) : (
                    <ul className="space-y-3">
                        {journeys.map((journey) => (
                            <li key={journey.id}>
                                <Link
                                    href={admin.journeys.edit(journey.id)}
                                    className="block space-y-4 rounded-lg border px-4 py-4 hover:bg-muted/40"
                                >
                                    <div className="flex flex-wrap items-baseline justify-between gap-2">
                                        <p className="flex items-center gap-2 font-medium">
                                            {journey.name}
                                            {journey.is_default && (
                                                <Badge>Default</Badge>
                                            )}
                                        </p>
                                        <p className="text-sm text-muted-foreground tabular-nums">
                                            {journey.stages.length} stages,{' '}
                                            {journey.projects_count} projects
                                        </p>
                                    </div>
                                    <StageStrip
                                        stages={journey.stages}
                                        currentId={null}
                                        complete
                                        labelled
                                    />
                                </Link>
                            </li>
                        ))}
                    </ul>
                )}
            </div>
        </>
    );
}

Journeys.layout = {
    breadcrumbs: [{ title: 'Journeys', href: admin.journeys.index() }],
};
