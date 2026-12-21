import { Head, router, useForm } from '@inertiajs/react';
import { ChevronDown, Lock, Plus } from 'lucide-react';
import type { FormEvent } from 'react';
import { useState } from 'react';
import InputError from '@/components/input-error';
import {
    moveItem,
    ReorderButtons,
} from '@/components/ownlabel/reorder-buttons';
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
import { cn } from '@/lib/utils';
import admin from '@/routes/admin';
import type { BriefField, FieldType, Option } from '@/types';

type EditableField = BriefField & { uid: string };

type Props = {
    form: {
        id: number;
        name: string;
        description: string | null;
        is_default: boolean;
        is_active: boolean;
        projects_count: number;
        fields: BriefField[];
    } | null;
    fieldTypes: Option[];
    mediaCategories: Option[];
};

let counter = 0;
const uid = () => `new-${++counter}`;

export default function EditBriefForm({
    form: existing,
    fieldTypes,
    mediaCategories,
}: Props) {
    const form = useForm({
        name: existing?.name ?? '',
        description: existing?.description ?? '',
        is_default: existing?.is_default ?? false,
        is_active: existing?.is_active ?? true,
        fields: (existing?.fields ?? []).map((field) => ({
            ...field,
            uid: `f-${field.id}`,
        })) as EditableField[],
    });
    const [open, setOpen] = useState<string | null>(null);
    const errors = form.errors as Record<string, string>;

    const update = (index: number, changes: Partial<EditableField>) =>
        form.setData(
            'fields',
            form.data.fields.map((field, i) =>
                i === index ? { ...field, ...changes } : field,
            ),
        );

    const add = () => {
        const field: EditableField = {
            uid: uid(),
            key: '',
            label: '',
            type: 'text',
            help_text: '',
            options: [],
            media_category: null,
            required: false,
            director_only: false,
        };
        form.setData('fields', [...form.data.fields, field]);
        setOpen(field.uid);
    };

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.transform((data) => ({
            ...data,
            fields: data.fields.map(({ uid: _uid, ...field }) => ({
                ...field,
                key: field.key || null,
            })),
        }));

        if (existing) {
            form.put(admin.forms.update.url(existing.id), {
                preserveScroll: true,
            });
        } else {
            form.post(admin.forms.store.url());
        }
    };

    const destroy = () => {
        if (
            existing &&
            window.confirm(
                existing.projects_count > 0
                    ? 'Projects use this form, so it will be switched off instead. Continue?'
                    : 'Delete this form?',
            )
        ) {
            router.delete(admin.forms.destroy.url(existing.id));
        }
    };

    return (
        <>
            <Head title={existing ? existing.name : 'New brief form'} />
            <form
                onSubmit={submit}
                className="mx-auto flex w-full max-w-4xl flex-1 flex-col gap-8 p-4 md:p-6"
            >
                <div className="space-y-1">
                    <h1 className="text-2xl font-semibold tracking-tight">
                        {existing ? 'Edit brief form' : 'New brief form'}
                    </h1>
                    <p className="max-w-prose text-sm text-muted-foreground">
                        Changes apply to new projects. Existing projects keep
                        the questions they were started with, but a question you
                        make directors-only is hidden on every project.
                    </p>
                </div>

                <section className="grid gap-5 sm:grid-cols-2">
                    <div className="space-y-2 sm:col-span-2">
                        <Label htmlFor="form-name">Form name</Label>
                        <Input
                            id="form-name"
                            value={form.data.name}
                            onChange={(event) =>
                                form.setData('name', event.target.value)
                            }
                        />
                        <InputError message={form.errors.name} />
                    </div>
                    <div className="space-y-2 sm:col-span-2">
                        <Label htmlFor="form-description">
                            Introduction shown at the top of the form
                        </Label>
                        <Textarea
                            id="form-description"
                            value={form.data.description}
                            onChange={(event) =>
                                form.setData('description', event.target.value)
                            }
                        />
                    </div>
                    <label className="flex items-center gap-3 text-sm">
                        <Switch
                            checked={form.data.is_active}
                            onCheckedChange={(checked) =>
                                form.setData('is_active', checked)
                            }
                        />
                        People can use this form
                    </label>
                    <label className="flex items-center gap-3 text-sm">
                        <Switch
                            checked={form.data.is_default}
                            onCheckedChange={(checked) =>
                                form.setData('is_default', checked)
                            }
                        />
                        Default form for new projects
                    </label>
                </section>

                <section className="space-y-3" aria-labelledby="questions">
                    <div className="flex items-end justify-between gap-3 border-b pb-2">
                        <h2 id="questions" className="text-lg font-semibold">
                            Questions{' '}
                            <span className="text-muted-foreground tabular-nums">
                                {form.data.fields.length}
                            </span>
                        </h2>
                        <p className="text-xs text-muted-foreground">
                            Project name and target launch date are always
                            asked.
                        </p>
                    </div>
                    <InputError message={form.errors.fields} />
                    <ol className="space-y-2">
                        {form.data.fields.map((field, index) => {
                            const expanded = open === field.uid;
                            const hasError = Object.keys(errors).some((key) =>
                                key.startsWith(`fields.${index}.`),
                            );
                            const typeLabel = fieldTypes.find(
                                (type) => type.value === field.type,
                            )?.label;

                            return (
                                <li
                                    key={field.uid}
                                    className={cn(
                                        'rounded-lg border',
                                        hasError && 'border-destructive/60',
                                        field.director_only && 'border-dashed',
                                    )}
                                >
                                    <div className="flex items-center gap-2 py-1.5 pr-1.5 pl-3">
                                        <span className="w-6 text-xs text-muted-foreground tabular-nums">
                                            {index + 1}
                                        </span>
                                        <button
                                            type="button"
                                            onClick={() =>
                                                setOpen(
                                                    expanded ? null : field.uid,
                                                )
                                            }
                                            className="flex min-w-0 flex-1 items-center gap-2 rounded py-1.5 text-left text-sm outline-none focus-visible:ring-[3px] focus-visible:ring-ring/50"
                                            aria-expanded={expanded}
                                        >
                                            <span className="truncate font-medium">
                                                {field.label ||
                                                    'Untitled question'}
                                            </span>
                                            <span className="shrink-0 text-xs text-muted-foreground">
                                                {typeLabel}
                                                {field.required && ', required'}
                                            </span>
                                            {field.director_only && (
                                                <Lock
                                                    className="size-3.5 shrink-0 text-muted-foreground"
                                                    aria-label="Directors only"
                                                />
                                            )}
                                            <ChevronDown
                                                className={cn(
                                                    'ml-auto size-4 shrink-0 text-muted-foreground transition-transform',
                                                    expanded && 'rotate-180',
                                                )}
                                            />
                                        </button>
                                        <ReorderButtons
                                            index={index}
                                            count={form.data.fields.length}
                                            label={field.label || 'question'}
                                            onMove={(from, to) =>
                                                form.setData(
                                                    'fields',
                                                    moveItem(
                                                        form.data.fields,
                                                        from,
                                                        to,
                                                    ),
                                                )
                                            }
                                            onRemove={() =>
                                                form.setData(
                                                    'fields',
                                                    form.data.fields.filter(
                                                        (_, i) => i !== index,
                                                    ),
                                                )
                                            }
                                        />
                                    </div>
                                    {(expanded || hasError) && (
                                        <div className="grid gap-4 border-t p-4 sm:grid-cols-2">
                                            <div className="space-y-2 sm:col-span-2">
                                                <Label
                                                    htmlFor={`label-${field.uid}`}
                                                >
                                                    Question
                                                </Label>
                                                <Input
                                                    id={`label-${field.uid}`}
                                                    value={field.label}
                                                    onChange={(event) =>
                                                        update(index, {
                                                            label: event.target
                                                                .value,
                                                        })
                                                    }
                                                    autoFocus={!field.id}
                                                />
                                                <InputError
                                                    message={
                                                        errors[
                                                            `fields.${index}.label`
                                                        ]
                                                    }
                                                />
                                            </div>
                                            <div className="space-y-2">
                                                <Label
                                                    htmlFor={`type-${field.uid}`}
                                                >
                                                    Answer type
                                                </Label>
                                                <Select
                                                    value={field.type}
                                                    onValueChange={(value) =>
                                                        update(index, {
                                                            type: value as FieldType,
                                                        })
                                                    }
                                                >
                                                    <SelectTrigger
                                                        id={`type-${field.uid}`}
                                                        className="w-full"
                                                    >
                                                        <SelectValue />
                                                    </SelectTrigger>
                                                    <SelectContent>
                                                        {fieldTypes.map(
                                                            (type) => (
                                                                <SelectItem
                                                                    key={
                                                                        type.value
                                                                    }
                                                                    value={
                                                                        type.value
                                                                    }
                                                                >
                                                                    {type.label}
                                                                </SelectItem>
                                                            ),
                                                        )}
                                                    </SelectContent>
                                                </Select>
                                            </div>
                                            <div className="space-y-2">
                                                <Label
                                                    htmlFor={`key-${field.uid}`}
                                                >
                                                    Key
                                                </Label>
                                                <Input
                                                    id={`key-${field.uid}`}
                                                    value={field.key}
                                                    onChange={(event) =>
                                                        update(index, {
                                                            key: event.target.value
                                                                .toLowerCase()
                                                                .replace(
                                                                    /[^a-z0-9_]/g,
                                                                    '_',
                                                                ),
                                                        })
                                                    }
                                                    placeholder="Made from the question if blank"
                                                />
                                                <InputError
                                                    message={
                                                        errors[
                                                            `fields.${index}.key`
                                                        ]
                                                    }
                                                />
                                            </div>
                                            {(field.type === 'select' ||
                                                field.type ===
                                                    'multiselect') && (
                                                <div className="space-y-2 sm:col-span-2">
                                                    <Label
                                                        htmlFor={`options-${field.uid}`}
                                                    >
                                                        Choices, one per line
                                                    </Label>
                                                    <Textarea
                                                        id={`options-${field.uid}`}
                                                        value={field.options.join(
                                                            '\n',
                                                        )}
                                                        onChange={(event) =>
                                                            update(index, {
                                                                options:
                                                                    event.target.value.split(
                                                                        '\n',
                                                                    ),
                                                            })
                                                        }
                                                        className="min-h-28"
                                                    />
                                                    <InputError
                                                        message={
                                                            errors[
                                                                `fields.${index}.options`
                                                            ]
                                                        }
                                                    />
                                                </div>
                                            )}
                                            {field.type === 'claims' && (
                                                <div className="space-y-2 sm:col-span-2">
                                                    <Label
                                                        htmlFor={`category-${field.uid}`}
                                                    >
                                                        Icons to offer
                                                    </Label>
                                                    <Select
                                                        value={
                                                            field.media_category ??
                                                            'all'
                                                        }
                                                        onValueChange={(
                                                            value,
                                                        ) =>
                                                            update(index, {
                                                                media_category:
                                                                    value ===
                                                                    'all'
                                                                        ? null
                                                                        : value,
                                                            })
                                                        }
                                                    >
                                                        <SelectTrigger
                                                            id={`category-${field.uid}`}
                                                            className="w-full sm:max-w-80"
                                                        >
                                                            <SelectValue />
                                                        </SelectTrigger>
                                                        <SelectContent>
                                                            <SelectItem value="all">
                                                                Every approved
                                                                icon
                                                            </SelectItem>
                                                            {mediaCategories.map(
                                                                (category) => (
                                                                    <SelectItem
                                                                        key={
                                                                            category.value
                                                                        }
                                                                        value={
                                                                            category.value
                                                                        }
                                                                    >
                                                                        {
                                                                            category.label
                                                                        }{' '}
                                                                        only
                                                                    </SelectItem>
                                                                ),
                                                            )}
                                                        </SelectContent>
                                                    </Select>
                                                </div>
                                            )}
                                            <div className="space-y-2 sm:col-span-2">
                                                <Label
                                                    htmlFor={`help-${field.uid}`}
                                                >
                                                    Hint (optional)
                                                </Label>
                                                <Input
                                                    id={`help-${field.uid}`}
                                                    value={
                                                        field.help_text ?? ''
                                                    }
                                                    onChange={(event) =>
                                                        update(index, {
                                                            help_text:
                                                                event.target
                                                                    .value,
                                                        })
                                                    }
                                                />
                                            </div>
                                            <label className="flex items-center gap-3 text-sm">
                                                <Switch
                                                    checked={field.required}
                                                    onCheckedChange={(
                                                        checked,
                                                    ) =>
                                                        update(index, {
                                                            required: checked,
                                                        })
                                                    }
                                                />
                                                Required
                                            </label>
                                            <label className="flex items-center gap-3 text-sm">
                                                <Switch
                                                    checked={
                                                        field.director_only
                                                    }
                                                    onCheckedChange={(
                                                        checked,
                                                    ) =>
                                                        update(index, {
                                                            director_only:
                                                                checked,
                                                        })
                                                    }
                                                />
                                                <span>
                                                    Directors only
                                                    <span className="block text-xs text-muted-foreground">
                                                        Hidden from suppliers,
                                                        MNGP and the AI
                                                    </span>
                                                </span>
                                            </label>
                                        </div>
                                    )}
                                </li>
                            );
                        })}
                    </ol>
                    <Button type="button" variant="outline" onClick={add}>
                        <Plus /> Add a question
                    </Button>
                </section>

                <div className="sticky bottom-0 -mx-4 flex items-center justify-between gap-3 border-t bg-background/95 px-4 py-4 backdrop-blur md:-mx-6 md:px-6">
                    {existing ? (
                        <Button
                            type="button"
                            variant="ghost"
                            onClick={destroy}
                            className="text-destructive"
                        >
                            {existing.projects_count > 0
                                ? 'Switch off form'
                                : 'Delete form'}
                        </Button>
                    ) : (
                        <span />
                    )}
                    <Button type="submit" disabled={form.processing}>
                        {form.processing && <Spinner />}{' '}
                        {existing ? 'Save form' : 'Create form'}
                    </Button>
                </div>
            </form>
        </>
    );
}

EditBriefForm.layout = (props: Props) => ({
    breadcrumbs: [
        { title: 'Brief forms', href: admin.forms.index() },
        props.form
            ? { title: props.form.name, href: admin.forms.edit(props.form.id) }
            : { title: 'New form', href: admin.forms.create() },
    ],
});
