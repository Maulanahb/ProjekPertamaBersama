import { Form, router, useForm, usePage } from '@inertiajs/react';
import { useEffect, useMemo, useState } from 'react';
import ConfirmDialog from '@/Components/Feedback/ConfirmDialog';
import ErrorSummary from '@/Components/Feedback/ErrorSummary';
import { DateInput, FORM_LABEL_CLASS, FormField, parseDate, RequiredFieldsLegend, RupiahInput, TextareaInput, TextInput } from '@/Components/Forms/FormInputs';
import AdminFlowTabs from '@/Components/Navigation/AdminFlowTabs';
import AppLink from '@/Components/Navigation/AppLink';
import { Alert, AlertDescription, AlertTitle } from '@/Components/Ui/Alert';
import Badge from '@/Components/Ui/Badge';
import Button from '@/Components/Ui/Button';
import Card from '@/Components/Ui/Card';
import Icon from '@/Components/Ui/Icon';
import PageHeader from '@/Components/Ui/PageHeader';
import ErpLayout from '@/Layouts/ErpLayout';
import { getMonthlyInvoiceStatus } from '@/lib/statuses';
import { formatCompactDate, formatCompactDateTime, formatPeriodMonth, formatRupiah } from '@/lib/units';
import { useFormDraft } from '@/lib/useFormDraft';
import type { MonthlyInvoiceAuditEvent, MonthlyInvoiceRow } from '@/types/ptmas';

interface Invoice extends MonthlyInvoiceRow {
    can_discard_draft?: boolean;
    customer_address?: string | null;
    issued_at?: string | null;
    issued_by_name?: string | null;
    sent_at?: string | null;
    sent_by_name?: string | null;
    paid_by_name?: string | null;
    payment_reference?: string | null;
    has_payment_proof: boolean;
    payment_proof_name?: string | null;
    payment_proof_url?: string | null;
    payment_check_note?: string | null;
    pdf_url: string;
    xlsx_url?: string;
    audit_trail: MonthlyInvoiceAuditEvent[];
    orders: Array<{
        id: number;
        order_number: string;
        nota_number: string | null;
        nota_category?: string | null;
        external_po_number: string | null;
        intake_id: number | null;
        order_date: string;
        realization_date: string | null;
        scheduled_delivery_date: string;
        status: string;
        items_count: number;
        total_sell_amount: number;
        billing_dispute_reason: string | null;
        price_period_labels: string[];
        order_url: string;
        nota_pdf_url: string | null;
        intake_url: string | null;
    }>;
}

interface Props {
    invoice: Invoice;
    today: string;
    backUrl?: string;
    backLabel?: string;
    listUrl?: string;
    returnQuery?: Record<string, string | number>;
}

function createOperationId(): string {
    if (typeof crypto !== 'undefined' && typeof crypto.randomUUID === 'function') {
        return crypto.randomUUID();
    }

    return `corr-${Date.now()}-${Math.random().toString(36).slice(2, 10)}`;
}

const steps = ['draft', 'issued', 'sent', 'paid'];
const ALLOWED_PROOF_EXTENSIONS = new Set(['pdf', 'jpg', 'jpeg', 'png', 'webp']);

function validateProofFile(file: File | null, required: boolean): string | null {
    if (!file) {
        return required ? 'Berkas bukti transfer wajib dipilih.' : null;
    }
    if (file.size > 5 * 1024 * 1024) {
        return 'Ukuran bukti transfer maksimal 5 MB.';
    }
    const ext = file.name.split('.').pop()?.toLowerCase() ?? '';
    if (!ALLOWED_PROOF_EXTENSIONS.has(ext)) {
        return 'Format bukti transfer harus PDF, JPG, JPEG, PNG, atau WEBP.';
    }
    return null;
}

function focusFirstField(ids: string[]): void {
    const first = ids[0];
    if (!first) {
        return;
    }
    window.requestAnimationFrame(() => {
        const target = document.getElementById(first);
        if (target) {
            target.scrollIntoView({ behavior: 'smooth', block: 'center' });
            target.focus();
        }
    });
}

function InvoiceActions({ invoice, today, returnQuery = {} }: Props) {
    const base = `/monthly-invoices/${invoice.id}`;
    const [confirmDiscard, setConfirmDiscard] = useState(false);
    const [discarding, setDiscarding] = useState(false);
    const discardQuery = (() => {
        const params = new URLSearchParams();
        for (const [key, val] of Object.entries(returnQuery)) {
            if (val !== '' && val !== null && val !== undefined) {
                params.set(key, String(val));
            }
        }
        const qs = params.toString();
        return qs ? `?${qs}` : '';
    })();

    if (invoice.status === 'draft') {
        const lastRealization = invoice.orders.reduce((latest, order) => {
            const date = order.realization_date ?? order.scheduled_delivery_date;
            return date > latest ? date : latest;
        }, '');
        const discardDraft = () => {
            if (discarding || !invoice.can_discard_draft) {
                return;
            }

            setDiscarding(true);
            router.delete(`${base}/draft${discardQuery}`, {
                onFinish: () => {
                    setDiscarding(false);
                    setConfirmDiscard(false);
                },
            });
        };

        return (
            <Card className="space-y-4">
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <h2 id="issue-heading" className="text-h3 text-ink">Penerbitan Invoice</h2>
                    <div className="flex flex-wrap gap-2">
                        <Form method="post" action={`${base}/refresh-draft`} aria-label="Rekap ulang draf">
                            {({ processing }) => (
                                <Button type="submit" variant="outline" loading={processing}>Rekap Ulang Draf</Button>
                            )}
                        </Form>
                        {invoice.can_discard_draft && (
                            <Button variant="danger" aria-haspopup="dialog" loading={discarding} onClick={() => setConfirmDiscard(true)}>
                                <Icon name="trash" className="h-4 w-4" /> Buang Draf
                            </Button>
                        )}
                    </div>
                </div>
                {lastRealization && (
                    <p id="issue-date-hint" className="text-sm text-muted">
                        Tanggal terbit paling awal mengikuti realisasi terakhir pada {formatCompactDate(lastRealization)}.
                    </p>
                )}
                <Form method="post" action={`${base}/issue`} aria-labelledby="issue-heading">
                    {({ processing, errors }) => (
                        <div className="space-y-2">
                            <RequiredFieldsLegend />
                            <div className="grid items-end gap-4 lg:grid-cols-[auto_minmax(0,1fr)_auto]">
                                <FormField htmlFor="issue-date" label="Tanggal terbit" required error={errors.issue_date}>
                                    <DateInput
                                        id="issue-date" name="issue_date" required min={lastRealization || undefined} max={today}
                                        aria-describedby={lastRealization ? 'issue-date-hint' : undefined}
                                        defaultValue={invoice.issue_date && invoice.issue_date >= lastRealization ? invoice.issue_date : today}
                                    />
                                </FormField>
                                <FormField htmlFor="issue-notes" label="Catatan internal — tidak tercetak di PDF (opsional)" error={errors.notes}>
                                    <TextInput id="issue-notes" name="notes" maxLength={1000} defaultValue={invoice.notes ?? ''} />
                                </FormField>
                                <Button type="submit" className="min-h-11" loading={processing}>Terbitkan Invoice</Button>
                            </div>
                        </div>
                    )}
                </Form>
                {invoice.can_discard_draft && (
                    <ConfirmDialog
                        open={confirmDiscard}
                        loading={discarding}
                        tone="danger"
                        eyebrow="Hapus Draf Invoice"
                        title="Buang draf invoice ini?"
                        subjectLabel="Nomor Invoice"
                        subject={invoice.invoice_number}
                        message="Draf ini akan dihapus permanen. Seluruh nota pada draf ini dilepas; nota yang memenuhi syarat kembali siap ditagih, dan file bukti pembayaran (jika ada) dibersihkan."
                        confirmLabel="Ya, Buang Draf"
                        onCancel={() => setConfirmDiscard(false)}
                        onConfirm={discardDraft}
                    />
                )}
            </Card>
        );
    }

    if (invoice.status === 'issued') {
        return (
            <Card className="space-y-3">
                <h2 id="send-heading" className="text-h3 text-ink">Konfirmasi Pengiriman</h2>
                <p className="text-sm text-muted">Tandai setelah invoice dikirim kepada rumah sakit, misalnya melalui WhatsApp.</p>
                <Form method="post" action={`${base}/mark-sent`} aria-labelledby="send-heading">
                    {({ processing, errors }) => (
                        <div className="grid items-end gap-4 sm:grid-cols-[minmax(0,1fr)_auto]">
                            <FormField htmlFor="sent-note" label="Keterangan pengiriman (opsional)" error={errors.sent_note}>
                                <TextInput id="sent-note" name="sent_note" maxLength={255} />
                            </FormField>
                            <Button type="submit" className="min-h-11" loading={processing}>Tandai Terkirim ke RS</Button>
                        </div>
                    )}
                </Form>
            </Card>
        );
    }

    return null;
}

