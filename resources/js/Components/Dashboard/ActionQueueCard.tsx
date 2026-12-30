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
            <div className="flex flex-wrap items-center justify-between gap-2 border-b border-line px-4 py-3.5 sm:px-5">
                <div className="min-w-0">
                    <h2 className="text-sm font-semibold text-ink">{title}</h2>
                    <p className="mt-0.5 text-xs text-muted">{subtitle}</p>
                </div>
                <Badge variant={safeItems.some((i) => i.severity === 'critical') ? 'danger' : 'neutral'}>
                    {`${safeItems.length} item`}
                </Badge>
            </div>

            <ul className="divide-y divide-line">
                {safeItems.map((item) => {
                    const meta = SEVERITY_META[item.severity] ?? SEVERITY_META.info;
                    return (
                        <li
                            key={item.id}
                            className="flex flex-col gap-2.5 px-4 py-3 transition-colors hover:bg-surface-low/50 sm:flex-row sm:items-center sm:justify-between sm:px-5"
                        >
                            <div className="min-w-0 flex-1 space-y-1">
                                <div className="flex flex-wrap items-center gap-2">
                                    <Badge variant={meta.variant}>{meta.label}</Badge>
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
                                className={`inline-flex min-h-9 shrink-0 items-center justify-center gap-1 self-start rounded-full border px-3.5 py-1.5 text-xs font-semibold transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-secondary/50 sm:self-center ${
                                    item.severity === 'critical'
                                        ? 'border-primary bg-primary text-white hover:bg-primary-dark'
                                        : 'border-outline bg-white text-ink hover:bg-surface-low'
                                }`}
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
