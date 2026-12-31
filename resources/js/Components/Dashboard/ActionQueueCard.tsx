import AppLink from '@/Components/Navigation/AppLink';
import Badge from '@/Components/Ui/Badge';
import Icon from '@/Components/Ui/Icon';
import type { ActionQueueItem } from './types';

interface ActionQueueCardProps {
    items?: ActionQueueItem[] | null;
    title?: string;
    subtitle?: string;
}

const SEVERITY_META: Record<
    ActionQueueItem['severity'],
    { label: string; variant: 'danger' | 'warning' | 'info' }
> = {
    critical: { label: 'Mendesak', variant: 'danger' },
    warning: { label: 'Perhatian', variant: 'warning' },
    info: { label: 'Info', variant: 'info' },
};

export default function ActionQueueCard({
    items,
    title = 'Prioritas Tindak Lanjut',
    subtitle = 'Urutan teratas berdasarkan tingkat urgensi operasional.',
}: ActionQueueCardProps) {
    const safeItems = Array.isArray(items) ? items : [];
    if (safeItems.length === 0) {
        return null;
    }

    return (
        <section
            aria-label={title}
            className="bento-card mb-5 overflow-hidden"
        >
            <div className="flex flex-wrap items-center justify-between gap-2 px-4 pt-4 pb-3 sm:px-5">
                <div className="min-w-0">
                    <h2 className="text-sm font-semibold text-ink">{title}</h2>
                    <p className="mt-0.5 text-xs text-muted">{subtitle}</p>
                </div>
                <span className="inline-flex items-center rounded-full bg-lime-pill px-2.5 py-0.5 text-xs font-semibold text-lime-ink">
                    {`${safeItems.length} item`}
                </span>
            </div>

            <ul className="space-y-2.5 px-4 pb-4 sm:px-5">
                {safeItems.map((item) => {
                    const meta = SEVERITY_META[item.severity] ?? SEVERITY_META.info;
                    return (
                        <li
                            key={item.id}
                            className="flex flex-col gap-2.5 rounded-xl border border-lime-border bg-lime-surface px-4 py-3 transition-colors hover:bg-[#EAF6D5] sm:flex-row sm:items-center sm:justify-between"
                        >
                            <div className="min-w-0 flex-1 space-y-1">
                                <div className="flex flex-wrap items-center gap-2">
                                    <span className="inline-flex items-center rounded-full bg-lime-pill px-2 py-0.5 text-xs font-semibold text-lime-ink">
                                        {meta.label}
                                    </span>
                                    <span className="break-words text-xs font-semibold text-ink [overflow-wrap:anywhere]">
                                        {item.title}
                                    </span>
                                </div>
                                <p className="break-words text-xs text-muted [overflow-wrap:anywhere]">
                                    {`${item.detail} · ${item.age_label} · ${item.owner_label}`}
                                </p>
                            </div>
                            <AppLink
                                href={item.href}
                                routeName={item.route_name}
                                className="inline-flex min-h-9 shrink-0 items-center justify-center gap-1.5 self-start rounded-full bg-forest-deep px-4 py-1.5 text-xs font-semibold text-white transition-colors hover:bg-forest-deep-hover focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-secondary/50 sm:self-center"
                            >
                                <span>{item.action_label}</span>
                                <Icon name="arrow-right" className="h-3.5 w-3.5" />
                            </AppLink>
                        </li>
                    );
                })}
            </ul>
        </section>
    );
}
