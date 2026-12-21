import type { ReactNode } from 'react';
import { cn } from '@/lib/utils';

/** The magenta "ball in your court" marker, borrowed from the cut line on a cutter guide. */
export function WaitingFlag({
    className,
    children = 'Waiting on you',
}: {
    className?: string;
    children?: ReactNode;
}) {
    return (
        <span
            className={cn(
                'inline-flex items-center gap-1.5 rounded-full bg-flag px-2 py-0.5 text-xs font-semibold text-flag-foreground',
                className,
            )}
        >
            <span
                className="size-1.5 rounded-full bg-flag-foreground"
                aria-hidden
            />
            {children}
        </span>
    );
}

export function OverdueFlag({ className }: { className?: string }) {
    return (
        <span
            className={cn(
                'inline-flex items-center rounded-full border border-overdue/40 px-2 py-0.5 text-xs font-medium text-overdue',
                className,
            )}
        >
            Overdue
        </span>
    );
}
