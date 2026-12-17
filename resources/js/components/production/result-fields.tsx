import { shrinkPhoto } from '@/components/production/photo';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Field, NativeSelect } from '@/shared/form';
import { type Option } from '@/types';
import { type WorkshopProduct } from '@/types/production';
import { Camera, Plus, Trash2 } from 'lucide-react';

export type ScrapEntry = { quantity: string; reason: string; note: string; photo: File | null };
/** « expiresOn » null ou vide : date limite calculée d'après la durée de conservation du produit. */
export type Result = { good: string; scraps: ScrapEntry[]; expiresOn: string | null };
/** Par produit ; un produit jamais touché n'a pas été fabriqué. */
export type Results = Record<string, Result>;

export const digits = (value: string) => value.replace(/\D/g, '');
export const bigNumber = 'h-14 text-right text-xl tabular-nums';

export const scrapTotal = (scraps: ScrapEntry[]) => scraps.reduce((sum, s) => sum + Number(s.quantity || 0), 0);
export const scrapsComplete = (scraps: ScrapEntry[]) =>
    scraps.every((s) => Number(s.quantity) > 0 && s.reason !== '' && s.photo !== null && (s.reason !== 'other' || s.note.trim() !== ''));

const made = (r: Result) => Number(r.good || 0) > 0 || r.scraps.length > 0;

export const resultsComplete = (results: Results) =>
    Object.values(results).some(made) && Object.values(results).every((r) => !made(r) || scrapsComplete(r.scraps));

/** Données envoyées : seuls les produits fabriqués partent. */
export const resultsPayload = (results: Results) =>
    Object.entries(results)
        .filter(([, r]) => made(r))
        .map(([product_id, r]) => ({ product_id, good: r.good || '0', scraps: r.scraps, expires_on: r.expiresOn ?? '' }));

/** Rebuts d'un format ou d'un produit : quantité, motif et photo obligatoires. */
export function ScrapFields({
    id,
    scraps,
    reasons,
    error,
    onChange,
}: {
    id: string;
    scraps: ScrapEntry[];
    reasons: Option[];
    /** Erreur du serveur pour le champ d'un rebut. */
    error?: (index: number, key: keyof ScrapEntry) => string | undefined;
    /** Mise à jour à partir de la dernière saisie : la photo arrive après sa réduction. */
    onChange: (update: (scraps: ScrapEntry[]) => ScrapEntry[]) => void;
}) {
    const set = (k: number, patch: Partial<ScrapEntry>) => onChange((all) => all.map((s, n) => (n === k ? { ...s, ...patch } : s)));

    return (
        <>
            {scraps.map((scrap, k) => (
                <div key={k} className="border-pd-line mt-4 grid gap-4 rounded-[10px] border p-4">
                    <div className="grid grid-cols-[1fr_1fr_auto] items-end gap-3">
                        <Field id={`scrap-${id}-${k}`} label="Rebuts" error={error?.(k, 'quantity')}>
                            <Input
                                id={`scrap-${id}-${k}`}
                                inputMode="numeric"
                                required
                                value={scrap.quantity}
                                onChange={(e) => set(k, { quantity: digits(e.target.value) })}
                                className={bigNumber}
                            />
                        </Field>
                        <Field id={`reason-${id}-${k}`} label="Motif" error={error?.(k, 'reason')}>
                            <NativeSelect
                                id={`reason-${id}-${k}`}
                                required
                                value={scrap.reason}
                                onChange={(e) => set(k, { reason: e.target.value })}
                                className="h-14 text-base"
                            >
                                <option value="">Choisir…</option>
                                {reasons.map((r) => (
                                    <option key={r.value} value={r.value}>
                                        {r.label}
                                    </option>
                                ))}
                            </NativeSelect>
                        </Field>
                        <Button
                            type="button"
                            variant="ghost"
                            className="size-14"
                            aria-label="Retirer ce rebut"
                            onClick={() => onChange((all) => all.filter((_, n) => n !== k))}
                        >
                            <Trash2 className="size-5" />
                        </Button>
                    </div>
                    {scrap.reason === 'other' && (
                        <Field id={`note-${id}-${k}`} label="Précisez" error={error?.(k, 'note')}>
                            <Input
                                id={`note-${id}-${k}`}
                                required
                                maxLength={200}
                                value={scrap.note}
                                onChange={(e) => set(k, { note: e.target.value })}
                                className="h-12 text-base"
                            />
                        </Field>
                    )}
                    <div>
                        <label className="border-pd-accent text-pd-accent-strong focus-within:ring-pd-accent flex h-14 cursor-pointer items-center justify-center gap-2 rounded-md border text-base font-semibold focus-within:ring-2">
                            <Camera className="size-5" aria-hidden />
                            {scrap.photo ? 'Photo prise — reprendre' : 'Prendre la photo (obligatoire)'}
                            <input
                                type="file"
                                accept="image/jpeg,image/png,image/webp"
                                capture="environment"
                                className="sr-only"
                                onChange={async (e) => {
                                    const file = e.target.files?.[0];
                                    if (file) set(k, { photo: await shrinkPhoto(file) });
                                }}
                            />
                        </label>
                        {error?.(k, 'photo') && <p className="text-pd-danger mt-1 text-xs font-medium">{error(k, 'photo')}</p>}
                    </div>
                </div>
            ))}
            <Button
                type="button"
                variant="outline"
                className="mt-4 h-12"
                disabled={scraps.length >= 10}
                onClick={() => onChange((all) => [...all, { quantity: '', reason: '', note: '', photo: null }])}
            >
                <Plus className="size-4" /> Ajouter un rebut
            </Button>
        </>
    );
}

