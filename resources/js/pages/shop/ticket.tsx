import { Button } from '@/components/ui/button';
import { formatDateTime, formatFcfa } from '@/shared/format';
import { type SaleDetail } from '@/types/sales';
import { Head } from '@inertiajs/react';
import { Printer } from 'lucide-react';

/** Ticket de caisse, imprimé par le navigateur sur un rouleau de 80 mm. */
export default function Ticket({ sale }: { sale: SaleDetail }) {
    return (
        <main className="mx-auto w-[80mm] bg-white p-[4mm] text-[12px] leading-snug text-black">
            <Head title={`Ticket ${sale.number}`} />
            <style>{'@page { size: 80mm auto; margin: 0; }'}</style>
            <div className="mb-4 flex justify-center print:hidden">
                <Button onClick={() => window.print()}>
                    <Printer className="size-4" /> Imprimer
                </Button>
            </div>

            <header className="text-center">
                <h1 className="text-[16px] font-bold">Le Pain Doré</h1>
                <p>{sale.site}</p>
                {sale.site_address && <p>{sale.site_address}</p>}
            </header>

            <div className="my-2 border-y border-dashed border-black py-2">
                <p className="font-bold">Ticket {sale.number}</p>
                <p>{formatDateTime(sale.sold_at)}</p>
                {sale.cashier && <p>Vendeur : {sale.cashier}</p>}
            </div>
            {sale.status === 'cancelled' && (
                <p className="my-2 border-2 border-black py-1 text-center text-[16px] font-bold">ANNULÉ le {formatDateTime(sale.cancelled_at)}</p>
            )}

            <ul>
                {sale.lines.map((l, i) => (
                    <li key={i} className="mb-1 break-inside-avoid">
                        <span className="block">{l.name}</span>
                        <span className="flex justify-between tabular-nums">
                            <span>
                                {l.quantity} × {formatFcfa(l.unit_price)}
                            </span>
                            <span>{formatFcfa(l.line_total)}</span>
                        </span>
                    </li>
                ))}
            </ul>

            <dl className="mt-2 border-t border-dashed border-black pt-2 tabular-nums">
                <Row label="TOTAL" value={formatFcfa(sale.total_amount)} strong />
                {sale.cash_received !== null && <Row label="Espèces reçues" value={formatFcfa(sale.cash_received)} />}
                {sale.cash_change !== null && <Row label="Monnaie rendue" value={formatFcfa(sale.cash_change)} />}
                {sale.mobile_operator && <Row label={sale.mobile_operator} value={sale.mobile_reference ?? ''} />}
            </dl>

            {/* Emplacement de la facture normalisée e-MECeF (sales.fiscal_data) : code, NIM, compteurs et QR remplaceront cette mention. */}
            <footer className="mt-3 border-t border-dashed border-black pt-2 text-center">
                <p>Merci de votre visite !</p>
                <p className="text-[10px]">Ce ticket n’est pas une facture normalisée.</p>
            </footer>
        </main>
    );
}

function Row({ label, value, strong = false }: { label: string; value: string; strong?: boolean }) {
    return (
        <div className={strong ? 'flex justify-between gap-2 text-[16px] font-bold' : 'flex justify-between gap-2'}>
            <dt>{label}</dt>
            <dd className="text-right break-all">{value}</dd>
        </div>
    );
}
