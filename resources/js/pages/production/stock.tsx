import { SCREEN_ICONS } from '@/components/app/navigation';
import AppLayout from '@/layouts/app-layout';
import { DataTable } from '@/shared/data-table';
import { PageHeader } from '@/shared/page-header';

interface Location {
    id: string;
    name: string;
    kind: 'raw' | 'finished';
    rows: { id: string; sku: string; name: string; quantity: string }[];
}

/** Boulanger, pâtissier : matières de leur atelier et produits finis de leur ligne. Quantités seulement. */
export default function WorkshopStock({ locations }: { locations: Location[] }) {
    return (
        <AppLayout title="Stocks d’atelier">
            <PageHeader icon={SCREEN_ICONS.workshop_stock} title="Stocks d’atelier" subtitle="Vos matières et les produits finis de votre site" />
            <div className="grid items-start gap-6 xl:grid-cols-2">
                {locations.map((l) => (
                    <section key={l.id}>
                        <h2 className="text-pd-ink mb-3 text-base font-semibold">{l.name}</h2>
                        <DataTable
                            columns={[
                                { key: 'name', header: l.kind === 'raw' ? 'Matière' : 'Produit', cell: (r) => r.name },
                                {
                                    key: 'quantity',
                                    header: 'En stock',
                                    align: 'right',
                                    cell: (r) => <span className="font-semibold whitespace-nowrap tabular-nums">{r.quantity}</span>,
                                },
                            ]}
                            rows={l.rows}
                            rowKey={(r) => r.id}
                            empty={l.kind === 'raw' ? 'Aucune matière dans cet atelier.' : 'Aucun produit en stock.'}
                        />
                    </section>
                ))}
            </div>
        </AppLayout>
    );
}
