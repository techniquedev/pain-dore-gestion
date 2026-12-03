import { Sheet, SheetContent, SheetDescription, SheetTitle } from '@/components/ui/sheet';
import { HELP_BY_PAGE } from '@/shared/help';
import { usePage } from '@inertiajs/react';
import { CircleHelp } from 'lucide-react';
import { useState } from 'react';

/**
 * Bouton rond « ? » fixé dans l'angle bas droit. Le contenu des pages garde un
 * espace en bas (pb-32 / lg:pb-24 dans AppLayout) : en fin de page, la dernière
 * ligne, la dernière colonne des tableaux et les liens restent au-dessus du
 * bouton. Sur mobile il remonte (bottom-20) pour ne pas masquer les boutons du bas.
 * Il ouvre le panneau latéral « Aide sur cet écran » (textes : shared/help.ts).
 */
export function HelpButton() {
    const { component } = usePage();
    const [open, setOpen] = useState(false);
    const sections = HELP_BY_PAGE[component];
    if (!sections) return null;

    return (
        <>
            {!open && (
                <button
                    type="button"
                    onClick={() => setOpen(true)}
                    aria-label="Aide sur cet écran"
                    title="Aide sur cet écran"
                    className="bg-pd-accent hover:bg-pd-accent-strong focus-visible:ring-pd-accent fixed right-3 bottom-20 z-[60] flex size-11 items-center justify-center rounded-full text-white shadow-lg transition-colors focus-visible:ring-2 focus-visible:ring-offset-2 focus-visible:outline-none lg:right-3 lg:bottom-3 print:hidden"
                >
                    <CircleHelp className="size-6" aria-hidden />
                </button>
            )}
            <Sheet open={open} onOpenChange={setOpen}>
                <SheetContent side="right" className="w-[22rem] max-w-[calc(100vw-2rem)] overflow-y-auto p-0 sm:max-w-md">
                    <div className="border-pd-line flex h-16 items-center gap-3 border-b px-5">
                        <span className="bg-pd-accent-soft text-pd-accent-strong flex size-8 items-center justify-center rounded-full" aria-hidden>
                            <CircleHelp className="size-4" />
                        </span>
                        <SheetTitle className="text-[15px]">Aide sur cet écran</SheetTitle>
                        <SheetDescription className="sr-only">Explications en langage simple sur l’écran affiché.</SheetDescription>
                    </div>
                    <div className="grid gap-6 p-5">
                        {sections.map((section) => (
                            <section key={section.title} aria-label={section.title} className="grid gap-2">
                                <h2 className="text-pd-ink text-[15px] font-semibold">{section.title}</h2>
                                {section.intro && <p className="text-pd-neutral text-sm">{section.intro}</p>}
                                <ul className="grid gap-2">
                                    {section.items.map((item, i) => (
                                        <li key={i} className="text-pd-neutral text-sm">
                                            {item.term && <span className="text-pd-ink font-semibold">{item.term} : </span>}
                                            {item.text}
                                        </li>
                                    ))}
                                </ul>
                            </section>
                        ))}
                    </div>
                </SheetContent>
            </Sheet>
        </>
    );
}
