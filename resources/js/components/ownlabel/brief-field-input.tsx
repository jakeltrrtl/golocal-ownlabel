import { Lock, Upload, X } from 'lucide-react';
import { useEffect, useMemo, useRef, useState } from 'react';
import InputError from '@/components/input-error';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Switch } from '@/components/ui/switch';
import { Textarea } from '@/components/ui/textarea';
import { formatBytes } from '@/lib/format';
import { cn } from '@/lib/utils';
import type { BriefField, ClaimAsset } from '@/types';

type Value = string | number | boolean | string[] | number[] | null | undefined;

export function BriefFieldInput({
    field,
    value,
    files,
    onChange,
    onFilesChange,
    error,
    claimAssets,
}: {
    field: BriefField;
    value: Value;
    files?: File[];
    onChange: (value: Value) => void;
    onFilesChange: (files: File[]) => void;
    error?: string;
    claimAssets: ClaimAsset[];
}) {
    const id = `brief-${field.key}`;
    const describedBy = field.help_text ? `${id}-help` : undefined;

    const label = (
        <div className="flex items-center gap-1.5">
            <Label
                htmlFor={
                    field.type === 'claims' || field.type === 'multiselect'
                        ? undefined
                        : id
                }
            >
                {field.label}
                {field.required && (
                    <span className="text-muted-foreground"> (required)</span>
                )}
            </Label>
            {field.director_only && (
                <span className="inline-flex items-center gap-1 text-xs text-muted-foreground">
                    <Lock className="size-3" aria-hidden /> Directors only
                </span>
            )}
        </div>
    );

    const help = field.help_text ? (
        <p id={describedBy} className="text-sm text-muted-foreground">
            {field.help_text}
        </p>
    ) : null;

    let control: React.ReactNode;

    switch (field.type) {
        case 'textarea':
            control = (
                <Textarea
                    id={id}
                    value={(value as string) ?? ''}
                    onChange={(event) => onChange(event.target.value)}
                    aria-describedby={describedBy}
                    aria-invalid={Boolean(error)}
                    className="min-h-24"
                />
            );
            break;
        case 'number':
        case 'currency':
            control = (
                <div className="relative max-w-56">
                    {field.type === 'currency' && (
                        <span className="pointer-events-none absolute top-1/2 left-3 -translate-y-1/2 text-sm text-muted-foreground">
                            £
                        </span>
                    )}
                    <Input
                        id={id}
                        type="number"
                        inputMode="decimal"
                        step="any"
                        min={field.type === 'currency' ? 0 : undefined}
                        value={(value as string | number) ?? ''}
                        onChange={(event) => onChange(event.target.value)}
                        aria-describedby={describedBy}
                        aria-invalid={Boolean(error)}
                        className={cn(field.type === 'currency' && 'pl-7')}
                    />
                </div>
            );
            break;
        case 'date':
            control = (
                <Input
                    id={id}
                    type="date"
                    value={(value as string) ?? ''}
                    onChange={(event) => onChange(event.target.value)}
                    aria-describedby={describedBy}
                    aria-invalid={Boolean(error)}
                    className="max-w-56"
                />
            );
            break;
        case 'select':
            control = (
                <Select
                    value={(value as string) || undefined}
                    onValueChange={onChange}
                >
                    <SelectTrigger
                        id={id}
                        aria-describedby={describedBy}
                        aria-invalid={Boolean(error)}
                        className="w-full sm:max-w-80"
                    >
                        <SelectValue placeholder="Choose one" />
                    </SelectTrigger>
                    <SelectContent>
                        {field.options.map((option) => (
                            <SelectItem key={option} value={option}>
                                {option}
                            </SelectItem>
                        ))}
                    </SelectContent>
                </Select>
            );
            break;
        case 'multiselect': {
            const selected = (value as string[]) ?? [];
            control = (
                <div
                    className="flex flex-wrap gap-2"
                    role="group"
                    aria-label={field.label}
                >
                    {field.options.map((option) => {
                        const checked = selected.includes(option);

                        return (
                            <label
                                key={option}
                                className={cn(
                                    'flex cursor-pointer items-center gap-2 rounded-md border px-3 py-1.5 text-sm has-focus-visible:ring-[3px] has-focus-visible:ring-ring/50',
                                    checked && 'border-primary bg-accent',
                                )}
                            >
                                <Checkbox
                                    checked={checked}
                                    onCheckedChange={(state) =>
                                        onChange(
                                            state === true
                                                ? [...selected, option]
                                                : selected.filter(
                                                      (item) => item !== option,
                                                  ),
                                        )
                                    }
                                />
                                {option}
                            </label>
                        );
                    })}
                </div>
            );
            break;
        }
        case 'boolean':
            control = (
                <div className="flex items-center gap-2">
                    <Switch
                        id={id}
                        checked={Boolean(value)}
                        onCheckedChange={onChange}
                        aria-describedby={describedBy}
                    />
                    <span className="text-sm text-muted-foreground">
                        {value ? 'Yes' : 'No'}
                    </span>
                </div>
            );
            break;
        case 'claims':
            control = (
                <ClaimsPicker
                    assets={
                        field.media_category
                            ? claimAssets.filter(
                                  (asset) =>
                                      asset.category === field.media_category,
                              )
                            : claimAssets
                    }
                    value={((value as number[]) ?? []).map(Number)}
                    onChange={onChange}
                    label={field.label}
                />
            );
            break;
        case 'files':
            control = (
                <FileDrop
                    id={id}
                    files={files ?? []}
                    onChange={onFilesChange}
                    describedBy={describedBy}
                />
            );
            break;
        default:
            control = (
                <Input
                    id={id}
                    value={(value as string) ?? ''}
                    onChange={(event) => onChange(event.target.value)}
                    aria-describedby={describedBy}
                    aria-invalid={Boolean(error)}
                />
            );
    }

    return (
        <div className="space-y-2">
            {label}
            {help}
            {control}
            <InputError message={error} />
        </div>
    );
}

