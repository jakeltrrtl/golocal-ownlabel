import { Head, router, useForm } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import type { FormEvent } from 'react';
import InputError from '@/components/input-error';
import {
    moveItem,
    ReorderButtons,
} from '@/components/ownlabel/reorder-buttons';
import { StageStrip } from '@/components/ownlabel/stage-strip';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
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
import { Switch } from '@/components/ui/switch';
import { Textarea } from '@/components/ui/textarea';
import { stageColor } from '@/lib/stage-colors';
import { cn } from '@/lib/utils';
import admin from '@/routes/admin';
import type { Option, Role, StageKind } from '@/types';

type EditableStage = {
    uid: string;
    id?: number;
    name: string;
    description: string;
    kind: StageKind;
    responsible_role: Role;
    requires_approval: boolean;
    target_days: string;
    color: string;
    projects_count?: number;
};

type Props = {
    journey: {
        id: number;
        name: string;
        description: string | null;
        is_default: boolean;
        stages: (Omit<EditableStage, 'uid' | 'target_days' | 'description'> & {
            id: number;
            description: string | null;
            target_days: number | null;
        })[];
    } | null;
    kinds: Option[];
    roles: Option[];
    colors: string[];
};

const kindHelp: Record<StageKind, string> = {
    standard: 'People review, comment and upload. Approving moves it on.',
    ai_design:
        'The AI drafts concepts when a project arrives. A concept must be approved to move on.',
    production:
        'Directors can ask the AI to draft the cutter guide and print spec.',
    complete:
        'Reaching this stage marks the project as launched. Must be last.',
};

let counter = 0;

