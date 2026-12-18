import { SimilarProductNotice } from '@/components/admin/similar-product';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Field, NativeSelect } from '@/shared/form';
import { locationLabel, STOCK_LOCATIONS } from '@/shared/locations';
import { OnlineFieldset, OnlineOnly } from '@/shared/online-only';
import { type Category, type RecipeSummary, type Unit } from '@/types/catalog';
import { useForm } from '@inertiajs/react';
import { type FormEventHandler, useState } from 'react';

export type ProductType = 'finished' | 'raw';

export type SheetData = {
    name: string;
    description: string;
    category_id: string;
    /** Identifiant d'unité, '' (aucune) ou NEW_PACKAGING. */
    purchase_unit_id: string;
    packaging_name: string;
    packaging_quantity: string;
    minimum: string;
    is_perishable: boolean;
    shelf_life_days: string;
    is_flour: boolean;
    photo: File | null;
    format: string;
    unit_weight_grams: string;
    recipe_code: string;
    /** Emplacements autorisés ; l'emplacement principal en fait partie. */
    locations: string[];
    main_location: string;
};

export const NEW_PACKAGING = 'new';

/** Données envoyées : une unité existante ou un nouveau conditionnement, jamais les deux ; booléens lisibles en multipart. */
export function sheetPayload<T extends SheetData>(data: T): Omit<T, 'is_perishable' | 'is_flour'> & { is_perishable: 0 | 1; is_flour: 0 | 1 } {
    const creating = data.purchase_unit_id === NEW_PACKAGING;

    return {
        ...data,
        is_perishable: data.is_perishable ? 1 : 0,
        is_flour: data.is_flour ? 1 : 0,
        purchase_unit_id: creating ? '' : data.purchase_unit_id,
        packaging_name: creating ? data.packaging_name : '',
        packaging_quantity: creating ? data.packaging_quantity : '',
    };
}

interface FieldsProps {
    type: ProductType;
    data: SheetData;
    set: (key: keyof SheetData, value: string | boolean | string[] | File | null) => void;
    errors: Record<string, string | undefined>;
    stockUnit: Unit | undefined;
    units: Unit[];
    categories: Category[];
    recipes: RecipeSummary[];
}

