import { cn } from '@/lib/utils';
import { useOnline } from '@/pwa/online-status';
import { formatDateTime } from '@/shared/format';
import { type SharedData } from '@/types';
import { usePage } from '@inertiajs/react';
import { CloudOff, Wifi } from 'lucide-react';
import { useEffect, useState } from 'react';

/** Indicateur de la barre du haut : « En ligne » (vert) / « Hors ligne » (orange), calculé. */
export function ConnectionStatus() {
    const online = useOnline();

    return (
        <span
            role="status"
            aria-live="polite"
            data-test="connection-status"
            data-online={online ? 'true' : 'false'}
            className={cn(
                'inline-flex h-9 items-center gap-1.5 rounded-[10px] border px-2.5 text-[13px] font-semibold whitespace-nowrap',
                online ? 'border-pd-success/30 text-pd-success bg-white' : 'border-pd-accent/40 bg-pd-accent-soft text-pd-accent-strong',
            )}
        >
            {online ? <Wifi className="size-4" aria-hidden /> : <CloudOff className="size-4" aria-hidden />}
            <span className={cn(online && 'sr-only sm:not-sr-only')}>{online ? 'En ligne' : 'Hors ligne'}</span>
        </span>
    );
}

/**
 * Bandeau sous la barre du haut quand l'application ne joint pas le serveur, ou quand la page
 * affichée vient du cache (réseau trop lent) : date des données, consultation uniquement.
 */
export function OfflineBanner() {
    const online = useOnline();
    const page = usePage<SharedData>();
    const cachedAt = page.props.offline_cached_at;
    const [receivedAt, setReceivedAt] = useState(() => new Date());

    useEffect(() => {
        setReceivedAt(new Date());
    }, [page.url, page.props]);

    if (online && !cachedAt) return null;

    const date = formatDateTime(cachedAt ?? receivedAt);

    return (
        <div
            role="status"
            data-test="offline-banner"
            className="bg-pd-accent-soft text-pd-accent-strong border-pd-accent/30 flex items-center gap-2 border-b px-4 py-2 text-[13px] font-semibold lg:px-6"
        >
            <CloudOff className="size-4 shrink-0" aria-hidden />
            {online ? (
                <span>Connexion lente — données du {date}, consultation uniquement</span>
            ) : (
                <span>Hors connexion — données du {date}, consultation uniquement</span>
            )}
        </div>
    );
}
