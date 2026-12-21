import { Head, Link, router, useForm } from '@inertiajs/react';
import { FileText, Lock, Sparkles } from 'lucide-react';
import type { FormEvent } from 'react';
import InputError from '@/components/input-error';
import { BriefFieldInput } from '@/components/ownlabel/brief-field-input';
import { EmptyState } from '@/components/ownlabel/empty-state';
import { PeoplePicker } from '@/components/ownlabel/people-picker';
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
import admin from '@/routes/admin';
import projects from '@/routes/projects';
import type { BriefField, ClaimAsset, UserSummary } from '@/types';

type Props = {
    forms: { id: number; name: string }[];
    form: {
        id: number;
        name: string;
        description: string | null;
        fields: BriefField[];
    } | null;
    claimAssets: ClaimAsset[];
    journeys: {
        id: number;
        name: string;
        is_default: boolean;
        stages_count: number;
    }[];
    people: UserSummary[];
};

type BriefValue =
    | string
    | number
    | boolean
    | string[]
    | number[]
    | null
    | undefined;

type FormData = {
    form_id: number | null;
    name: string;
    target_date: string;
    journey_id: string;
    members: number[];
    brief: Record<string, BriefValue>;
    files: Record<string, File[]>;
};

export default function CreateProject({
    forms,
    form,
    claimAssets,
    journeys,
    people,
}: Props) {
    const isDirector = journeys.length > 0;
    const defaultJourney =
        journeys.find((journey) => journey.is_default) ?? journeys[0];

    const { data, setData, post, processing, errors, transform } =
        useForm<FormData>({
            form_id: form?.id ?? null,
            name: '',
            target_date: '',
            journey_id: defaultJourney ? String(defaultJourney.id) : '',
            members: [],
            brief: Object.fromEntries(
                (form?.fields ?? []).map((field) => [
                    field.key,
                    field.type === 'multiselect' || field.type === 'claims'
                        ? []
                        : field.type === 'boolean'
                          ? false
                          : '',
                ]),
            ),
            files: {},
        });

    transform((values) => {
        const payload: Record<string, unknown> = { ...values };

        if (!isDirector) {
            delete payload.journey_id;
            delete payload.members;
        }

        return payload;
    });

    if (!form) {
        return (
            <div className="p-4 md:p-6">
                <Head title="New project" />
                <EmptyState
                    icon={FileText}
                    title="There’s no brief form yet"
                    action={
                        isDirector ? (
                            <Button asChild>
                                <Link href={admin.forms.create()}>
                                    Create a brief form
                                </Link>
                            </Button>
                        ) : undefined
                    }
                >
                    {isDirector
                        ? 'Create the form people fill in to start a project.'
                        : 'Ask a Go Local director to set up the project brief form.'}
                </EmptyState>
            </div>
        );
    }

    const errorFor = (key: string): string | undefined => {
        const all = errors as Record<string, string>;

        return (
            all[key] ??
            Object.entries(all).find(([name]) =>
                name.startsWith(`${key}.`),
            )?.[1]
        );
    };

    const shared = form.fields.filter((field) => !field.director_only);
    const privateFields = form.fields.filter((field) => field.director_only);

    const submit = (event: FormEvent) => {
        event.preventDefault();
        post(projects.store.url(), { preserveScroll: true });
    };

    const renderField = (field: BriefField) => (
        <BriefFieldInput
            key={field.key}
            field={field}
            value={data.brief[field.key]}
            files={data.files[field.key]}
            onChange={(value) =>
                setData('brief', { ...data.brief, [field.key]: value })
            }
            onFilesChange={(files) =>
                setData('files', { ...data.files, [field.key]: files })
            }
            error={
                field.type === 'files'
                    ? errorFor(`files.${field.key}`)
                    : errorFor(`brief.${field.key}`)
            }
            claimAssets={claimAssets}
        />
    );

    return (
        <>
            <Head title="New project" />
            <form
                onSubmit={submit}
                className="mx-auto flex w-full max-w-3xl flex-1 flex-col gap-10 p-4 md:p-6"
            >
                <div className="space-y-2">
                    <h1 className="text-2xl font-semibold tracking-tight">
                        Start a new own-label product
                    </h1>
                    <p className="max-w-prose text-sm text-muted-foreground">
                        {form.description ??
                            'Tell us what you want to make. When you submit, the AI reads the brief and your example products and drafts design concepts.'}
                    </p>
                    {forms.length > 1 && (
                        <div className="flex items-center gap-2 pt-2">
                            <Label htmlFor="form-choice" className="shrink-0">
                                Brief form
                            </Label>
                            <Select
                                value={String(form.id)}
                                onValueChange={(value) =>
                                    router.get(
                                        projects.create.url({
                                            query: { form: value },
                                        }),
                                    )
                                }
                            >
                                <SelectTrigger
                                    id="form-choice"
                                    className="w-auto min-w-60"
                                >
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    {forms.map((item) => (
                                        <SelectItem
                                            key={item.id}
                                            value={String(item.id)}
                                        >
                                            {item.name}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        </div>
                    )}
                </div>

                <section
                    className="space-y-6"
                    aria-labelledby="project-heading"
                >
                    <h2
                        id="project-heading"
                        className="border-b pb-2 text-lg font-semibold"
                    >
                        The project
                    </h2>
                    <div className="space-y-2">
                        <Label htmlFor="name">Project name (required)</Label>
                        <Input
                            id="name"
                            value={data.name}
                            onChange={(event) =>
                                setData('name', event.target.value)
                            }
                            placeholder="For example, Tropical Energy Drink 500ml"
                            aria-invalid={Boolean(errors.name)}
                        />
                        <InputError message={errors.name} />
                    </div>
                    <div className="space-y-2">
                        <Label htmlFor="target_date">Target launch date</Label>
                        <Input
                            id="target_date"
                            type="date"
                            value={data.target_date}
                            onChange={(event) =>
                                setData('target_date', event.target.value)
                            }
                            className="max-w-56"
                        />
                        <InputError message={errors.target_date} />
                    </div>
                </section>

                <section className="space-y-6" aria-labelledby="brief-heading">
                    <h2
                        id="brief-heading"
                        className="border-b pb-2 text-lg font-semibold"
                    >
                        The brief
                    </h2>
                    {shared.map(renderField)}
                </section>

                {privateFields.length > 0 && (
                    <section
                        className="space-y-6 rounded-lg border border-dashed p-5"
                        aria-labelledby="private-heading"
                    >
                        <div className="space-y-1">
                            <h2
                                id="private-heading"
                                className="flex items-center gap-2 text-lg font-semibold"
                            >
                                <Lock className="size-4" aria-hidden /> For
                                directors only
                            </h2>
                            <p className="text-sm text-muted-foreground">
                                Suppliers and MNGP never see these, and they
                                aren’t sent to the AI.
                            </p>
                        </div>
                        {privateFields.map(renderField)}
                    </section>
                )}

                {isDirector && (
                    <section
                        className="space-y-6"
                        aria-labelledby="team-heading"
                    >
                        <h2
                            id="team-heading"
                            className="border-b pb-2 text-lg font-semibold"
                        >
                            Journey and team
                        </h2>
                        <div className="space-y-2">
                            <Label htmlFor="journey">Project journey</Label>
                            <Select
                                value={data.journey_id}
                                onValueChange={(value) =>
                                    setData('journey_id', value)
                                }
                            >
                                <SelectTrigger
                                    id="journey"
                                    className="w-full sm:max-w-96"
                                >
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    {journeys.map((journey) => (
                                        <SelectItem
                                            key={journey.id}
                                            value={String(journey.id)}
                                        >
                                            {journey.name} (
                                            {journey.stages_count} stages)
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                            <InputError message={errors.journey_id} />
                        </div>
                        <div className="space-y-2">
                            <Label htmlFor="members">Assign people</Label>
                            <p className="text-sm text-muted-foreground">
                                Suppliers and MNGP only see projects they’re
                                assigned to. You can add people later.
                            </p>
                            <PeoplePicker
                                id="members"
                                people={people}
                                value={data.members}
                                onChange={(value) => setData('members', value)}
                            />
                            <InputError message={errorFor('members')} />
                        </div>
                    </section>
                )}

                <div className="sticky bottom-0 -mx-4 flex items-center justify-between gap-4 border-t bg-background/95 px-4 py-4 backdrop-blur md:-mx-6 md:px-6">
                    <p className="hidden text-sm text-muted-foreground sm:block">
                        The AI starts on design concepts as soon as you submit.
                    </p>
                    <Button type="submit" disabled={processing} size="lg">
                        {processing ? <Spinner /> : <Sparkles />}
                        Start project
                    </Button>
                </div>
            </form>
        </>
    );
}

CreateProject.layout = {
    breadcrumbs: [
        { title: 'Projects', href: projects.index() },
        { title: 'New project', href: projects.create() },
    ],
};
