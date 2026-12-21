import { Head, Link, usePage } from '@inertiajs/react';
import AppLogoIcon from '@/components/app-logo-icon';
import { Button } from '@/components/ui/button';
import { dashboard, login } from '@/routes';

const copy: Record<number, { title: string; body: string }> = {
    403: {
        title: "You don't have access to this page",
        body: 'Projects are only open to the people assigned to them. Ask a Go Local director if you need access.',
    },
    404: {
        title: 'Page not found',
        body: 'The link may be out of date, or the item has been removed.',
    },
    500: {
        title: 'Something went wrong',
        body: 'The error has been logged. Try again in a moment.',
    },
    503: {
        title: 'Down for maintenance',
        body: 'The studio will be back shortly.',
    },
};

export default function ErrorPage({ status }: { status: number }) {
    const { auth } = usePage().props;
    const message = copy[status] ?? copy[500];

    return (
        <div className="flex min-h-svh items-center justify-center bg-background p-6">
            <Head title={message.title} />
            <div className="flex max-w-md flex-col items-start gap-5">
                <div className="flex size-10 items-center justify-center rounded-md bg-primary text-primary-foreground">
                    <AppLogoIcon className="size-6" />
                </div>
                <div className="space-y-2">
                    <p className="text-sm text-muted-foreground tabular-nums">
                        Error {status}
                    </p>
                    <h1 className="text-2xl font-semibold tracking-tight">
                        {message.title}
                    </h1>
                    <p className="text-muted-foreground">{message.body}</p>
                </div>
                <Button asChild>
                    {auth?.user ? (
                        <Link href={dashboard()}>Back to the dashboard</Link>
                    ) : (
                        <Link href={login()}>Log in</Link>
                    )}
                </Button>
            </div>
        </div>
    );
}
