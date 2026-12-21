/**
 * Stage colours, written out in full so Tailwind can see every class.
 */
type StageColor = {
    swatch: string;
    soft: string;
    text: string;
};

const colors: Record<string, StageColor> = {
    slate: {
        swatch: 'bg-slate-500',
        soft: 'bg-slate-500/12',
        text: 'text-slate-700 dark:text-slate-300',
    },
    violet: {
        swatch: 'bg-violet-500',
        soft: 'bg-violet-500/12',
        text: 'text-violet-700 dark:text-violet-300',
    },
    indigo: {
        swatch: 'bg-indigo-500',
        soft: 'bg-indigo-500/12',
        text: 'text-indigo-700 dark:text-indigo-300',
    },
    sky: {
        swatch: 'bg-sky-500',
        soft: 'bg-sky-500/12',
        text: 'text-sky-700 dark:text-sky-300',
    },
    teal: {
        swatch: 'bg-teal-500',
        soft: 'bg-teal-500/12',
        text: 'text-teal-700 dark:text-teal-300',
    },
    emerald: {
        swatch: 'bg-emerald-500',
        soft: 'bg-emerald-500/12',
        text: 'text-emerald-700 dark:text-emerald-300',
    },
    green: {
        swatch: 'bg-green-600',
        soft: 'bg-green-600/12',
        text: 'text-green-700 dark:text-green-300',
    },
    amber: {
        swatch: 'bg-amber-500',
        soft: 'bg-amber-500/14',
        text: 'text-amber-800 dark:text-amber-300',
    },
    orange: {
        swatch: 'bg-orange-500',
        soft: 'bg-orange-500/12',
        text: 'text-orange-700 dark:text-orange-300',
    },
    rose: {
        swatch: 'bg-rose-500',
        soft: 'bg-rose-500/12',
        text: 'text-rose-700 dark:text-rose-300',
    },
    pink: {
        swatch: 'bg-pink-500',
        soft: 'bg-pink-500/12',
        text: 'text-pink-700 dark:text-pink-300',
    },
};

export const stageColorNames = Object.keys(colors);

export function stageColor(name: string | null | undefined): StageColor {
    return colors[name ?? ''] ?? colors.slate;
}
