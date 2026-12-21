import { router } from '@inertiajs/react';
import { AlertTriangle, Download, Ruler } from 'lucide-react';
import { useState } from 'react';
import { EmptyState } from '@/components/ownlabel/empty-state';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { formatDateTime } from '@/lib/format';
import projects from '@/routes/projects';
import type { Concept, ProductionDoc, PrintSpec } from '@/types';

export function ProductionPack({
    projectId,
    documents,
    approved,
    canGenerate,
}: {
    projectId: number;
    documents: ProductionDoc[];
    approved: Concept | undefined;
    canGenerate: boolean;
}) {
    const [sending, setSending] = useState(false);
    const generating = documents.some(
        (document) => document.status === 'generating',
    );
    const latest = documents[0];

    const generate = () =>
        router.post(
            projects.production.store.url(projectId),
            {},
            {
                preserveScroll: true,
                onStart: () => setSending(true),
                onFinish: () => setSending(false),
            },
        );

    return (
        <div className="space-y-6">
            <div className="flex flex-wrap items-start justify-between gap-3">
                <div className="space-y-1">
                    <h2 className="text-lg font-semibold">
                        Cutter guide and print spec
                    </h2>
                    <p className="max-w-prose text-sm text-muted-foreground">
                        A first draft from the approved design: the label’s cut,
                        bleed and safe lines, plus substrate, finishes, colours
                        and a pre-press checklist. Always confirm it against
                        your printer’s or supplier’s own template.
                    </p>
                </div>
                {canGenerate && approved && (
                    <Button onClick={generate} disabled={generating || sending}>
                        {generating || sending ? <Spinner /> : <Ruler />}
                        {documents.length === 0
                            ? 'Draft production pack'
                            : 'Draft again'}
                    </Button>
                )}
            </div>

            {!approved && (
                <EmptyState icon={Ruler} title="Approve a design first">
                    The production pack is drafted from the approved design
                    concept.
                </EmptyState>
            )}

            {approved && documents.length === 0 && (
                <EmptyState icon={Ruler} title="No production pack yet">
                    {canGenerate
                        ? 'Draft one when the design is approved and the pack format is confirmed.'
                        : 'A director can draft one once the design is final.'}
                </EmptyState>
            )}

            {latest?.status === 'generating' && (
                <div
                    className="flex items-center gap-3 rounded-lg border px-4 py-4 text-sm"
                    aria-live="polite"
                >
                    <Spinner /> Drafting the cutter guide and print spec…
                </div>
            )}

            {latest?.status === 'failed' && (
                <div
                    role="alert"
                    className="flex gap-3 rounded-md border border-destructive/40 px-3 py-2 text-sm"
                >
                    <AlertTriangle
                        className="mt-0.5 size-4 shrink-0 text-destructive"
                        aria-hidden
                    />
                    <p>
                        {latest.error ??
                            'The production pack couldn’t be drafted. Try again.'}
                    </p>
                </div>
            )}

            {documents
                .filter((document) => document.status === 'ready')
                .slice(0, 1)
                .map((document) => (
                    <article key={document.id} className="space-y-6">
                        <p className="text-sm text-muted-foreground">
                            Drafted {formatDateTime(document.created_at)}
                        </p>
                        {document.cutter_guide_url && (
                            <figure className="space-y-2">
                                <div className="overflow-hidden rounded-lg border bg-white p-4">
                                    <img
                                        src={document.cutter_guide_url}
                                        alt="Cutter guide draft showing cut, bleed and safe lines"
                                        className="mx-auto max-h-[36rem] w-full object-contain"
                                    />
                                </div>
                                <figcaption className="flex flex-wrap items-center justify-between gap-2 text-xs text-muted-foreground">
                                    <span className="flex flex-wrap gap-x-4 gap-y-1">
                                        <Key color="#E6007E" label="Cut" />
                                        <Key
                                            color="#ED1C24"
                                            label="Bleed"
                                            dashed
                                        />
                                        <Key
                                            color="#00AEEF"
                                            label="Safe area"
                                            dashed
                                        />
                                        <Key
                                            color="#00A651"
                                            label="Crease or fold"
                                            dashed
                                        />
                                    </span>
                                    <Button variant="outline" size="sm" asChild>
                                        <a
                                            href={`${document.cutter_guide_url}&download=1`}
                                        >
                                            <Download /> Cutter guide (SVG)
                                        </a>
                                    </Button>
                                </figcaption>
                            </figure>
                        )}
                        {document.print_spec && (
                            <Spec spec={document.print_spec} />
                        )}
                    </article>
                ))}
        </div>
    );
}