/** Champs d'une fiche produit, sans aucun prix : communs à la création et à la modification. */
export function ProductSheetFields({ type, data, set, errors, stockUnit, units, categories, recipes }: FieldsProps) {
    const unitName = stockUnit?.short_plural ?? stockUnit?.code ?? 'unité de stock';
    const locationsError = errors.locations ?? Object.entries(errors).find(([key]) => key.startsWith('locations.'))?.[1];
    const toggleLocation = (value: string, allowed: boolean) => {
        const next = STOCK_LOCATIONS.map((l) => l.value as string).filter((l) => (l === value ? allowed : data.locations.includes(l)));
        set('locations', next);
        if (!next.includes(data.main_location)) {
            set('main_location', next[0] ?? '');
        }
    };

    return (
        <>
            <Field id="name" label="Nom" error={errors.name}>
                <Input id="name" value={data.name} onChange={(e) => set('name', e.target.value)} required maxLength={255} />
            </Field>
            <Field id="description" label="Description (facultatif)" error={errors.description}>
                <textarea
                    id="description"
                    rows={2}
                    maxLength={2000}
                    value={data.description}
                    onChange={(e) => set('description', e.target.value)}
                    className="border-input text-pd-ink focus-visible:ring-pd-accent w-full rounded-md border bg-white px-3 py-2 text-sm focus-visible:ring-2 focus-visible:outline-none disabled:opacity-50"
                />
            </Field>
            <div className="grid gap-5 sm:grid-cols-2">
                <Field id="category" label="Catégorie" error={errors.category_id}>
                    <NativeSelect id="category" value={data.category_id} onChange={(e) => set('category_id', e.target.value)}>
                        <option value="">—</option>
                        {categories
                            .filter((c) => c.kind === type)
                            .map((c) => (
                                <option key={c.id} value={c.id}>
                                    {c.name}
                                </option>
                            ))}
                    </NativeSelect>
                </Field>
                <Field id="minimum" label={`Stock minimum (${unitName})`} hint="Valeur globale ; modifiable par site." error={errors.minimum}>
                    <Input id="minimum" inputMode="decimal" value={data.minimum} onChange={(e) => set('minimum', e.target.value)} />
                </Field>
                <Field id="purchase-unit" label="Unité d’achat" error={errors.purchase_unit_id}>
                    <NativeSelect id="purchase-unit" value={data.purchase_unit_id} onChange={(e) => set('purchase_unit_id', e.target.value)}>
                        <option value="">Aucune (unité de stock)</option>
                        {units
                            .filter((u) => u.base_code === stockUnit?.base_code)
                            .map((u) => (
                                <option key={u.id} value={u.id}>
                                    {u.label}
                                </option>
                            ))}
                        <option value={NEW_PACKAGING}>Nouveau conditionnement…</option>
                    </NativeSelect>
                </Field>
                <Field id="photo" label="Photo (facultatif)" hint="JPG, PNG ou WebP, 5 Mo au plus." error={errors.photo}>
                    <Input
                        id="photo"
                        type="file"
                        accept="image/jpeg,image/png,image/webp"
                        onChange={(e) => set('photo', e.target.files?.[0] ?? null)}
                    />
                </Field>
                {data.purchase_unit_id === NEW_PACKAGING && (
                    <>
                        <Field id="packaging-name" label="Conditionnement" hint="ex. carton, sac, bidon" error={errors.packaging_name}>
                            <Input
                                id="packaging-name"
                                value={data.packaging_name}
                                onChange={(e) => set('packaging_name', e.target.value)}
                                maxLength={20}
                                required
                            />
                        </Field>
                        <Field id="packaging-quantity" label={`Contenance (${unitName})`} error={errors.packaging_quantity}>
                            <Input
                                id="packaging-quantity"
                                inputMode="decimal"
                                value={data.packaging_quantity}
                                onChange={(e) => set('packaging_quantity', e.target.value)}
                                required
                            />
                        </Field>
                    </>
                )}
                {type === 'finished' && (
                    <>
                        <Field id="format" label="Format" hint="150 g, pot 125 ml, pièce, 1 L" error={errors.format}>
                            <Input id="format" value={data.format} onChange={(e) => set('format', e.target.value)} maxLength={30} />
                        </Field>
                        <Field id="weight" label="Grammage (g)" hint="Pour les recettes EPS." error={errors.unit_weight_grams}>
                            <Input
                                id="weight"
                                inputMode="decimal"
                                value={data.unit_weight_grams}
                                onChange={(e) => set('unit_weight_grams', e.target.value)}
                            />
                        </Field>
                        <Field id="recipe" label="Recette (facultatif)" error={errors.recipe_code} className="sm:col-span-2">
                            <NativeSelect id="recipe" value={data.recipe_code} onChange={(e) => set('recipe_code', e.target.value)}>
                                <option value="">Aucune</option>
                                {recipes.map((r) => (
                                    <option key={r.code} value={r.code}>
                                        {r.code} · {r.name}
                                    </option>
                                ))}
                            </NativeSelect>
                        </Field>
                    </>
                )}
            </div>
            <div className="grid items-start gap-5 sm:grid-cols-2">
                <fieldset className="grid gap-2">
                    <legend className="text-pd-neutral mb-2 text-[13px] font-medium">Emplacements autorisés</legend>
                    {STOCK_LOCATIONS.map((l) => (
                        <label key={l.value} className="flex items-center gap-2.5 text-sm">
                            <input
                                type="checkbox"
                                checked={data.locations.includes(l.value)}
                                onChange={(e) => toggleLocation(l.value, e.target.checked)}
                                className="accent-pd-accent size-4"
                            />
                            {l.label}
                        </label>
                    ))}
                    {locationsError && <p className="text-pd-danger text-xs font-medium">{locationsError}</p>}
                </fieldset>
                <Field id="main-location" label="Emplacement principal" hint="Proposé par défaut partout." error={errors.main_location}>
                    <NativeSelect id="main-location" required value={data.main_location} onChange={(e) => set('main_location', e.target.value)}>
                        {data.locations.length === 0 && <option value="">Choisir un emplacement autorisé…</option>}
                        {data.locations.map((l) => (
                            <option key={l} value={l}>
                                {locationLabel(l)}
                            </option>
                        ))}
                    </NativeSelect>
                </Field>
            </div>
            <label className="flex items-center gap-2.5 text-sm">
                <input
                    type="checkbox"
                    checked={data.is_perishable}
                    onChange={(e) => set('is_perishable', e.target.checked)}
                    className="accent-pd-accent size-4"
                />
                Périssable (lot et DLC demandés à la réception)
            </label>
            {data.is_perishable && (
                <Field
                    id="shelf-life"
                    label="Durée de conservation (jours)"
                    hint={type === 'finished' ? 'Donne la date limite des lots fabriqués.' : undefined}
                    error={errors.shelf_life_days}
                >
                    <Input
                        id="shelf-life"
                        inputMode="numeric"
                        value={data.shelf_life_days}
                        onChange={(e) => set('shelf_life_days', e.target.value.replace(/\D/g, ''))}
                        className="w-32"
                    />
                </Field>
            )}
            {type === 'raw' && (
                <label className="flex items-center gap-2.5 text-sm">
                    <input
                        type="checkbox"
                        checked={data.is_flour}
                        onChange={(e) => set('is_flour', e.target.checked)}
                        className="accent-pd-accent size-4"
                    />
                    Farine (comptée en sacs de 50 kg dans le rendement)
                </label>
            )}
        </>
    );
}

interface DialogProps {
    type: ProductType;
    units: Unit[];
    categories: Category[];
    recipes: RecipeSummary[];
    /** Direction : prix de vente ou coût de référence dès la création. */
    canPrice: boolean;
    onClose: () => void;
}

