import { cn } from '@/lib/utils';
import { type ReactNode } from 'react';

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
}

const alignClass = { left: 'text-left', right: 'text-right', center: 'text-center' };

/** Tableau : en-têtes 12px / 600 sur fond #F8FAFC, cellules 14px, marges 14px 16px, bordures #E6EAF0. */
export function DataTable<T>({ columns, rows, rowKey, empty = 'Aucune donnée.', className }: DataTableProps<T>) {
    return (
        <div className={cn('border-pd-line overflow-x-auto rounded-[14px] border bg-white', className)}>
            <table className="w-full border-collapse">
                <thead>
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
                <tbody>
                    {rows.length === 0 ? (
                        <tr>
                            <td colSpan={columns.length} className="text-pd-muted px-4 py-8 text-center text-sm">
                                {empty}
                            </td>
                        </tr>
                    ) : (
                        rows.map((row) => (
                            <tr key={rowKey(row)} className="border-pd-line border-b last:border-b-0">
                                {columns.map((c) => (
                                    <td
                                        key={c.key}
                                        className={cn('text-pd-ink px-4 py-3.5 align-middle text-sm', alignClass[c.align ?? 'left'], c.className)}
                                    >
                                        {c.cell(row)}
                                    </td>
                                ))}
                            </tr>
                        ))
                    )}
                </tbody>
            </table>
        </div>
    );
}