function Key({
    color,
    label,
    dashed = false,
}: {
    color: string;
    label: string;
    dashed?: boolean;
}) {
    return (
        <span className="inline-flex items-center gap-1.5">
            <svg width="20" height="6" aria-hidden>
                <line
                    x1="0"
                    y1="3"
                    x2="20"
                    y2="3"
                    stroke={color}
                    strokeWidth="2"
                    strokeDasharray={dashed ? '4 2' : undefined}
                />
            </svg>
            {label}
        </span>
    );
}

function Spec({ spec }: { spec: PrintSpec }) {
    const rows: [string, string | undefined][] = [
        [
            'Trim size',
            spec.trim_width_mm
                ? `${spec.trim_width_mm} × ${spec.trim_height_mm} mm`
                : undefined,
        ],
        [
            'Bleed',
            spec.bleed_mm !== undefined ? `${spec.bleed_mm} mm` : undefined,
        ],
        [
            'Safe area',
            spec.safe_area_mm !== undefined
                ? `${spec.safe_area_mm} mm inside the trim`
                : undefined,
        ],
        ['Substrate', spec.substrate],
        ['Print process', spec.print_process],
        ['Finishes', spec.finishes?.join(', ')],
        ['Barcode', spec.barcode],
    ];

    return (
        <div className="grid gap-8 lg:grid-cols-2">
            <section className="space-y-3">
                <h3 className="font-semibold">Print spec</h3>
                {spec.summary && (
                    <p className="max-w-prose text-sm">{spec.summary}</p>
                )}
                <dl className="divide-y rounded-lg border text-sm">
                    {rows
                        .filter(([, value]) => value)
                        .map(([label, value]) => (
                            <div
                                key={label}
                                className="grid grid-cols-[8rem_1fr] gap-3 px-3 py-2"
                            >
                                <dt className="text-muted-foreground">
                                    {label}
                                </dt>
                                <dd>{value}</dd>
                            </div>
                        ))}
                </dl>
                {spec.colours && spec.colours.length > 0 && (
                    <>
                        <h4 className="pt-2 text-sm font-medium">Colours</h4>
                        <ul className="divide-y rounded-lg border text-sm">
                            {spec.colours.map((colour) => (
                                <li
                                    key={colour.name + colour.reference}
                                    className="grid grid-cols-[minmax(0,1fr)_minmax(0,1fr)] gap-3 px-3 py-2"
                                >
                                    <span>
                                        <span className="block font-medium">
                                            {colour.name}
                                        </span>
                                        <span className="text-muted-foreground">
                                            {colour.usage}
                                        </span>
                                    </span>
                                    <span className="tabular-nums">
                                        {colour.reference}
                                    </span>
                                </li>
                            ))}
                        </ul>
                    </>
                )}
            </section>
            <section className="space-y-6">
                <List
                    title="Pre-press checklist"
                    items={spec.artwork_checklist}
                    checklist
                />
                <List
                    title="Mandatory copy to confirm with MNGP"
                    items={spec.mandatory_copy}
                />
                <List
                    title="Assumptions the AI made"
                    items={spec.assumptions}
                />
            </section>
        </div>
    );
}

function List({
    title,
    items,
    checklist = false,
}: {
    title: string;
    items?: string[];
    checklist?: boolean;
}) {
    if (!items || items.length === 0) {
        return null;
    }

    return (
        <div className="space-y-2">
            <h3 className="font-semibold">{title}</h3>
            <ul className="space-y-1.5 text-sm">
                {items.map((item) => (
                    <li key={item} className="flex gap-2">
                        {checklist ? (
                            <input
                                type="checkbox"
                                className="mt-1 accent-[var(--primary)]"
                                aria-label={item}
                            />
                        ) : (
                            <span
                                className="mt-2 size-1 shrink-0 rounded-full bg-muted-foreground"
                                aria-hidden
                            />
                        )}
                        <span>{item}</span>
                    </li>
                ))}
            </ul>
        </div>
    );
}
