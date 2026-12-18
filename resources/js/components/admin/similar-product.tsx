/** Doublon probable, signalé par le serveur : le même bouton, renommé, vaut confirmation. */
export function SimilarProductNotice({ message }: { message?: string }) {
    return message ? (
        <p role="alert" className="bg-pd-warning-soft text-pd-warning rounded-[10px] px-4 py-2.5 text-sm font-medium">
            {message}. Vérifiez qu’il ne s’agit pas du même article, puis confirmez.
        </p>
    ) : null;
}
