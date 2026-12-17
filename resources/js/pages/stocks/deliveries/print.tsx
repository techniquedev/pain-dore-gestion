import { Button } from '@/components/ui/button';
import { formatDateTime } from '@/shared/format';
import { type DeliveryHeader } from '@/types/delivery';
import { Head } from '@inertiajs/react';
import { Printer } from 'lucide-react';

type Printable = Pick<DeliveryHeader, 'number' | 'sent_at' | 'from' | 'to'> & { articles: { sku: string; name: string; location: string }[] };

/** Bon remis au livreur : liste des articles, sans quantités ni prix. */
export default function DeliveryPrint({ delivery }: { delivery: Printable }) {
    return (
        <main className="text-pd-ink mx-auto min-h-dvh max-w-3xl bg-white p-8 print:max-w-none print:p-0">
            <Head title={`Bon de livraison ${delivery.number}`} />
            <div className="mb-6 flex justify-end print:hidden">
                <Button onClick={() => window.print()}>
                    <Printer className="size-4" /> Imprimer
                </Button>
            </div>

            <header className="border-pd-ink flex items-end justify-between gap-4 border-b-2 pb-4">
                <div>
                    <p className="text-sm font-semibold">Pain Doré</p>
                    <h1 className="text-2xl font-bold">Bon de livraison</h1>
                </div>
                <div className="text-right">
                    <p className="text-xl font-bold">{delivery.number}</p>
                    <p className="text-sm">Envoyé le {formatDateTime(delivery.sent_at)}</p>
                </div>
            </header>

            <dl className="my-6 grid grid-cols-2 gap-6 text-sm">
                {[
                    { label: 'Provenance', lines: [delivery.from.site, delivery.from.warehouse] },
                    { label: 'Destination', lines: [delivery.to.site] },
                ].map(({ label, lines }) => (
                    <div key={label}>
                        <dt className="text-pd-muted font-medium">{label}</dt>
                        {lines.map((line, i) => (
                            <dd key={line} className={i === 0 ? 'font-semibold' : undefined}>
                                {line}
                            </dd>
                        ))}
                    </div>
                ))}
            </dl>

            <table className="w-full border-collapse text-sm">
                <thead>
                    <tr className="border-pd-ink border-b text-left">
                        <th className="w-12 py-2">N°</th>
                        <th className="w-32 py-2">Code</th>
                        <th className="py-2">Article</th>
                        <th className="w-56 py-2">Emplacement d’arrivée</th>
                    </tr>
                </thead>
                <tbody>
                    {delivery.articles.map((a, i) => (
                        <tr key={i} className="border-pd-line break-inside-avoid border-b">
                            <td className="py-2 tabular-nums">{i + 1}</td>
                            <td className="py-2">{a.sku}</td>
                            <td className="py-2">{a.name}</td>
                            <td className="py-2">{a.location}</td>
                        </tr>
                    ))}
                </tbody>
            </table>

            <div className="mt-12 grid grid-cols-3 gap-6 text-sm">
                {['Magasinier', 'Livreur', 'Réception'].map((who) => (
                    <div key={who} className="border-pd-line h-28 rounded-md border p-3">
                        {who} (nom et signature)
                    </div>
                ))}
            </div>
        </main>
    );
}
