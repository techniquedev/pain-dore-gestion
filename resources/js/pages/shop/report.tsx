import { ReceiptPage, ReceiptRow } from '@/components/shop/receipt';
import { formatDateTime, formatFcfa } from '@/shared/format';
import { type CashReport } from '@/types/sales';

/** Rapport de clôture sur 80 mm. L'attendu et l'écart n'arrivent que chez la direction. */
export default function Report({ report }: { report: CashReport }) {
    return (
        <ReceiptPage title={`Clôture ${report.number}`} site={report.site}>
            <div className="my-2 border-y border-dashed border-black py-2">
                <p className="text-[14px] font-bold">Rapport de clôture {report.number}</p>
                <p>Caisse tenue par {report.cashier ?? '—'}</p>
                <p>Ouverte le {formatDateTime(report.opened_at)}</p>
                <p>Clôturée le {formatDateTime(report.closed_at)}</p>
                {report.close_reason && (
                    <p>
                        Comptée par {report.closed_by ?? '—'} : {report.close_reason}
                    </p>
                )}
            </div>

            <dl className="tabular-nums">
                <ReceiptRow label="Tickets" value={String(report.sales_count)} />
                <ReceiptRow label="Tickets annulés" value={String(report.cancelled_count)} />
                <ReceiptRow label="VENTES" value={formatFcfa(report.sales_amount)} strong />
                <ReceiptRow label="Espèces" value={formatFcfa(report.cash_sales)} />
                <ReceiptRow label="Mobile Money" value={formatFcfa(report.mobile_sales)} />
                {report.operators.map((o) => (
                    <ReceiptRow key={o.label} label={`· dont ${o.label}`} value={formatFcfa(o.total)} />
                ))}
            </dl>

            <dl className="mt-2 border-t border-dashed border-black pt-2 tabular-nums">
                <ReceiptRow label="Fond de caisse" value={formatFcfa(report.opening_amount)} />
                {report.counted.map((c) => (
                    <ReceiptRow
                        key={c.denomination}
                        label={`${formatFcfa(c.denomination)} × ${c.count}`}
                        value={formatFcfa(c.denomination * c.count)}
                    />
                ))}
                <ReceiptRow label="COMPTÉ" value={formatFcfa(report.counted_amount)} strong />
                {report.entered_amount !== null && <ReceiptRow label="Saisi à la clôture, corrigé" value={formatFcfa(report.entered_amount)} />}
            </dl>

            {report.expected_amount !== undefined && report.gap_amount !== undefined && (
                <dl className="mt-2 border-t border-dashed border-black pt-2 tabular-nums">
                    <ReceiptRow label="Attendu" value={formatFcfa(report.expected_amount)} />
                    <ReceiptRow label="ÉCART" value={`${report.gap_amount > 0 ? '+' : ''}${formatFcfa(report.gap_amount)}`} strong />
                </dl>
            )}

            <div className="mt-4 h-[20mm] border border-black p-1">Signature</div>
        </ReceiptPage>
    );
}
