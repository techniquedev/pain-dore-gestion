import { SCREEN_ICONS } from '@/components/app/navigation';
import { FormError } from '@/components/delivery/form-error';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { Card } from '@/shared/card';
import { EmptyState } from '@/shared/empty-state';
import { Field, NativeSelect } from '@/shared/form';
import { formatQuantity } from '@/shared/format';
import { OnlineFieldset } from '@/shared/online-only';
import { PageHeader } from '@/shared/page-header';
import { type ProductionForm } from '@/types/production';
import { Link, useForm } from '@inertiajs/react';
import { Flame } from 'lucide-react';
import { type FormEvent } from 'react';

interface ConfirmedIssue {
    id: string;
    number: string;
    workshop_id: string;
    materials: { name: string; quantity: string }[];
    expected: Record<string, number>;
}

export default function Kneading({ form, issues, selectedIssue }: { form: ProductionForm; issues: ConfirmedIssue[]; selectedIssue: string | null }) {
    const issueId = issues.find((issue) => issue.id === selectedIssue)?.id ?? (selectedIssue ? '' : (issues[0]?.id ?? ''));
    const initialFormat = Object.keys(issues.find((issue) => issue.id === issueId)?.expected ?? {})[0] ?? '';
    const { data, setData, post, processing, errors } = useForm({ issue_id: issueId, product_id: initialFormat, comment: '' });
    const issue = issues.find((item) => item.id === data.issue_id);
    const workshopNames = Object.fromEntries(form.workshops.map((workshop) => [workshop.id, workshop.name]));
    const formats = form.products.filter((product) => issue?.expected[product.id]);
    const expected = issue?.expected[data.product_id];

    function submit(event: FormEvent) {
        event.preventDefault();
        post(route('production.kneading.from-issue'));
    }

    return (
        <AppLayout title="Lancer une cuisson">
            <PageHeader
                icon={SCREEN_ICONS.kneading}
                title="Lancer une cuisson"
                actions={
                    <Button asChild variant="outline">
                        <Link href={route('production.materials')}>Voir les réceptions</Link>
                    </Button>
                }
            />
            {issues.length === 0 ? (
                <Card>
                    <EmptyState icon={SCREEN_ICONS.kneading}>Aucun bon confirmé à utiliser.</EmptyState>
                </Card>
            ) : (
                <form onSubmit={submit}>
                    <OnlineFieldset>
                        <div className="grid items-start gap-5 lg:grid-cols-[minmax(0,3fr)_minmax(0,2fr)]">
                            <Card title="Préparer le lot">
                                <div className="grid gap-5">
                                    {selectedIssue && !issueId && <FormError>Ce bon n’est plus disponible pour une nouvelle cuisson.</FormError>}
                                    <Field id="issue" label="Bon de sortie confirmé" error={errors.issue_id}>
                                        <NativeSelect
                                            id="issue"
                                            required
                                            value={data.issue_id}
                                            onChange={(event) => {
                                                const id = event.target.value;
                                                const next = issues.find((item) => item.id === id);
                                                setData({ ...data, issue_id: id, product_id: Object.keys(next?.expected ?? {})[0] ?? '' });
                                            }}
                                        >
                                            <option value="">Choisir un bon…</option>
                                            {issues.map((item) => (
                                                <option key={item.id} value={item.id}>
                                                    {item.number} · {workshopNames[item.workshop_id]}
                                                </option>
                                            ))}
                                        </NativeSelect>
                                    </Field>
                                    {issue && (
                                        <>
                                            {formats.length ? (
                                                <Field id="format" label="Format de pain" error={errors.product_id}>
                                                    <NativeSelect
                                                        id="format"
                                                        value={data.product_id}
                                                        onChange={(event) => setData('product_id', event.target.value)}
                                                    >
                                                        {formats.map((product) => (
                                                            <option key={product.id} value={product.id}>
                                                                {product.title}
                                                            </option>
                                                        ))}
                                                    </NativeSelect>
                                                </Field>
                                            ) : (
                                                <FormError>
                                                    Aucun format ne peut être calculé avec la farine de ce bon et les recettes du catalogue.
                                                </FormError>
                                            )}
                                        </>
                                    )}
                                    <Field id="comment" label="Commentaire (facultatif)" error={errors.comment}>
                                        <textarea
                                            id="comment"
                                            rows={2}
                                            maxLength={2000}
                                            value={data.comment}
                                            onChange={(event) => setData('comment', event.target.value)}
                                            className="border-input w-full rounded-md border px-3 py-2"
                                        />
                                    </Field>
                                    <FormError>{(errors as Record<string, string>).action}</FormError>
                                </div>
                            </Card>
                            {issue && (
                                <div className="grid gap-5">
                                    {expected !== undefined && (
                                        <div className="border-pd-accent/25 bg-pd-cream rounded-xl border p-5" aria-live="polite">
                                            <p className="text-pd-ink text-sm font-semibold">Pains attendus</p>
                                            <p className="text-pd-accent-strong mt-1 text-4xl font-bold tabular-nums">
                                                {formatQuantity(String(expected))}
                                            </p>
                                            <p className="text-pd-muted mt-2 text-sm">Calculés à partir de la farine reçue et de la recette.</p>
                                        </div>
                                    )}
                                    <Card title="Matières du bon">
                                        <dl className="divide-pd-line divide-y">
                                            {issue.materials.map((material) => (
                                                <div key={material.name} className="flex justify-between gap-4 py-2.5 text-sm first:pt-0 last:pb-0">
                                                    <dt className="text-pd-muted">{material.name}</dt>
                                                    <dd className="text-right font-semibold tabular-nums">{material.quantity}</dd>
                                                </div>
                                            ))}
                                        </dl>
                                    </Card>
                                </div>
                            )}
                        </div>
                        <Button type="submit" size="lg" disabled={processing || !expected} className="w-full sm:w-auto sm:justify-self-start">
                            <Flame aria-hidden="true" /> {processing ? 'Lancement…' : 'Lancer la cuisson'}
                        </Button>
                    </OnlineFieldset>
                </form>
            )}
        </AppLayout>
    );
}
