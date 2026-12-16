import Pagination from '@/Components/Tables/Pagination';
import Badge from '@/Components/Ui/Badge';
import Button from '@/Components/Ui/Button';
import Card from '@/Components/Ui/Card';
import Icon from '@/Components/Ui/Icon';
import PageHeader from '@/Components/Ui/PageHeader';
import ErpLayout from '@/Layouts/ErpLayout';
import type { NutritionMonitoringProps } from '@/types/reports';

const NUTRIENTS = [
    { key: 'calories', average: 'avgCalories', label: 'Energi', unit: 'kkal', target: 'Target Katering: 500-750 kkal' },
    { key: 'protein', average: 'avgProtein', label: 'Protein', unit: 'g', target: 'Target: 20-30 gram' },
    { key: 'fat', average: 'avgFat', label: 'Lemak', unit: 'g', target: 'Target: 15-25 gram' },
    { key: 'carbohydrates', average: 'avgCarbs', label: 'Karbohidrat', unit: 'g', target: 'Target: 60-90 gram' },
    { key: 'dietary_fiber', average: 'avgFiber', label: 'Serat', unit: 'g', target: 'Target: min 5 gram' },
] as const;

export default function NutritionMonitoring({ title, products, ...averages }: NutritionMonitoringProps) {
    return (
        <ErpLayout title={title}>
            <PageHeader
                eyebrow="PEMANTAUAN GIZI"
                title={title}
                subtitle="Pemantauan kandungan nilai nutrisi hidangan katering (Kalori, Makronutrisi & Serat Pangan)."
                actions={
                    <Button href={route('owner.reports.index')} routeName="owner.reports.index">
                        <Icon name="printer" className="h-4 w-4 shrink-0" />
                        Pusat Cetak Laporan Eksekutif
                        <Icon name="arrow" className="h-4 w-4 shrink-0" />
                    </Button>
                }
            />
            <div className="space-y-6">
                <div className="grid grid-cols-[repeat(auto-fit,minmax(10rem,1fr))] gap-4">
                    {NUTRIENTS.map(({ key, average, label, unit, target }) => (
                        <Card key={key} padding={false} className="p-4">
                            <h2 className="text-label uppercase text-muted">Rata-rata {label}</h2>
                            <p className="mt-1.5 font-display text-h2 text-ink">
                                {averages[average]} <span className="text-small font-normal text-muted">{unit}</span>
                            </p>
                            <span className="text-small text-muted">{target}</span>
                        </Card>
                    ))}
                </div>
                <Card padding={false} className="overflow-hidden">
                    <div className="border-b border-line px-6 py-4">
                        <h2 className="font-display text-h3 text-ink">
                            Daftar Menu Hidangan Aktif &amp; Evaluasi Keseimbangan Gizi
                        </h2>
                        <p className="mt-0.5 text-small text-muted">
                            Memastikan hidangan katering sehat memenuhi proporsi gizi seimbang harian.
                        </p>
                    </div>
                    <div
                        tabIndex={0}
                        role="region"
                        aria-label="Daftar menu hidangan aktif dan profil gizi"
                        className="table-region overflow-x-auto"
                    >
                        <table className="min-w-full text-body">
                            <thead className="bg-primary/5 text-left text-label uppercase text-muted">
                                <tr>
                                    <th scope="col" className="px-4 py-3.5">#</th>
                                    <th scope="col" className="min-w-56 px-4 py-3.5">Nama Menu Hidangan</th>
                                    {NUTRIENTS.map(({ key, label, unit }) => (
                                        <th key={key} scope="col" className="px-4 py-3.5 text-right">
                                            {key === 'carbohydrates' ? 'Karbo' : label} ({unit})
                                        </th>
                                    ))}
                                    <th scope="col" className="px-4 py-3.5">Kelengkapan Resep</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-line bg-white">
                                {products.data.map((product, index) => (
                                    <tr key={product.id} className="transition hover:bg-primary/5">
                                        <td className="px-4 py-3 text-muted">{index + 1}</td>
                                        <td className="px-4 py-3">
                                            <div className="font-medium text-ink">{product.name}</div>
                                            <div className="text-small text-muted">
                                                {product.description || 'Menu hidangan reguler'}
                                            </div>
                                        </td>
                                        {NUTRIENTS.map(({ key }) => (
                                            <td
                                                key={key}
                                                className={`px-4 py-3 text-right tabular-nums text-ink ${key === 'calories' ? 'font-medium' : ''}`}
                                            >
                                                {product[key]}
                                            </td>
                                        ))}
                                        <td className="whitespace-nowrap px-4 py-3">
                                            {product.recipe_items_count > 0 ? (
                                                <Badge variant="success">Lengkap ({product.recipe_items_count} Bahan)</Badge>
                                            ) : (
                                                <Badge variant="neutral">Belum Ada Resep</Badge>
                                            )}
                                        </td>
                                    </tr>
                                ))}
                                {products.data.length === 0 && (
                                    <tr>
                                        <td colSpan={8} className="px-4 py-12 text-center font-medium text-ink">
                                            <Icon name="book" className="mx-auto mb-3 h-10 w-10 text-muted/50" />
                                            Belum ada menu makanan yang terdaftar di sistem.
                                        </td>
                                    </tr>
                                )}
                            </tbody>
                        </table>
                    </div>
                    <Pagination paginated={products} />
                </Card>
            </div>
        </ErpLayout>
    );
}