export default function EditJourney({ journey, kinds, roles, colors }: Props) {
    const form = useForm({
        name: journey?.name ?? '',
        description: journey?.description ?? '',
        is_default: journey?.is_default ?? false,
        stages: (journey?.stages ?? []).map((stage) => ({
            ...stage,
            uid: `s-${stage.id}`,
            description: stage.description ?? '',
            target_days: stage.target_days ? String(stage.target_days) : '',
        })) as EditableStage[],
    });
    const errors = form.errors as Record<string, string>;

    const update = (index: number, changes: Partial<EditableStage>) =>
        form.setData(
            'stages',
            form.data.stages.map((stage, i) =>
                i === index ? { ...stage, ...changes } : stage,
            ),
        );

    const add = () =>
        form.setData('stages', [
            ...form.data.stages,
            {
                uid: `new-${++counter}`,
                name: '',
                description: '',
                kind: 'standard',
                responsible_role: 'supplier',
                requires_approval: true,
                target_days: '5',
                color: colors[form.data.stages.length % colors.length],
            },
        ]);

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.transform((data) => ({
            ...data,
            stages: data.stages.map(
                ({ uid: _uid, projects_count: _count, ...stage }) => ({
                    ...stage,
                    target_days:
                        stage.target_days === ''
                            ? null
                            : Number(stage.target_days),
                }),
            ),
        }));

        if (journey) {
            form.put(admin.journeys.update.url(journey.id), {
                preserveScroll: true,
            });
        } else {
            form.post(admin.journeys.store.url());
        }
    };

    return (
        <>
            <Head title={journey ? journey.name : 'New journey'} />
            <form
                onSubmit={submit}
                className="mx-auto flex w-full max-w-4xl flex-1 flex-col gap-8 p-4 md:p-6"
            >
                <div className="space-y-1">
                    <h1 className="text-2xl font-semibold tracking-tight">
                        {journey ? 'Edit journey' : 'New journey'}
                    </h1>
                    <p className="max-w-prose text-sm text-muted-foreground">
                        When a project enters a stage, the people responsible
                        are flagged and get an email. If nobody with that role
                        is assigned, directors are asked to assign someone.
                    </p>
                </div>

                <section className="grid gap-5">
                    <div className="space-y-2">
                        <Label htmlFor="journey-name">Journey name</Label>
                        <Input
                            id="journey-name"
                            value={form.data.name}
                            onChange={(event) =>
                                form.setData('name', event.target.value)
                            }
                        />
                        <InputError message={form.errors.name} />
                    </div>
                    <div className="space-y-2">
                        <Label htmlFor="journey-description">Description</Label>
                        <Textarea
                            id="journey-description"
                            value={form.data.description}
                            onChange={(event) =>
                                form.setData('description', event.target.value)
                            }
                        />
                    </div>
                    <label className="flex items-center gap-3 text-sm">
                        <Switch
                            checked={form.data.is_default}
                            onCheckedChange={(checked) =>
                                form.setData('is_default', checked)
                            }
                        />
                        Default journey for new projects
                    </label>
                </section>

                <section className="space-y-4" aria-labelledby="stages">
                    <div className="space-y-3 border-b pb-3">
                        <h2 id="stages" className="text-lg font-semibold">
                            Stages
                        </h2>
                        <StageStrip
                            stages={form.data.stages.map((stage, index) => ({
                                id: index + 1,
                                name: stage.name || `Stage ${index + 1}`,
                                color: stage.color,
                            }))}
                            currentId={null}
                            complete
                            labelled
                        />
                    </div>
                    <InputError message={errors.stages} />
                    <ol className="space-y-3">
                        {form.data.stages.map((stage, index) => (
                            <li key={stage.uid} className="rounded-lg border">
                                <div
                                    className={cn(
                                        'h-1.5 rounded-t-lg',
                                        stageColor(stage.color).swatch,
                                    )}
                                    aria-hidden
                                />
                                <div className="flex items-center gap-2 py-1.5 pr-1.5 pl-4">
                                    <span className="text-xs text-muted-foreground tabular-nums">
                                        Stage {index + 1}
                                    </span>
                                    {stage.projects_count ? (
                                        <Badge
                                            variant="secondary"
                                            className="font-normal"
                                        >
                                            {stage.projects_count === 1
                                                ? '1 project here now'
                                                : `${stage.projects_count} projects here now`}
                                        </Badge>
                                    ) : null}
                                    <div className="ml-auto">
                                        <ReorderButtons
                                            index={index}
                                            count={form.data.stages.length}
                                            label={stage.name || 'stage'}
                                            onMove={(from, to) =>
                                                form.setData(
                                                    'stages',
                                                    moveItem(
                                                        form.data.stages,
                                                        from,
                                                        to,
                                                    ),
                                                )
                                            }
                                            onRemove={() =>
                                                form.setData(
                                                    'stages',
                                                    form.data.stages.filter(
                                                        (_, i) => i !== index,
                                                    ),
                                                )
                                            }
                                        />
                                    </div>
                                </div>
                                <div className="grid gap-4 px-4 pb-4 sm:grid-cols-2">
                                    <div className="space-y-2">
                                        <Label htmlFor={`name-${stage.uid}`}>
                                            Name
                                        </Label>
                                        <Input
                                            id={`name-${stage.uid}`}
                                            value={stage.name}
                                            onChange={(event) =>
                                                update(index, {
                                                    name: event.target.value,
                                                })
                                            }
                                            placeholder="For example, Supplier introduction"
                                        />
                                        <InputError
                                            message={
                                                errors[`stages.${index}.name`]
                                            }
                                        />
                                    </div>
                                    <div className="space-y-2">
                                        <Label htmlFor={`kind-${stage.uid}`}>
                                            Type
                                        </Label>
                                        <Select
                                            value={stage.kind}
                                            onValueChange={(value) =>
                                                update(index, {
                                                    kind: value as StageKind,
                                                })
                                            }
                                        >
                                            <SelectTrigger
                                                id={`kind-${stage.uid}`}
                                                className="w-full"
                                            >
                                                <SelectValue />
                                            </SelectTrigger>
                                            <SelectContent>
                                                {kinds.map((kind) => (
                                                    <SelectItem
                                                        key={kind.value}
                                                        value={kind.value}
                                                    >
                                                        {kind.label}
                                                    </SelectItem>
                                                ))}
                                            </SelectContent>
                                        </Select>
                                        <p className="text-xs text-muted-foreground">
                                            {kindHelp[stage.kind]}
                                        </p>
                                        <InputError
                                            message={
                                                errors[`stages.${index}.kind`]
                                            }
                                        />
                                    </div>
                                    <div className="space-y-2 sm:col-span-2">
                                        <Label
                                            htmlFor={`description-${stage.uid}`}
                                        >
                                            What happens at this stage
                                        </Label>
                                        <Textarea
                                            id={`description-${stage.uid}`}
                                            value={stage.description}
                                            onChange={(event) =>
                                                update(index, {
                                                    description:
                                                        event.target.value,
                                                })
                                            }
                                            className="min-h-14"
                                        />
                                    </div>
                                    <div className="space-y-2">
                                        <Label htmlFor={`role-${stage.uid}`}>
                                            Who’s responsible
                                        </Label>
                                        <Select
                                            value={stage.responsible_role}
                                            onValueChange={(value) =>
                                                update(index, {
                                                    responsible_role:
                                                        value as Role,
                                                })
                                            }
                                        >
                                            <SelectTrigger
                                                id={`role-${stage.uid}`}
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
                                                        {role.value ===
                                                        'director'
                                                            ? 'Go Local directors'
                                                            : `The assigned ${role.label}`}
                                                    </SelectItem>
                                                ))}
                                            </SelectContent>
                                        </Select>
                                    </div>
                                    <div className="space-y-2">
                                        <Label htmlFor={`days-${stage.uid}`}>
                                            Target days
                                        </Label>
                                        <Input
                                            id={`days-${stage.uid}`}
                                            type="number"
                                            min={1}
                                            max={365}
                                            value={stage.target_days}
                                            onChange={(event) =>
                                                update(index, {
                                                    target_days:
                                                        event.target.value,
                                                })
                                            }
                                            className="max-w-32"
                                            placeholder="None"
                                        />
                                        <InputError
                                            message={
                                                errors[
                                                    `stages.${index}.target_days`
                                                ]
                                            }
                                        />
                                    </div>
                                    <label className="flex items-center gap-3 text-sm">
                                        <Switch
                                            checked={stage.requires_approval}
                                            onCheckedChange={(checked) =>
                                                update(index, {
                                                    requires_approval: checked,
                                                })
                                            }
                                        />
                                        <span>
                                            A director approves it
                                            <span className="block text-xs text-muted-foreground">
                                                Otherwise the responsible person
                                                can move it on
                                            </span>
                                        </span>
                                    </label>
                                    <fieldset className="space-y-2">
                                        <legend className="text-sm font-medium">
                                            Colour
                                        </legend>
                                        <div className="flex flex-wrap gap-1.5">
                                            {colors.map((color) => (
                                                <label
                                                    key={color}
                                                    className="cursor-pointer"
                                                >
                                                    <input
                                                        type="radio"
                                                        name={`color-${stage.uid}`}
                                                        value={color}
                                                        checked={
                                                            stage.color ===
                                                            color
                                                        }
                                                        onChange={() =>
                                                            update(index, {
                                                                color,
                                                            })
                                                        }
                                                        className="peer sr-only"
                                                    />
                                                    <span
                                                        className={cn(
                                                            'block size-6 rounded-[3px] ring-offset-2 ring-offset-background peer-checked:ring-2 peer-checked:ring-foreground peer-focus-visible:ring-2 peer-focus-visible:ring-ring',
                                                            stageColor(color)
                                                                .swatch,
                                                        )}
                                                    />
                                                    <span className="sr-only">
                                                        {color}
                                                    </span>
                                                </label>
                                            ))}
                                        </div>
                                    </fieldset>
                                </div>
                            </li>
                        ))}
                    </ol>
                    <Button type="button" variant="outline" onClick={add}>
                        <Plus /> Add a stage
                    </Button>
                </section>

                <div className="sticky bottom-0 -mx-4 flex items-center justify-between gap-3 border-t bg-background/95 px-4 py-4 backdrop-blur md:-mx-6 md:px-6">
                    {journey ? (
                        <Button
                            type="button"
                            variant="ghost"
                            className="text-destructive"
                            onClick={() =>
                                window.confirm('Delete this journey?') &&
                                router.delete(
                                    admin.journeys.destroy.url(journey.id),
                                )
                            }
                        >
                            Delete journey
                        </Button>
                    ) : (
                        <span />
                    )}
                    <div className="flex items-center gap-3">
                        <InputError message={errors.journey} />
                        <Button type="submit" disabled={form.processing}>
                            {form.processing && <Spinner />}{' '}
                            {journey ? 'Save journey' : 'Create journey'}
                        </Button>
                    </div>
                </div>
            </form>
        </>
    );
}

EditJourney.layout = (props: Props) => ({
    breadcrumbs: [
        { title: 'Journeys', href: admin.journeys.index() },
        props.journey
            ? {
                  title: props.journey.name,
                  href: admin.journeys.edit(props.journey.id),
              }
            : { title: 'New journey', href: admin.journeys.create() },
    ],
});
