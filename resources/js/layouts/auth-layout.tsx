// DM Sans uniquement sur les pages de connexion (chargée avec ces pages, pas avec l'application).
import '@fontsource/dm-sans/400.css';
import '@fontsource/dm-sans/500.css';
import '@fontsource/dm-sans/700.css';

import { type SharedData } from '@/types';
import { Head, usePage } from '@inertiajs/react';
import { Eye, EyeOff } from 'lucide-react';
import { type InputHTMLAttributes, type ReactNode, useState } from 'react';
import fournil from '../../images/fournil.webp';

/** Icône de la PWA (générée par `npm run pwa:icons`, servie depuis public/). */
const APP_ICON = '/pwa-192x192.png';

/**
 * Pages de connexion, style « boulangerie » de la maquette.
 * ≥ 1024 px : à gauche la photo du fournil sous un voile brun dégradé, logo en
 * haut et accroche en bas ; à droite le formulaire dans une carte blanche.
 * < 1024 px : pas de photo, logo puis carte sur fond crème.
 */
export default function AuthLayout({ title, description, children }: { title: string; description?: string; children: ReactNode }) {
    const { siteLabel } = usePage<SharedData>().props;

    return (
        <div className="font-brand text-pd-ink grid min-h-svh bg-[#FAF7F3] lg:grid-cols-2">
            <Head title={title} />

            <section className="relative hidden flex-col justify-between overflow-hidden px-16 py-14 text-white lg:flex">
                <img src={fournil} alt="" aria-hidden className="absolute inset-0 size-full object-cover" />
                <div className="absolute inset-0 bg-linear-to-tr from-[#3B2A1F]/85 to-[#3B2A1F]/30" aria-hidden />

                <div className="relative flex items-center gap-3">
                    <img src={APP_ICON} alt="" aria-hidden className="size-10 rounded-xl" />
                    <span className="text-lg font-medium tracking-wide">Le Pain Doré</span>
                    {siteLabel && <span className="rounded-full bg-white/15 px-3 py-1 text-sm font-semibold">Site de {siteLabel}</span>}
                </div>

                <div className="relative max-w-lg">
                    <h1 className="line-clamp-3 text-5xl leading-[1.1] font-bold">
                        La boulangerie, <span className="text-pd-gold">pilotée simplement.</span>
                    </h1>
                    <p className="mt-5 max-w-md text-base text-white/80">
                        Production, stocks, boutiques et caisse, sur chaque site, même hors ligne.
                    </p>
                </div>
            </section>

            <main className="flex flex-col items-center justify-center px-5 py-10 sm:px-12">
                <div className="w-full max-w-[420px]">
                    <div className="mb-6 flex items-center justify-center gap-2.5">
                        <img src={APP_ICON} alt="" aria-hidden className="size-9 rounded-[10px]" />
                        <span className="text-base font-medium text-[#3B2A1F]">Le Pain Doré</span>
                    </div>
                    {siteLabel && (
                        <p className="mb-6 text-center">
                            <span className="bg-pd-cream border-pd-line inline-block rounded-full border px-4 py-1.5 text-sm font-semibold text-[#9A4F1C]">
                                Site de {siteLabel}
                            </span>
                        </p>
                    )}

                    <div className="rounded-2xl border border-[#ECE5DA] bg-white p-8 shadow-[0_1px_2px_rgba(59,42,31,0.04),0_8px_24px_rgba(59,42,31,0.06)]">
                        <h2 className="text-[28px] leading-tight font-bold text-[#9A4F1C]">{title}</h2>
                        {description && <p className="text-pd-muted mt-2 text-sm">{description}</p>}
                        <div className="mt-7">{children}</div>
                    </div>
                </div>
            </main>
        </div>
    );
}

/** Bouton principal brun des pages de connexion. */
export const authButtonClass =
    'inline-flex h-12 w-full items-center justify-center gap-2 rounded-[10px] bg-[#6B4423] px-4 text-[15px] font-medium text-white transition-colors hover:bg-[#5A381C] focus-visible:ring-2 focus-visible:ring-[#E08A2E] focus-visible:ring-offset-2 focus-visible:outline-none disabled:opacity-60';

/**
 * Champ des pages de connexion. L'ombre interne blanche et la couleur de texte
 * forcée neutralisent le fond bleu/jaune que le navigateur pose à l'autoremplissage.
 */
export const authInputClass =
    'h-11 w-full rounded-[10px] border border-[#ECE5DA] bg-white px-3.5 text-[15px] text-pd-ink placeholder:text-[#A39385] transition-colors focus-visible:border-[#E08A2E] focus-visible:ring-3 focus-visible:ring-[#E08A2E]/20 focus-visible:outline-none read-only:bg-[#FAF7F3] autofill:shadow-[inset_0_0_0_1000px_#fff] autofill:[-webkit-text-fill-color:var(--color-pd-ink)]';

/** Champ mot de passe avec bouton œil pour afficher / masquer la saisie. */
export function PasswordInput({ className, ...props }: Omit<InputHTMLAttributes<HTMLInputElement>, 'type'>) {
    const [visible, setVisible] = useState(false);

    return (
        <div className="relative">
            <input {...props} type={visible ? 'text' : 'password'} className={`${authInputClass} pr-11 ${className ?? ''}`} />
            <button
                type="button"
                onClick={() => setVisible((v) => !v)}
                aria-label={visible ? 'Masquer le mot de passe' : 'Afficher le mot de passe'}
                aria-pressed={visible}
                className="text-pd-muted absolute inset-y-0 right-0 flex w-11 items-center justify-center rounded-r-[10px] hover:text-[#6B4423] focus-visible:text-[#6B4423] focus-visible:outline-none"
            >
                {visible ? <EyeOff className="size-[18px]" aria-hidden /> : <Eye className="size-[18px]" aria-hidden />}
            </button>
        </div>
    );
}