function InvoiceOrders({
    invoice,
    returnQuery = {},
}: {
    invoice: Invoice;
    returnQuery?: Record<string, string | number>;
}) {
    const orderShowHref = (orderUrl: string) => {
        const params = new URLSearchParams({
            from: 'monthly-invoice',
            invoice_id: String(invoice.id),
        });
        if (returnQuery.customer_id) params.set('mi_customer_id', String(returnQuery.customer_id));
        if (returnQuery.billing_period) params.set('mi_period', String(returnQuery.billing_period));
        if (returnQuery.period_start && returnQuery.period_end) {
            params.set('mi_period_start', String(returnQuery.period_start));
            params.set('mi_period_end', String(returnQuery.period_end));
        }
        if (returnQuery.status) params.set('mi_status', String(returnQuery.status));
        const sep = orderUrl.includes('?') ? '&' : '?';
        return `${orderUrl}${sep}${params.toString()}`;
    };

    return (
        <Card padding={false} className="overflow-hidden">
            <h2 id="order-heading" className="border-b border-line px-5 py-4 text-h3 text-ink">
                {`Rincian Nota Terekap (${invoice.nota_count})`}
            </h2>

            {/* Mobile stacked cards */}
            <div className="divide-y divide-line md:hidden">
                {!invoice.orders.length ? (
                    <p className="px-4 py-6 text-center text-xs text-muted">Belum ada nota dalam invoice ini.</p>
                ) : (
                    invoice.orders.map((order) => (
                        <div key={order.id} className="space-y-2 p-4 text-xs">
                            <div className="flex items-start justify-between gap-2">
                                <div className="min-w-0">
                                    <p className="font-mono font-bold text-ink">{order.nota_number || order.order_number}</p>
                                    {order.external_po_number && <p className="text-[11px] text-muted">{`PO ${order.external_po_number}`}</p>}
                                    <p className="text-[11px] text-muted tabular-nums">
                                        {`${order.realization_date ? 'Realisasi' : 'Acuan jadwal lama'} ${formatCompactDate(order.realization_date ?? order.scheduled_delivery_date)} · ${order.items_count} item`}
                                    </p>
                                </div>
                                <p className="shrink-0 font-bold text-ink tabular-nums">{formatRupiah(order.total_sell_amount)}</p>
                            </div>
                            <div className="flex flex-wrap gap-1">
                                {order.nota_category && <Badge variant="info">{order.nota_category}</Badge>}
                                {order.billing_dispute_reason && <Badge variant="warning">Berselisih</Badge>}
                            </div>
                            {order.billing_dispute_reason && (
                                <p className="text-warning-text">{order.billing_dispute_reason}</p>
                            )}
                            <div className="flex flex-wrap gap-3 pt-1 font-semibold text-primary">
                                <AppLink href={orderShowHref(order.order_url)} routeName="supply-orders.show" className="inline-flex min-h-8 items-center hover:underline">Lihat Pesanan</AppLink>
                                {order.nota_pdf_url && <a href={order.nota_pdf_url} target="_blank" rel="noreferrer" className="inline-flex min-h-8 items-center hover:underline">Unduh Nota PDF</a>}
                                {order.intake_url && <AppLink href={order.intake_url} routeName="order-intakes.review" className="inline-flex min-h-8 items-center hover:underline">Lihat Sumber PO</AppLink>}
                            </div>
                        </div>
                    ))
                )}
            </div>

            {/* Desktop table */}
            <div className="table-region hidden max-h-[60vh] overflow-x-auto md:block" tabIndex={0} role="region" aria-labelledby="order-heading">
                <table className="w-full min-w-[1050px] text-left text-small text-ink">
                    <thead className="sticky top-0 z-10 bg-canvas text-xs text-muted [&_th]:px-4 [&_th]:py-3">
                        <tr>
                            <th scope="col">Tgl Realisasi</th>
                            <th scope="col">Tgl PO</th>
                            <th scope="col">No. Nota PT MAS</th>
                            <th scope="col">Ref. PO RS</th>
                            <th scope="col">Periode Harga</th>
                            <th scope="col" className="text-right">Item</th>
                            <th scope="col" className="text-right">Nominal Nota</th>
                            <th scope="col">Aksi</th>
                        </tr>
                    </thead>
                    <tbody className="divide-y divide-line [&_td]:px-4 [&_td]:py-3">
                        {!invoice.orders.length && (
                            <tr><td colSpan={8} className="text-center text-muted">Belum ada nota dalam invoice ini.</td></tr>
                        )}
                        {invoice.orders.map((order) => (
                            <tr key={order.id} className="align-top hover:bg-canvas">
                                <td className="whitespace-nowrap tabular-nums">{!order.realization_date && 'Acuan jadwal lama '}{formatCompactDate(order.realization_date ?? order.scheduled_delivery_date)}</td>
                                <td className="whitespace-nowrap tabular-nums">{formatCompactDate(order.order_date)}</td>
                                <th scope="row" className="max-w-60 break-words px-4 py-3 text-xs">
                                    <span className="font-mono">{order.nota_number || order.order_number}</span>
                                    {order.nota_category && (
                                        <div className="mt-1">
                                            <Badge variant="info">{order.nota_category}</Badge>
                                        </div>
                                    )}
                                    {order.billing_dispute_reason && (
                                        <div className="mt-2 space-y-1">
                                            <Badge variant="warning">Berselisih</Badge>
                                            <p className="font-normal text-warning-text">{order.billing_dispute_reason}</p>
                                        </div>
                                    )}
                                </th>
                                <td className="max-w-48 break-words">{order.external_po_number || '-'}</td>
                                <td>{order.price_period_labels.map((label) => label.split(' s.d. ').map(formatCompactDate).join(' – ')).join(', ') || '-'}</td>
                                <td className="text-right tabular-nums">{order.items_count}</td>
                                <td className="whitespace-nowrap text-right font-semibold tabular-nums">{formatRupiah(order.total_sell_amount)}</td>
                                <td>
                                    <div className="flex flex-wrap gap-x-3 gap-y-2 whitespace-nowrap text-xs font-semibold text-primary">
                                        <AppLink href={orderShowHref(order.order_url)} routeName="supply-orders.show" className="inline-flex min-h-8 items-center hover:underline focus-visible:ring-2 focus-visible:ring-primary">Lihat Pesanan</AppLink>
                                        {order.nota_pdf_url && <a href={order.nota_pdf_url} target="_blank" rel="noreferrer" className="inline-flex min-h-8 items-center hover:underline focus-visible:ring-2 focus-visible:ring-primary">Unduh Nota PDF</a>}
                                        {order.intake_url && <AppLink href={order.intake_url} routeName="order-intakes.review" className="inline-flex min-h-8 items-center hover:underline focus-visible:ring-2 focus-visible:ring-primary">Lihat Sumber PO</AppLink>}
                                    </div>
                                </td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>
        </Card>
    );
}

function ProofField({ id, required, error, resetSignal = 0, onChange }: {
    id: string;
    required: boolean;
    error?: string;
    resetSignal?: number;
    onChange: (file: File | null) => void;
}) {
    const [fileName, setFileName] = useState('');
    const errorId = `${id}-error`;

    useEffect(() => {
        if (resetSignal > 0) {
            setFileName('');
        }
    }, [resetSignal]);

    return (
        <div>
            <span id={`${id}-label`} className={FORM_LABEL_CLASS}>
                {required ? 'Bukti transfer' : 'Bukti transfer (opsional)'}{' '}
                {required && (
                    <>
                        <span aria-hidden="true" className="text-danger-text">*</span>
                        <span className="sr-only"> (wajib diisi)</span>
                    </>
                )}
            </span>
            <div
                className={`flex flex-wrap items-center gap-3 rounded-input border border-dashed bg-canvas px-3 py-2.5 focus-within:ring-2 focus-within:ring-primary ${
                    error ? 'border-danger-text' : 'border-outline'
                }`}
            >
                <input
                    id={id}
                    name="payment_proof"
                    type="file"
                    required={required}
                    aria-required={required || undefined}
                    accept=".pdf,.jpg,.jpeg,.png,.webp"
                    aria-labelledby={`${id}-label ${id}-trigger`}
                    aria-invalid={Boolean(error)}
                    aria-describedby={error ? `${id}-hint ${errorId}` : `${id}-hint`}
                    className="peer sr-only"
                    onChange={(event) => {
                        const file = event.currentTarget.files?.[0] ?? null;
                        setFileName(file?.name ?? '');
                        onChange(file);
                    }}
                />
                <label
                    id={`${id}-trigger`}
                    htmlFor={id}
                    className="inline-flex min-h-8 cursor-pointer items-center gap-1.5 rounded-lg border border-outline bg-white px-3 py-1.5 text-xs font-semibold text-ink hover:bg-slate-50 peer-focus-visible:ring-2 peer-focus-visible:ring-primary peer-focus-visible:ring-offset-2"
                >
                    <Icon name="inbox" className="h-3.5 w-3.5" />
                    Pilih Berkas Bukti
                </label>
                <span role="status" className="min-w-0 break-all text-xs text-muted">
                    {fileName || 'Belum ada berkas dipilih'}
                </span>
            </div>
            <p id={`${id}-hint`} className="mt-1 text-xs text-muted">PDF, JPG, JPEG, PNG, atau WEBP. Maksimal 5 MB.</p>
            {error && (
                <p id={errorId} role="alert" className="mt-1 text-xs font-medium text-danger-text">
                    {error}
                </p>
            )}
        </div>
    );
}

function PaymentForms({ invoice, today }: Props) {
    const base = `/monthly-invoices/${invoice.id}`;
    const proof = useForm({ payment_proof: null as File | null });
    const payment = useForm({
        paid_date: today,
        paid_amount: String(invoice.total_amount),
        payment_reference: '',
        payment_proof: null as File | null,
    });
    const [proofClientError, setProofClientError] = useState('');
    const [proofResetSignal, setProofResetSignal] = useState(0);
    const [paidClientErrors, setPaidClientErrors] = useState<Record<string, string>>({});
    const [paidProofResetSignal, setPaidProofResetSignal] = useState(0);

    const { auth } = usePage().props;
    const canMarkPaid = Boolean(auth.permissions['ptmas.invoices.mark_paid']);
    const canVerifyPayment = canMarkPaid && invoice.status === 'sent';

    const paymentDraftData = useMemo(
        () => ({
            paid_date: payment.data.paid_date,
            paid_amount: payment.data.paid_amount,
            payment_reference: payment.data.payment_reference,
        }),
        [payment.data.paid_date, payment.data.paid_amount, payment.data.payment_reference],
    );

    const paymentDraftDirty =
        canVerifyPayment &&
        (payment.data.paid_date !== today ||
            payment.data.paid_amount !== String(invoice.total_amount) ||
            payment.data.payment_reference !== '');

    const { clearDraft: clearPaymentDraft, notice: paymentDraftNotice } = useFormDraft<
        typeof paymentDraftData
    >({
        key: `monthly-invoice:payment:${invoice.id}`,
        data: paymentDraftData,
        dirty: paymentDraftDirty,
        enabled: canVerifyPayment,
        hasFiles: true,
        version: String(invoice.total_amount),
        restore: (saved) => {
            if (!saved || typeof saved !== 'object') {
                return;
            }
            payment.setData((prev) => ({
                ...prev,
                paid_date: typeof saved.paid_date === 'string' ? saved.paid_date : prev.paid_date,
                paid_amount: typeof saved.paid_amount === 'string' ? saved.paid_amount : prev.paid_amount,
                payment_reference:
                    typeof saved.payment_reference === 'string'
                        ? saved.payment_reference
                        : prev.payment_reference,
                payment_proof: prev.payment_proof,
            }));
        },
        onDiscard: () => {
            payment.setData((prev) => ({
                ...prev,
                paid_date: today,
                paid_amount: String(invoice.total_amount),
                payment_reference: '',
            }));
            setPaidClientErrors({});
        },
    });

    const proofError = proofClientError || proof.errors.payment_proof;
    const paidDateError = paidClientErrors.paid_date || payment.errors.paid_date;
    const paidAmountError = paidClientErrors.paid_amount || payment.errors.paid_amount;
    const paidRefError = paidClientErrors.payment_reference || payment.errors.payment_reference;
    const paidProofError = paidClientErrors.payment_proof || payment.errors.payment_proof;

    const clearPaidFieldError = (field: string) => {
        setPaidClientErrors((prev) => {
            if (!(field in prev)) {
                return prev;
            }
            const next = { ...prev };
            delete next[field];
            return next;
        });
    };

    return (
        <div className="space-y-4 border-t border-line pt-5">
            {paymentDraftNotice}
            <div className="grid gap-6 lg:grid-cols-2">
                <form
                    noValidate
                    method="post" action={`${base}/payment-proof`} encType="multipart/form-data"
                    aria-labelledby="proof-heading" className="min-w-0 space-y-4"
                    onSubmit={(event) => {
                        event.preventDefault();
                        const fileErr = validateProofFile(proof.data.payment_proof, true);
                        if (fileErr) {
                            setProofClientError(fileErr);
                            focusFirstField(['proof-only']);
                            return;
                        }
                        setProofClientError('');
                        const form = event.currentTarget;
                        proof.post(form.action, {
                            forceFormData: true,
                            preserveScroll: true,
                            onSuccess: (page) => {
                                const flash = (page.props as { flash?: { error?: string } }).flash;
                                if (!flash?.error) {
                                    form.reset();
                                    proof.reset();
                                    setProofClientError('');
                                    setProofResetSignal((n) => n + 1);
                                }
                            },
                            onError: () => {
                                focusFirstField(['proof-only']);
                            },
                        });
                    }}
                >
                    <h3 id="proof-heading" className="font-semibold text-ink">Simpan Bukti Transfer</h3>
                    <p className="text-sm text-muted">Unggah bukti untuk diperiksa kemudian. Unggahan ini tidak otomatis melunasi invoice.</p>
                    <RequiredFieldsLegend />
                    <ProofField
                        id="proof-only"
                        required
                        error={proofError}
                        resetSignal={proofResetSignal}
                        onChange={(file) => {
                            proof.setData('payment_proof', file);
                            setProofClientError(validateProofFile(file, false) ?? '');
                        }}
                    />
                    <Button type="submit" variant="outline" loading={proof.processing} disabled={payment.processing}>
                        Unggah Bukti Saja (Belum Lunas)
                    </Button>
                </form>

                {!canMarkPaid ? (
                    <div className="min-w-0 space-y-2 rounded-input border border-line bg-canvas p-4 text-sm text-muted">
                        <h3 id="paid-heading" className="font-semibold text-ink">Verifikasi Dana Masuk</h3>
                        <p>Verifikasi pelunasan akhir dilakukan oleh Super Admin (Pemilik). Anda tetap dapat mengunggah bukti transfer di sisi kiri.</p>
                    </div>
                ) : invoice.status === 'sent' ? (
                    <form
                        noValidate
                        method="post" action={`${base}/mark-paid`} encType="multipart/form-data"
                        aria-labelledby="paid-heading" className="min-w-0 space-y-4"
                        onSubmit={(event) => {
                            event.preventDefault();
                            const form = event.currentTarget;
                            const nextErrors: Record<string, string> = {};
                            const invalidIds: string[] = [];

                            const paidDateInput = form.querySelector<HTMLInputElement>('#paid-date');
                            const rawPaidDate = paidDateInput?.value.trim() ?? '';
                            if (rawPaidDate === '') {
                                nextErrors.paid_date = 'Tanggal bayar wajib diisi.';
                                invalidIds.push('paid-date');
                            } else {
                                const parsed = parseDate(rawPaidDate);
                                if (parsed.error) {
                                    nextErrors.paid_date = 'Format tanggal bayar tidak valid. Gunakan format hh/bb/tttt.';
                                    invalidIds.push('paid-date');
                                } else if (parsed.iso > today) {
                                    nextErrors.paid_date = 'Tanggal bayar tidak boleh melebihi hari ini.';
                                    invalidIds.push('paid-date');
                                }
                            }

                            const paidAmountInput = form.querySelector<HTMLInputElement>('#paid-amount');
                            const rawPaidAmount = payment.data.paid_amount.trim();
                            const parsedAmount = Number(rawPaidAmount);
                            if (paidAmountInput?.validity?.badInput) {
                                nextErrors.paid_amount = 'Nominal dana masuk harus berupa angka yang valid.';
                                invalidIds.push('paid-amount');
                            } else if (rawPaidAmount === '') {
                                nextErrors.paid_amount = 'Nominal dana masuk wajib diisi.';
                                invalidIds.push('paid-amount');
                            } else if (!Number.isFinite(parsedAmount) || parsedAmount < 0) {
                                nextErrors.paid_amount = 'Nominal dana masuk harus berupa angka nol atau lebih.';
                                invalidIds.push('paid-amount');
                            }

                            if (payment.data.payment_reference.length > 120) {
                                nextErrors.payment_reference = 'Referensi pembayaran maksimal 120 karakter.';
                                invalidIds.push('payment-ref');
                            }

                            const optProofErr = validateProofFile(payment.data.payment_proof, false);
                            if (optProofErr) {
                                nextErrors.payment_proof = optProofErr;
                                invalidIds.push('paid-proof');
                            }

                            setPaidClientErrors(nextErrors);
                            if (invalidIds.length > 0) {
                                focusFirstField(invalidIds);
                                return;
                            }

                            payment.post(form.action, {
                                forceFormData: true,
                                preserveScroll: true,
                                onSuccess: (page) => {
                                    const flash = (page.props as { flash?: { error?: string } }).flash;
                                    if (!flash?.error) {
                                        clearPaymentDraft();
                                        form.reset();
                                        payment.reset('payment_proof');
                                        setPaidClientErrors({});
                                        setPaidProofResetSignal((n) => n + 1);
                                    }
                                },
                                onError: (errs) => {
                                    const serverFocus: string[] = [];
                                    if (errs.paid_date) serverFocus.push('paid-date');
                                    if (errs.paid_amount) serverFocus.push('paid-amount');
                                    if (errs.payment_reference) serverFocus.push('payment-ref');
                                    if (errs.payment_proof) serverFocus.push('paid-proof');
                                    focusFirstField(serverFocus);
                                },
                            });
                        }}
                    >
                        <h3 id="paid-heading" className="font-semibold text-ink">Verifikasi Dana Masuk</h3>
                        <p className="text-sm text-muted">Cocokkan dana masuk dengan total tagihan. Jika nominal berbeda, invoice tetap belum lunas.</p>
                        <RequiredFieldsLegend />
                        <div className="grid gap-3 sm:grid-cols-2">
                            <FormField htmlFor="paid-date" label="Tanggal bayar" required>
                                <DateInput
                                    id="paid-date"
                                    name="paid_date"
                                    required
                                    max={today}
                                    value={payment.data.paid_date}
                                    aria-invalid={Boolean(paidDateError)}
                                    aria-describedby={paidDateError ? 'paid-date-error' : undefined}
                                    onChange={(iso) => {
                                        payment.setData('paid_date', iso);
                                        clearPaidFieldError('paid_date');
                                    }}
                                />
                                {paidDateError && (
                                    <p id="paid-date-error" role="alert" className="mt-1 text-xs font-medium text-danger-text">
                                        {paidDateError}
                                    </p>
                                )}
                            </FormField>
                            <FormField htmlFor="paid-amount" label="Dana masuk (Rp)" required>
                                <RupiahInput
                                    id="paid-amount"
                                    name="paid_amount"
                                    allowDecimal
                                    required
                                    placeholder="Contoh: 1.500.000"
                                    value={payment.data.paid_amount}
                                    aria-invalid={Boolean(paidAmountError)}
                                    aria-describedby={paidAmountError ? 'paid-amount-error' : undefined}
                                    className={`text-right ${paidAmountError ? 'border-danger-text' : ''}`}
                                    onValueChange={(raw) => {
                                        payment.setData('paid_amount', raw);
                                        clearPaidFieldError('paid_amount');
                                    }}
                                />
                                {paidAmountError && (
                                    <p id="paid-amount-error" role="alert" className="mt-1 text-xs font-medium text-danger-text">
                                        {paidAmountError}
                                    </p>
                                )}
                            </FormField>
                        </div>
                        <FormField htmlFor="payment-ref" label="Referensi pembayaran (opsional)">
                            <TextInput
                                id="payment-ref"
                                name="payment_reference"
                                maxLength={120}
                                value={payment.data.payment_reference}
                                aria-invalid={Boolean(paidRefError)}
                                aria-describedby={paidRefError ? 'payment-ref-error' : undefined}
                                className={paidRefError ? 'border-danger-text' : ''}
                                onChange={(event) => {
                                    payment.setData('payment_reference', event.target.value);
                                    clearPaidFieldError('payment_reference');
                                }}
                            />
                            {paidRefError && (
                                <p id="payment-ref-error" role="alert" className="mt-1 text-xs font-medium text-danger-text">
                                    {paidRefError}
                                </p>
                            )}
                        </FormField>
                        <ProofField
                            id="paid-proof"
                            required={false}
                            error={paidProofError}
                            resetSignal={paidProofResetSignal}
                            onChange={(file) => {
                                payment.setData('payment_proof', file);
                                const fileErr = validateProofFile(file, false);
                                setPaidClientErrors((prev) => {
                                    if (!fileErr) {
                                        if (!('payment_proof' in prev)) return prev;
                                        const next = { ...prev };
                                        delete next.payment_proof;
                                        return next;
                                    }
                                    return { ...prev, payment_proof: fileErr };
                                });
                            }}
                        />
                        <Button type="submit" loading={payment.processing} disabled={proof.processing}>Verifikasi Pembayaran</Button>
                    </form>
                ) : (
                    <div className="min-w-0 space-y-2 rounded-input border border-info-border bg-info-bg p-4 text-sm text-info-text">
                        <h3 id="paid-heading" className="font-semibold">Verifikasi Dana Masuk</h3>
                        <p>Tandai invoice sebagai Terkirim terlebih dahulu sebelum mencatat pelunasan.</p>
                    </div>
                )}
            </div>
        </div>
    );
}

function PaymentPanel({ invoice, today }: Props) {
    return (
        <Card className="space-y-4">
            <h2 className="text-h3 text-ink">Verifikasi &amp; Pelunasan</h2>
            <dl className="grid gap-3 rounded-lg bg-canvas p-4 text-sm sm:grid-cols-3">
                <div><dt className="text-muted">Nama RS</dt><dd className="font-semibold">{invoice.customer_name}</dd></div>
                <div><dt className="text-muted">No. Invoice</dt><dd className="font-semibold">{invoice.invoice_number}</dd></div>
                <div><dt className="text-muted">Total Tagihan</dt><dd className="font-bold tabular-nums text-primary">{formatRupiah(invoice.total_amount)}</dd></div>
            </dl>
            {invoice.payment_check_note && (
                <div role="alert" className="rounded-input border border-warning-border bg-warning-bg p-4 text-sm text-warning-text">
                    <strong>Selisih pembayaran sebelumnya</strong>
                    <p>{invoice.payment_check_note}</p>
                </div>
            )}
            {invoice.has_payment_proof && invoice.payment_proof_url && (
                <p className="break-words text-sm text-muted">
                    <a href={invoice.payment_proof_url} target="_blank" rel="noreferrer" className="inline-flex min-h-8 items-center font-semibold text-primary underline focus-visible:ring-2 focus-visible:ring-primary">
                        Lihat Bukti Transfer
                    </a>{' '}
                    {invoice.payment_proof_name}
                </p>
            )}
            {invoice.status === 'paid' ? (
                <dl className="grid gap-4 border-t border-line pt-4 text-sm sm:grid-cols-2 xl:grid-cols-4 [&_dt]:text-muted [&_dd]:font-semibold">
                    <div><dt>Tanggal pelunasan</dt><dd>{formatCompactDate(invoice.paid_date)}</dd></div>
                    <div><dt>Dana diterima</dt><dd className="tabular-nums">{invoice.paid_amount != null ? formatRupiah(invoice.paid_amount) : '-'}</dd></div>
                    <div><dt>Diverifikasi oleh</dt><dd>{invoice.paid_by_name || '-'}</dd></div>
                    <div><dt>Referensi pembayaran</dt><dd className="break-words">{invoice.payment_reference || '-'}</dd></div>
                </dl>
            ) : (
                <PaymentForms key={invoice.total_amount} invoice={invoice} today={today} />
            )}
        </Card>
    );
}

function CorrectionForm({ invoice }: { invoice: Invoice }) {
    const [operationId, setOperationId] = useState(createOperationId);
    const correction = useForm({
        delta_amount: '',
        reason: '',
    });
    const [clientErrors, setClientErrors] = useState<{ delta_amount?: string; reason?: string }>({});

    const draftData = useMemo(
        () => ({
            delta_amount: correction.data.delta_amount,
            reason: correction.data.reason,
        }),
        [correction.data.delta_amount, correction.data.reason],
    );

    const { clearDraft: clearCorrectionDraft, notice: correctionDraftNotice } = useFormDraft<
        typeof draftData
    >({
        key: `monthly-invoice:correction:${invoice.id}`,
        data: draftData,
        dirty: correction.data.delta_amount !== '' || correction.data.reason !== '',
        restore: (saved) => {
            if (!saved || typeof saved !== 'object') {
                return;
            }
            correction.setData({
                delta_amount: typeof saved.delta_amount === 'string' ? saved.delta_amount : '',
                reason: typeof saved.reason === 'string' ? saved.reason : '',
            });
        },
        onDiscard: () => {
            correction.setData({ delta_amount: '', reason: '' });
            setClientErrors({});
        },
    });

    const deltaError = clientErrors.delta_amount || correction.errors.delta_amount;
    const reasonError = clientErrors.reason || correction.errors.reason;

    return (
        <Card className="space-y-3">
            <h2 id="correction-heading" className="text-h3 text-ink">Koreksi Tagihan</h2>
            <p id="delta-help" className="text-sm text-muted">
                Masukkan angka positif (+) untuk menambah tagihan atau negatif (-) untuk menguranginya. Nilai koreksi tidak boleh nol.
            </p>
            <RequiredFieldsLegend />
            {correctionDraftNotice}
            <form
                noValidate
                method="post"
                action={`/monthly-invoices/${invoice.id}/corrections`}
                aria-labelledby="correction-heading"
                onSubmit={(event) => {
                    event.preventDefault();
                    const nextErrors: { delta_amount?: string; reason?: string } = {};
                    const invalidIds: string[] = [];

                    const deltaInput = event.currentTarget.querySelector<HTMLInputElement>('#delta');
                    const rawDelta = correction.data.delta_amount.trim();
                    const parsedDelta = Number(rawDelta);

                    if (deltaInput?.validity?.badInput) {
                        nextErrors.delta_amount = 'Nominal koreksi harus berupa angka yang valid.';
                        invalidIds.push('delta');
                    } else if (rawDelta === '') {
                        nextErrors.delta_amount = 'Nominal koreksi wajib diisi.';
                        invalidIds.push('delta');
                    } else if (!Number.isFinite(parsedDelta)) {
                        nextErrors.delta_amount = 'Nominal koreksi harus berupa angka yang valid.';
                        invalidIds.push('delta');
                    } else if (parsedDelta === 0) {
                        nextErrors.delta_amount = 'Nominal koreksi tidak boleh nol.';
                        invalidIds.push('delta');
                    }

                    const trimmedReason = correction.data.reason.trim();
                    if (trimmedReason.length < 3) {
                        nextErrors.reason = 'Alasan koreksi wajib diisi minimal 3 karakter.';
                        invalidIds.push('reason');
                    } else if (trimmedReason.length > 500) {
                        nextErrors.reason = 'Alasan koreksi maksimal 500 karakter.';
                        invalidIds.push('reason');
                    }

                    setClientErrors(nextErrors);
                    if (invalidIds.length > 0) {
                        focusFirstField(invalidIds);
                        return;
                    }

                    correction.transform((data) => ({
                        ...data,
                        operation_id: operationId,
                    }));
                    correction.post(`/monthly-invoices/${invoice.id}/corrections`, {
                        preserveScroll: true,
                        onSuccess: (page) => {
                            const flash = (page.props as { flash?: { error?: string } }).flash;
                            if (!flash?.error) {
                                clearCorrectionDraft();
                                correction.setData({ delta_amount: '', reason: '' });
                                setClientErrors({});
                                setOperationId(createOperationId());
                            }
                        },
                        onError: (errs) => {
                            const serverFocus: string[] = [];
                            if (errs.delta_amount) serverFocus.push('delta');
                            if (errs.reason) serverFocus.push('reason');
                            focusFirstField(serverFocus);
                        },
                    });
                }}
            >
                <div className="grid items-start gap-4 lg:grid-cols-[1fr_2fr_auto]">
                    <FormField htmlFor="delta" label="Nominal koreksi (Rp)" required>
                        <RupiahInput
                            id="delta"
                            name="delta_amount"
                            allowDecimal
                            allowNegative
                            required
                            placeholder="Contoh: -50.000 atau 50.000"
                            value={correction.data.delta_amount}
                            aria-invalid={Boolean(deltaError)}
                            aria-describedby={deltaError ? 'delta-help delta-error' : 'delta-help'}
                            className={`text-right ${deltaError ? 'border-danger-text' : ''}`}
                            onValueChange={(raw) => {
                                correction.setData('delta_amount', raw);
                                setClientErrors((prev) =>
                                    prev.delta_amount ? { ...prev, delta_amount: undefined } : prev,
                                );
                            }}
                        />
                        {deltaError && (
                            <p id="delta-error" role="alert" className="mt-1 text-xs font-medium text-danger-text">
                                {deltaError}
                            </p>
                        )}
                    </FormField>
                    <FormField htmlFor="reason" label="Alasan koreksi" required>
                        <TextareaInput
                            id="reason"
                            name="reason"
                            required
                            rows={2}
                            minLength={3}
                            maxLength={500}
                            value={correction.data.reason}
                            aria-invalid={Boolean(reasonError)}
                            aria-describedby={reasonError ? 'reason-error' : undefined}
                            className={reasonError ? 'border-danger-text' : ''}
                            onChange={(event) => {
                                correction.setData('reason', event.target.value);
                                setClientErrors((prev) =>
                                    prev.reason ? { ...prev, reason: undefined } : prev,
                                );
                            }}
                        />
                        {reasonError && (
                            <p id="reason-error" role="alert" className="mt-1 text-xs font-medium text-danger-text">
                                {reasonError}
                            </p>
                        )}
                    </FormField>
                    <Button type="submit" variant="outline" className="min-h-11 lg:mt-6" loading={correction.processing}>
                        Simpan Koreksi
                    </Button>
                </div>
            </form>
        </Card>
    );
}

function AuditTrail({ events }: { events: MonthlyInvoiceAuditEvent[] }) {
    return (
        <Card>
            <h2 className="text-h3 text-ink">Riwayat Status &amp; Audit Invoice</h2>
            <p className="mt-1 text-sm text-muted">{events.length ? 'Aktivitas terbaru ditampilkan lebih dahulu.' : 'Belum ada perubahan status atau koreksi yang tercatat. Periksa status piutang dan rincian nota sebelum melanjutkan.'}</p>
            <ol className="mt-3 divide-y divide-line text-sm">
                {[...events].reverse().map((event, index) => (
                    <li key={`${event.at}-${index}`} className="grid gap-2 py-4 sm:grid-cols-[12rem_1fr]">
                        <div>
                            <p className="font-semibold text-ink">{event.actor_name}</p>
                            <time dateTime={event.at} className="text-xs tabular-nums text-muted">
                                {`${formatCompactDateTime(event.at)} WIB`}
                            </time>
                        </div>
                        <div className="min-w-0 space-y-1 break-words tabular-nums">
                            <p>{event.detail}</p>
                            {event.new_total != null && (
                                <p className="text-muted">
                                    {`${event.previous_total != null ? `Total sebelumnya ${formatRupiah(event.previous_total)}. ` : ''}Total baru ${formatRupiah(event.new_total)}.`}
                                </p>
                            )}
                            {event.delta_amount != null && <p className="text-muted">{`Koreksi ${formatRupiah(event.delta_amount)}`}</p>}
                            {event.expected_amount != null && event.received_amount != null && (
                                <p className="text-muted">{`Tagihan ${formatRupiah(event.expected_amount)}, dana masuk ${formatRupiah(event.received_amount)}${event.diff != null ? `, selisih ${formatRupiah(event.diff)}` : ''}.`}</p>
                            )}
                        </div>
                    </li>
                ))}
            </ol>
        </Card>
    );
}

export default function MonthlyInvoiceShow({
    invoice,
    today,
    backUrl,
    backLabel = 'Kembali ke Daftar',
    listUrl,
    returnQuery = {},
}: Props) {
    const { errors } = usePage().props;
    const activeStep = steps.indexOf(invoice.status);
    const draft = invoice.status === 'draft';
    const statusMeta = getMonthlyInvoiceStatus(invoice.status);
    const awaitingVerification = Boolean(invoice.awaiting_payment_verification ?? (invoice.has_payment_proof && !draft && invoice.status !== 'paid'));
    const hasMismatch = Boolean(invoice.has_payment_mismatch ?? (invoice.payment_check_note && invoice.status !== 'paid'));
    const defaultListHref = `/monthly-invoices?${new URLSearchParams({
        customer_id: String(invoice.customer_id),
        billing_period: invoice.billing_period,
    }).toString()}`;
    const resolvedBackHref = backUrl || defaultListHref;
    const resolvedListHref = listUrl || defaultListHref;
    const backRouteName = resolvedBackHref.includes('/supply-orders/') ? 'supply-orders.show' : 'monthly-invoices.index';
    const nextStepGuidance = (() => {
        if (draft) {
            return {
                variant: 'default' as const,
                className: 'border-info-border bg-info-bg text-info-text',
                title: 'Langkah berikutnya: Terbitkan Invoice',
                body: 'Draf belum tercatat sebagai piutang dan belum tampil di Portal RS. Periksa seluruh nota, lalu klik Terbitkan Invoice.',
            };
        }
        if (invoice.status === 'issued') {
            return {
                variant: 'default' as const,
                className: 'border-info-border bg-info-bg text-info-text',
                title: 'Langkah berikutnya: Kirim PDF & Tandai Terkirim',
                body: 'Unduh PDF invoice, kirim ke bagian keuangan rumah sakit, lalu klik Tandai Terkirim ke RS sebelum mencatat pelunasan.',
            };
        }
        if (invoice.status === 'sent') {
            if (hasMismatch) {
                return {
                    variant: 'warning' as const,
                    className: '',
                    title: 'Langkah berikutnya: Tindak Lanjuti Selisih Pembayaran',
                    body: 'Dana masuk sebelumnya tidak cocok dengan total tagihan. Konfirmasi dengan RS atau simpan koreksi tagihan, lalu lakukan verifikasi ulang.',
                };
            }
            if (awaitingVerification) {
                return {
                    variant: 'warning' as const,
                    className: '',
                    title: 'Langkah berikutnya: Verifikasi Bukti Transfer',
                    body: 'Bukti transfer telah tersimpan, namun unggahan bukti tidak otomatis melunasi invoice. Cocokkan mutasi dana lalu klik Verifikasi Pembayaran.',
                };
            }
            return {
                variant: 'default' as const,
                className: 'border-info-border bg-info-bg text-info-text',
                title: 'Langkah berikutnya: Pantau & Verifikasi Dana Masuk',
                body: 'Simpan bukti transfer terlebih dahulu bila baru diterima, atau langsung isi formulir Verifikasi Dana Masuk setelah transfer cocok.',
            };
        }
        return {
            variant: 'success' as const,
            className: '',
            title: 'Invoice Lunas',
            body: `Pelunasan telah terverifikasi${invoice.paid_date ? ` pada ${formatCompactDate(invoice.paid_date)}` : ''}. Piutang untuk invoice ini telah ditutup.`,
        };
    })();

    return (
        <ErpLayout title={`Invoice ${invoice.invoice_number}`}>
            <PageHeader
                eyebrow={`Invoice Bulanan / ${invoice.period_label || formatPeriodMonth(invoice.billing_period)}`}
                title={invoice.invoice_number}
                subtitle={[invoice.customer_name, invoice.customer_address, invoice.customer_city].filter(Boolean).join(', ')}
                actions={
                    <div className="flex flex-wrap gap-2">
                        <Button variant="outline" href={resolvedBackHref} routeName={backRouteName}>
                            <Icon name="arrow-left" className="h-4 w-4" /> {backLabel}
                        </Button>
                        {backRouteName === 'supply-orders.show' && (
                            <Button variant="outline" href={resolvedListHref} routeName="monthly-invoices.index">
                                Daftar Invoice
                            </Button>
                        )}
                        <a href={`/monthly-invoices/${invoice.id}/print`} target="_blank" rel="noreferrer"
                            className="inline-flex min-h-9 items-center gap-2 rounded-lg border border-primary/30 bg-primary/5 px-4 py-2 text-sm font-medium text-primary hover:bg-primary/10 focus-visible:ring-2 focus-visible:ring-primary">
                            <Icon name="pencil" className="h-4 w-4" /> Tanda Tangan &amp; Cetak
                        </a>
                        <a href={invoice.pdf_url} target="_blank" rel="noreferrer"
                            className="inline-flex min-h-9 items-center gap-2 rounded-lg border border-outline bg-white px-4 py-2 text-sm font-medium text-ink hover:bg-slate-50 focus-visible:ring-2 focus-visible:ring-primary">
                            <Icon name="printer" className="h-4 w-4" /> Unduh PDF
                        </a>
                        {invoice.xlsx_url && (
                            <a href={invoice.xlsx_url}
                                className="inline-flex min-h-9 items-center gap-2 rounded-lg border border-outline bg-white px-4 py-2 text-sm font-medium text-ink hover:bg-slate-50 focus-visible:ring-2 focus-visible:ring-primary">
                                <Icon name="table" className="h-4 w-4" /> Unduh XLSX
                            </a>
                        )}
                        <Button
                            variant={invoice.status === 'paid' ? 'primary' : 'outline'}
                            href={`/admin/dashboard?period=${encodeURIComponent(invoice.billing_period)}`}
                            routeName="admin.dashboard"
                        >
                            <span>Kembali ke Beranda</span>
                            <Icon name="arrow-right" className="h-4 w-4" />
                        </Button>
                    </div>
                }
            />
            <AdminFlowTabs />
            <div className="space-y-5 text-ink">
                <ErrorSummary errors={errors} />
                <div>
                    <ol aria-label="Tahap invoice" className="grid grid-cols-2 gap-2 sm:grid-cols-4">
                        {steps.map((status, index) => (
                            <li
                                key={status}
                                aria-current={index === activeStep ? 'step' : undefined}
                                className={`flex items-center gap-2 border-t-4 px-2 py-3 text-small font-semibold ${index === activeStep
                                    ? 'border-primary bg-primary-soft text-primary-dark'
                                    : index < activeStep ? 'border-primary text-ink' : 'border-line text-muted'}`}
                            >
                                <span className="tabular-nums">{`${index + 1}. ${getMonthlyInvoiceStatus(status).label}`}</span>
                            </li>
                        ))}
                    </ol>
                    <p className="mt-2 text-sm text-muted">Mengunduh PDF tidak mengubah status invoice menjadi Terkirim, dan mengunggah bukti tidak otomatis melunasi invoice.</p>
                </div>
                <Alert role="status" variant={nextStepGuidance.variant} className={nextStepGuidance.className}>
                    <AlertTitle>{nextStepGuidance.title}</AlertTitle>
                    <AlertDescription>{nextStepGuidance.body}</AlertDescription>
                </Alert>
                {invoice.is_overdue && (
                    <div role="alert" className="rounded-input border border-danger-border bg-danger-bg p-4 text-sm text-danger-text">
                        <strong>{`Lewat ${invoice.overdue_days} hari`}</strong>
                        <p>{`TOP ${invoice.payment_term_days} hari dari tanggal terbit ${formatCompactDate(invoice.issue_date)}. Jatuh tempo pada ${formatCompactDate(invoice.due_date)}.`}</p>
                        <p>Dasar perhitungan hari masih menunggu konfirmasi mitra. Jumlah tagihan tidak berubah.</p>
                    </div>
                )}
                <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                    <Card padding={false} className="space-y-2 p-4">
                        <h2 className="text-sm text-muted">Subtotal Nota</h2>
                        <p className="break-words text-xl font-bold tabular-nums">{formatRupiah(invoice.nota_subtotal)}</p>
                        <p className="text-xs text-muted">{`${invoice.nota_count} nota pengiriman`}</p>
                    </Card>
                    <Card padding={false} className="space-y-2 p-4">
                        <h2 className="text-sm text-muted">Koreksi Tagihan</h2>
                        <p className="break-words text-xl font-bold tabular-nums">{formatRupiah(invoice.adjustment_amount)}</p>
                    </Card>
                    <Card padding={false} className="space-y-2 p-4">
                        <h2 className="text-sm text-muted">Total Tagihan</h2>
                        <p className="break-words text-xl font-bold tabular-nums text-primary">{formatRupiah(invoice.total_amount)}</p>
                        <p className="text-xs text-muted">{`${draft ? 'Estimasi jatuh tempo' : 'Jatuh tempo'} ${formatCompactDate(invoice.due_date)}`}</p>
                    </Card>
                    <Card padding={false} className="space-y-1 p-4 text-xs text-muted">
                        <h2 className="mb-2 text-sm">Status Piutang</h2>
                        <div className="flex flex-wrap gap-1">
                            <Badge variant={statusMeta.variant}>{statusMeta.label}</Badge>
                            {awaitingVerification && <Badge variant="warning">Menunggu Verifikasi Bukti</Badge>}
                            {hasMismatch && <Badge variant="danger">Selisih Pembayaran</Badge>}
                        </div>
                        <p>{`Termin ${invoice.payment_term_days} hari kalender sejak terbit`}</p>
                        <p>{`${draft ? 'Rencana terbit' : 'Terbit'} ${formatCompactDate(invoice.issue_date)}${invoice.issued_by_name ? ` oleh ${invoice.issued_by_name}` : ''}`}</p>
                        {invoice.sent_at && <p>{`Dikirim ${formatCompactDateTime(invoice.sent_at)}${invoice.sent_by_name ? ` oleh ${invoice.sent_by_name}` : ''}`}</p>}
                        {invoice.paid_date && <p>{`Dibayar ${formatCompactDate(invoice.paid_date)}`}</p>}
                    </Card>
                </div>
                {!draft && invoice.notes && (
                    <p className="break-words text-sm">
                        <strong>Catatan internal Admin (tidak tercetak di PDF RS)</strong> {invoice.notes}
                    </p>
                )}
                <InvoiceActions invoice={invoice} today={today} returnQuery={returnQuery} />
                <InvoiceOrders invoice={invoice} returnQuery={returnQuery} />
                {!draft && <PaymentPanel invoice={invoice} today={today} />}
                {invoice.status !== 'paid' && <CorrectionForm invoice={invoice} />}
                <AuditTrail events={invoice.audit_trail} />
            </div>
        </ErpLayout>
    );
}
