import { NativeSelect } from '@/shared/form';
import { formatUnits } from '@/shared/format';
import { type LotOption } from '@/types/stock';

interface Props {
    /** Dans l'ordre proposé par le serveur : le premier est la proposition. */
    lots: LotOption[] | undefined;
    /** Vide : le lot proposé. */
    value: string;
    onChange: (lotId: string) => void;
    label: string;
    unitShort: string;
    unitPlural: string;
}

const isoToFr = (date: string) => date.split('-').reverse().join('/');

/** Lot à sortir en premier : date limite la plus proche proposée, modifiable. Rien sans lot daté en stock. */
export function LotSelect({ lots, value, onChange, label, unitShort, unitPlural }: Props) {
    if (!lots?.length) return null;

    return (
        <NativeSelect aria-label={label} value={value || lots[0].id} onChange={(e) => onChange(e.target.value)}>
            {lots.map((lot) => (
                <option key={lot.id} value={lot.id}>
                    {lot.lot_number} · {lot.expired ? 'périmé le' : 'DLC'} {isoToFr(lot.expires_on)} ·{' '}
                    {formatUnits(lot.quantity, unitShort, unitPlural)}
                </option>
            ))}
        </NativeSelect>
    );
}

export const LOT_HINT = 'La date limite la plus proche est proposée. Si le lot choisi ne suffit pas, les lots suivants complètent.';
