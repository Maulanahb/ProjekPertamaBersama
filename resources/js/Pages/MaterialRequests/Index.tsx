import AppLink from '@/Components/Navigation/AppLink';
import Badge from '@/Components/Ui/Badge';
import Button from '@/Components/Ui/Button';
import Card from '@/Components/Ui/Card';
import ErrorSummary from '@/Components/Feedback/ErrorSummary';
import FilterBar from '@/Components/Tables/FilterBar';
import FlashAlert from '@/Components/Feedback/FlashAlert';
import Icon from '@/Components/Ui/Icon';
import PageHeader from '@/Components/Ui/PageHeader';
import Pagination from '@/Components/Tables/Pagination';
import RowActionButton from '@/Components/Tables/RowActionButton';
import SortableHeader from '@/Components/Tables/SortableHeader';
import ErpLayout from '@/Layouts/ErpLayout';
import {router, usePage} from '@inertiajs/react';
import type {SortDirection} from '@/Components/Tables/SortableHeader';
import {formatCompactDate} from '@/lib/units';
import type {MaterialRequestsIndexProps} from '@/types/kitchen';

export default function Index({materialRequests, filters, pendingCount, approvedWaitingCount, partiallyFulfilledCount, fulfilledCount, rejectedCount}: MaterialRequestsIndexProps) {
    const {auth, errors} = usePage().props;
    const {status, search, sort, dir} = filters;
    const params = {search, sort, dir, ...(filters.explicit_status ? {status} : {})};
    const tabs = [
        {value: 'pending', label: 'Menunggu Verifikasi', count: pendingCount},
        {value: 'approved_waiting_delivery', label: 'Menunggu Diterima Produksi', count: approvedWaitingCount},
        {value: 'partially_fulfilled', label: 'Terpenuhi Sebagian', count: partiallyFulfilledCount},
        {value: 'fulfilled', label: 'Terpenuhi', count: fulfilledCount},
        {value: 'rejected', label: 'Ditolak', count: rejectedCount},
        {value: 'all', label: 'Semua Status', count: 0},
    ];
    const visit = (changes: Record<string,string>) => router.get(route('material-requests.index'), {...params,...changes}, {preserveScroll:true,replace:true});
    const sorting = {currentSort:sort,currentDir:dir,onSort:(sort:string,dir:SortDirection)=>visit({sort,dir})};

    return <ErpLayout title="Permintaan Bahan Baku & Verifikasi Stok Keluar">
        <PageHeader eyebrow="Persediaan & Bahan" title="Permintaan Bahan Baku & Verifikasi Stok Keluar" subtitle="Verifikasi permintaan bahan baku dari dapur dan catat transaksi stok keluar (Stok OUT) ke kartu stok." actions={
            <div className="flex flex-wrap items-center gap-3">
            {pendingCount>0 && <Badge variant="warning">{pendingCount} Menunggu Verifikasi</Badge>}
            {auth.permissions['material-requests.create'] && <Button routeName="material-requests.create" href={route('material-requests.create')}><Icon name="plus"/>Ajukan Permintaan Bahan</Button>}
            </div>
        }/>
        <div className="space-y-5">
        <FlashAlert/><ErrorSummary errors={errors}/>
        <FilterBar search={search} placeholder="Cari ID, PLN-XXXX, atau pemohon..." onSearchSubmit={search=>visit({search})}>
            <nav aria-label="Filter status permintaan" className="flex flex-wrap items-center gap-2">
                {tabs.map(tab=>{
                    const active = tab.value === (status === 'approved' ? 'fulfilled' : status);
                    return <AppLink key={tab.value} href={route('material-requests.index',{...params,status:tab.value})} routeName="material-requests.index" aria-current={active?'page':undefined} preserveScroll className={`rounded-lg px-3 py-2 text-xs font-semibold transition ${active?'bg-primary text-white':'bg-slate-50 text-ink hover:text-primary'}`}>{tab.label}{tab.count>0 && ` (${tab.count})`}</AppLink>
                })}
                {(search || sort!=='request_date' || dir!=='desc') && <AppLink href={route('material-requests.index',{status})} routeName="material-requests.index" className="text-small font-medium text-primary">Reset filter</AppLink>}
            </nav>
        </FilterBar>
        <Card padding={false} className="overflow-hidden">
            <div tabIndex={0} role="region" aria-label="Daftar permintaan bahan baku" className="table-region">
                <table className="min-w-full text-left text-body [&_td]:p-4 [&_th]:p-4">
                    <thead className="bg-primary/5 text-label uppercase text-muted"><tr>
                        <SortableHeader {...sorting} column="id" label="ID Permintaan"/>
                        <SortableHeader {...sorting} column="request_date" label="Tanggal" defaultDir="desc"/>
                        <th scope="col">Rencana Produksi</th>
                        <th scope="col">Pemohon</th>
                        <SortableHeader {...sorting} column="details_count" label="Jumlah Item"/>
                        <SortableHeader {...sorting} column="status" label="Status"/>
                        <th scope="col" className="text-right">Aksi</th>
                    </tr></thead>
                    <tbody className="divide-y divide-line">
                    {materialRequests.data.map(item=>{
                        const partial = item.status==='partially_fulfilled';
                        const process = auth.permissions['material-requests.process'] && (partial || item.status==='pending' || item.status==='approved_waiting_delivery');
                        const href = route('material-requests.show',item.id);
                        return <tr key={item.id} className="hover:bg-primary/5">
                            <td><AppLink href={href} routeName="material-requests.show" className="whitespace-nowrap font-semibold text-primary">{item.code}</AppLink></td>
                            <td className="whitespace-nowrap">{formatCompactDate(item.request_date)}</td>
                            <td>{item.plan_id ? <AppLink href={route('production-plans.show',item.plan_id)} routeName="production-plans.show" className="text-primary">{item.plan_number}</AppLink> : 'Permintaan Mandiri (Tanpa Rencana)'}</td>
                            <td>{item.requested_by ?? 'Dapur'}<div className="text-xs text-muted">{item.requested_role ?? 'Staff'}</div></td>
                            <td>{item.details_count} Bahan</td>
                            <td><Badge variant={item.status==='fulfilled'?'success':item.status==='rejected'?'danger':item.status==='approved_waiting_delivery'?'info':'warning'}>{item.status_label}</Badge>
                            {item.rejection_reason && <p className="mt-1 max-w-xs break-words text-xs text-danger-text">{item.rejection_reason}</p>}</td>
                            <td className="text-right"><RowActionButton href={href} routeName="material-requests.show" icon={process ? 'truck':'eye'} tone={process?'primary':'neutral'} label={`${process ? partial ? 'Kirim Sisa' : 'Proses' : 'Detail'} ${item.code}`}/></td>
                        </tr>
                    })}
                    {!materialRequests.data.length && <tr><td colSpan={7} className="text-center text-muted"><p className="font-semibold text-ink">Tidak ada permintaan bahan</p>{status==='pending'?'Saat ini tidak ada permintaan bahan dari dapur yang membutuhkan verifikasi stok keluar.':'Tidak ada data permintaan bahan yang sesuai dengan kriteria filter.'}</td></tr>}
                    </tbody>
                </table>
            </div>
            <Pagination paginated={materialRequests}/>
        </Card>
        </div>
    </ErpLayout>
}