/** Jour AAAA-MM-JJ de Porto-Novo, dans « days » jours. */
function dayIn(days: number): string {
    return new Intl.DateTimeFormat('en-CA', { timeZone: 'Africa/Porto-Novo' }).format(new Date(Date.now() + days * 86_400_000));
}

/** Pâtisserie, produits laitiers : pièces conformes et rebuts de chaque produit ; vide = non fabriqué. */
export function ResultFields({
    products,
    results,
    reasons,
    hint,
    expiries = false,
    onChange,
}: {
    products: WorkshopProduct[];
    results: Results;
    reasons: Option[];
    hint: (product: WorkshopProduct) => string | null;
    /** Montre la date limite du lot, que l'opérateur peut avancer. */
    expiries?: boolean;
    onChange: (update: (results: Results) => Results) => void;
}) {
    const empty: Result = { good: '', scraps: [], expiresOn: null };
    const set = (id: string, update: (r: Result) => Result) => onChange((all) => ({ ...all, [id]: update(all[id] ?? empty) }));

    return (
        <ul className="divide-pd-line grid divide-y">
            {products.map((p) => {
                const result = results[p.id] ?? empty;

                return (
                    <li key={p.id} className="py-3">
                        <div className="grid grid-cols-[1fr_8rem] items-center gap-3">
                            <span className="min-w-0">
                                <span className="block text-[15px] font-medium">{p.title}</span>
                                {hint(p) && <span className="text-pd-muted block text-xs">{hint(p)}</span>}
                            </span>
                            <Input
                                aria-label={`Pièces conformes de ${p.title}`}
                                inputMode="numeric"
                                placeholder="0"
                                value={result.good}
                                onChange={(e) => set(p.id, (r) => ({ ...r, good: digits(e.target.value) }))}
                                className="h-12 text-right text-lg tabular-nums"
                            />
                        </div>
                        {expiries && Number(result.good) > 0 && (
                            <div className="mt-3">
                                <Field id={`expires-${p.id}`} label="Date limite du lot">
                                    <Input
                                        id={`expires-${p.id}`}
                                        type="date"
                                        min={dayIn(0)}
                                        max={p.shelf_life_days === null ? undefined : dayIn(p.shelf_life_days)}
                                        value={result.expiresOn ?? (p.shelf_life_days === null ? '' : dayIn(p.shelf_life_days))}
                                        onChange={(e) => set(p.id, (r) => ({ ...r, expiresOn: e.target.value }))}
                                        className="h-12 text-base"
                                    />
                                </Field>
                            </div>
                        )}
                        {(result.good !== '' || result.scraps.length > 0) && (
                            <ScrapFields
                                id={p.id}
                                scraps={result.scraps}
                                reasons={reasons}
                                onChange={(update) => set(p.id, (r) => ({ ...r, scraps: update(r.scraps) }))}
                            />
                        )}
                    </li>
                );
            })}
        </ul>
    );
}
