import { Head, Link, router } from '@inertiajs/react';
import { CalendarRange, FolderSearch, Plus, Search, X } from 'lucide-react';
import { useMemo, useRef, useState } from 'react';
import { AvatarStack } from '@/components/ownlabel/avatar-stack';
import { EmptyState } from '@/components/ownlabel/empty-state';
import { PageHeader } from '@/components/ownlabel/page-header';
import { Pagination } from '@/components/ownlabel/pagination';
import { StageBadge } from '@/components/ownlabel/stage-badge';
import { StageStrip } from '@/components/ownlabel/stage-strip';
import { StatusBadge } from '@/components/ownlabel/status-badge';
import { OverdueFlag, WaitingFlag } from '@/components/ownlabel/waiting-flag';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Popover,
    PopoverContent,
    PopoverTrigger,
} from '@/components/ui/popover';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Switch } from '@/components/ui/switch';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { formatDate, fromNow } from '@/lib/format';
import projects from '@/routes/projects';
import type { Option, Paginated, ProjectRow, UserSummary } from '@/types';

type Filters = {
    q?: string;
    status?: string;
    journey?: string;
    stage?: string;
    company?: string;
    assignee?: string;
    created_from?: string;
    created_to?: string;
    target_from?: string;
    target_to?: string;
    waiting?: string | boolean;
    overdue?: string | boolean;
    sort?: string;
    direction?: string;
};

type Props = {
    projects: Paginated<ProjectRow>;
    filters: Filters;
    options: {
        statuses: Option[];
        journeys: {
            id: number;
            name: string;
            stages: { id: number; name: string; color: string | null }[];
        }[];
        companies: { id: number; name: string; type: string }[];
        people: UserSummary[];
    };
};

const ALL = 'all';

const sorts: Option[] = [
    { value: 'updated', label: 'Recently updated' },
    { value: 'created', label: 'Newest first' },
    { value: 'target', label: 'Target launch date' },
    { value: 'name', label: 'Name' },
    { value: 'reference', label: 'Reference' },
];

function isOn(value: unknown): boolean {
    return value === true || value === '1' || value === 1 || value === 'true';
}