function ClaimsPicker({
    assets,
    value,
    onChange,
    label,
}: {
    assets: ClaimAsset[];
    value: number[];
    onChange: (value: number[]) => void;
    label: string;
}) {
    if (assets.length === 0) {
        return (
            <p className="rounded-md border border-dashed px-3 py-4 text-sm text-muted-foreground">
                No approved icons yet. Add them in the media library.
            </p>
        );
    }

    return (
        <div
            className="grid grid-cols-2 gap-2 sm:grid-cols-3 lg:grid-cols-4"
            role="group"
            aria-label={label}
        >
            {assets.map((asset) => {
                const checked = value.includes(asset.id);

                return (
                    <label
                        key={asset.id}
                        className={cn(
                            'flex cursor-pointer items-center gap-3 rounded-md border p-2 text-sm has-focus-visible:ring-[3px] has-focus-visible:ring-ring/50',
                            checked
                                ? 'border-primary bg-accent'
                                : 'hover:bg-muted/50',
                        )}
                    >
                        <Checkbox
                            checked={checked}
                            onCheckedChange={(state) =>
                                onChange(
                                    state === true
                                        ? [...value, asset.id]
                                        : value.filter((id) => id !== asset.id),
                                )
                            }
                            className="sr-only"
                        />
                        <img
                            src={asset.url}
                            alt=""
                            className="size-10 shrink-0 object-contain"
                            loading="lazy"
                        />
                        <span className="min-w-0">
                            <span className="block leading-tight">
                                {asset.name}
                            </span>
                            <span className="text-xs text-muted-foreground">
                                {asset.category_label}
                            </span>
                        </span>
                    </label>
                );
            })}
        </div>
    );
}

function FileDrop({
    id,
    files,
    onChange,
    describedBy,
}: {
    id: string;
    files: File[];
    onChange: (files: File[]) => void;
    describedBy?: string;
}) {
    const input = useRef<HTMLInputElement>(null);
    const [over, setOver] = useState(false);

    const previews = useMemo(
        () =>
            files.map((file) =>
                file.type.startsWith('image/')
                    ? URL.createObjectURL(file)
                    : null,
            ),
        [files],
    );

    useEffect(
        () => () => previews.forEach((url) => url && URL.revokeObjectURL(url)),
        [previews],
    );

    const add = (list: FileList | null) => {
        if (list) {
            onChange([...files, ...Array.from(list)].slice(0, 10));
        }
    };

    return (
        <div className="space-y-3">
            <label
                htmlFor={id}
                onDragOver={(event) => {
                    event.preventDefault();
                    setOver(true);
                }}
                onDragLeave={() => setOver(false)}
                onDrop={(event) => {
                    event.preventDefault();
                    setOver(false);
                    add(event.dataTransfer.files);
                }}
                className={cn(
                    'flex cursor-pointer flex-col items-center gap-1 rounded-lg border border-dashed px-4 py-6 text-center text-sm has-focus-visible:ring-[3px] has-focus-visible:ring-ring/50',
                    over ? 'border-primary bg-accent' : 'hover:bg-muted/50',
                )}
            >
                <Upload className="size-5 text-muted-foreground" aria-hidden />
                <span className="font-medium">
                    Drop photos or PDFs here, or choose files
                </span>
                <span className="text-xs text-muted-foreground">
                    Up to 10 files, 20 MB each
                </span>
                <input
                    ref={input}
                    id={id}
                    type="file"
                    multiple
                    accept="image/jpeg,image/png,image/webp,image/gif,application/pdf"
                    className="sr-only"
                    aria-describedby={describedBy}
                    onChange={(event) => {
                        add(event.target.files);
                        event.target.value = '';
                    }}
                />
            </label>
            {files.length > 0 && (
                <ul className="grid gap-2 sm:grid-cols-2">
                    {files.map((file, index) => (
                        <li
                            key={`${file.name}-${index}`}
                            className="flex items-center gap-3 rounded-md border p-2"
                        >
                            <span className="flex size-10 shrink-0 items-center justify-center overflow-hidden rounded bg-muted text-xs text-muted-foreground">
                                {previews[index] ? (
                                    <img
                                        src={previews[index]!}
                                        alt=""
                                        className="size-full object-cover"
                                    />
                                ) : (
                                    'PDF'
                                )}
                            </span>
                            <span className="min-w-0 flex-1">
                                <span className="block truncate text-sm">
                                    {file.name}
                                </span>
                                <span className="text-xs text-muted-foreground">
                                    {formatBytes(file.size)}
                                </span>
                            </span>
                            <button
                                type="button"
                                onClick={() =>
                                    onChange(
                                        files.filter((_, i) => i !== index),
                                    )
                                }
                                className="rounded p-1 text-muted-foreground hover:bg-muted hover:text-foreground"
                                aria-label={`Remove ${file.name}`}
                            >
                                <X className="size-4" />
                            </button>
                        </li>
                    ))}
                </ul>
            )}
        </div>
    );
}
