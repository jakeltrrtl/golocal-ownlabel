import { Head, router, useForm, usePage } from '@inertiajs/react';
import { Check, ImagePlus, Search, Trash2, X } from 'lucide-react';
import type { FormEvent } from 'react';
import { useRef, useState } from 'react';
import InputError from '@/components/input-error';
import { EmptyState } from '@/components/ownlabel/empty-state';
import { PageHeader } from '@/components/ownlabel/page-header';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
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
import { Textarea } from '@/components/ui/textarea';
import { ToggleGroup, ToggleGroupItem } from '@/components/ui/toggle-group';
import { formatDate } from '@/lib/format';
import media from '@/routes/media';
import type { Option } from '@/types';

type Asset = {
    id: number;
    name: string;
    category: string;
    category_label: string;
    description: string | null;
    status: 'pending' | 'approved' | 'rejected';
    mime_type: string;
    url: string;
    uploader: string | null;
    company: string | null;
    created_at: string | null;
    can_delete: boolean;
};

type Props = {
    assets: Asset[];
    filters: { q?: string; category?: string; status: string };
    categories: Option[];
    pendingCount: number;
    accept: string;
};

const ALL = 'all';

export default function MediaLibrary({
    assets,
    filters,
    categories,
    pendingCount,
    accept,
}: Props) {
    const { auth } = usePage().props;
    const isDirector = auth.user.is_director;
    const [search, setSearch] = useState(filters.q ?? '');
    const timer = useRef<ReturnType<typeof setTimeout> | null>(null);

    const apply = (changes: Record<string, string | undefined>) => {
        const query: Record<string, string> = {};
        Object.entries({ ...filters, ...changes }).forEach(([key, value]) => {
            if (value && value !== ALL) {
                query[key] = value;
            }
        });
        router.get(media.index.url(), query, {
            preserveState: true,
            replace: true,
        });
    };

    const tabs: Option[] = [
        { value: 'approved', label: 'Approved' },
        ...(isDirector
            ? [
                  {
                      value: 'pending',
                      label:
                          pendingCount > 0
                              ? `To review (${pendingCount})`
                              : 'To review',
                  },
                  { value: 'rejected', label: 'Rejected' },
              ]
            : []),
        { value: 'mine', label: 'My uploads' },
    ];

    const review = (asset: Asset, status: 'approved' | 'rejected') =>
        router.patch(
            media.update.url(asset.id),
            { status },
            { preserveScroll: true },
        );

    const remove = (asset: Asset) => {
        if (
            window.confirm(
                `Remove “${asset.name}” from the media library? Briefs that ticked it will no longer show it.`,
            )
        ) {
            router.delete(media.destroy.url(asset.id), {
                preserveScroll: true,
            });
        }
    };

    return (
        <>
            <Head title="Media library" />
            <div className="flex flex-1 flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title="Media library"
                    description="Approved logos and claim icons (vegan, halal, recycling and more). Ticking a claim on a brief puts its icon on the AI artwork."
                    actions={
                        <UploadDialog
                            categories={categories}
                            accept={accept}
                            isDirector={isDirector}
                        />
                    }
                />

                <div className="flex flex-wrap items-center gap-2">
                    <ToggleGroup
                        type="single"
                        variant="outline"
                        value={filters.status}
                        onValueChange={(value) =>
                            value && apply({ status: value })
                        }
                    >
                        {tabs.map((tab) => (
                            <ToggleGroupItem
                                key={tab.value}
                                value={tab.value}
                                className="px-3"
                            >
                                {tab.label}
                            </ToggleGroupItem>
                        ))}
                    </ToggleGroup>
                    <Select
                        value={filters.category ?? ALL}
                        onValueChange={(value) => apply({ category: value })}
                    >
                        <SelectTrigger
                            className="w-auto min-w-40"
                            aria-label="Category"
                        >
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value={ALL}>All categories</SelectItem>
                            {categories.map((category) => (
                                <SelectItem
                                    key={category.value}
                                    value={category.value}
                                >
                                    {category.label}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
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
                            placeholder="Search icons"
                            className="pl-8"
                            aria-label="Search the media library"
                        />
                    </div>
                </div>

                {assets.length === 0 ? (
                    <EmptyState
                        icon={ImagePlus}
                        title={
                            filters.status === 'pending'
                                ? 'Nothing waiting for review'
                                : 'No icons here yet'
                        }
                    >
                        Upload SVG or PNG artwork for logos and certification
                        marks. Use the official artwork from each scheme.
                    </EmptyState>
                ) : (
                    <ul className="grid grid-cols-[repeat(auto-fill,minmax(11rem,1fr))] gap-3">
                        {assets.map((asset) => (
                            <li
                                key={asset.id}
                                className="flex flex-col rounded-lg border"
                            >
                                <div className="flex aspect-square items-center justify-center rounded-t-lg bg-[repeating-conic-gradient(var(--muted)_0_25%,transparent_0_50%)] bg-[length:16px_16px] p-6">
                                    <img
                                        src={asset.url}
                                        alt={asset.name}
                                        className="max-h-full max-w-full object-contain"
                                        loading="lazy"
                                    />
                                </div>
                                <div className="flex flex-1 flex-col gap-1 border-t p-3">
                                    <p className="text-sm leading-tight font-medium">
                                        {asset.name}
                                    </p>
                                    <p className="text-xs text-muted-foreground">
                                        {asset.category_label}
                                        {asset.status !== 'approved' && (
                                            <Badge
                                                variant="outline"
                                                className="ml-2 align-middle"
                                            >
                                                {asset.status === 'pending'
                                                    ? 'Waiting for review'
                                                    : 'Rejected'}
                                            </Badge>
                                        )}
                                    </p>
                                    {asset.description && (
                                        <p className="text-xs text-muted-foreground">
                                            {asset.description}
                                        </p>
                                    )}
                                    <p className="mt-auto pt-1 text-xs text-muted-foreground">
                                        {asset.uploader ?? 'Go Local'}
                                        {asset.company
                                            ? `, ${asset.company}`
                                            : ''}
                                        , {formatDate(asset.created_at)}
                                    </p>
                                    {(isDirector || asset.can_delete) && (
                                        <div className="flex flex-wrap gap-1 pt-2">
                                            {isDirector &&
                                                asset.status !== 'approved' && (
                                                    <Button
                                                        size="sm"
                                                        onClick={() =>
                                                            review(
                                                                asset,
                                                                'approved',
                                                            )
                                                        }
                                                    >
                                                        <Check /> Approve
                                                    </Button>
                                                )}
                                            {isDirector &&
                                                asset.status === 'pending' && (
                                                    <Button
                                                        size="sm"
                                                        variant="outline"
                                                        onClick={() =>
                                                            review(
                                                                asset,
                                                                'rejected',
                                                            )
                                                        }
                                                    >
                                                        <X /> Reject
                                                    </Button>
                                                )}
                                            {asset.can_delete && (
                                                <Button
                                                    size="sm"
                                                    variant="ghost"
                                                    onClick={() =>
                                                        remove(asset)
                                                    }
                                                    aria-label={`Remove ${asset.name}`}
                                                >
                                                    <Trash2 />
                                                </Button>
                                            )}
                                        </div>
                                    )}
                                </div>
                            </li>
                        ))}
                    </ul>
                )}
            </div>
        </>
    );
}

function UploadDialog({
    categories,
    accept,
    isDirector,
}: {
    categories: Option[];
    accept: string;
    isDirector: boolean;
}) {
    const [open, setOpen] = useState(false);
    const form = useForm<{
        name: string;
        category: string;
        description: string;
        file: File | null;
    }>({
        name: '',
        category: categories[0]?.value ?? 'other',
        description: '',
        file: null,
    });

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post(media.store.url(), {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => {
                form.reset();
                setOpen(false);
            },
        });
    };

    return (
        <Dialog open={open} onOpenChange={setOpen}>
            <DialogTrigger asChild>
                <Button>
                    <ImagePlus /> Upload icon
                </Button>
            </DialogTrigger>
            <DialogContent>
                <form onSubmit={submit} className="space-y-4">
                    <DialogHeader>
                        <DialogTitle>Upload a logo or icon</DialogTitle>
                        <DialogDescription>
                            {isDirector
                                ? 'Your uploads are approved straight away.'
                                : 'A Go Local director reviews uploads before they can be used on briefs.'}
                        </DialogDescription>
                    </DialogHeader>
                    <div className="space-y-2">
                        <Label htmlFor="media-file">
                            File (SVG, PNG, JPG or WebP)
                        </Label>
                        <Input
                            id="media-file"
                            type="file"
                            accept={accept}
                            onChange={(event) => {
                                const file = event.target.files?.[0] ?? null;
                                form.setData((data) => ({
                                    ...data,
                                    file,
                                    name:
                                        data.name ||
                                        (file
                                            ? file.name
                                                  .replace(/\.[^.]+$/, '')
                                                  .replace(/[-_]+/g, ' ')
                                            : ''),
                                }));
                            }}
                        />
                        <InputError message={form.errors.file} />
                    </div>
                    <div className="space-y-2">
                        <Label htmlFor="media-name">Name</Label>
                        <Input
                            id="media-name"
                            value={form.data.name}
                            onChange={(event) =>
                                form.setData('name', event.target.value)
                            }
                            placeholder="For example, Vegan Society trademark"
                        />
                        <InputError message={form.errors.name} />
                    </div>
                    <div className="space-y-2">
                        <Label htmlFor="media-category">Category</Label>
                        <Select
                            value={form.data.category}
                            onValueChange={(value) =>
                                form.setData('category', value)
                            }
                        >
                            <SelectTrigger
                                id="media-category"
                                className="w-full"
                            >
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                {categories.map((category) => (
                                    <SelectItem
                                        key={category.value}
                                        value={category.value}
                                    >
                                        {category.label}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                    </div>
                    <div className="space-y-2">
                        <Label htmlFor="media-description">
                            Usage notes (optional)
                        </Label>
                        <Textarea
                            id="media-description"
                            value={form.data.description}
                            onChange={(event) =>
                                form.setData('description', event.target.value)
                            }
                            placeholder="Minimum size, licence number, colour rules"
                        />
                    </div>
                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            onClick={() => setOpen(false)}
                        >
                            Cancel
                        </Button>
                        <Button
                            type="submit"
                            disabled={form.processing || !form.data.file}
                        >
                            {form.processing && <Spinner />} Upload
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

MediaLibrary.layout = {
    breadcrumbs: [{ title: 'Media library', href: media.index() }],
};
