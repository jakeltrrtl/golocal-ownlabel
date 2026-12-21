import { Link } from '@inertiajs/react';
import { ChevronLeft, ChevronRight } from 'lucide-react';
import { Button } from '@/components/ui/button';
import type { Paginated } from '@/types';

export function Pagination({
    page,
    noun = ['project', 'projects'],
}: {
    page: Paginated<unknown>;
    noun?: [singular: string, plural: string];
}) {
    if (page.total === 0) {
        return null;
    }

    return (
        <nav
            className="flex items-center justify-between gap-4 text-sm"
            aria-label="Pagination"
        >
            <p className="text-muted-foreground tabular-nums">
                {page.total === 1
                    ? `1 ${noun[0]}`
                    : `${page.from}–${page.to} of ${page.total} ${noun[1]}`}
            </p>
            {page.last_page > 1 && (
                <div className="flex gap-2">
                    <Button
                        variant="outline"
                        size="sm"
                        asChild={page.prev_page_url !== null}
                        disabled={page.prev_page_url === null}
                    >
                        {page.prev_page_url ? (
                            <Link href={page.prev_page_url} preserveScroll>
                                <ChevronLeft /> Previous
                            </Link>
                        ) : (
                            <span>
                                <ChevronLeft /> Previous
                            </span>
                        )}
                    </Button>
                    <Button
                        variant="outline"
                        size="sm"
                        asChild={page.next_page_url !== null}
                        disabled={page.next_page_url === null}
                    >
                        {page.next_page_url ? (
                            <Link href={page.next_page_url} preserveScroll>
                                Next <ChevronRight />
                            </Link>
                        ) : (
                            <span>
                                Next <ChevronRight />
                            </span>
                        )}
                    </Button>
                </div>
            )}
        </nav>
    );
}
