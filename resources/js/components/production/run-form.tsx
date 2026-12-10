import { FormError } from '@/components/delivery/form-error';
import { Button } from '@/components/ui/button';
import { Card } from '@/shared/card';
import { Field } from '@/shared/form';
import { OnlineFieldset, OnlineOnly } from '@/shared/online-only';
import { type Workshop, type WorkshopProduct } from '@/types/production';
import { router, usePage } from '@inertiajs/react';
import { type FormEventHandler, type ReactNode, useState } from 'react';
import { excesses, type MaterialEntries, MaterialFields, type ProductEntries, ProductFields, runPayload, usualMaterials } from './run-fields';

interface Props {
    url: string;
    workshop: Workshop;
    products: WorkshopProduct[];
    productsTitle: string;
    productHint: (product: WorkshopProduct) => string | null;
    submitLabel: string;
    /** Résumé affiché avant la validation, calculé sur la saisie en cours. */
    summary?: (materials: MaterialEntries, products: ProductEntries) => ReactNode;
}

/** Fabrication dans un atelier : matières consommées, quantités produites, validation. Adapté à la tablette. */
export function RunForm({ url, workshop, products, productsTitle, productHint, submitLabel, summary }: Props) {
    const errors = usePage().props.errors as Record<string, string | undefined>;
    const [materials, setMaterials] = useState<MaterialEntries>({});
    const [made, setMade] = useState<ProductEntries>({});
    const [comment, setComment] = useState('');
    const [processing, setProcessing] = useState(false);
    const over = excesses(workshop, materials);

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        router.post(url, runPayload(workshop.id, materials, made, comment), {
            preserveScroll: true,
            preserveState: 'errors',
            onStart: () => setProcessing(true),
            onFinish: () => setProcessing(false),
        });
    };

    return (
        <form onSubmit={submit}>
            <OnlineFieldset>
                <div className="grid items-start gap-5 xl:grid-cols-2">
                    <Card title="Matières consommées">
                        <MaterialFields workshop={workshop} usual={usualMaterials(workshop, products)} entries={materials} onChange={setMaterials} />
                    </Card>
                    <Card title={productsTitle}>
                        {products.length === 0 ? (
                            <p className="text-pd-muted text-sm">Aucun produit pour cet atelier.</p>
                        ) : (
                            <ProductFields products={products} entries={made} hint={productHint} onChange={setMade} />
                        )}
                    </Card>
                </div>
                {summary?.(materials, made)}
                <Field id="run-comment" label="Commentaire (facultatif)" error={errors.comment}>
                    <textarea
                        id="run-comment"
                        rows={2}
                        maxLength={2000}
                        value={comment}
                        onChange={(e) => setComment(e.target.value)}
                        className="border-input text-pd-ink focus-visible:ring-pd-accent w-full rounded-md border bg-white px-3 py-2 text-base focus-visible:ring-2 focus-visible:outline-none"
                    />
                </Field>
                {over.length > 0 && (
                    <div role="status" className="border-pd-warning bg-pd-warning-soft text-pd-warning rounded-md border px-4 py-3 text-sm">
                        <p className="font-semibold">Consommation au-delà du stock de l’atelier</p>
                        <p>
                            Elle sera acceptée : le stock de l’atelier passera à 0, l’excédent sera noté « consommé sans sortie » sur le lot et la
                            direction sera alertée.
                        </p>
                        <ul className="mt-1 list-disc pl-5">
                            {over.map((o) => (
                                <li key={o.name}>
                                    {o.name} : {o.excess}
                                </li>
                            ))}
                        </ul>
                    </div>
                )}
                <FormError>{errors.action ?? Object.values(errors)[0]}</FormError>
                <OnlineOnly>
                    <Button type="submit" disabled={processing} className="h-14 w-full text-base sm:w-auto sm:px-10">
                        {submitLabel}
                    </Button>
                </OnlineOnly>
            </OnlineFieldset>
        </form>
    );
}