export default function ProjectsIndex({
    projects: page,
    filters,
    options,
}: Props) {
    const [search, setSearch] = useState(filters.q ?? '');
    const searchTimer = useRef<ReturnType<typeof setTimeout> | null>(null);

    const apply = (changes: Partial<Filters>) => {
        const next: Record<string, string | number | boolean> = {};

        Object.entries({ ...filters, ...changes }).forEach(([key, value]) => {
            if (
                value !== undefined &&
                value !== null &&
                value !== '' &&
                value !== false &&
                (value !== ALL || key === 'status')
            ) {
                next[key] = value === true ? 1 : value;
            }
        });

        router.get(projects.index.url(), next, {
            preserveState: true,
            preserveScroll: true,
            replace: true,
        });
    };

    const onSearch = (value: string) => {
        setSearch(value);

        if (searchTimer.current) {
            clearTimeout(searchTimer.current);
        }

        searchTimer.current = setTimeout(() => apply({ q: value }), 300);
    };

    const stagesById = useMemo(() => {
        const map = new Map<
            number,
            { id: number; name: string; color: string | null }[]
        >();
        options.journeys.forEach((journey) =>
            map.set(journey.id, journey.stages),
        );

        return map;
    }, [options.journeys]);

    const stageOptions = filters.journey
        ? (stagesById.get(Number(filters.journey)) ?? [])
        : options.journeys.flatMap((journey) => journey.stages);

    const dateCount = [
        filters.created_from,
        filters.created_to,
        filters.target_from,
        filters.target_to,
    ].filter(Boolean).length;
    const hasFilters =
        Object.keys(filters).some(
            (key) => !['status', 'sort', 'direction'].includes(key),
        ) || filters.status !== 'active';

    return (
        <>
            <Head title="Projects" />
            <div className="flex flex-1 flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title="Projects"
                    description="Every project you can see. Filter by status, stage, supplier, people and dates."
                    actions={
                        <Button asChild>
                            <Link href={projects.create()}>
                                <Plus /> New project
                            </Link>
                        </Button>
                    }
                />

                <div className="flex flex-col gap-3">
                    <div className="flex flex-wrap items-center gap-2">
                        <div className="relative w-full sm:w-72">
                            <Search
                                className="pointer-events-none absolute top-1/2 left-2.5 size-4 -translate-y-1/2 text-muted-foreground"
                                aria-hidden
                            />
                            <Input
                                value={search}
                                onChange={(event) =>
                                    onSearch(event.target.value)
                                }
                                placeholder="Search name, reference or person"
                                className="pl-8"
                                aria-label="Search projects"
                            />
                        </div>

                        <FilterSelect
                            label="Status"
                            value={filters.status ?? 'active'}
                            onChange={(value) => apply({ status: value })}
                            options={[
                                ...options.statuses,
                                { value: ALL, label: 'Any status' },
                            ]}
                        />
                        <FilterSelect
                            label="Stage"
                            value={filters.stage ?? ALL}
                            onChange={(value) => apply({ stage: value })}
                            options={[
                                { value: ALL, label: 'Any stage' },
                                ...stageOptions.map((stage) => ({
                                    value: String(stage.id),
                                    label: stage.name,
                                })),
                            ]}
                        />
                        {options.companies.length > 0 && (
                            <FilterSelect
                                label="Supplier"
                                value={filters.company ?? ALL}
                                onChange={(value) => apply({ company: value })}
                                options={[
                                    {
                                        value: ALL,
                                        label: 'Any supplier or MNGP',
                                    },
                                    ...options.companies.map((company) => ({
                                        value: String(company.id),
                                        label: company.name,
                                    })),
                                ]}
                            />
                        )}
                        <FilterSelect
                            label="Person"
                            value={filters.assignee ?? ALL}
                            onChange={(value) => apply({ assignee: value })}
                            options={[
                                { value: ALL, label: 'Anyone assigned' },
                                ...options.people.map((person) => ({
                                    value: String(person.id),
                                    label: person.name,
                                })),
                            ]}
                        />

                        <Popover>
                            <PopoverTrigger asChild>
                                <Button variant="outline">
                                    <CalendarRange />
                                    Dates{dateCount > 0 && ` (${dateCount})`}
                                </Button>
                            </PopoverTrigger>
                            <PopoverContent
                                align="start"
                                className="w-80 space-y-4"
                            >
                                <DateRange
                                    legend="Created"
                                    from={filters.created_from}
                                    to={filters.created_to}
                                    onChange={(from, to) =>
                                        apply({
                                            created_from: from,
                                            created_to: to,
                                        })
                                    }
                                />
                                <DateRange
                                    legend="Target launch"
                                    from={filters.target_from}
                                    to={filters.target_to}
                                    onChange={(from, to) =>
                                        apply({
                                            target_from: from,
                                            target_to: to,
                                        })
                                    }
                                />
                            </PopoverContent>
                        </Popover>

                        <label className="flex items-center gap-2 rounded-md px-2 text-sm">
                            <Switch
                                checked={isOn(filters.waiting)}
                                onCheckedChange={(checked) =>
                                    apply({ waiting: checked })
                                }
                            />
                            Waiting on me
                        </label>
                        <label className="flex items-center gap-2 rounded-md px-2 text-sm">
                            <Switch
                                checked={isOn(filters.overdue)}
                                onCheckedChange={(checked) =>
                                    apply({ overdue: checked })
                                }
                            />
                            Overdue
                        </label>

                        {hasFilters && (
                            <Button
                                variant="ghost"
                                onClick={() => {
                                    setSearch('');
                                    router.get(
                                        projects.index.url(),
                                        {},
                                        { preserveState: false, replace: true },
                                    );
                                }}
                            >
                                <X /> Clear
                            </Button>
                        )}

                        <div className="ml-auto">
                            <FilterSelect
                                label="Sort"
                                value={filters.sort ?? 'updated'}
                                onChange={(value) =>
                                    apply({ sort: value, direction: undefined })
                                }
                                options={sorts}
                            />
                        </div>
                    </div>
                </div>

                {page.data.length === 0 ? (
                    <EmptyState
                        icon={FolderSearch}
                        title="No projects match these filters"
                        action={
                            hasFilters ? (
                                <Button
                                    variant="outline"
                                    onClick={() =>
                                        router.get(projects.index.url())
                                    }
                                >
                                    Clear filters
                                </Button>
                            ) : (
                                <Button asChild>
                                    <Link href={projects.create()}>
                                        Start a project
                                    </Link>
                                </Button>
                            )
                        }
                    >
                        Try a different stage or date range, or search by a
                        supplier’s name.
                    </EmptyState>
                ) : (
                    <div className="rounded-lg border">
                        <Table>
                            <TableHeader>
                                <TableRow className="hover:bg-transparent">
                                    <TableHead className="pl-4">
                                        Project
                                    </TableHead>
                                    <TableHead>Stage</TableHead>
                                    <TableHead>Team</TableHead>
                                    <TableHead>Waiting on</TableHead>
                                    <TableHead>Target launch</TableHead>
                                    <TableHead className="pr-4 text-right">
                                        Updated
                                    </TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {page.data.map((project) => (
                                    <TableRow
                                        key={project.id}
                                        className="cursor-pointer"
                                        onClick={() =>
                                            router.visit(
                                                projects.show(project.id),
                                            )
                                        }
                                    >
                                        <TableCell className="max-w-80 py-3 pl-4">
                                            <div className="flex items-center gap-3">
                                                <Thumb
                                                    src={project.thumbnail}
                                                />
                                                <div className="min-w-0">
                                                    <Link
                                                        href={projects.show(
                                                            project.id,
                                                        )}
                                                        className="block truncate font-medium hover:underline"
                                                        onClick={(event) =>
                                                            event.stopPropagation()
                                                        }
                                                    >
                                                        {project.name}
                                                    </Link>
                                                    <span className="text-xs text-muted-foreground tabular-nums">
                                                        {project.reference}
                                                    </span>
                                                </div>
                                            </div>
                                        </TableCell>
                                        <TableCell className="min-w-44">
                                            <div className="space-y-1.5">
                                                <div className="flex flex-wrap items-center gap-1.5">
                                                    {project.stage ? (
                                                        <StageBadge
                                                            name={
                                                                project.stage
                                                                    .name
                                                            }
                                                            color={
                                                                project.stage
                                                                    .color
                                                            }
                                                        />
                                                    ) : (
                                                        '—'
                                                    )}
                                                    {project.status !==
                                                        'active' && (
                                                        <StatusBadge
                                                            status={
                                                                project.status
                                                            }
                                                            label={
                                                                project.status_label
                                                            }
                                                        />
                                                    )}
                                                </div>
                                                {project.journey_id && (
                                                    <StageStrip
                                                        stages={
                                                            stagesById.get(
                                                                project.journey_id,
                                                            ) ?? []
                                                        }
                                                        currentId={
                                                            project.stage?.id
                                                        }
                                                        complete={
                                                            project.status ===
                                                            'completed'
                                                        }
                                                        className="max-w-44"
                                                    />
                                                )}
                                            </div>
                                        </TableCell>
                                        <TableCell>
                                            <AvatarStack
                                                people={project.members}
                                            />
                                        </TableCell>
                                        <TableCell className="max-w-56">
                                            <div className="flex flex-wrap items-center gap-1.5">
                                                {project.waiting_on_me && (
                                                    <WaitingFlag />
                                                )}
                                                {project.overdue && (
                                                    <OverdueFlag />
                                                )}
                                                <span className="truncate text-sm text-muted-foreground">
                                                    {project.waiting_on.length >
                                                    0
                                                        ? project.waiting_on.join(
                                                              ', ',
                                                          )
                                                        : 'Nobody'}
                                                </span>
                                            </div>
                                        </TableCell>
                                        <TableCell className="text-sm tabular-nums">
                                            {formatDate(project.target_date)}
                                        </TableCell>
                                        <TableCell className="pr-4 text-right text-sm text-muted-foreground">
                                            {fromNow(project.updated_at)}
                                        </TableCell>
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    </div>
                )}

                <Pagination page={page} />
            </div>
        </>
    );
}

function Thumb({ src }: { src: string | null }) {
    return (
        <span className="flex size-10 shrink-0 items-center justify-center overflow-hidden rounded-md border bg-muted">
            {src ? (
                <img
                    src={src}
                    alt=""
                    className="size-full object-contain"
                    loading="lazy"
                />
            ) : null}
        </span>
    );
}

function FilterSelect({
    label,
    value,
    onChange,
    options,
}: {
    label: string;
    value: string;
    onChange: (value: string) => void;
    options: Option[];
}) {
    return (
        <Select value={value} onValueChange={onChange}>
            <SelectTrigger aria-label={label} className="w-auto min-w-36">
                <SelectValue />
            </SelectTrigger>
            <SelectContent>
                {options.map((option) => (
                    <SelectItem key={option.value} value={option.value}>
                        {option.label}
                    </SelectItem>
                ))}
            </SelectContent>
        </Select>
    );
}

function DateRange({
    legend,
    from,
    to,
    onChange,
}: {
    legend: string;
    from?: string;
    to?: string;
    onChange: (from?: string, to?: string) => void;
}) {
    const id = legend.toLowerCase().replace(/\s+/g, '-');

    return (
        <fieldset className="space-y-2">
            <legend className="text-sm font-medium">{legend}</legend>
            <div className="grid grid-cols-2 gap-2">
                <div className="space-y-1">
                    <Label
                        htmlFor={`${id}-from`}
                        className="text-xs text-muted-foreground"
                    >
                        From
                    </Label>
                    <Input
                        id={`${id}-from`}
                        type="date"
                        value={from ?? ''}
                        onChange={(event) =>
                            onChange(event.target.value || undefined, to)
                        }
                    />
                </div>
                <div className="space-y-1">
                    <Label
                        htmlFor={`${id}-to`}
                        className="text-xs text-muted-foreground"
                    >
                        To
                    </Label>
                    <Input
                        id={`${id}-to`}
                        type="date"
                        value={to ?? ''}
                        onChange={(event) =>
                            onChange(from, event.target.value || undefined)
                        }
                    />
                </div>
            </div>
        </fieldset>
    );
}

ProjectsIndex.layout = {
    breadcrumbs: [{ title: 'Projects', href: projects.index() }],
};
