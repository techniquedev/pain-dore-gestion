import { SCREEN_ICONS } from '@/components/app/navigation';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';
import { Card } from '@/shared/card';
import { Field, NativeSelect } from '@/shared/form';
import { OnlineFieldset, OnlineOnly } from '@/shared/online-only';
import { PageHeader } from '@/shared/page-header';
import { SegmentedControl } from '@/shared/segmented-control';
import { type RawMaterial, type Unit } from '@/types/catalog';
import { Link, useForm } from '@inertiajs/react';
import { Plus, Trash2 } from 'lucide-react';
import { type FormEventHandler } from 'react';
import { type RecipeDetail } from './show';

type LineForm = { ingredient_id: string; quantity: string; unit_id: string };
type RecipeForm = {
    code: string;
    name: string;
    kind: 'standard' | 'eps';
    batch_label: string;
    expected_pieces: string;
    dough_weight_grams: string;
    instructions: string;
    lines: LineForm[];
};

interface Props {
    recipe: RecipeDetail | null;
    materials: RawMaterial[];
    units: Unit[];
}

/** Nouvelle fiche, ou nouvelle version (la version en cours n'est jamais modifiée). */
export default function RecipeFormPage({ recipe, materials, units }: Props) {
    const { data, setData, post, processing, errors } = useForm<RecipeForm>({
        code: recipe?.code ?? '',
        name: recipe?.name ?? '',
        kind: recipe?.kind ?? 'standard',
        batch_label: recipe?.batch_label ?? '',
        expected_pieces: recipe?.expected_pieces ?? '',
        dough_weight_grams: recipe?.dough_weight_grams ?? '',
        instructions: recipe?.instructions ?? '',
        lines: recipe?.lines.map((l) => ({ ingredient_id: l.ingredient_id, quantity: l.quantity, unit_id: l.unit_id })) ?? [
            { ingredient_id: '', quantity: '', unit_id: '' },
        ],
    });
    const formErrors = errors as Record<string, string | undefined>;
    const baseOf = (unitCode: string) => units.find((u) => u.code === unitCode)?.base_code;
    const unitsFor = (ingredientId: string) => {
        const material = materials.find((m) => m.id === ingredientId);

        return material ? units.filter((u) => u.base_code === baseOf(material.stock_unit)) : [];
    };

    const setLine = (index: number, patch: Partial<LineForm>) =>
        setData(
            'lines',
            data.lines.map((l, i) => (i === index ? { ...l, ...patch } : l)),
        );

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        post(route('admin.recipes.store'));
    };

    return (
        <AppLayout title={recipe ? `Nouvelle version · ${recipe.code}` : 'Nouvelle fiche technique'}>
            <PageHeader
                icon={SCREEN_ICONS.recipes}
                title={recipe ? `${recipe.code} · nouvelle version` : 'Nouvelle fiche technique'}
                subtitle={
                    recipe
                        ? `Crée la version ${recipe.revision + 1}. La version ${recipe.revision} reste consultable et inchangée.`
                        : 'Matières et quantités par unité de production (ex. par sac de farine).'
                }
            />
            {formErrors.action && (
                <p className="bg-pd-danger-soft text-pd-danger mb-4 rounded-[10px] px-4 py-2.5 text-sm font-medium">{formErrors.action}</p>
            )}

            <form onSubmit={submit} className="grid max-w-4xl gap-5">
                <OnlineFieldset>
                    <Card title="Fiche">
                        <div className="grid gap-5 sm:grid-cols-2">
                            <Field id="code" label="Code" hint="ex. R-BOUL-02" error={formErrors.code}>
                                <Input
                                    id="code"
                                    value={data.code}
                                    onChange={(e) => setData('code', e.target.value.toUpperCase())}
                                    readOnly={recipe !== null}
                                    maxLength={20}
                                    required
                                />
                            </Field>
                            <Field id="name" label="Nom" error={formErrors.name}>
                                <Input id="name" value={data.name} onChange={(e) => setData('name', e.target.value)} required />
                            </Field>
                            <div className="grid gap-1.5 sm:col-span-2">
                                <span className="text-pd-neutral text-[13px] font-medium">Type de fiche</span>
                                <SegmentedControl
                                    label="Type de fiche"
                                    options={[
                                        { value: 'standard', label: 'Standard (pièces attendues)' },
                                        { value: 'eps', label: 'EPS (poids de pâte, RG-01)' },
                                    ]}
                                    value={data.kind}
                                    onChange={(kind) => setData('kind', kind)}
                                />
                            </div>
                            <Field id="batch" label="Unité de production" hint="ex. 1 sac de farine (50 kg)" error={formErrors.batch_label}>
                                <Input
                                    id="batch"
                                    value={data.batch_label}
                                    onChange={(e) => setData('batch_label', e.target.value)}
                                    required
                                    maxLength={100}
                                />
                            </Field>
                            {data.kind === 'standard' ? (
                                <Field id="pieces" label="Pièces attendues" error={formErrors.expected_pieces}>
                                    <Input
                                        id="pieces"
                                        inputMode="decimal"
                                        value={data.expected_pieces}
                                        onChange={(e) => setData('expected_pieces', e.target.value)}
                                    />
                                </Field>
                            ) : (
                                <Field
                                    id="dough"
                                    label="Poids de pâte façonnée (g)"
                                    hint="Pièces de chaque produit = poids ÷ grammage. Au moins 58 400 g (400 EPS de 146 g)."
                                    error={formErrors.dough_weight_grams}
                                >
                                    <Input
                                        id="dough"
                                        inputMode="decimal"
                                        value={data.dough_weight_grams}
                                        onChange={(e) => setData('dough_weight_grams', e.target.value)}
                                    />
                                </Field>
                            )}
                        </div>
                    </Card>

                    <Card
                        title="Matières par unité de production"
                        actions={
                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                onClick={() => setData('lines', [...data.lines, { ingredient_id: '', quantity: '', unit_id: '' }])}
                            >
                                <Plus className="size-4" /> Ligne
                            </Button>
                        }
                    >
                        {formErrors.lines && <p className="text-pd-danger mb-3 text-xs font-medium">{formErrors.lines}</p>}
                        <div className="grid gap-3">
                            {data.lines.map((line, i) => (
                                <div key={i} className="grid items-start gap-3 sm:grid-cols-[1fr_8rem_12rem_auto]">
                                    <NativeSelect
                                        aria-label={`Matière ligne ${i + 1}`}
                                        value={line.ingredient_id}
                                        onChange={(e) => setLine(i, { ingredient_id: e.target.value, unit_id: '' })}
                                    >
                                        <option value="">Matière…</option>
                                        {materials.map((m) => (
                                            <option key={m.id} value={m.id}>
                                                {m.sku} · {m.name}
                                            </option>
                                        ))}
                                    </NativeSelect>
                                    <Input
                                        aria-label={`Quantité ligne ${i + 1}`}
                                        inputMode="decimal"
                                        placeholder="Quantité"
                                        value={line.quantity}
                                        onChange={(e) => setLine(i, { quantity: e.target.value })}
                                    />
                                    <NativeSelect
                                        aria-label={`Unité ligne ${i + 1}`}
                                        value={line.unit_id}
                                        onChange={(e) => setLine(i, { unit_id: e.target.value })}
                                    >
                                        <option value="">Unité…</option>
                                        {unitsFor(line.ingredient_id).map((u) => (
                                            <option key={u.id} value={u.id}>
                                                {u.label}
                                            </option>
                                        ))}
                                    </NativeSelect>
                                    <Button
                                        type="button"
                                        variant="ghost"
                                        size="icon"
                                        aria-label={`Retirer la ligne ${i + 1}`}
                                        disabled={data.lines.length === 1}
                                        onClick={() =>
                                            setData(
                                                'lines',
                                                data.lines.filter((_, j) => j !== i),
                                            )
                                        }
                                    >
                                        <Trash2 className="size-4" />
                                    </Button>
                                    {(formErrors[`lines.${i}.ingredient_id`] ||
                                        formErrors[`lines.${i}.quantity`] ||
                                        formErrors[`lines.${i}.unit_id`]) && (
                                        <p className="text-pd-danger text-xs font-medium sm:col-span-4">
                                            {formErrors[`lines.${i}.ingredient_id`] ??
                                                formErrors[`lines.${i}.quantity`] ??
                                                formErrors[`lines.${i}.unit_id`]}
                                        </p>
                                    )}
                                </div>
                            ))}
                        </div>
                    </Card>

                    <Card title="Instructions (facultatif)">
                        <textarea
                            aria-label="Instructions"
                            value={data.instructions}
                            onChange={(e) => setData('instructions', e.target.value)}
                            rows={4}
                            className="border-input focus-visible:ring-pd-accent w-full rounded-md border px-3 py-2 text-sm focus-visible:ring-2 focus-visible:outline-none"
                        />
                    </Card>

                    <div className="flex gap-3">
                        <OnlineOnly>
                            <Button type="submit" disabled={processing}>
                                {recipe ? 'Enregistrer la nouvelle version' : 'Créer la fiche'}
                            </Button>
                        </OnlineOnly>
                        <Button variant="outline" asChild>
                            <Link href={recipe ? route('admin.recipes.show', recipe.code) : route('admin.products.index')}>Annuler</Link>
                        </Button>
                    </div>
                </OnlineFieldset>
            </form>
        </AppLayout>
    );
}
