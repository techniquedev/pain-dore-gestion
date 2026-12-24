import { SCREEN_ICONS } from '@/components/app/navigation';
import { FormError } from '@/components/delivery/form-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';
import { Badge, type BadgeVariant } from '@/shared/badge';
import { Card } from '@/shared/card';
import { EmptyState } from '@/shared/empty-state';
import { Field, NativeSelect } from '@/shared/form';
import { formatDateTime, formatQuantity } from '@/shared/format';
import { OnlineFieldset } from '@/shared/online-only';
import { PageHeader } from '@/shared/page-header';
import { type SharedData } from '@/types';
import { type Warehouse } from '@/types/stock';
import { router, useForm, usePage } from '@inertiajs/react';
import { type FormEventHandler, useState } from 'react';

interface CountProduct {
    id: string;
    sku: string;
    name: string;
    type: string;
    unit: string;
    locations: string[];
}

interface CountOptions {
    /** Magasin général et rayons que la personne peut compter ; vide pour qui ne fait que valider. */
    warehouses: Warehouse[];
    products: CountProduct[];
}

interface Count {
    id: string;
    at: string;
    warehouse: string;
    status: 'open' | 'validated' | 'cancelled';
    author: string | null;
    can_validate: boolean;
    can_cancel: boolean;
    lines: { product: string; unit: string; counted: string; expected?: string; gap?: string }[];
}

const STATUS: Record<Count['status'], { label: string; variant: BadgeVariant }> = {
    open: { label: 'À valider', variant: 'warning' },
    validated: { label: 'Validé', variant: 'success' },
    cancelled: { label: 'Annulé', variant: 'neutral' },
};

/** Saisie à l'aveugle : une case par article, laissée vide s'il n'est pas compté. */
function CountForm({ form }: { form: CountOptions }) {
    const [warehouseId, setWarehouseId] = useState(form.warehouses[0].id);
    const [quantities, setQuantities] = useState<Record<string, string>>({});
    const [search, setSearch] = useState('');
    const { post, processing, errors, transform } = useForm({});
    const formErrors = errors as Record<string, string | undefined>;

    const warehouse = form.warehouses.find((w) => w.id === warehouseId) ?? form.warehouses[0];
    const allowed = form.products.filter((p) => warehouse.type === 'central_store' || p.locations.includes(warehouse.type ?? ''));
    const shown = allowed.filter((p) => `${p.name} ${p.sku}`.toLowerCase().includes(search.trim().toLowerCase()));
    const lines = allowed.filter((p) => (quantities[p.id] ?? '').trim() !== '').map((p) => ({ product_id: p.id, quantity: quantities[p.id].trim() }));
    const lineError = Object.entries(formErrors).find(([key]) => key.startsWith('lines'))?.[1];

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        transform(() => ({ warehouse_id: warehouseId, lines }));
        post(route('stocks.counts.store'), { preserveScroll: true, onSuccess: () => setQuantities({}) });
    };

    return (
        <form onSubmit={submit}>
            <OnlineFieldset>
                <Field id="count-warehouse" label="Emplacement compté" error={formErrors.warehouse_id}>
                    <NativeSelect
                        id="count-warehouse"
                        value={warehouseId}
                        onChange={(e) => {
                            setWarehouseId(e.target.value);
                            setQuantities({});
                        }}
                    >
                        {form.warehouses.map((w) => (
                            <option key={w.id} value={w.id}>
                                {w.code} · {w.name}
                            </option>
                        ))}
                    </NativeSelect>
                </Field>

                {allowed.length === 0 ? (
                    <p className="text-pd-muted text-sm">Aucun article pour cet emplacement : la direction doit d’abord créer les articles.</p>
                ) : (
                    <>
                        <Input type="search" placeholder="Chercher un article" value={search} onChange={(e) => setSearch(e.target.value)} />
                        <ul className="divide-pd-line divide-y">
                            {shown.map((p) => (
                                <li key={p.id} className="flex items-center justify-between gap-3 py-2">
                                    <label htmlFor={`q-${p.id}`} className="text-sm">
                                        {p.name} <span className="text-pd-muted text-xs">{p.sku}</span>
                                    </label>
                                    <span className="flex items-center gap-2">
                                        <Input
                                            id={`q-${p.id}`}
                                            inputMode="decimal"
                                            className="w-28 text-right tabular-nums"
                                            value={quantities[p.id] ?? ''}
                                            onChange={(e) => setQuantities({ ...quantities, [p.id]: e.target.value })}
                                        />
                                        <span className="text-pd-muted w-14 text-xs">{p.unit}</span>
                                    </span>
                                </li>
                            ))}
                        </ul>
                        <p className="text-pd-muted text-[13px]">
                            Laissez vide un article non compté. Saisissez 0 s’il n’en reste pas. Articles saisis : {lines.length}.
                        </p>
                    </>
                )}
                <FormError>{formErrors.action ?? lineError}</FormError>
                <Button type="submit" size="lg" disabled={processing || lines.length === 0} className="justify-self-start">
                    Envoyer l’inventaire
                </Button>
            </OnlineFieldset>
        </form>
    );
}

