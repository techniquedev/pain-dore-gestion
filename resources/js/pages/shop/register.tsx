import { SCREEN_ICONS } from '@/components/app/navigation';
import { BlockedRegister } from '@/components/shop/blocked-register';
import { Checkout } from '@/components/shop/checkout';
import { CloseDialog } from '@/components/shop/close-dialog';
import { OpenSession } from '@/components/shop/open-session';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';
import { cn } from '@/lib/utils';
import { Card } from '@/shared/card';
import { EmptyState } from '@/shared/empty-state';
import { formatDateTime, formatFcfa } from '@/shared/format';
import { OnlineOnly } from '@/shared/online-only';
import { PageHeader } from '@/shared/page-header';
import { type Option } from '@/types';
import { type BlockedNotice, type SaleDetail, type SaleProduct } from '@/types/sales';
import { type SiteOption } from '@/types/stock';
import { Printer, Store } from 'lucide-react';
import { useState } from 'react';

interface Props {
    /** null : caisse fermée. */
    session: { number: string; site: string; opened_at: string; opening_amount: number; expected_amount: number } | null;
    /** Caisses bloquées sur les sites du vendeur. */
    blocked: BlockedNotice[];
    reasons: Option[];
    /** Sites où ouvrir la caisse, quand elle est fermée ; sans ceux dont la caisse est bloquée. */
    sites: SiteOption[];
    products: SaleProduct[];
    operators: Option[];
    denominations: number[];
    /** Vente qui vient d'être enregistrée. */
    lastSale: SaleDetail | null;
}

/** Recherche sans accents ni majuscules. */
const plain = (text: string) =>
    text
        .normalize('NFD')
        .replace(/\p{Diacritic}/gu, '')
        .toLowerCase();

/** Boutique › Caisse : ouverture, vente et clôture. */
export default function Register({ session, blocked, reasons, sites, products, operators, denominations, lastSale }: Props) {
    const [cart, setCart] = useState<Record<string, number>>({});
    const [search, setSearch] = useState('');
    const [category, setCategory] = useState<string | null>(null);
    const [closing, setClosing] = useState(false);

    const setQuantity = (id: string, quantity: number) =>
        setCart((current) => Object.fromEntries(Object.entries({ ...current, [id]: quantity }).filter(([, q]) => q > 0)));
    const categories = [...new Set(products.map((p) => p.category))];
    const shown = products
        .filter((p) => (category === null || p.category === category) && plain(`${p.name} ${p.sku}`).includes(plain(search.trim())))
        .sort((a, b) => Number(b.stock > 0) - Number(a.stock > 0));

    if (session === null) {
        return (
            <AppLayout title="Caisse">
                <PageHeader
                    icon={SCREEN_ICONS.register}
                    title="Caisse"
                    subtitle={blocked.length > 0 ? 'Caisse bloquée' : 'Votre caisse est fermée'}
                />
                {blocked.map((b) => (
                    <BlockedRegister key={b.id} block={b} reasons={reasons} />
                ))}
                {sites.length === 0 ? (
                    blocked.length === 0 && (
                        <Card>
                            <EmptyState icon={Store}>
                                Aucun emplacement actif sur votre site : la Direction doit vérifier la fiche du site.
                            </EmptyState>
                        </Card>
                    )
                ) : (
                    <OpenSession sites={sites} />
                )}
            </AppLayout>
        );
    }

    return (
        <AppLayout title="Caisse">
            <PageHeader
                icon={SCREEN_ICONS.register}
                title="Caisse"
                subtitle={`${session.site} · session ${session.number}, ouverte le ${formatDateTime(session.opened_at)}`}
                actions={
                    <OnlineOnly>
                        <Button variant="outline" onClick={() => setClosing(true)}>
                            Clôturer ma caisse
                        </Button>
                    </OnlineOnly>
                }
            />

            {lastSale && (
                <div role="status" className="bg-pd-success-soft mb-6 flex flex-wrap items-center justify-between gap-4 rounded-[14px] px-6 py-4">
                    <p className="text-pd-ink text-sm">
                        <span className="block font-semibold">
                            Ticket {lastSale.number} : {formatFcfa(lastSale.total_amount)}
                        </span>
                        {lastSale.cash_change !== null ? (
                            <span className="text-lg font-bold">Monnaie à rendre : {formatFcfa(lastSale.cash_change)}</span>
                        ) : (
                            `${lastSale.mobile_operator}, référence ${lastSale.mobile_reference}`
                        )}
                    </p>
                    <Button asChild>
                        <a href={route('shop.sales.print', lastSale.id)} target="_blank" rel="noreferrer">
                            <Printer className="size-4" /> Imprimer le ticket
                        </a>
                    </Button>
                </div>
            )}

            <div className="grid items-start gap-6 lg:grid-cols-[minmax(0,1fr)_24rem]">
                <section aria-label="Produits">
                    <Input
                        type="search"
                        aria-label="Rechercher un produit"
                        placeholder="Rechercher un produit"
                        value={search}
                        onChange={(e) => setSearch(e.target.value)}
                        className="mb-3"
                    />
                    <div className="mb-4 flex flex-wrap gap-2">
                        {[null, ...categories].map((c) => (
                            <Button
                                key={c ?? 'all'}
                                size="sm"
                                variant={category === c ? 'default' : 'outline'}
                                aria-pressed={category === c}
                                onClick={() => setCategory(c)}
                            >
                                {c ?? 'Tous'}
                            </Button>
                        ))}
                    </div>
                    {shown.length === 0 ? (
                        <Card>
                            <EmptyState icon={Store}>Aucun produit trouvé.</EmptyState>
                        </Card>
                    ) : (
                        <div className="grid grid-cols-2 gap-3 sm:grid-cols-3 xl:grid-cols-4">
                            {shown.map((p) => {
                                const quantity = cart[p.id] ?? 0;

                                return (
                                    <button
                                        key={p.id}
                                        type="button"
                                        disabled={quantity >= p.stock}
                                        onClick={() => setQuantity(p.id, quantity + 1)}
                                        className={cn(
                                            'focus-visible:ring-pd-accent flex min-h-28 flex-col rounded-[14px] border bg-white p-4 text-left transition-colors focus-visible:ring-2 focus-visible:outline-none disabled:cursor-not-allowed',
                                            quantity > 0 ? 'border-pd-accent' : 'border-pd-line hover:border-pd-accent',
                                            p.stock === 0 && 'bg-pd-head opacity-60',
                                        )}
                                    >
                                        <span className="text-pd-ink text-sm font-semibold">{p.name}</span>
                                        <span className="text-pd-accent-strong mt-1 text-[15px] font-bold tabular-nums">
                                            {formatFcfa(p.unit_price)}
                                        </span>
                                        <span className="text-pd-muted mt-auto flex justify-between pt-2 text-xs">
                                            {p.stock === 0 ? 'Rupture' : `${p.stock} en stock`}
                                            {quantity > 0 && <span className="text-pd-accent-strong font-bold">× {quantity}</span>}
                                        </span>
                                    </button>
                                );
                            })}
                        </div>
                    )}
                </section>
                <Checkout cart={cart} products={products} operators={operators} onQuantity={setQuantity} onSold={() => setCart({})} />
            </div>
            {closing && <CloseDialog denominations={denominations} ownSession={session} onClose={() => setClosing(false)} />}
        </AppLayout>
    );
}
