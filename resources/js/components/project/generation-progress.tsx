import { Check, X } from 'lucide-react';
import { useEffect, useState } from 'react';
import { Spinner } from '@/components/ui/spinner';
import { cn } from '@/lib/utils';
import type { Concept, Generation } from '@/types';

type Patch = {
    key: string;
    label: string;
    percent: number;
    state: 'pending' | 'active' | 'done' | 'failed';
    ink: string | null;
};

/**
 * Progress of a set of concepts, drawn like the colour bar on a print proof:
 * one patch for planning, then one per concept. The concepts are drawn at the
 * same time, so their patches fill together, each in the concept's lead colour.
 */
export function GenerationProgress({
    generation,
    concepts,
}: {
    generation: Generation;
    concepts: Concept[];
}) {
    const elapsed = useElapsed(generation.started_at);
    const { step, total, ready, percent } = generation;

    const batch = generation.concept_ids
        .map((id) => concepts.find((concept) => concept.id === id))
        .filter((concept): concept is Concept => concept !== undefined);

    const patches: Patch[] = [
        {
            key: 'plan',
            label: 'Plan the directions',
            percent: generation.plan_percent,
            state: generation.plan_percent >= 100 ? 'done' : 'active',
            ink: null,
        },
        ...(batch.length > 0
            ? batch.map((concept): Patch => ({
                  key: String(concept.id),
                  label: concept.title,
                  percent:
                      concept.status === 'rendering' ? concept.progress : 100,
                  state:
                      concept.status === 'failed'
                          ? 'failed'
                          : concept.status === 'rendering'
                            ? 'active'
                            : 'done',
                  ink: leadInk(concept),
              }))
            : Array.from({ length: total }, (_, index): Patch => ({
                  key: `pending-${index}`,
                  label: `Concept ${index + 1}`,
                  percent: 0,
                  state: 'pending',
                  ink: null,
              }))),
    ];

    const heading = {
        waiting: 'Waiting to start',
        planning: `Planning ${total} design directions`,
        drawing: `Drawing ${total} concepts at once`,
    }[step];

    const detail = {
        waiting:
            'The AI starts as soon as the background worker picks this up.',
        planning:
            'Reading the brief and example products, and working out the pack.',
        drawing: `${ready} of ${total} ready. Each concept appears below as soon as it’s finished.`,
    }[step];

    return (
        <section
            aria-label="Concept progress"
            className="rounded-lg border px-4 pt-4 pb-3"
        >
            <div className="flex items-start justify-between gap-4">
                <div className="flex gap-3">
                    <Spinner className="mt-0.5 shrink-0" />
                    <div>
                        <p className="text-sm font-medium" aria-live="polite">
                            {heading}
                        </p>
                        <p className="text-sm text-muted-foreground">
                            {detail}
                        </p>
                    </div>
                </div>
                <div className="shrink-0 text-right tabular-nums">
                    <p className="text-base font-semibold">{percent}%</p>
                    {elapsed !== null && (
                        <p
                            className="text-xs text-muted-foreground"
                            title="Time since the AI started"
                        >
                            {formatElapsed(elapsed)}
                        </p>
                    )}
                </div>
            </div>

            <div
                role="progressbar"
                aria-label={heading}
                aria-valuemin={0}
                aria-valuemax={100}
                aria-valuenow={percent}
                className="mt-4 flex gap-1"
            >
                {patches.map((patch) => (
                    <div key={patch.key} className="min-w-0 flex-1">
                        <div className="h-3 overflow-hidden rounded-[2px] bg-muted">
                            <div
                                className={cn(
                                    'h-full transition-[width] duration-700 ease-out motion-reduce:transition-none',
                                    patch.state === 'failed'
                                        ? 'bg-destructive'
                                        : patch.ink === null && 'bg-primary',
                                )}
                                style={{
                                    width: `${patch.state === 'failed' ? 100 : patch.percent}%`,
                                    backgroundColor:
                                        patch.state === 'failed'
                                            ? undefined
                                            : (patch.ink ?? undefined),
                                }}
                            />
                        </div>
                        <p
                            className={cn(
                                'mt-2 flex min-w-0 items-center gap-1 text-xs',
                                patch.state === 'active'
                                    ? 'text-foreground'
                                    : 'text-muted-foreground',
                            )}
                        >
                            {patch.state === 'done' && (
                                <Check
                                    className="size-3 shrink-0"
                                    aria-hidden
                                />
                            )}
                            {patch.state === 'failed' && (
                                <X
                                    className="size-3 shrink-0 text-destructive"
                                    aria-hidden
                                />
                            )}
                            <span className="truncate">{patch.label}</span>
                        </p>
                    </div>
                ))}
            </div>
        </section>
    );
}

/** The concept's first palette colour dark enough to show on the empty track. */
function leadInk(concept: Concept): string | null {
    const palette = concept.direction?.palette ?? [];

    return (
        palette
            .map((colour) => colour.hex)
            .find((hex) => {
                const match = /^#([0-9a-f]{6})$/i.exec(hex);

                if (!match) {
                    return false;
                }

                const value = parseInt(match[1], 16);
                const [r, g, b] = [
                    value >> 16,
                    (value >> 8) & 255,
                    value & 255,
                ];

                return (0.2126 * r + 0.7152 * g + 0.0722 * b) / 255 < 0.7;
            }) ?? null
    );
}

/** Whole seconds since the given time, updated every second. */
function useElapsed(since: string | null): number | null {
    const [now, setNow] = useState(() => Date.now());

    useEffect(() => {
        if (since === null) {
            return;
        }

        const timer = window.setInterval(() => setNow(Date.now()), 1000);

        return () => window.clearInterval(timer);
    }, [since]);

    if (since === null) {
        return null;
    }

    return Math.max(0, Math.floor((now - new Date(since).getTime()) / 1000));
}

function formatElapsed(seconds: number): string {
    const minutes = Math.floor(seconds / 60);

    return `${minutes}:${String(seconds % 60).padStart(2, '0')}`;
}
