import { Link } from '@inertiajs/react';
import type { Paginated } from '@/types/pagination';

export interface PaginationProps<T> {
    paginated: Paginated<T>;
}

function formatLabel(rawLabel: string): string {
    const cleaned = rawLabel
        .replace(/&laquo;/g, '«')
        .replace(/&raquo;/g, '»')
        .replace(/&amp;/g, '&')
        .trim();

    if (cleaned.toLowerCase().includes('previous')) {
        return '« Sebelumnya';
    }
    if (cleaned.toLowerCase().includes('next')) {
        return 'Berikutnya »';
    }

    return cleaned;
}

export default function Pagination<T>({ paginated }: PaginationProps<T>) {
    if (paginated.last_page <= 1) {
        return null;
    }

    return (
        <nav
            role="navigation"
            aria-label="Navigasi halaman"
            className="flex flex-col items-center justify-between gap-3 border-t border-line bg-primary/5 px-6 py-4 sm:flex-row"
        >
            <p className="text-small text-muted">
                Menampilkan{' '}
                <span className="font-semibold text-ink">
                    {paginated.from ?? 0}
                </span>{' '}
                sampai{' '}
                <span className="font-semibold text-ink">
                    {paginated.to ?? 0}
                </span>{' '}
                dari{' '}
                <span className="font-semibold text-ink">
                    {paginated.total}
                </span>{' '}
                data
            </p>

            <div className="flex flex-wrap items-center gap-1">
                {paginated.links.map((link, index) => {
                    const label = formatLabel(link.label);

                    if (!link.url) {
                        return (
                            <span
                                key={`${index}-${label}`}
                                className="inline-flex cursor-not-allowed items-center rounded-lg border border-line bg-white/60 px-3 py-1.5 text-xs font-medium text-muted"
                            >
                                {label}
                            </span>
                        );
                    }

                    return (
                        <Link
                            key={`${index}-${label}`}
                            href={link.url}
                            preserveScroll
                            preserveState
                            aria-label={/^\d+$/.test(label) ? `Halaman ${label}` : undefined}
                            aria-current={link.active ? 'page' : undefined}
                            className={`inline-flex items-center rounded-lg border px-3 py-1.5 text-xs font-medium transition ${
                                link.active
                                    ? 'border-primary bg-primary text-white shadow-sm'
                                    : 'border-outline bg-white text-ink hover:border-primary hover:text-primary'
                            }`}
                        >
                            {label}
                        </Link>
                    );
                })}
            </div>
        </nav>
    );
}
