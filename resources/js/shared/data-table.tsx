import { cn } from '@/lib/utils';
import { type ReactNode } from 'react';
import { type Tone, TONE_BAR } from './tone';

export interface Column<T> {
    key: string;
    header: ReactNode;
    cell: (row: T) => ReactNode;
    align?: 'left' | 'right' | 'center';
    className?: string;
}

interface DataTableProps<T> {
    columns: Column<T>[];
    rows: T[];
    rowKey: (row: T) => string;
    empty?: ReactNode;
    className?: string;
    /** État de la ligne : trait de couleur de 4 px à gauche (voir Tone). */
    rowTone?: (row: T) => Tone | null;
}

const alignClass = { left: 'text-left', right: 'text-right', center: 'text-center' };

/**
 * Tableau : en-têtes 12px / 600 sur fond #F8FAFC, cellules 14px, marges 14px 16px, bordures #E6EAF0.
 * Sur téléphone, chaque ligne devient une fiche « libellé : valeur » : rien à faire défiler de côté.
 */
export function DataTable<T>({ columns, rows, rowKey, empty = 'Aucune donnée.', className, rowTone }: DataTableProps<T>) {
    return (
        <div className={cn('border-pd-line overflow-x-auto rounded-[14px] border bg-white', className)}>
            <table className="w-full border-collapse max-sm:block">
                <thead className="max-sm:hidden">
                    <tr className="bg-pd-head">
                        {columns.map((c) => (
                            <th
                                key={c.key}
                                scope="col"
                                className={cn(
                                    'border-pd-line text-pd-muted border-b px-4 py-3 text-xs font-semibold whitespace-nowrap',
                                    alignClass[c.align ?? 'left'],
                                    c.className,
                                )}
                            >
                                {c.header}
                            </th>
                        ))}
                    </tr>
                </thead>
                <tbody className="max-sm:block">
                    {rows.length === 0 ? (
                        <tr className="max-sm:block">
                            <td colSpan={columns.length} className="text-pd-muted px-4 py-8 text-center text-sm max-sm:block">
                                {empty}
                            </td>
                        </tr>
                    ) : (
                        rows.map((row) => {
                            const tone = rowTone?.(row) ?? null;

                            return (
                                <tr key={rowKey(row)} className="border-pd-line border-b last:border-b-0 max-sm:block max-sm:py-2">
                                    {columns.map((c, i) => (
                                        <td
                                            key={c.key}
                                            className={cn(
                                                'text-pd-ink px-4 py-3.5 align-middle text-sm',
                                                'max-sm:flex max-sm:items-center max-sm:justify-between max-sm:gap-4 max-sm:py-1.5',
                                                i === 0 && tone && 'relative pl-5',
                                                alignClass[c.align ?? 'left'],
                                                c.className,
                                            )}
                                        >
                                            {i === 0 && tone && <span aria-hidden className={cn('absolute inset-y-0 left-0 w-1', TONE_BAR[tone])} />}
                                            {c.header && <span className="text-pd-muted shrink-0 text-xs font-semibold sm:hidden">{c.header}</span>}
                                            <div className="max-sm:ml-auto max-sm:min-w-0 max-sm:text-right sm:contents">{c.cell(row)}</div>
                                        </td>
                                    ))}
                                </tr>
                            );
                        })
                    )}
                </tbody>
            </table>
        </div>
    );
}
