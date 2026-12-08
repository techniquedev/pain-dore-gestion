import { Input } from '@/components/ui/input';
import { NativeSelect } from '@/shared/form';
import { type Workshop, type WorkshopProduct } from '@/types/production';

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

/** Matières présentes dans l'atelier : une grande zone de saisie par matière, vide = non utilisée. */
export function MaterialFields({
    workshop,
    entries,
    onChange,
}: {
    workshop: Workshop;
    entries: MaterialEntries;
    onChange: (entries: MaterialEntries) => void;
}) {
    if (workshop.materials.length === 0) {
        return (
            <p className="text-pd-muted text-sm">
                Aucune matière dans l’atelier. Confirmez d’abord un bon de sortie dans « Réception des matières ».
            </p>
        );
    }

    return (
        <ul className="divide-pd-line grid divide-y">
            {workshop.materials.map((m) => {
                const entry = entries[m.id] ?? { quantity: '', unit: defaultUnit(m) };
                const set = (patch: Partial<typeof entry>) => onChange({ ...entries, [m.id]: { ...entry, ...patch } });

                return (
                    <li key={m.id} className="grid grid-cols-[1fr_7rem_8rem] items-center gap-3 py-3">
                        <span className="min-w-0">
                            <span className="block text-[15px] font-medium">{m.name}</span>
                            <span className="text-pd-muted block text-xs">Dans l’atelier : {m.stock_label}</span>
                        </span>
                        <Input
                            aria-label={`Quantité de ${m.name}`}
                            inputMode="decimal"
                            placeholder="0"
                            value={entry.quantity}
                            onChange={(e) => set({ quantity: e.target.value.replace(/[^\d.,]/g, '') })}
                            className={big}
                        />
                        <NativeSelect
                            aria-label={`Unité de ${m.name}`}
                            value={entry.unit}
                            onChange={(e) => set({ unit: e.target.value as Unit })}
                            className="h-12"
                        >
                            <option value="stock">{m.stock_unit_plural}</option>
                            {m.purchase_factor && <option value="purchase">{m.purchase_unit_plural ?? m.purchase_unit_label}</option>}
                        </NativeSelect>
                    </li>
                );
            })}
        </ul>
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
