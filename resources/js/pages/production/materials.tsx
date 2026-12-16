import { SCREEN_ICONS } from '@/components/app/navigation';
import { FormError } from '@/components/delivery/form-error';
import { IssueList } from '@/components/production/issue-list';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import AppLayout from '@/layouts/app-layout';
import { Card } from '@/shared/card';
import { EmptyState } from '@/shared/empty-state';
import { Field } from '@/shared/form';
import { OnlineFieldset, OnlineOnly } from '@/shared/online-only';
import { PageHeader } from '@/shared/page-header';
import { type SharedData } from '@/types';
import { type Issue } from '@/types/production';
import { Link, router, useForm, usePage } from '@inertiajs/react';
import { Check, X } from 'lucide-react';
import { type FormEventHandler, useState } from 'react';

/** Réception des matières : l'atelier confirme ou refuse les bons de sortie du magasin. */
export default function Materials({ issues }: { issues: Issue[] }) {
    const { errors } = usePage<SharedData>().props;
    const [refusing, setRefusing] = useState<Issue | null>(null);
    const [processing, setProcessing] = useState(false);
    const pending = issues.filter((i) => i.status === 'issued');
    const done = issues.filter((i) => i.status !== 'issued');
    const confirm = (issue: Issue) =>
        router.post(
            route('production.materials.confirm', issue.id),
            {},
            { preserveScroll: true, onStart: () => setProcessing(true), onFinish: () => setProcessing(false) },
        );

    return (
        <AppLayout title="Réception des matières">
            <PageHeader
                icon={SCREEN_ICONS.materials}
                title="Réception des matières"
                subtitle="Vérifiez ce que le magasin vous remet, puis confirmez"
            />
            {!refusing && errors.action && (
                <div className="mb-4">
                    <FormError>{errors.action}</FormError>
                </div>
            )}
            <h2 className="text-pd-ink mb-3 text-base font-semibold">À confirmer</h2>
            {pending.length === 0 ? (
                <Card>
                    <EmptyState icon={SCREEN_ICONS.materials}>Aucun bon de sortie à confirmer.</EmptyState>
                </Card>
            ) : (
                <IssueList
                    issues={pending}
                    actions={(issue) =>
                        issue.can_decide && (
                            <div className="mt-4 grid grid-cols-2 gap-3">
                                <OnlineOnly>
                                    <Button variant="outline" className="h-14 text-base" disabled={processing} onClick={() => setRefusing(issue)}>
                                        <X className="size-5" /> Refuser
                                    </Button>
                                </OnlineOnly>
                                <OnlineOnly>
                                    <Button className="h-14 text-base" disabled={processing} onClick={() => confirm(issue)}>
                                        <Check className="size-5" /> Confirmer
                                    </Button>
                                </OnlineOnly>
                            </div>
                        )
                    }
                />
            )}
            {done.length > 0 && (
                <section className="mt-8">
                    <h2 className="text-pd-ink mb-3 text-base font-semibold">Bons traités</h2>
                    <IssueList
                        issues={done}
                        actions={(issue) =>
                            issue.bakery &&
                            issue.status === 'confirmed' && (
                                <Button asChild variant="outline" className="mt-4">
                                    <Link href={route('production.kneading', { issue: issue.id })}>Utiliser ce bon pour une cuisson</Link>
                                </Button>
                            )
                        }
                    />
                </section>
            )}
            {refusing && <RefuseDialog issue={refusing} onClose={() => setRefusing(null)} />}
        </AppLayout>
    );
}

function RefuseDialog({ issue, onClose }: { issue: Issue; onClose: () => void }) {
    const { data, setData, post, processing, errors } = useForm({ reason: '' });
    const formErrors = errors as Partial<Record<'reason' | 'action', string>>;

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        post(route('production.materials.refuse', issue.id), { preserveScroll: true, onSuccess: onClose });
    };

    return (
        <Dialog open onOpenChange={(open) => !open && onClose()}>
            <DialogContent>
                <form onSubmit={submit} className="grid gap-5">
                    <DialogHeader>
                        <DialogTitle>Refuser {issue.number}</DialogTitle>
                        <DialogDescription>Le stock ne change pas. Le magasinier verra votre motif et pourra refaire un bon.</DialogDescription>
                    </DialogHeader>
                    <OnlineFieldset>
                        <Field id="refuse-reason" label="Motif" error={formErrors.reason ?? formErrors.action}>
                            <textarea
                                id="refuse-reason"
                                rows={3}
                                maxLength={500}
                                required
                                value={data.reason}
                                onChange={(e) => setData('reason', e.target.value)}
                                className="border-input text-pd-ink focus-visible:ring-pd-accent w-full rounded-md border bg-white px-3 py-2 text-base focus-visible:ring-2 focus-visible:outline-none"
                            />
                        </Field>
                    </OnlineFieldset>
                    <DialogFooter className="gap-2">
                        <Button type="button" size="lg" variant="outline" onClick={onClose}>
                            Annuler
                        </Button>
                        <OnlineOnly>
                            <Button type="submit" size="lg" disabled={processing}>
                                Refuser le bon
                            </Button>
                        </OnlineOnly>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
