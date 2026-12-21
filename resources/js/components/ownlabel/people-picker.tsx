import { ChevronsUpDown } from 'lucide-react';
import { useMemo, useState } from 'react';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import {
    Popover,
    PopoverContent,
    PopoverTrigger,
} from '@/components/ui/popover';
import type { Role, UserSummary } from '@/types';
import { PersonAvatar } from './avatar-stack';

const groups: { role: Role; label: string }[] = [
    { role: 'director', label: 'Go Local directors' },
    { role: 'supplier', label: 'Suppliers' },
    { role: 'mngp', label: 'MNGP' },
];

export function PeoplePicker({
    people,
    value,
    onChange,
    id,
}: {
    people: UserSummary[];
    value: number[];
    onChange: (value: number[]) => void;
    id?: string;
}) {
    const [query, setQuery] = useState('');

    const filtered = useMemo(() => {
        const term = query.trim().toLowerCase();

        return term === ''
            ? people
            : people.filter((person) =>
                  [person.name, person.email, person.company ?? '']
                      .join(' ')
                      .toLowerCase()
                      .includes(term),
              );
    }, [people, query]);

    const selected = people.filter((person) => value.includes(person.id));

    const toggle = (personId: number, checked: boolean) => {
        onChange(
            checked
                ? [...value, personId]
                : value.filter((existing) => existing !== personId),
        );
    };

    return (
        <Popover>
            <PopoverTrigger asChild>
                <Button
                    id={id}
                    variant="outline"
                    className="h-auto min-h-9 w-full justify-between py-1.5 font-normal"
                >
                    <span className="truncate text-left">
                        {selected.length === 0
                            ? 'Choose people'
                            : selected.map((person) => person.name).join(', ')}
                    </span>
                    <ChevronsUpDown className="opacity-50" />
                </Button>
            </PopoverTrigger>
            <PopoverContent
                className="w-(--radix-popover-trigger-width) min-w-72 p-0"
                align="start"
            >
                <div className="border-b p-2">
                    <Input
                        value={query}
                        onChange={(event) => setQuery(event.target.value)}
                        placeholder="Search by name or company"
                        aria-label="Search people"
                    />
                </div>
                <div className="max-h-72 overflow-y-auto p-1">
                    {groups.map((group) => {
                        const members = filtered.filter(
                            (person) => person.role === group.role,
                        );

                        if (members.length === 0) {
                            return null;
                        }

                        return (
                            <div key={group.role} className="py-1">
                                <p className="px-2 py-1 text-xs font-medium text-muted-foreground">
                                    {group.label}
                                </p>
                                {members.map((person) => {
                                    const checked = value.includes(person.id);

                                    return (
                                        <label
                                            key={person.id}
                                            className="flex cursor-pointer items-center gap-2.5 rounded-md px-2 py-1.5 text-sm hover:bg-accent"
                                        >
                                            <Checkbox
                                                checked={checked}
                                                onCheckedChange={(state) =>
                                                    toggle(
                                                        person.id,
                                                        state === true,
                                                    )
                                                }
                                            />
                                            <PersonAvatar
                                                person={person}
                                                className="size-6 ring-0"
                                            />
                                            <span className="min-w-0 flex-1">
                                                <span className="block truncate">
                                                    {person.name}
                                                </span>
                                                {person.company && (
                                                    <span className="block truncate text-xs text-muted-foreground">
                                                        {person.company}
                                                    </span>
                                                )}
                                            </span>
                                        </label>
                                    );
                                })}
                            </div>
                        );
                    })}
                    {filtered.length === 0 && (
                        <p className="px-2 py-6 text-center text-sm text-muted-foreground">
                            Nobody matches “{query}”.
                        </p>
                    )}
                </div>
            </PopoverContent>
        </Popover>
    );
}
