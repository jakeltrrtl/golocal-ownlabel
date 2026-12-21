import type { LucideIcon } from 'lucide-react';
import type { ReactNode } from 'react';
import { cn } from '@/lib/utils';

export function EmptyState({
    icon: Icon,
    title,
    children,
    action,
    className,
}: {
    icon?: LucideIcon;
    title: string;
    children?: ReactNode;
    action?: ReactNode;
    className?: string;
}) {
    return (
        <div
            className={cn(
                'flex flex-col items-center justify-center gap-2 rounded-lg border border-dashed px-6 py-10 text-center',
                className,
            )}
        >
            {Icon && (
                <Icon className="size-6 text-muted-foreground" aria-hidden />
            )}
            <p className="font-medium">{title}</p>
            {children && (
                <p className="max-w-sm text-sm text-muted-foreground">
                    {children}
                </p>
            )}
            {action && <div className="mt-2">{action}</div>}
        </div>
    );
}