/** « + Produit fini » et « + Matière première ». Le code est attribué par le système, le stock commence à 0. */
export function ProductDialog({ type, units, categories, recipes, canPrice, onClose }: DialogProps) {
    const finished = type === 'finished';
    // Unités de stock : les unités simples, pas les conditionnements d'achat.
    const stockUnits = units.filter((u) => ['kg', 'g', 'L', 'mL', 'pc'].includes(u.code));
    const { data, setData, post, processing, errors, transform } = useForm({
        type,
        stock_unit_id: stockUnits.find((u) => u.code === (finished ? 'pc' : 'kg'))?.id ?? stockUnits[0]?.id ?? '',
        name: '',
        description: '',
        category_id: '',
        purchase_unit_id: '',
        packaging_name: '',
        packaging_quantity: '',
        minimum: '',
        is_perishable: finished,
        shelf_life_days: '',
        is_flour: false,
        photo: null as File | null,
        format: '',
        unit_weight_grams: '',
        recipe_code: '',
        locations: ['bakery_pastry'] as string[],
        main_location: 'bakery_pastry',
        retail_price: '',
        wholesale_price: '',
        reference_cost: '',
    });
    const formErrors = errors as Record<string, string | undefined>;
    // Nom pour lequel le serveur a signalé un article proche : le renvoyer tel quel vaut confirmation.
    const [warnedName, setWarnedName] = useState<string | null>(null);
    const similar = warnedName === data.name ? formErrors.similar : undefined;
    const set = (key: keyof SheetData, value: string | boolean | string[] | File | null) =>
        setData((d) => {
            const proposed = key === 'category_id' ? categories.find((c) => c.id === value)?.default_locations : undefined;

            return { ...d, [key]: value, ...(proposed ? { locations: proposed, main_location: proposed[0] } : {}) };
        });
    const prices: { key: 'retail_price' | 'wholesale_price' | 'reference_cost'; label: string; hint?: string }[] = finished
        ? [
              { key: 'retail_price', label: 'Prix détail (FCFA)' },
              { key: 'wholesale_price', label: 'Prix gros (FCFA)' },
          ]
        : [{ key: 'reference_cost', label: 'Coût de référence (FCFA)', hint: 'Par unité d’achat, ou par unité de stock sans unité d’achat.' }];

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        transform((d) => {
            const { retail_price, wholesale_price, reference_cost, ...sheet } = sheetPayload(d);

            return {
                ...sheet,
                confirm_similar: similar ? 1 : 0,
                ...(canPrice ? (finished ? { retail_price, wholesale_price } : { reference_cost }) : {}),
            } as unknown as typeof d;
        });
        post(route('admin.products.store'), { forceFormData: true, onError: (e) => setWarnedName('similar' in e ? data.name : null) });
    };

    return (
        <Dialog open onOpenChange={(open) => !open && onClose()}>
            <DialogContent className="max-h-[92dvh] max-w-2xl overflow-y-auto">
                <form onSubmit={submit} className="grid gap-5">
                    <DialogHeader>
                        <DialogTitle>{finished ? 'Nouveau produit fini' : 'Nouvelle matière première'}</DialogTitle>
                        <DialogDescription>Le code est attribué automatiquement. Le stock commence à 0.</DialogDescription>
                    </DialogHeader>
                    <OnlineFieldset>
                        <Field id="stock-unit" label="Unité de stock" hint="Ne change plus après la création." error={formErrors.stock_unit_id}>
                            <NativeSelect
                                id="stock-unit"
                                value={data.stock_unit_id}
                                onChange={(e) => setData((d) => ({ ...d, stock_unit_id: e.target.value, purchase_unit_id: '' }))}
                            >
                                {stockUnits.map((u) => (
                                    <option key={u.id} value={u.id}>
                                        {u.label}
                                    </option>
                                ))}
                            </NativeSelect>
                        </Field>
                        <ProductSheetFields
                            type={type}
                            data={data}
                            set={set}
                            errors={formErrors}
                            stockUnit={units.find((u) => u.id === data.stock_unit_id)}
                            units={units}
                            categories={categories}
                            recipes={recipes}
                        />
                        {canPrice && (
                            <div className="grid gap-5 sm:grid-cols-2">
                                {prices.map((p) => (
                                    <Field key={p.key} id={p.key} label={p.label} hint={p.hint} error={formErrors[p.key]}>
                                        <Input
                                            id={p.key}
                                            inputMode="numeric"
                                            value={data[p.key]}
                                            onChange={(e) => setData(p.key, e.target.value.replace(/\D/g, ''))}
                                        />
                                    </Field>
                                ))}
                            </div>
                        )}
                        <SimilarProductNotice message={similar} />
                        {formErrors.action && (
                            <p role="alert" className="bg-pd-danger-soft text-pd-danger rounded-[10px] px-4 py-2.5 text-sm font-medium">
                                {formErrors.action}
                            </p>
                        )}
                    </OnlineFieldset>
                    <DialogFooter className="gap-2">
                        <Button type="button" variant="outline" onClick={onClose}>
                            Annuler
                        </Button>
                        <OnlineOnly>
                            <Button type="submit" disabled={processing}>
                                {similar ? 'Créer quand même' : 'Créer'}
                            </Button>
                        </OnlineOnly>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
