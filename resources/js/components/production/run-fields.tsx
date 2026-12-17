import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { NativeSelect } from '@/shared/form';
import { type Workshop, type WorkshopProduct } from '@/types/production';
import { Plus, Trash2 } from 'lucide-react';
import { useState } from 'react';

export type Unit = 'stock' | 'purchase';
export type MaterialEntries = Record<string, { quantity: string; unit: Unit }>;
export type ProductEntries = Record<string, string>;

const big = 'h-12 text-right text-lg tabular-nums';

/** Choix de l'atelier ; masqué quand il n'y en a qu'un. */
export function WorkshopSelect({ workshops, value, onChange }: { workshops: Workshop[]; value: string; onChange: (id: string) => void }) {
    return workshops.length < 2 ? null : (
        <NativeSelect aria-label="Atelier" value={value} onChange={(e) => onChange(e.target.value)} className="h-12 text-base">
            {workshops.map((w) => (
                <option key={w.id} value={w.id}>
                    {w.code} · {w.name}
                </option>
            ))}
        </NativeSelect>
    );
}

/** Unité proposée d'abord : la farine se compte en sacs, le reste en unité de stock. */
export const defaultUnit = (m: Workshop['materials'][number]): Unit => (m.is_flour && m.purchase_factor ? 'purchase' : 'stock');

type Material = Workshop['materials'][number];

const inStock = (m: Material) => Number(m.stock) > 0;

/**
 * Matières affichées d'office : celles des recettes des produits, plus la farine (toujours en pétrissée,
 * pour le rendement ; ailleurs si l'atelier en a). Sans aucune recette connue, les matières en stock dans l'atelier.
 */
export function usualMaterials(workshop: Workshop, products: WorkshopProduct[]): Material[] {
    const ids = new Set(products.flatMap((p) => p.ingredients));

    return workshop.materials.filter(
        (m) => (ids.size === 0 ? inStock(m) : ids.has(m.id)) || (m.is_flour && (workshop.line === 'bakery' || inStock(m))),
    );
}

const number = (value: number) => value.toLocaleString('fr-FR', { maximumFractionDigits: 3 });

/** Quantité déclarée au-delà du stock de l'atelier, en unité de stock ; 0 sinon. */
function excessOf(m: Material, entry: MaterialEntries[string] | undefined): number {
    const typed = Number((entry?.quantity ?? '').replace(',', '.'));
    if (!(typed > 0)) {
        return 0;
    }
    const quantity = entry?.unit === 'purchase' && m.purchase_factor ? typed * Number(m.purchase_factor) : typed;

    return Math.max(0, Math.round((quantity - Number(m.stock)) * 1000) / 1000);
}

/** Matières déclarées au-delà du stock de l'atelier, avec l'excédent lisible. */
export function excesses(workshop: Workshop, entries: MaterialEntries): { name: string; excess: string }[] {
    return workshop.materials
        .map((m) => ({ m, excess: excessOf(m, entries[m.id]) }))
        .filter(({ excess }) => excess > 0)
        .map(({ m, excess }) => ({ name: m.name, excess: `${number(excess)} ${m.stock_unit_plural}` }));
}

/** Avertissement sous une ligne : la quantité dépasse le stock de l'atelier. */
function ExcessNote({ material: m, entry }: { material: Material; entry: MaterialEntries[string] }) {
    const excess = excessOf(m, entry);

    return excess > 0 ? (
        <p role="status" className="bg-pd-warning-soft text-pd-warning col-span-full rounded-md px-3 py-2 text-sm">
            Dépasse le stock de l’atelier ({m.stock_label}). Le stock passera à 0 et {number(excess)} {m.stock_unit_plural} seront notés « consommé
            sans sortie » et signalés.
        </p>
    ) : null;
}

/** Saisie d'une matière : quantité et unité. Vide = non utilisée. */
function MaterialRow({
    material: m,
    entry,
    onChange,
}: {
    material: Material;
    entry: MaterialEntries[string];
    onChange: (patch: Partial<MaterialEntries[string]>) => void;
}) {
    return (
        <>
            <Input
                aria-label={`Quantité de ${m.name}`}
                inputMode="decimal"
                placeholder="0"
                value={entry.quantity}
                onChange={(e) => onChange({ quantity: e.target.value.replace(/[^\d.,]/g, '') })}
                className={big}
            />
            <NativeSelect
                aria-label={`Unité de ${m.name}`}
                value={entry.unit}
                onChange={(e) => onChange({ unit: e.target.value as Unit })}
                className="h-12"
            >
                <option value="stock">{m.stock_unit_plural}</option>
                {m.purchase_factor && <option value="purchase">{m.purchase_unit_plural ?? m.purchase_unit_label}</option>}
            </NativeSelect>
        </>
    );
}

/**
 * Matières consommées : celles des recettes d'office, puis « Ajouter une matière » pour toute autre
 * matière active du catalogue, avec le stock de l'atelier (0 si aucun). L'atelier déclare ce qu'il a
 * utilisé : au-delà du stock, l'excédent est accepté et signalé (voir ExcessNote).
 */