function CountCard({ count }: { count: Count }) {
    const [busy, setBusy] = useState(false);
    const withGaps = count.lines.some((l) => l.expected !== undefined);
    const act = (name: 'stocks.counts.validate' | 'stocks.counts.cancel') =>
        router.post(route(name, count.id), {}, { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => setBusy(false) });

    return (
        <Card>
            <details open={count.status === 'open'}>
                <summary className="flex cursor-pointer flex-wrap items-center gap-2 text-sm">
                    <strong>{count.warehouse}</strong>
                    <span className="text-pd-muted tabular-nums">{formatDateTime(count.at)}</span>
                    <span className="text-pd-muted">{count.author}</span>
                    <Badge variant={STATUS[count.status].variant}>{STATUS[count.status].label}</Badge>
                </summary>
                <table className="mt-3 w-full text-sm">
                    <thead className="text-pd-muted text-xs">
                        <tr>
                            <th className="py-1 text-left font-medium">Article</th>
                            {withGaps && <th className="text-right font-medium">Théorique</th>}
                            <th className="text-right font-medium">Compté</th>
                            {withGaps && <th className="text-right font-medium">Écart</th>}
                        </tr>
                    </thead>
                    <tbody>
                        {count.lines.map((l) => (
                            <tr key={l.product} className="border-pd-line border-t tabular-nums">
                                <td className="py-1.5">{l.product}</td>
                                {withGaps && <td className="text-right">{formatQuantity(l.expected ?? '0')}</td>}
                                <td className="text-right">
                                    {formatQuantity(l.counted)} {l.unit}
                                </td>
                                {withGaps && (
                                    <td className={`text-right font-semibold ${Number(l.gap) === 0 ? 'text-pd-muted' : 'text-pd-warning'}`}>
                                        {Number(l.gap) > 0 ? '+' : ''}
                                        {formatQuantity(l.gap ?? '0')}
                                    </td>
                                )}
                            </tr>
                        ))}
                    </tbody>
                </table>
                {(count.can_validate || count.can_cancel) && (
                    <div className="mt-3 flex gap-2">
                        {count.can_validate && (
                            <Button disabled={busy} onClick={() => act('stocks.counts.validate')}>
                                Valider et corriger le stock
                            </Button>
                        )}
                        {count.can_cancel && (
                            <Button variant="outline" disabled={busy} onClick={() => act('stocks.counts.cancel')}>
                                Annuler cet inventaire
                            </Button>
                        )}
                    </div>
                )}
            </details>
        </Card>
    );
}

/** Stocks › Inventaire : le magasinier compte le magasin ou un rayon, la direction valide. */
export default function Counts({ form, counts }: { form: CountOptions; counts: Count[] }) {
    const { errors } = usePage<SharedData>().props;

    return (
        <AppLayout title="Inventaire">
            <PageHeader icon={SCREEN_ICONS.counts} title="Inventaire" subtitle="Compter le magasin ou un rayon ; la direction valide les écarts" />
            {form.warehouses.length > 0 && (
                <Card className="max-w-3xl">
                    <CountForm form={form} />
                </Card>
            )}
            <section className="mt-8 grid max-w-3xl gap-3">
                <h2 className="text-pd-ink text-base font-semibold">Inventaires</h2>
                <FormError>{errors.action}</FormError>
                {counts.length === 0 ? (
                    <EmptyState icon={SCREEN_ICONS.counts}>Aucun inventaire.</EmptyState>
                ) : (
                    counts.map((c) => <CountCard key={c.id} count={c} />)
                )}
            </section>
        </AppLayout>
    );
}
