import { stageColor } from '@/lib/stage-colors';
import { cn } from '@/lib/utils';

export function StageBadge({
    name,
    color,
    className,
}: {
    name: string;
    color: string | null | undefined;
    className?: string;
}) {
    const tone = stageColor(color);

    return (
        <span
            className={cn(
                'inline-flex max-w-full items-center gap-1.5 rounded-md px-2 py-0.5 text-xs font-medium',
                tone.soft,
                tone.text,
                className,
            )}
        >
            <span
                className={cn('size-2 shrink-0 rounded-[2px]', tone.swatch)}
                aria-hidden
            />
            <span className="truncate">{name}</span>
        </span>
    );
}