export function MaterialFields({
    workshop,
    usual,
    entries,
    onChange,
}: {
    workshop: Workshop;
    usual: Material[];
    entries: MaterialEntries;
    onChange: (entries: MaterialEntries) => void;
}) {
    /** Lignes ajoutées par l'opérateur : id de la matière, '' tant qu'elle n'est pas choisie. */
    const [added, setAdded] = useState<string[]>(() =>
        Object.keys(entries).filter((id) => !usual.some((m) => m.id === id) && workshop.materials.some((m) => m.id === id)),
    );

    if (workshop.materials.length === 0) {
        return <p className="text-pd-muted text-sm">Aucune matière première active au catalogue.</p>;
    }

    const entryOf = (m: Material) => entries[m.id] ?? { quantity: '', unit: defaultUnit(m) };
    const set = (m: Material, patch: Partial<MaterialEntries[string]>) => onChange({ ...entries, [m.id]: { ...entryOf(m), ...patch } });
    const without = (id: string) => Object.fromEntries(Object.entries(entries).filter(([key]) => key !== id));
    const others = workshop.materials.filter((m) => !usual.includes(m));
    const row =
        added.length > 0 ? 'grid grid-cols-[1fr_7rem_8rem_2.5rem] items-center gap-3 py-3' : 'grid grid-cols-[1fr_7rem_8rem] items-center gap-3 py-3';
    const free = (current: string) => others.filter((m) => m.id === current || !added.includes(m.id));

    const choose = (i: number, id: string) => {
        setAdded(added.map((a, j) => (j === i ? id : a)));
        onChange(without(added[i]));
    };
    const remove = (i: number) => {
        setAdded(added.filter((_, j) => j !== i));
        onChange(without(added[i]));
    };

    return (
        <div className="grid gap-3">
            <ul className="divide-pd-line grid divide-y">
                {usual.map((m) => (
                    <li key={m.id} className={row}>
                        <span className="min-w-0">
                            <span className="block text-[15px] font-medium">{m.name}</span>
                            <span className="text-pd-muted block text-xs">Dans l’atelier : {m.stock_label}</span>
                        </span>
                        <MaterialRow material={m} entry={entryOf(m)} onChange={(patch) => set(m, patch)} />
                        {added.length > 0 && <span />}
                        <ExcessNote material={m} entry={entryOf(m)} />
                    </li>
                ))}
                {added.map((id, i) => {
                    const m = others.find((o) => o.id === id);

                    return (
                        <li key={i} className={row}>
                            <NativeSelect
                                aria-label={`Matière ajoutée ${i + 1}`}
                                value={id}
                                onChange={(e) => choose(i, e.target.value)}
                                className="h-12 min-w-0"
                            >
                                <option value="">Choisir une matière</option>
                                {free(id).map((o) => (
                                    <option key={o.id} value={o.id}>
                                        {o.name} · {o.stock_label}
                                    </option>
                                ))}
                            </NativeSelect>
                            {m ? (
                                <MaterialRow material={m} entry={entryOf(m)} onChange={(patch) => set(m, patch)} />
                            ) : (
                                <span className="col-span-2" />
                            )}
                            <Button
                                type="button"
                                variant="ghost"
                                size="icon"
                                aria-label={`Retirer la matière ajoutée ${i + 1}`}
                                onClick={() => remove(i)}
                            >
                                <Trash2 className="size-4" />
                            </Button>
                            {m && <ExcessNote material={m} entry={entryOf(m)} />}
                        </li>
                    );
                })}
            </ul>
            <div>
                <Button
                    type="button"
                    variant="outline"
                    disabled={others.length <= added.length}
                    onClick={() => setAdded([...added, ''])}
                    className="h-11"
                >
                    <Plus className="size-4" /> Ajouter une matière
                </Button>
            </div>
        </div>
    );
}

/** Quantité fabriquée de chaque produit, en pièces entières ; vide = non fabriqué. */
export function ProductFields({
    products,
    entries,
    hint,
    onChange,
}: {
    products: WorkshopProduct[];
    entries: ProductEntries;
    hint: (product: WorkshopProduct) => string | null;
    onChange: (entries: ProductEntries) => void;
}) {
    return (
        <ul className="divide-pd-line grid divide-y">
            {products.map((p) => (
                <li key={p.id} className="grid grid-cols-[1fr_8rem] items-center gap-3 py-3">
                    <span className="min-w-0">
                        <span className="block text-[15px] font-medium">{p.title}</span>
                        {hint(p) && <span className="text-pd-muted block text-xs">{hint(p)}</span>}
                    </span>
                    <Input
                        aria-label={`Quantité de ${p.title}`}
                        inputMode="numeric"
                        placeholder="0"
                        value={entries[p.id] ?? ''}
                        onChange={(e) => onChange({ ...entries, [p.id]: e.target.value.replace(/\D/g, '') })}
                        className={big}
                    />
                </li>
            ))}
        </ul>
    );
}

const positive = (value: string) => Number(value.replace(',', '.')) > 0;

/** Données envoyées : seules les lignes remplies partent. */
export function runPayload(workshopId: string, materials: MaterialEntries, products: ProductEntries, comment: string) {
    return {
        workshop_id: workshopId,
        materials: Object.entries(materials)
            .filter(([, m]) => positive(m.quantity))
            .map(([product_id, m]) => ({ product_id, ...m })),
        products: Object.entries(products)
            .filter(([, q]) => positive(q))
            .map(([product_id, quantity]) => ({ product_id, quantity })),
        comment,
    };
}
