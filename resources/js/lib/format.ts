const dateFormat = new Intl.DateTimeFormat('en-GB', {
    day: 'numeric',
    month: 'short',
    year: 'numeric',
});

const shortDate = new Intl.DateTimeFormat('en-GB', {
    day: 'numeric',
    month: 'short',
});

const timeFormat = new Intl.DateTimeFormat('en-GB', {
    hour: '2-digit',
    minute: '2-digit',
});

const relative = new Intl.RelativeTimeFormat('en-GB', { numeric: 'auto' });

function toDate(value: string): Date {
    // Plain dates (2026-12-21) are calendar days, not UTC midnight.
    return /^\d{4}-\d{2}-\d{2}$/.test(value)
        ? new Date(`${value}T00:00:00`)
        : new Date(value);
}

export function formatDate(value: string | null | undefined): string {
    if (!value) {
        return '—';
    }

    const date = toDate(value);
    const sameYear = date.getFullYear() === new Date().getFullYear();

    return (sameYear ? shortDate : dateFormat).format(date);
}

export function formatDateTime(value: string | null | undefined): string {
    if (!value) {
        return '—';
    }

    const date = toDate(value);

    return `${formatDate(value)}, ${timeFormat.format(date)}`;
}

/** "3 days ago", "in 2 days", "yesterday" */
export function fromNow(value: string | null | undefined): string {
    if (!value) {
        return '—';
    }

    const diff = toDate(value).getTime() - Date.now();
    const minutes = Math.round(diff / 60000);

    if (Math.abs(minutes) < 1) {
        return 'just now';
    }

    if (Math.abs(minutes) < 60) {
        return relative.format(minutes, 'minute');
    }

    const hours = Math.round(minutes / 60);

    if (Math.abs(hours) < 24) {
        return relative.format(hours, 'hour');
    }

    const days = Math.round(hours / 24);

    if (Math.abs(days) < 30) {
        return relative.format(days, 'day');
    }

    return formatDate(value);
}

export function formatBytes(bytes: number): string {
    if (bytes < 1024) {
        return `${bytes} B`;
    }

    if (bytes < 1024 * 1024) {
        return `${Math.round(bytes / 1024)} KB`;
    }

    return `${(bytes / 1024 / 1024).toFixed(1)} MB`;
}

export function initials(name: string): string {
    return name
        .split(/\s+/)
        .filter(Boolean)
        .slice(0, 2)
        .map((part) => part[0]?.toUpperCase())
        .join('');
}
