import { usePage } from '@inertiajs/react';
import { useState } from 'react';
import { FormField, TextInput } from '@/Components/Forms/FormInputs';
import AppLink from '@/Components/Navigation/AppLink';
import Button from '@/Components/Ui/Button';
import Card from '@/Components/Ui/Card';
import Icon from '@/Components/Ui/Icon';
import PageHeader from '@/Components/Ui/PageHeader';
import ErpLayout from '@/Layouts/ErpLayout';
import type { ReportCard, ReportHubProps } from '@/types/reports';

function PrintCard({
    report,
    fromDate,
    toDate,
}: Pick<ReportHubProps, 'fromDate' | 'toDate'> & { report: ReportCard }) {
    const [from, setFrom] = useState(fromDate);
    const [to, setTo] = useState(toDate);
    const fromId = `from_date_${report.routeName}`;
    const toId = `to_date_${report.routeName}`;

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
                <div className="grid grid-cols-[repeat(auto-fit,minmax(min(100%,10rem),1fr))] gap-3">
                    <FormField htmlFor={fromId} label="Dari Tanggal">
                        <TextInput
                            type="date"
                            id={fromId}
                            name="from_date"
                            value={from}
                            onChange={(event) => setFrom(event.target.value)}
                        />
                    </FormField>
                    <FormField htmlFor={toId} label="Sampai Tanggal">
                        <TextInput
                            type="date"
                            id={toId}
                            name="to_date"
                            value={to}
                            onChange={(event) => setTo(event.target.value)}
                        />
                    </FormField>
                </div>
                <AppLink
                    href={route(report.routeName, { from_date: from, to_date: to })}
                    target="_blank"
                    rel="noopener noreferrer"
                    className="inline-flex min-h-11 w-full items-center justify-center gap-2 rounded-lg bg-primary px-4 py-2 text-center text-sm font-medium text-white shadow-sm transition hover:bg-primary-dark focus-visible:ring-2 focus-visible:ring-primary/50"
                >
                    <Icon name="printer" className="h-4 w-4 shrink-0" />
                    {report.button}
                </AppLink>
            </div>
        </Card>
    );
}

export default function Hub({ title, eyebrow, reports, fromDate, toDate }: ReportHubProps) {
    const { auth } = usePage().props;

    return (
        <ErpLayout title={title}>
            <PageHeader
                eyebrow={eyebrow}
                title={title}
                actions={auth.user?.role === 'owner' && (
                    <Button variant="outline" href={route('owner.nutrition.index')} routeName="owner.nutrition.index">
                        <Icon name="arrow-left" className="h-4 w-4" />
                        Evaluasi Gizi Menu
                    </Button>
                )}
            />
            <div className="grid grid-cols-1 gap-6 md:grid-cols-2 xl:grid-cols-3">
                {reports.map((report) => (
                    <PrintCard key={report.routeName} report={report} fromDate={fromDate} toDate={toDate} />
                ))}
            </div>
        </ErpLayout>
    );
}
