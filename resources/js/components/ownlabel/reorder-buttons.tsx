import { ArrowDown, ArrowUp, Trash2 } from 'lucide-react';
import { Button } from '@/components/ui/button';

export function ReorderButtons({
    index,
    count,
    onMove,
    onRemove,
    label,
}: {
    index: number;
    count: number;
    onMove: (from: number, to: number) => void;
    onRemove: () => void;
    label: string;
}) {
    return (
        <div className="flex items-center">
            <Button
                type="button"
                variant="ghost"
                size="icon"
                disabled={index === 0}
                onClick={() => onMove(index, index - 1)}
                aria-label={`Move ${label} up`}
            >
                <ArrowUp />
            </Button>
            <Button
                type="button"
                variant="ghost"
                size="icon"
                disabled={index === count - 1}
                onClick={() => onMove(index, index + 1)}
                aria-label={`Move ${label} down`}
            >
                <ArrowDown />
            </Button>
            <Button
                type="button"
                variant="ghost"
                size="icon"
                onClick={onRemove}
                aria-label={`Remove ${label}`}
            >
                <Trash2 />
            </Button>
        </div>
    );
}

export function moveItem<T>(items: T[], from: number, to: number): T[] {
    const next = [...items];
    const [item] = next.splice(from, 1);
    next.splice(to, 0, item);

    return next;
}
