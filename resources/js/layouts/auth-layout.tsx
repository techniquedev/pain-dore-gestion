// DM Sans uniquement sur les pages de connexion (chargée avec ces pages, pas avec l'application).
import '@fontsource/dm-sans/400.css';
import '@fontsource/dm-sans/500.css';
import '@fontsource/dm-sans/700.css';

import { Head } from '@inertiajs/react';
import { type ReactNode } from 'react';
import fournil from '../../images/fournil.webp';

/**
 * Pages de connexion, style « boulangerie » de la maquette : moitié gauche
 * photo du fournil (masquée sous 1024 px) sous un voile brun avec l'accroche,
 * moitié droite le formulaire.
 */
export default function AuthLayout({ title, description, children }: { title: string; description?: string; children: ReactNode }) {
    return (
        <div className="font-brand text-pd-ink grid min-h-svh bg-white lg:grid-cols-2">
            <Head title={title} />
            <section className="bg-pd-crust relative flex flex-col justify-between px-8 py-10 text-white sm:px-12 lg:px-16 lg:py-14">
                <img src={fournil} alt="" aria-hidden className="absolute inset-0 hidden size-full object-cover lg:block" />
                <div className="absolute inset-0 hidden bg-linear-to-t from-[#3B2A1F]/60 via-[#3B2A1F]/35 to-[#3B2A1F]/25 lg:block" aria-hidden />
                <div className="relative flex items-center gap-3">
                    <span className="bg-pd-gold text-pd-crust flex size-10 items-center justify-center rounded-xl text-base font-bold" aria-hidden>
                        PD
                    </span>
                    <span className="text-lg font-medium tracking-wide">Le Pain Doré</span>
                </div>
                <h1 className="relative mt-10 max-w-md text-4xl leading-tight font-bold sm:text-5xl lg:mt-0">
                    La boulangerie, <span className="text-pd-gold">pilotée simplement.</span>
                </h1>
                <p className="relative mt-8 hidden text-sm text-white/60 lg:block">
                    Production, stocks, boutiques et caisse, sur chaque site, même hors ligne.
                </p>
            </section>

            <section className="flex items-center justify-center px-6 py-12 sm:px-12">
                <div className="w-full max-w-sm">
                    <h2 className="text-pd-ink text-2xl font-bold">{title}</h2>
                    {description && <p className="text-pd-muted mt-2 text-sm">{description}</p>}
                    <div className="mt-8">{children}</div>
                </div>
            </section>
        </div>
    );
}

/** Bouton principal brun des pages de connexion. */
export const authButtonClass =
    'inline-flex h-11 w-full items-center justify-center gap-2 rounded-[10px] bg-pd-crust-button px-4 text-[15px] font-medium text-white transition-colors hover:bg-pd-crust focus-visible:ring-2 focus-visible:ring-pd-gold focus-visible:ring-offset-2 focus-visible:outline-none disabled:opacity-60';

export const authInputClass =
    'h-11 w-full rounded-[10px] border border-[#D9CFC6] bg-white px-3.5 text-[15px] text-pd-ink placeholder:text-[#A39385] focus-visible:border-pd-crust-button focus-visible:ring-2 focus-visible:ring-pd-gold/40 focus-visible:outline-none read-only:bg-[#FAF7F4]';
