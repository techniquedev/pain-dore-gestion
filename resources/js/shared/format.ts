/**
 * Formats d'affichage. Aucun calcul en virgule flottante : les montants sont
 * des entiers F CFA et les quantités des décimales en texte (« 19.520 »), comme
 * renvoyées par l'API (DECIMAL(14,3)).
 */

export const TIME_ZONE = 'Africa/Porto-Novo';

/** Espace insécable fine : « 418 000 » ne se coupe pas en fin de ligne. */
const GROUP_SEPARATOR = '\u202F';

function groupThousands(digits: string): string {
    return digits.replace(/\B(?=(\d{3})+(?!\d))/g, GROUP_SEPARATOR);
}

/** formatFcfa(418000) → « 418 000 FCFA ». Accepte un entier ou sa forme texte. */
export function formatFcfa(amount: number | bigint | string): string {
    const text = typeof amount === 'string' ? amount.trim() : amount.toString();
    if (!/^-?\d+$/.test(text)) {
        throw new Error(`Montant F CFA entier attendu : ${text}`);
    }
    const negative = text.startsWith('-');
    const digits = (negative ? text.slice(1) : text).replace(/^0+(?=\d)/, '');

    return `${negative && digits !== '0' ? '-' : ''}${groupThousands(digits)}\u00A0FCFA`;
}

/**
 * formatQuantity('19.520', 'sacs') → « 19,52 sacs ».
 * Deux décimales au plus (arrondi au plus proche, demi vers le haut), zéros
 * inutiles retirés, virgule décimale.
 */
export function formatQuantity(quantity: string, unit?: string): string {
    const match = /^(-?)(\d+)(?:\.(\d+))?$/.exec(quantity.trim());
    if (match === null) {
        throw new Error(`Quantité décimale attendue : ${quantity}`);
    }
    const [, sign, integerPart, fractionPart = ''] = match;

    // Arrondi à 2 décimales sur des entiers (centièmes), sans float.
    const padded = (fractionPart + '000').slice(0, 3);
    let hundredths = BigInt(integerPart) * 100n + BigInt(padded.slice(0, 2));
    if (Number(padded[2]) >= 5) {
        hundredths += 1n;
    }

    const whole = (hundredths / 100n).toString();
    const decimals = (hundredths % 100n).toString().padStart(2, '0').replace(/0+$/, '');
    const isZero = hundredths === 0n;
    const text = `${sign === '-' && !isZero ? '-' : ''}${groupThousands(whole)}${decimals ? `,${decimals}` : ''}`;

    return unit ? `${text}\u00A0${unit}` : text;
}

/** Singulier jusqu'à 1,99, pluriel à partir de 2 (règle française) ; comparaison sur la partie entière. */
export function unitWord(quantity: string, singular: string, plural: string): string {
    const whole = quantity.trim().replace(/^-/, '').split(/[.,]/)[0];

    return BigInt(whole || '0') >= 2n ? plural : singular;
}

/** Quantité d'un mouvement, en unité d'achat suivie de l'unité de stock si elle existe. */
export interface MovementQuantity {
    quantity: string;
    unit_short: string;
    unit_plural: string;
    quantity_purchase: string | null;
    purchase_unit_short: string | null;
    purchase_unit_plural: string | null;
}

/**
 * « −2 sacs (100 kg) », ou « −100 kg » sans unité d'achat. Signe moins typographique ;
 * « + » devant une entrée quand withPlus est vrai.
 */
export function formatMovementQuantity(m: MovementQuantity, withPlus = false): string {
    const negative = m.quantity.trim().startsWith('-');
    const abs = (q: string) => q.trim().replace(/^-/, '');
    const stock = formatUnits(abs(m.quantity), m.unit_short, m.unit_plural);
    const text =
        m.quantity_purchase !== null && m.purchase_unit_short && m.purchase_unit_plural
            ? `${formatUnits(abs(m.quantity_purchase), m.purchase_unit_short, m.purchase_unit_plural)} (${stock})`
            : stock;
    const isZero = /^0*(\.0*)?$/.test(abs(m.quantity));

    return `${negative && !isZero ? '−' : withPlus && !isZero ? '+' : ''}${text}`;
}

/** formatUnits('19.52', 'sac', 'sacs') → « 19,52 sacs ». */
export function formatUnits(quantity: string, singular: string, plural: string): string {
    return formatQuantity(quantity, unitWord(quantity, singular, plural));
}

function parts(value: Date | string, options: Intl.DateTimeFormatOptions): Record<string, string> {
    const date = typeof value === 'string' ? new Date(value) : value;
    const formatter = new Intl.DateTimeFormat('fr-FR', { timeZone: TIME_ZONE, hourCycle: 'h23', ...options });

    return Object.fromEntries(formatter.formatToParts(date).map((p) => [p.type, p.value]));
}

/** Date et heure de Porto-Novo : « 30/11/2026 19:21 ». */
export function formatDateTime(value: Date | string | null | undefined, empty = '—'): string {
    if (value === null || value === undefined || value === '') {
        return empty;
    }
    const p = parts(value, { day: '2-digit', month: '2-digit', year: 'numeric', hour: '2-digit', minute: '2-digit' });

    return `${p.day}/${p.month}/${p.year} ${p.hour}:${p.minute}`;
}

/** Date seule de Porto-Novo : « 30/11/2026 ». */
export function formatDate(value: Date | string | null | undefined, empty = '—'): string {
    if (value === null || value === undefined || value === '') {
        return empty;
    }
    const p = parts(value, { day: '2-digit', month: '2-digit', year: 'numeric' });

    return `${p.day}/${p.month}/${p.year}`;
}

/** Durée écoulée depuis une date ISO : « il y a 5 min », « il y a 2 h », « il y a 3 j », « à l’instant ». */
export function timeAgo(iso: string, now: Date = new Date()): string {
    const minutes = Math.floor((now.getTime() - new Date(iso).getTime()) / 60_000);
    if (minutes < 1) return 'à l’instant';
    if (minutes < 60) return `il y a ${minutes} min`;
    const hours = Math.floor(minutes / 60);
    if (hours < 24) return `il y a ${hours} h`;

    return `il y a ${Math.floor(hours / 24)} j`;
}

/** « Bonjour » le jour, « Bonsoir » à partir de 18 h (heure du Bénin). */
export function greeting(date: Date = new Date()): string {
    const hour = Number(new Intl.DateTimeFormat('fr-FR', { hour: 'numeric', hourCycle: 'h23', timeZone: TIME_ZONE }).format(date));

    return hour >= 18 ? 'Bonsoir' : 'Bonjour';
}
