import { Check } from 'lucide-react';
import { stageColor } from '@/lib/stage-colors';
import { cn } from '@/lib/utils';

type StripStage = {
    id: number;
    name: string;
    color: string | null;
    responsible_label?: string;
};

/**
 * A project's journey drawn like the colour bar on a print proof: one patch
 * per stage, solid once passed, outlined where the project is now.
 */
export function StageStrip({
    stages,
    currentId,
    complete = false,
    labelled = false,
    className,
}: {
    stages: StripStage[];
    currentId: number | null | undefined;
    complete?: boolean;
    labelled?: boolean;
    className?: string;
}) {
    const currentIndex = stages.findIndex((stage) => stage.id === currentId);

    if (stages.length === 0) {
        return null;
    }

    return (
        <ol
            className={cn(
                'flex w-full',
                labelled ? 'gap-1' : 'gap-0.5',
                className,
            )}
            aria-label="Project stages"
        >
            {stages.map((stage, index) => {
                const color = stageColor(stage.color);
                const passed = complete || index < currentIndex;
                const current = !complete && index === currentIndex;

                return (
                    <li
                        key={stage.id}
                        className={cn(
                            'min-w-0 flex-1',
                            current && labelled && 'flex-[1.6]',
                        )}
                        aria-current={current ? 'step' : undefined}
                        title={stage.name}
                    >
                        <div
                            className={cn(
                                'rounded-[2px]',
                                labelled ? 'h-3' : 'h-1.5',
                                passed && color.swatch,
                                current && [
                                    color.swatch,
                                    'ring-2 ring-offset-2 ring-offset-background',
                                    'ring-foreground/70',
                                ],
                                !passed && !current && color.soft,
                            )}
                        />
                        {labelled && (
                            <div
                                className={cn(
                                    'mt-2.5 hidden min-w-0 text-xs leading-snug sm:block',
                                    current
                                        ? 'block font-semibold text-foreground'
                                        : 'text-muted-foreground',
                                )}
                            >
                                <span className="flex items-center gap-1">
                                    {passed && (
                                        <Check
                                            className="size-3 shrink-0"
                                            aria-hidden
                                        />
                                    )}
                                    <span className="truncate">
                                        {stage.name}
                                    </span>
                                </span>
                                {current && stage.responsible_label && (
                                    <span className="block truncate font-normal text-muted-foreground">
                                        With{' '}
                                        {stage.responsible_label === 'Director'
                                            ? 'Go Local'
                                            : stage.responsible_label}
                                    </span>
                                )}
                            </div>
                        )}
                    </li>
                );
            })}
        </ol>
    );
}
