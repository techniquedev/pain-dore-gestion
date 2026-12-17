import { SCREEN_ICONS } from '@/components/app/navigation';
import { FormError } from '@/components/delivery/form-error';
import { pieces } from '@/components/production/batch-parts';
import { type MaterialEntries, WorkshopSelect } from '@/components/production/run-fields';
import { RunForm } from '@/components/production/run-form';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { Card } from '@/shared/card';
import { EmptyState } from '@/shared/empty-state';
import { Field, NativeSelect } from '@/shared/form';
import { formatQuantity } from '@/shared/format';
import { PageHeader } from '@/shared/page-header';
import { type ProductionForm, type Workshop, type WorkshopProduct } from '@/types/production';
import { Link } from '@inertiajs/react';
import { useState } from 'react';

/** Bon confirmé dont il reste des matières : la part d'un jour, et les pâtons qu'elle donne selon chaque recette. */
interface ConfirmedIssue {
    id: string;
    number: string;
    workshop_id: string;
    days: number;
    materials: { id: string; name: string; quantity: string; label: string }[];
    expected: Record<string, number>;
}

const EPS_GRAMS = 146;
const BAG_KG = 50;
const typed = (value: string) => Number(value.replace(',', '.')) || 0;

/** Rendement de la saisie en cours : Σ pâtons × grammage ÷ 146 g, par sac de farine de 50 kg. Le serveur recalcule exactement. */
function perBag(workshop: Workshop, products: WorkshopProduct[], materials: MaterialEntries, made: Record<string, string>): number | null {
    const flour = workshop.materials
        .filter((m) => m.is_flour)
        .reduce((sum, m) => {
            const entry = materials[m.id];
            const quantity = typed(entry?.quantity ?? '') * (entry?.unit === 'purchase' ? Number(m.purchase_factor ?? 1) : 1);

            return sum + (m.stock_unit_code === 'g' ? quantity / 1000 : quantity);
        }, 0);
    const dough = products.reduce((sum, p) => sum + typed(made[p.id] ?? '') * Number(p.grams ?? 0), 0);

    return flour > 0 && dough > 0 ? dough / EPS_GRAMS / (flour / BAG_KG) : null;
}

/** Boulanger : matières utilisées et pâtons faits par format. Un bon de sortie peut préremplir les matières. */
export default function Kneading({ form, issues, selectedIssue }: { form: ProductionForm; issues: ConfirmedIssue[]; selectedIssue: string | null }) {
    const [issueId, setIssueId] = useState(issues.find((i) => i.id === selectedIssue)?.id ?? '');
    const [workshopId, setWorkshopId] = useState(form.workshops[0]?.id ?? '');
    const issue = issues.find((i) => i.id === issueId);
    const workshop = form.workshops.find((w) => w.id === (issue?.workshop_id ?? workshopId)) ?? form.workshops[0];
    const products = form.products.filter((p) => p.grams !== null);
    const initial: MaterialEntries = Object.fromEntries(
        (issue?.materials ?? []).map((m) => [m.id, { quantity: m.quantity, unit: 'stock' as const }]),
    );

    return (
        <AppLayout title="Nouvelle pétrissée">
            <PageHeader
                icon={SCREEN_ICONS.kneading}
                title="Nouvelle pétrissée"
                subtitle="Déclarez les matières utilisées et les pâtons faits, puis remettez-les à l’enfourneur"
                actions={
                    <Button asChild variant="outline">
                        <Link href={route('production.materials')}>Voir les réceptions</Link>
                    </Button>
                }
            />
            {workshop ? (
                <div className="grid gap-5">
                    {selectedIssue && !issues.some((i) => i.id === selectedIssue) && (
                        <FormError>Les matières de ce bon sont déjà utilisées. Déclarez la pétrissée à partir du stock de l’atelier.</FormError>
                    )}
                    {issues.length > 0 && (
                        <Field id="issue" label="Partir d’un bon de sortie (facultatif)">
                            <NativeSelect id="issue" value={issueId} onChange={(e) => setIssueId(e.target.value)} className="h-12 text-base">
                                <option value="">Saisir moi-même les matières</option>
                                {issues.map((i) => (
                                    <option key={i.id} value={i.id}>
                                        {i.number}
                                        {i.days > 1 ? ` · part d’un jour sur ${i.days}` : ''}
                                    </option>
                                ))}
                            </NativeSelect>
                        </Field>
                    )}
                    {!issue && <WorkshopSelect workshops={form.workshops} value={workshop.id} onChange={setWorkshopId} />}
                    {issue && (
                        <p className="text-pd-muted text-sm">
                            Les matières du bon sont proposées. Corrigez-les si vous avez utilisé autre chose ; le reste du bon attend dans l’atelier.
                        </p>
                    )}
                    <RunForm
                        key={`${workshop.id}-${issueId}`}
                        url={route('production.kneading.store')}
                        workshop={workshop}
                        products={products}
                        productsTitle="Pâtons faits"
                        productHint={(p) =>
                            issue?.expected[p.id]
                                ? `Environ ${pieces(issue.expected[p.id])} pâtons selon la recette`
                                : `${formatQuantity(p.grams ?? '0')} g de pâte`
                        }
                        submitLabel="Enregistrer les pâtons"
                        initialMaterials={initial}
                        extra={issue ? { issue_id: issue.id } : {}}
                        summary={(materials, made) => {
                            const value = perBag(workshop, products, materials, made);

                            return value === null ? null : (
                                <p className="text-pd-neutral text-sm" aria-live="polite">
                                    Rendement de la saisie :{' '}
                                    <strong className="tabular-nums">
                                        {value.toLocaleString('fr-FR', { maximumFractionDigits: 1 })} EPS par sac
                                    </strong>
                                </p>
                            );
                        }}
                    />
                </div>
            ) : (
                <Card>
                    <EmptyState icon={SCREEN_ICONS.kneading}>Aucun atelier de boulangerie sur votre site.</EmptyState>
                </Card>
            )}
        </AppLayout>
    );
}
