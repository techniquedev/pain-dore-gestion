import { Button } from '@/components/ui/button';
import { Head } from '@inertiajs/react';
import { Printer } from 'lucide-react';
import { type ReactNode } from 'react';

/** Page imprimée par le navigateur sur un rouleau de 80 mm : ticket, rapport de clôture. */
export function ReceiptPage({ title, site, address, children }: { title: string; site: string; address?: string | null; children: ReactNode }) {
    return (
        <main className="mx-auto w-[80mm] bg-white p-[4mm] text-[12px] leading-snug text-black">
            <Head title={title} />
            <style>{'@page { size: 80mm auto; margin: 0; }'}</style>
            <div className="mb-4 flex justify-center print:hidden">
                <Button onClick={() => window.print()}>
                    <Printer className="size-4" /> Imprimer
                </Button>
            </div>
            <header className="text-center">
                <h1 className="text-[16px] font-bold">Le Pain Doré</h1>
                <p>{site}</p>
                {address && <p>{address}</p>}
            </header>
            {children}
        </main>
    );
}

export function ReceiptRow({ label, value, strong = false }: { label: string; value: string; strong?: boolean }) {
    return (
        <div className={strong ? 'flex justify-between gap-2 text-[16px] font-bold' : 'flex justify-between gap-2'}>
            <dt>{label}</dt>
            <dd className="text-right break-all">{value}</dd>
        </div>
    );
}
