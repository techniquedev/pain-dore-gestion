import AppLayout from '@/layouts/app-layout';
import { PageHeader } from '@/shared/page-header';

/** Tableau de bord Direction Générale : contenu au prochain lot. */
export default function Overview() {
    return (
        <AppLayout title="Tableau de bord">
            <PageHeader title="Tableau de bord" subtitle="Vue d’ensemble de l’enseigne, tous sites confondus." />
        </AppLayout>
    );
}
