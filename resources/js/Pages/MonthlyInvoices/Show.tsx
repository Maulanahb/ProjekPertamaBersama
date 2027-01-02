import { Form, router, useForm, usePage } from '@inertiajs/react';
import { useMemo, useState } from 'react';
import ConfirmDialog from '@/Components/Feedback/ConfirmDialog';
import ErrorSummary from '@/Components/Feedback/ErrorSummary';
import { DateInput, FormField, RupiahInput, TextareaInput, TextInput } from '@/Components/Forms/FormInputs';
import AppLink from '@/Components/Navigation/AppLink';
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
    audit_trail: MonthlyInvoiceAuditEvent[];
    orders: Array<{
        id: number;
        order_number: string;
        nota_number: string | null;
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
}

function createOperationId(): string {
    if (typeof crypto !== 'undefined' && typeof crypto.randomUUID === 'function') {
        return crypto.randomUUID();
    }

    return `corr-${Date.now()}-${Math.random().toString(36).slice(2, 10)}`;
}

const steps = ['draft', 'issued', 'sent', 'paid'];

function InvoiceActions({ invoice, today }: Props) {
    const base = `/monthly-invoices/${invoice.id}`;
    const [confirmDiscard, setConfirmDiscard] = useState(false);
    const [discarding, setDiscarding] = useState(false);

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
            router.delete(`${base}/draft`, {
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

function InvoiceOrders({ invoice }: { invoice: Invoice }) {
    return (
        <Card padding={false} className="overflow-hidden">
            <h2 id="order-heading" className="border-b border-line px-5 py-4 text-h3 text-ink">
                {`Rincian Nota Terekap (${invoice.nota_count})`}
            </h2>
            <div className="table-region max-h-[60vh] overflow-x-auto" tabIndex={0} role="region" aria-labelledby="order-heading">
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
                                    {order.billing_dispute_reason && (
                                        <div className="mt-2 space-y-1">
                                            <Badge variant="warning">Berselisih</Badge>
                                            <p className="font-normal text-warning-text">{order.billing_dispute_reason}</p>
                                        </div>
                                    )}
                                </th>
                                <td className="max-w-48 break-words">{order.external_po_number || '-'}</td>
                                <td>{order.price_period_labels.map(label => label.split(' s.d. ').map(formatCompactDate).join(' – ')).join(', ') || '-'}</td>
                                <td className="text-right tabular-nums">{order.items_count}</td>
                                <td className="whitespace-nowrap text-right font-semibold tabular-nums">{formatRupiah(order.total_sell_amount)}</td>
                                <td>
                                    <div className="flex flex-wrap gap-x-3 gap-y-2 whitespace-nowrap text-xs font-semibold text-primary">
                                        <AppLink href={order.order_url} routeName="supply-orders.show" className="inline-flex min-h-8 items-center hover:underline focus-visible:ring-2 focus-visible:ring-primary">Lihat Pesanan</AppLink>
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

function ProofField({ id, required, error, onChange }: {
    id: string;
    required: boolean;
    error?: string;
    onChange: (file: File | null) => void;
}) {
    const [fileName, setFileName] = useState('');

    return (
        <FormField htmlFor={id} label={required ? 'Bukti transfer' : 'Bukti transfer (opsional)'} required={required} error={error}>
            <div className="flex flex-wrap items-center gap-3 rounded-input border border-dashed border-line bg-canvas px-3 py-2.5 focus-within:ring-2 focus-within:ring-primary">
                <label
                    htmlFor={id}
                    className="inline-flex min-h-8 cursor-pointer items-center gap-1.5 rounded-lg border border-line bg-white px-3 py-1.5 text-xs font-semibold text-ink hover:bg-slate-50"
                >
                    <Icon name="inbox" className="h-3.5 w-3.5" />
                    Pilih Berkas Bukti
                </label>
                <input
                    id={id}
                    name="payment_proof"
                    type="file"
                    required={required}
                    accept=".pdf,.jpg,.jpeg,.png,.webp"
                    aria-describedby={`${id}-hint`}
                    className="sr-only"
                    onChange={(event) => {
                        const input = event.currentTarget;
                        const file = input.files?.[0] ?? null;
                        input.setCustomValidity(file && file.size > 5 * 1024 * 1024 ? 'Ukuran bukti transfer maksimal 5 MB.' : '');
                        input.reportValidity();
                        setFileName(file?.name ?? '');
                        onChange(file);
                    }}
                />
                <span role="status" className="min-w-0 break-all text-xs text-muted">
                    {fileName || 'Belum ada berkas dipilih'}
                </span>
            </div>
            <p id={`${id}-hint`} className="mt-1 text-xs text-muted">PDF, JPG, JPEG, PNG, atau WEBP. Maksimal 5 MB.</p>
        </FormField>
    );
}

function PaymentForms({ invoice, today }: Props) {
    const { auth } = usePage().props;
    const canMarkPaid = Boolean(auth.permissions['ptmas.invoices.mark_paid']);
    const base = `/monthly-invoices/${invoice.id}`;
    const proof = useForm({ payment_proof: null as File | null });
    const payment = useForm({
        paid_date: today,
        paid_amount: String(invoice.total_amount),
        payment_reference: '',
        payment_proof: null as File | null,
    });
    const paymentDraftData = useMemo(() => ({
        paid_date: payment.data.paid_date,
        paid_amount: payment.data.paid_amount,
        payment_reference: payment.data.payment_reference,
    }), [payment.data.paid_date, payment.data.paid_amount, payment.data.payment_reference]);
    const { clearDraft: clearPaymentDraft, notice: paymentDraftNotice } = useFormDraft({
        key: `monthly-invoice:payment:${invoice.id}`,
        data: paymentDraftData,
        enabled: canMarkPaid && invoice.status === 'sent',
        dirty: paymentDraftData.paid_date !== today || paymentDraftData.paid_amount !== String(invoice.total_amount)
            || paymentDraftData.payment_reference !== '',
        hasFiles: true,
        version: String(invoice.total_amount),
        restore: (saved) => {
            if (!saved || typeof saved !== 'object') return;
            payment.setData(prev => ({
                ...prev,
                paid_date: typeof saved.paid_date === 'string' ? saved.paid_date : prev.paid_date,
                paid_amount: typeof saved.paid_amount === 'string' ? saved.paid_amount : prev.paid_amount,
                payment_reference: typeof saved.payment_reference === 'string' ? saved.payment_reference : prev.payment_reference,
            }));
        },
    });

    return (
        <div className="grid gap-6 border-t border-line pt-5 lg:grid-cols-2">
            <form
                method="post" action={`${base}/payment-proof`} encType="multipart/form-data"
                aria-labelledby="proof-heading" className="min-w-0 space-y-4"
                onSubmit={(event) => {
                    event.preventDefault();
                    const form = event.currentTarget;
                    proof.post(form.action, {
                        forceFormData: true,
                        preserveScroll: true,
                        onSuccess: () => {
                            form.reset();
                            proof.reset();
                        },
                    });
                }}
            >
                <h3 id="proof-heading" className="font-semibold text-ink">Simpan Bukti Transfer</h3>
                <p className="text-sm text-muted">Unggah bukti untuk diperiksa kemudian. Unggahan ini tidak otomatis melunasi invoice.</p>
                <ProofField id="proof-only" required error={proof.errors.payment_proof} onChange={(file) => proof.setData('payment_proof', file)} />
                <Button type="submit" variant="outline" loading={proof.processing} disabled={payment.processing}>
                    Unggah Bukti Saja (Belum Lunas)
                </Button>
            </form>

            {invoice.status === 'sent' ? (
                canMarkPaid ? (
                    <form
                        method="post" action={`${base}/mark-paid`} encType="multipart/form-data"
                        aria-labelledby="paid-heading" className="min-w-0 space-y-4"
                        onSubmit={(event) => {
                            event.preventDefault();
                            const form = event.currentTarget;
                            payment.post(form.action, {
                                forceFormData: true,
                                preserveScroll: true,
                                onSuccess: ({ props }) => {
                                    if (props.flash?.error || props.flash?.warning) return;
                                    clearPaymentDraft();
                                    form.reset();
                                    payment.reset('payment_proof');
                                },
                            });
                        }}
                    >
                        <h3 id="paid-heading" className="font-semibold text-ink">Verifikasi Dana Masuk</h3>
                        {paymentDraftNotice}
                        <p className="text-sm text-muted">Cocokkan dana masuk dengan total tagihan. Jika nominal berbeda, invoice tetap belum lunas.</p>
                        <div className="grid gap-3 sm:grid-cols-2">
                            <FormField htmlFor="paid-date" label="Tanggal bayar" required error={payment.errors.paid_date}>
                                <DateInput id="paid-date" name="paid_date" required max={today} value={payment.data.paid_date}
                                    onChange={(iso) => payment.setData('paid_date', iso)} />
                            </FormField>
                            <FormField htmlFor="paid-amount" label="Dana masuk (Rp)" required error={payment.errors.paid_amount}>
                                <RupiahInput id="paid-amount" name="paid_amount" allowDecimal required placeholder="Contoh: 1.500.000" className="text-right" value={payment.data.paid_amount}
                                    onValueChange={(raw) => payment.setData('paid_amount', raw)} />
                            </FormField>
                        </div>
                        <FormField htmlFor="payment-ref" label="Referensi pembayaran (opsional)" error={payment.errors.payment_reference}>
                            <TextInput id="payment-ref" name="payment_reference" maxLength={120} value={payment.data.payment_reference}
                                onChange={(event) => payment.setData('payment_reference', event.target.value)} />
                        </FormField>
                        <ProofField id="paid-proof" required={false} error={payment.errors.payment_proof} onChange={(file) => payment.setData('payment_proof', file)} />
                        <Button type="submit" loading={payment.processing} disabled={proof.processing}>Verifikasi Pembayaran</Button>
                    </form>
                ) : (
                    <div className="min-w-0 space-y-2 rounded-input border border-info-border bg-info-bg p-4 text-sm text-info-text">
                        <h3 id="paid-heading" className="font-semibold">Verifikasi Dana Masuk</h3>
                        <p>Verifikasi pelunasan dan penandaan lunas dilakukan oleh Pemilik.</p>
                    </div>
                )
            ) : (
                <div className="min-w-0 space-y-2 rounded-input border border-info-border bg-info-bg p-4 text-sm text-info-text">
                    <h3 id="paid-heading" className="font-semibold">Verifikasi Dana Masuk</h3>
                    <p>
                        Tandai invoice sebagai Terkirim terlebih dahulu sebelum mencatat pelunasan.
                        {!canMarkPaid ? ' Verifikasi pelunasan dilakukan oleh Pemilik.' : ''}
                    </p>
                </div>
            )}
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
    const [correction, setCorrection] = useState({ delta_amount: '', reason: '' });
    const { clearDraft: clearCorrectionDraft, notice: correctionDraftNotice } = useFormDraft({
        key: `monthly-invoice:correction:${invoice.id}`,
        data: correction,
        dirty: correction.delta_amount !== '' || correction.reason !== '',
        restore: (saved) => {
            if (!saved || typeof saved !== 'object') return;
            setCorrection({
                delta_amount: typeof saved.delta_amount === 'string' ? saved.delta_amount : '',
                reason: typeof saved.reason === 'string' ? saved.reason : '',
            });
        },
    });

    return (
        <Card className="space-y-3">
            <h2 id="correction-heading" className="text-h3 text-ink">Koreksi Tagihan</h2>
            <p id="delta-help" className="text-sm text-muted">
                Masukkan angka positif (+) untuk menambah tagihan atau negatif (-) untuk menguranginya. Nilai koreksi tidak boleh nol.
            </p>
            {correctionDraftNotice}
            <Form
                method="post"
                action={`/monthly-invoices/${invoice.id}/corrections`}
                aria-labelledby="correction-heading"
                onSuccess={({ props }) => {
                    if (props.flash?.error) return;
                    clearCorrectionDraft();
                    setCorrection({ delta_amount: '', reason: '' });
                    setOperationId(createOperationId());
                }}
            >
                {({ processing, errors }) => (
                    <div className="grid items-end gap-4 lg:grid-cols-[1fr_2fr_auto]">
                        <input type="hidden" name="operation_id" value={operationId} />
                        <FormField htmlFor="delta" label="Nominal koreksi (Rp)" required error={errors.delta_amount}>
                            <RupiahInput
                                id="delta" name="delta_amount" allowDecimal allowNegative required aria-describedby="delta-help"
                                placeholder="Contoh: -50.000 atau 50.000"
                                className="text-right"
                                value={correction.delta_amount}
                                onValueChange={(raw) => setCorrection({ ...correction, delta_amount: raw })}
                                onInput={(event) => {
                                    const input = event.currentTarget;
                                    const numeric = Number(input.value.replace(/\./g, '').replace(',', '.'));
                                    input.setCustomValidity(input.value.trim() !== '' && numeric === 0 ? 'Nominal koreksi tidak boleh nol.' : '');
                                }}
                            />
                        </FormField>
                        <FormField htmlFor="reason" label="Alasan koreksi" required error={errors.reason}>
                            <TextareaInput id="reason" name="reason" required rows={2} minLength={3} maxLength={500}
                                value={correction.reason} onChange={event => setCorrection({ ...correction, reason: event.target.value })} />
                        </FormField>
                        <Button type="submit" variant="outline" className="min-h-11" loading={processing}>Simpan Koreksi</Button>
                    </div>
                )}
            </Form>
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

export default function MonthlyInvoiceShow({ invoice, today }: Props) {
    const { errors } = usePage().props;
    const activeStep = steps.indexOf(invoice.status);
    const draft = invoice.status === 'draft';
    const statusMeta = getMonthlyInvoiceStatus(invoice.status);

    return (
        <ErpLayout title={`Invoice ${invoice.invoice_number}`}>
            <PageHeader
                eyebrow={`Invoice Bulanan / ${invoice.period_label || formatPeriodMonth(invoice.billing_period)}`}
                title={invoice.invoice_number}
                subtitle={[invoice.customer_name, invoice.customer_address, invoice.customer_city].filter(Boolean).join(', ')}
                actions={
                    <div className="flex flex-wrap items-center gap-2">
                        {invoice.is_custom_period && <Badge variant="neutral">Kustom</Badge>}
                        <Button variant="outline" href="/monthly-invoices" routeName="monthly-invoices.index">
                            <Icon name="arrow-left" className="h-4 w-4" /> Kembali
                        </Button>
                        <a href={invoice.pdf_url} target="_blank" rel="noreferrer"
                            className="inline-flex min-h-9 items-center gap-2 rounded-lg border border-line bg-white px-4 py-2 text-sm font-medium text-ink hover:bg-slate-50 focus-visible:ring-2 focus-visible:ring-primary">
                            <Icon name="printer" className="h-4 w-4" /> Unduh PDF
                        </a>
                        <a href={`/monthly-invoices/${invoice.id}/print`} target="_blank" rel="noreferrer"
                            className="inline-flex min-h-9 items-center gap-2 rounded-lg border border-line bg-white px-4 py-2 text-sm font-medium text-ink hover:bg-slate-50 focus-visible:ring-2 focus-visible:ring-primary">
                            <Icon name={draft ? 'printer' : 'pencil'} className="h-4 w-4" /> {draft ? 'Cetak Web' : 'Ttd & Cetak'}
                        </a>
                    </div>
                }
            />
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
                    <p className="mt-2 text-sm text-muted">Mengunduh PDF tidak mengubah status invoice menjadi Terkirim.</p>
                </div>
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
                        <Badge variant={statusMeta.variant}>{statusMeta.label}</Badge>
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
                <InvoiceActions invoice={invoice} today={today} />
                <InvoiceOrders invoice={invoice} />
                {!draft && <PaymentPanel invoice={invoice} today={today} />}
                {invoice.status !== 'paid' && <CorrectionForm invoice={invoice} />}
                <AuditTrail events={invoice.audit_trail} />
            </div>
        </ErpLayout>
    );
}
