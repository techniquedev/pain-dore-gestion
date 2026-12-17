import { SCREEN_ICONS } from '@/components/app/navigation';
import { FormError } from '@/components/delivery/form-error';
import { BatchStatusBadge, formatDay, pieces } from '@/components/production/batch-parts';
import { digits } from '@/components/production/result-fields';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';
import { Card } from '@/shared/card';
import { EmptyState } from '@/shared/empty-state';
import { OnlineFieldset, OnlineOnly } from '@/shared/online-only';
import { PageHeader } from '@/shared/page-header';
import { type Batch } from '@/types/production';
import { useForm } from '@inertiajs/react';
import { Split } from 'lucide-react';
import { type FormEventHandler } from 'react';

type Site = { id: string; label: string };
/** Demandes laitières validées, pas encore livrées : site, produit, pièces. Vide pour les autres postes. */
type Requested = Record<string, Record<string, number> | undefined>;

/** Enfourneur, pâtissier, producteur laitier : répartir les pièces conformes entre les sites, le sien compris. */
export default function Dispatch({ batches, sites, requested }: { batches: Batch[]; sites: Site[]; requested: Requested }) {
    return (
        <AppLayout title="Répartition par site">
            <PageHeader
                icon={SCREEN_ICONS.dispatch}
                title="Répartition par site"
                subtitle="Indiquez ce qui part vers chaque site, le vôtre compris. Chaque site confirme ce qu’il reçoit."
            />
            {batches.length === 0 ? (
                <Card>
                    <EmptyState icon={Split}>Aucun lot à répartir.</EmptyState>
                </Card>
            ) : (
                <div className="grid gap-5">
                    {batches.map((b) => (
                        <DispatchForm key={`${b.id}-${b.lines.map((l) => l.remaining).join('-')}`} batch={b} sites={sites} requested={requested} />
                    ))}
                </div>
            )}
        </AppLayout>
    );
}

function DispatchForm({ batch, sites, requested }: { batch: Batch; sites: Site[]; requested: Requested }) {
    const lines = batch.lines.filter((l) => (l.remaining ?? 0) > 0);
    const { data, setData, post, processing, errors } = useForm({
        sites: sites.map((s) => ({ site_id: s.id, lines: lines.map((l) => ({ id: l.id, quantity: '' })) })),
    });
    const left = lines.map((l, i) => (l.remaining ?? 0) - data.sites.reduce((sum, s) => sum + Number(s.lines[i].quantity || 0), 0));
    const filled = data.sites.some((s) => s.lines.some((l) => Number(l.quantity) > 0));
    const set = (site: number, line: number, quantity: string) =>
        setData({
            sites: data.sites.map((s, i) => (i === site ? { ...s, lines: s.lines.map((l, j) => (j === line ? { ...l, quantity } : l)) } : s)),
        });
    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        post(route('production.batches.dispatch', batch.id), { preserveScroll: true });
    };

    return (
        <Card title={`${batch.number} · ${batch.category}`} actions={<BatchStatusBadge batch={batch} />}>
            {batch.expires_on && <p className="text-pd-muted -mt-2 mb-3 text-[13px]">Date limite : {formatDay(batch.expires_on)}</p>}
            <form onSubmit={submit}>
                <OnlineFieldset>
                    <div className="overflow-x-auto">
                        <table className="w-full border-collapse text-[15px]">
                            <thead>
                                <tr className="border-pd-line border-b">
                                    <th scope="col" className="py-2 pr-3 text-left text-[13px] font-medium">
                                        Site
                                    </th>
                                    {lines.map((l) => (
                                        <th key={l.id} scope="col" className="px-2 py-2 text-right text-[13px] font-medium">
                                            {l.product}
                                            <span className="text-pd-muted block text-xs">{pieces(l.remaining ?? 0)} à répartir</span>
                                        </th>
                                    ))}
                                </tr>
                            </thead>
                            <tbody>
                                {sites.map((s, i) => (
                                    <tr key={s.id} className="border-pd-line border-b">
                                        <th scope="row" className="min-w-40 py-2 pr-3 text-left font-medium">
                                            {s.label}
                                        </th>
                                        {lines.map((l, j) => (
                                            <td key={l.id} className="px-2 py-2">
                                                <Input
                                                    aria-label={`${l.product} pour ${s.label}`}
                                                    inputMode="numeric"
                                                    placeholder="0"
                                                    value={data.sites[i].lines[j].quantity}
                                                    onChange={(e) => set(i, j, digits(e.target.value))}
                                                    className="ml-auto h-12 w-28 text-right text-lg tabular-nums"
                                                />
                                                {(requested[s.id]?.[l.product_id] ?? 0) > 0 && (
                                                    <span className="text-pd-muted mt-1 block text-right text-xs tabular-nums">
                                                        {pieces(requested[s.id]?.[l.product_id] ?? 0)} demandés
                                                    </span>
                                                )}
                                            </td>
                                        ))}
                                    </tr>
                                ))}
                            </tbody>
                            <tfoot>
                                <tr>
                                    <th scope="row" className="py-3 text-left text-[13px] font-medium">
                                        Reste
                                    </th>
                                    {left.map((n, j) => (
                                        <td
                                            key={lines[j].id}
                                            className={`px-2 py-3 text-right font-semibold tabular-nums ${n < 0 ? 'text-pd-danger' : 'text-pd-ink'}`}
                                        >
                                            {n < 0 ? `${pieces(-n)} en trop` : pieces(n)}
                                        </td>
                                    ))}
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                    <FormError>{(errors as Record<string, string | undefined>).action ?? Object.values(errors)[0]}</FormError>
                    <OnlineOnly>
                        <Button
                            type="submit"
                            disabled={processing || !filled || left.some((n) => n < 0)}
                            className="h-14 w-full text-base sm:w-auto sm:px-10"
                        >
                            Envoyer aux sites
                        </Button>
                    </OnlineOnly>
                </OnlineFieldset>
            </form>
        </Card>
    );
}
