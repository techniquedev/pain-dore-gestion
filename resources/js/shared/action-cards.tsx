import { cn } from '@/lib/utils';
import { Link } from '@inertiajs/react';
import { ArrowRight, type LucideIcon } from 'lucide-react';
import { type ReactNode } from 'react';
import { OnlineOnly } from './online-only';
import { type Tone, TONE_CIRCLE } from './tone';

export interface ActionCardData {
    key: string;
    icon: LucideIcon;
    tone: Tone | 'accent';
    text: ReactNode;
    /** Lien (href) ou bouton (onClick). onlineOnly : action d'écriture, désactivée hors connexion. */
    action: { label: string; href: string } | { label: string; onClick: () => void; onlineOnly?: boolean };
}

const linkClass =
    'text-pd-accent-strong hover:text-pd-accent focus-visible:ring-pd-accent inline-flex items-center gap-1 rounded-sm text-sm font-semibold focus-visible:ring-2 focus-visible:outline-none';

/** Rangée de 1 à 3 cartes d'action contextuelles sous le titre de l'accueil. Rien si la liste est vide. */
export function ActionCards({ cards }: { cards: ActionCardData[] }) {
    if (cards.length === 0) return null;

    return (
        <section aria-label="À faire" className="mb-6 grid gap-4 md:grid-cols-2 xl:grid-cols-3">
            {cards.slice(0, 3).map((c) => {
                const label = (
                    <>
                        {c.action.label} <ArrowRight className="size-4" aria-hidden />
                    </>
                );
                let action: ReactNode;
                if ('href' in c.action) {
                    action = (
                        <Link href={c.action.href} className={linkClass}>
                            {label}
                        </Link>
                    );
                } else {
                    const button = (
                        <button type="button" onClick={c.action.onClick} className={linkClass}>
                            {label}
                        </button>
                    );
                    action = c.action.onlineOnly ? <OnlineOnly>{button}</OnlineOnly> : button;
                }

                return (
                    <div key={c.key} className="border-pd-line flex items-start gap-4 rounded-[14px] border bg-white px-5 py-4">
                        <span className={cn('flex size-10 shrink-0 items-center justify-center rounded-full', TONE_CIRCLE[c.tone])} aria-hidden>
                            <c.icon className="size-5" />
                        </span>
                        <div className="grid min-w-0 gap-1">
                            <p className="text-pd-ink text-sm font-medium">{c.text}</p>
                            <div>{action}</div>
                        </div>
                    </div>
                );
            })}
        </section>
    );
}
