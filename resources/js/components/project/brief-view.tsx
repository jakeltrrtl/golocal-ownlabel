import { Lock } from 'lucide-react';
import type { BriefItem } from '@/types';
import { AttachmentGrid } from './discussion';

export function BriefView({ items }: { items: BriefItem[] }) {
    const shared = items.filter((item) => !item.director_only);
    const restricted = items.filter((item) => item.director_only);

    return (
        <div className="space-y-8">
            <dl className="grid gap-x-8 gap-y-5 sm:grid-cols-2">
                {shared.map((item) => (
                    <Item key={item.key} item={item} />
                ))}
            </dl>
            {restricted.length > 0 && (
                <section
                    className="space-y-4 rounded-lg border border-dashed p-4"
                    aria-labelledby="restricted"
                >
                    <h3
                        id="restricted"
                        className="flex items-center gap-2 text-sm font-semibold"
                    >
                        <Lock className="size-3.5" aria-hidden /> Directors only
                    </h3>
                    <dl className="grid gap-x-8 gap-y-5 sm:grid-cols-2">
                        {restricted.map((item) => (
                            <Item key={item.key} item={item} />
                        ))}
                    </dl>
                </section>
            )}
        </div>
    );
}

function Item({ item }: { item: BriefItem }) {
    const wide =
        item.type === 'textarea' ||
        item.type === 'files' ||
        item.type === 'claims';

    return (
        <div className={wide ? 'sm:col-span-2' : undefined}>
            <dt className="text-sm text-muted-foreground">{item.label}</dt>
            <dd className="mt-1 text-sm">
                {item.type === 'files' ? (
                    item.files && item.files.length > 0 ? (
                        <AttachmentGrid files={item.files} />
                    ) : (
                        <Empty />
                    )
                ) : item.type === 'claims' ? (
                    item.assets && item.assets.length > 0 ? (
                        <ul className="flex flex-wrap gap-3">
                            {item.assets.map((asset) => (
                                <li
                                    key={asset.id}
                                    className="flex items-center gap-2"
                                >
                                    <img
                                        src={asset.url}
                                        alt=""
                                        className="size-9 object-contain"
                                    />
                                    <span>{asset.name}</span>
                                </li>
                            ))}
                        </ul>
                    ) : (
                        <Empty />
                    )
                ) : item.display ? (
                    <span className="max-w-prose whitespace-pre-line">
                        {item.display}
                    </span>
                ) : (
                    <Empty />
                )}
            </dd>
        </div>
    );
}

function Empty() {
    return <span className="text-muted-foreground">Not given</span>;
}
