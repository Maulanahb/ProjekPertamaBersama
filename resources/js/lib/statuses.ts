import type { BadgeVariant } from '@/Components/Ui/Badge';

export interface StatusMeta {
    label: string;
    variant: BadgeVariant;
}

export const SUPPLY_ORDER_STATUS: Record<string, StatusMeta> = {
    pending: { label: 'Menunggu Konfirmasi', variant: 'warning' },
    confirmed: { label: 'Siap Disiapkan', variant: 'info' },
    preparing: { label: 'Sedang Disiapkan', variant: 'warning' },
    delivered: { label: 'Terkirim', variant: 'success' },
    cancelled: { label: 'Dibatalkan', variant: 'danger' },
};

export const MONTHLY_INVOICE_STATUS: Record<string, StatusMeta> = {
    draft: { label: 'Draf', variant: 'neutral' },
    issued: { label: 'Diterbitkan', variant: 'info' },
    sent: { label: 'Terkirim ke RS', variant: 'info' },
    paid: { label: 'Lunas', variant: 'success' },
    cancelled: { label: 'Dibatalkan', variant: 'danger' },
};

export const ORDER_INTAKE_STATUS: Record<string, StatusMeta> = {
    customer_draft: { label: 'Draf RS', variant: 'neutral' },
    needs_review: { label: 'Perlu Ditinjau', variant: 'warning' },
    approved: { label: 'Masuk Pesanan', variant: 'success' },
    rejected: { label: 'Ditolak', variant: 'danger' },
};

export const SOURCE_TYPE_LABELS: Record<string, string> = {
    text: 'Pesan WA',
    pdf: 'Dokumen PDF',
    image: 'Foto Nota',
    excel: 'Excel',
    csv: 'CSV',
    portal: 'Portal RS',
    api: 'API Eksternal',
    manual: 'Input Manual',
};

export function formatSourceType(source: string | null | undefined): string {
    if (!source) {
        return '-';
    }

    return SOURCE_TYPE_LABELS[source.toLowerCase()] ?? source;
}

export function getSupplyOrderStatus(status: string): StatusMeta {
    return SUPPLY_ORDER_STATUS[status] ?? { label: status, variant: 'neutral' };
}

export function getMonthlyInvoiceStatus(status: string): StatusMeta {
    return MONTHLY_INVOICE_STATUS[status] ?? { label: status, variant: 'neutral' };
}

export function getOrderIntakeStatus(status: string): StatusMeta {
    return ORDER_INTAKE_STATUS[status] ?? { label: status, variant: 'neutral' };
}
