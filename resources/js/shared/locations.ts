/** Les trois emplacements de chaque site (StockLocation côté serveur), mêmes noms partout. */
export const STOCK_LOCATIONS = [
    { value: 'bakery_pastry', label: 'Boulangerie-Pâtisserie' },
    { value: 'grocery', label: 'Alimentation générale' },
    { value: 'dairy', label: 'Produits laitiers' },
] as const;

export type StockLocation = (typeof STOCK_LOCATIONS)[number]['value'];

export const locationLabel = (value: string) => STOCK_LOCATIONS.find((l) => l.value === value)?.label ?? value;

/** Vrai pour le magasin général et les ateliers, qui acceptent tout produit, et pour un emplacement de la fiche produit. */
export const isAllowedIn = (product: { locations: string[] }, warehouseType: string | undefined) =>
    !STOCK_LOCATIONS.some((l) => l.value === warehouseType) || product.locations.includes(warehouseType ?? '');

export const notAllowedText = (product: { name: string; locations: string[] }, warehouseType: string) =>
    `${product.name} n’est pas autorisé dans « ${locationLabel(warehouseType)} ». Autorisé : ${product.locations.map(locationLabel).join(', ')}.`;
