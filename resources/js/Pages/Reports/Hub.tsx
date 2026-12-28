import { useState } from 'react';
import { DateInput, FormField, RequiredFieldsLegend } from '@/Components/Forms/FormInputs';
import Button from '@/Components/Ui/Button';
import Card from '@/Components/Ui/Card';
import Icon from '@/Components/Ui/Icon';
import PageHeader from '@/Components/Ui/PageHeader';
import ErpLayout from '@/Layouts/ErpLayout';
import type { ReportCard, ReportHubProps } from '@/types/reports';

function PrintCard({ report }: { report: ReportCard }) {
    return (
        <Card className="flex min-w-0 flex-col justify-between gap-5 xl:p-7">
            <div>
                <span className="mb-4 flex h-12 w-12 items-center justify-center rounded-input bg-info-bg text-primary">
                    <Icon name={report.icon} className="h-6 w-6" />
                </span>
                <h2 className="font-display text-h3 text-ink">{report.title}</h2>
                <p className="mt-1.5 text-body leading-relaxed text-muted">{report.description}</p>
            </div>
            <div className="space-y-4 border-t border-line pt-5">
                <Button type="submit" form="report-range" formAction={route(report.routeName)}
                    variant="outline" className="min-h-11 w-full">
                    <Icon name="printer" className="h-4 w-4 shrink-0" />
                    {report.button}
                </Button>
            </div>
        </Card>
    );
}

export default function Hub({ title, eyebrow, reports, fromDate, toDate }: ReportHubProps) {
    const [from, setFrom] = useState(fromDate);
    const [to, setTo] = useState(toDate);

    return (
        <ErpLayout title={title}>
            <PageHeader eyebrow={eyebrow} title={title} />
            <Card className="mb-6">
                <div className="mb-2">
                    <RequiredFieldsLegend />
                </div>
                <form id="report-range" method="get" target="_blank" rel="noopener noreferrer"
                    aria-label="Rentang tanggal untuk semua laporan"
                    className="grid items-end gap-3 sm:grid-cols-[1fr_1fr_auto]"
                    onReset={() => {
                        setFrom(fromDate);
                        setTo(toDate);
                    }}>
                    <FormField htmlFor="from-date" label="Dari Tanggal" required>
                        <DateInput id="from-date" name="from_date" required
                            value={from} onChange={setFrom} />
                    </FormField>
                    <FormField htmlFor="to-date" label="Sampai Tanggal" required>
                        <DateInput id="to-date" name="to_date" required min={from}
                            value={to} onChange={setTo} />
                    </FormField>
                    <Button variant="outline" type="reset" className="min-h-11">Atur Ulang</Button>
                </form>
                <p className="mt-2 text-sm text-muted">Rentang tanggal berlaku untuk semua laporan di bawah ini.</p>
            </Card>
            <div className="grid grid-cols-1 gap-6 md:grid-cols-2 xl:grid-cols-3">
                {reports.map((report) => (
                    <PrintCard key={report.routeName} report={report} />
                ))}
            </div>
        </ErpLayout>
    );
}
