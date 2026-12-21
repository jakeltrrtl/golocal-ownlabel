import {
    Tooltip,
    TooltipContent,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import { initials } from '@/lib/format';
import { cn } from '@/lib/utils';
import type { Role, UserSummary } from '@/types';

const roleTone: Record<Role, string> = {
    director: 'bg-primary text-primary-foreground',
    supplier: 'bg-sky-600 text-white',
    mngp: 'bg-amber-500 text-amber-950',
};

export function PersonAvatar({
    person,
    className,
}: {
    person: Pick<UserSummary, 'name' | 'role'>;
    className?: string;
}) {
    return (
        <span
            className={cn(
                'inline-flex size-7 shrink-0 items-center justify-center rounded-full text-[0.65rem] font-semibold ring-2 ring-background',
                roleTone[person.role],
                className,
            )}
            aria-hidden
        >
            {initials(person.name)}
        </span>
    );
}

export function AvatarStack({
    people,
    max = 4,
}: {
    people: UserSummary[];
    max?: number;
}) {
    if (people.length === 0) {
        return (
            <span className="text-xs text-muted-foreground">Nobody yet</span>
        );
    }

    const shown = people.slice(0, max);
    const extra = people.length - shown.length;

    return (
        <div className="flex items-center -space-x-1.5">
            {shown.map((person) => (
                <Tooltip key={person.id}>
                    <TooltipTrigger asChild>
                        <span
                            tabIndex={0}
                            className="rounded-full focus-visible:outline-2 focus-visible:outline-ring"
                        >
                            <PersonAvatar person={person} />
                            <span className="sr-only">{person.name}</span>
                        </span>
                    </TooltipTrigger>
                    <TooltipContent>
                        {person.name}, {person.company ?? person.role_label}
                    </TooltipContent>
                </Tooltip>
            ))}
            {extra > 0 && (
                <span className="inline-flex size-7 items-center justify-center rounded-full bg-muted text-[0.65rem] font-semibold text-muted-foreground ring-2 ring-background">
                    +{extra}
                </span>
            )}
        </div>
    );
}
