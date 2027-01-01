import AppLink from '@/Components/Navigation/AppLink';
import Badge from '@/Components/Ui/Badge';
import Icon from '@/Components/Ui/Icon';
import { formatSourceType } from '@/lib/statuses';
import { formatCompactDate } from '@/lib/units';

export interface PortalIntakeRow {
    id: number;
    source_type: string;
    external_po_number: string | null;
    delivery_date: string | null;
    original_filename: string | null;
    items_count: number;
    submitted_at?: string | null;
    created_at?: string | null;
}

export default function PendingIntakes({ pendingIntakes, dashboard = false }: {
    pendingIntakes: PortalIntakeRow[];
    dashboard?: boolean;
}) {
    if (!pendingIntakes.length) return null;

    return (
        <div className="mb-4 rounded-card border border-amber-200/90 bg-amber-50/40 p-4 shadow-card">
            <div className="mb-2 flex items-center gap-2 text-xs font-semibold text-amber-900">
                <Icon name="clock" className="h-4 w-4 text-amber-600" />
                <span>{`PO Menunggu Verifikasi Admin PT MAS (${pendingIntakes.length})`}</span>
            </div>
            <div className="grid gap-2">
                {pendingIntakes.map((it, index) => (
                    <AppLink
                        key={it.id}
                        href={route('portal.intakes.review', it.id) + (dashboard ? '?from=dashboard' : '')}
                        routeName="portal.intakes.review"
                        className="bento-interactive min-h-10 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-secondary/50 flex flex-wrap items-center justify-between gap-2 rounded-xl border border-amber-200/90 bg-white px-3.5 py-2.5 text-xs shadow-card hover:border-amber-300"
                    >
                        <span className="grid size-7 shrink-0 place-items-center rounded-full bg-amber-100 font-bold tabular-nums text-amber-900">
                            {index + 1}
                        </span>
                        <div className="min-w-0 flex-1">
                            <span className="break-all font-semibold text-ink tabular-nums">{it.external_po_number || `PO #${it.id}`}</span>
                            <span className="ml-2 text-muted">
                                {`${it.delivery_date ? `Kirim ${formatCompactDate(it.delivery_date)}` : formatSourceType(it.source_type)} · ${it.items_count} item`}
                            </span>
                        </div>
                        {index === 0 && <span className="hidden text-xs font-semibold text-amber-900 sm:inline">Terbaru</span>}
                        <Badge variant="warning">Lihat Status</Badge>
                    </AppLink>
                ))}
            </div>
        </div>
    );
}
