import { NativeSelect } from '@/shared/form';
import { formatUnits } from '@/shared/format';
import { type LotOption } from '@/types/stock';

interface Props {
    /** Par date limite : le premier qui peut sortir est la proposition. */
    lots: LotOption[] | undefined;
    /** Vide : le lot proposé. */
    value: string;
    onChange: (lotId: string) => void;
    label: string;
    unitShort: string;
    unitPlural: string;
    /** Rebut : seule sortie possible pour un lot périmé. */
    scrap?: boolean;
}

const isoToFr = (date: string) => date.split('-').reverse().join('/');

/** Lot à sortir en premier : date limite la plus proche proposée, modifiable. Les lots périmés sont signalés, hors du choix. */
export function LotSelect({ lots, value, onChange, label, unitShort, unitPlural, scrap = false }: Props) {
    if (!lots?.length) return null;

    const choices = scrap ? lots : lots.filter((l) => !l.expired);
    const blocked = scrap ? [] : lots.filter((l) => l.expired);

    return (
        <div className="grid gap-1.5">
            {choices.length > 0 && (
                <NativeSelect aria-label={label} value={value || choices[0].id} onChange={(e) => onChange(e.target.value)}>
                    {choices.map((lot) => (
                        <option key={lot.id} value={lot.id}>
                            {lot.lot_number} · {lot.expired ? 'périmé le' : 'DLC'} {isoToFr(lot.expires_on)} ·{' '}
                            {formatUnits(lot.quantity, unitShort, unitPlural)}
                        </option>
                    ))}
                </NativeSelect>
            )}
            {blocked.map((lot) => (
                <p key={lot.id} className="text-pd-danger text-xs font-medium">
                    Lot {lot.lot_number} périmé le {isoToFr(lot.expires_on)} : {formatUnits(lot.quantity, unitShort, unitPlural)} à mettre au rebut,
                    sortie interdite.
                </p>
            ))}
        </div>
    );
}

export const LOT_HINT = 'La date limite la plus proche est proposée. Si le lot choisi ne suffit pas, les lots suivants complètent.';
