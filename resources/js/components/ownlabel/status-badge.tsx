import { Badge } from '@/components/ui/badge';
import type { ProjectStatus } from '@/types';

const styles: Record<ProjectStatus, string> = {
    active: 'border-primary/30 text-primary',
    on_hold: 'border-amber-500/40 text-amber-700 dark:text-amber-300',
    completed: 'border-transparent bg-primary text-primary-foreground',
    cancelled: 'border-border text-muted-foreground line-through',
};

export function StatusBadge({
    status,
    label,
}: {
    status: ProjectStatus;
    label: string;
}) {
    return (
        <Badge variant="outline" className={styles[status]}>
            {label}
        </Badge>
    );
}
