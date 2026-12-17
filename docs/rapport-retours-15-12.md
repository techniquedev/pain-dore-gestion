# Rapport : retours de la cliente du 15/12

## Bloc 1 : emplacements, production par site et livraisons (17/12/2026)

### Fait

1. **Trois emplacements par site**, avec les mêmes noms partout : Boulangerie-Pâtisserie, Alimentation générale, Produits laitiers. Ils sont créés avec le site et remplacent l'ancienne organisation.
2. **Un seul magasin général**, sur le site principal. Le magasinier de site n'existe plus : le gérant ou l'agent commercial réceptionne les livraisons ; le gérant sort les matières vers les ateliers et met en rayon.
3. **Production par site** : trois cases sur la fiche du site (boulangerie, pâtisserie, produits laitiers). Une case cochée ouvre l'atelier correspondant, sur n'importe quel site.
4. **Fiche produit** : un ou plusieurs emplacements autorisés, et un emplacement principal obligatoire, proposé par défaut dans les bons et la mise en rayon. Exemples : l'arôme va dans les trois ; la levure, seulement en Boulangerie-Pâtisserie.
5. **Refus par le serveur** : aucun produit n'entre dans un emplacement que sa fiche n'autorise pas. Le message cite le produit, l'emplacement refusé et ceux qui sont autorisés.
6. **Écarts de réception** : un manquant, un surplus ou des articles abîmés ouvrent une alerte à la direction, avec le produit, l'envoyé, le reçu, l'écart et un lien vers le bon. La personne qui réceptionne n'est pas prévenue de l'écart.
7. **Une seule caisse par site** : elle vend les produits des trois emplacements sur un même ticket, sans choix d'emplacement à l'ouverture. Chaque article sort de l'emplacement principal de sa fiche, puis de ses autres emplacements autorisés, date limite la plus proche d'abord ; un lot périmé ne se vend pas.
8. **Démo** : SITE-01 (site principal) produit boulangerie, pâtisserie et produits laitiers ; SITE-02 produit boulangerie et pâtisserie ; SITE-03 vend seulement. Sur SITE-02, le boutiquier a déjà vendu et sa recette attend le gérant. Sur SITE-01, le premier ticket de la caisse ouverte réunit les trois emplacements.

### URL des écrans

Recette : `https://paindore.onrender.com`, suivi du chemin. Ces changements y seront après la mise en ligne, qui n'est pas encore faite.

| Écran | Chemin | Pour qui |
|---|---|---|
| Sites et production | `/admin/sites` | direction, gérant (lecture) |
| Fiches produits | `/admin/products` | direction, magasinier général (sans prix), gérant (lecture) |
| Magasin & stocks | `/stocks` | tous les rôles du stock |
| Bons de livraison | `/stocks/deliveries` | direction, magasinier général, gérant et agent du site destinataire |
| Sorties vers les ateliers | `/stocks/issues` | direction, magasinier général, gérant |
| Mise en rayon | `/stocks/shelf` | direction, magasinier général, gérant |
| Caisse | `/shop/register` | caissière, boutiquier |
| Alertes | `/alerts` | direction, gérant (son site, lecture : péremptions et écarts de fond) |

### Comptes de démo

Le mot de passe de démo n'a pas changé.

| Compte | À essayer |
|---|---|
| `directeur@paindore.demo` | cocher une production sur un site, changer les emplacements d'un produit, créer un bon, lire les alertes d'écart |
| `magasinier.central@paindore.demo` (Magasinier général) | envoyer un bon, sortir des matières, mettre en rayon sur SITE-01 |
| `gerant@paindore.demo` | réceptionner le bon en cours de SITE-02, sortir des matières, mettre en rayon |
| `agent.site2@paindore.demo` | réceptionner le même bon (une seule réception par bon) ; il n'a pas accès à la caisse |
| `boutiquier@paindore.demo` ou `caissiere@paindore.demo` | ouvrir la caisse de SITE-02 et vendre |
| `caissiere.site3@paindore.demo` (nouveau) | ouvrir la caisse de SITE-03 |
| `caissiere.site1@paindore.demo` | vendre pain, pain découpé et yaourt sur un même ticket (caisse déjà ouverte sur SITE-01) |
| `boulanger.site2@paindore.demo`, `patissiere.site2@paindore.demo` (nouveaux) | produire sur SITE-02 |

Comptes retirés : `magasinier.site@paindore.demo` et `magasinier.site1@paindore.demo`.

### Limites

- Une seule personne tient la caisse d'un site à la fois : la suivante ouvre après la clôture.
- La caisse vend les produits finis qui ont un prix détail. Un article acheté pour être revendu n'a pas encore de fiche adaptée.
- Un bon part d'un seul lieu, et chaque article y figure une fois, pour un seul emplacement d'arrivée.
- Un bon vers le site principal arrive dans ses trois emplacements, pas au magasin général.
- Le départ d'un bon depuis SITE-02 est validé par la direction : le gérant n'envoie pas de bon.
- On peut toujours sortir un produit d'un emplacement non autorisé, pour pouvoir le vider.
- Annuler une vente ou un bon est refusé si l'emplacement a été retiré de la fiche du produit entre-temps. Il suffit de l'autoriser à nouveau.
- Sur la base de recette actuelle, les anciens emplacements sont vidés et masqués ; les nouveaux prennent les numéros suivants. Une remise à zéro de la démo donne une numérotation propre.
- L'affichage à l'écran n'a pas été contrôlé ; seuls les tests automatiques l'ont été.

### À confirmer

Les emplacements autorisés de chaque produit. Par défaut, tout est en Boulangerie-Pâtisserie ; yaourts et glaces sont en Produits laitiers, et autorisés aussi en Boulangerie-Pâtisserie.

## Bloc 2 : caisse (17/12/2026)

### Fait

1. **Nouvel écran « Mes ventes »** (menu Boutique) : une ligne par produit vendu, avec la date et l'heure, le ticket, le produit, la quantité, le montant et le mode de paiement. Le vendeur n'a plus à ouvrir chaque ticket.
2. **Annulations** : les lignes d'un ticket annulé restent affichées, barrées, avec le motif.
3. **Filtres** : période (aujourd'hui par défaut) et produit. Le gérant et la direction ont aussi le filtre par vendeur ; chaque ligne leur indique le vendeur et le site.
4. **Total par produit**, en bas de l'écran : les quantités vendues sur toute la période choisie, sans les tickets annulés.
5. **Droits**, contrôlés par le serveur : les mêmes que pour les tickets.

| Qui | Ventes affichées | Filtre par vendeur |
|---|---|---|
| Caissière, boutiquier | les siennes seulement | non |
| Gérant | celles de son site | oui |
| Direction | toutes | oui |
| Autres rôles | pas d'accès | non |

Les règles de clôture, d'attendu et de remise n'ont pas changé.

**Déjà en place avant ce bloc** : l'écran Tickets, et Stocks › Mouvements, où chaque vente et chaque annulation figurent avec le numéro du ticket (gérant et direction ; le vendeur n'y a pas accès).

### À essayer

Écran : `/shop/my-sales`, après la mise en ligne, qui n'est pas encore faite.

| Compte | À essayer |
|---|---|
| `caissiere.site1@paindore.demo` | vendre plusieurs produits, puis les retrouver ligne par ligne dans « Mes ventes » |
| `gerant@paindore.demo` | voir les ventes de SITE-02, filtrer par vendeur ; annuler un ticket encore ouvert et retrouver ses lignes barrées |
| `directeur@paindore.demo` | voir tous les sites, sur une période plus longue |

### Limites

- Une vente annulée est classée au jour de la vente, pas au jour de l'annulation.
- Le total en bas donne des quantités, sans montant : le chiffre d'affaires reste réservé à la direction.
- Comme pour les tickets, les ventes d'un site désactivé ne sont plus visibles que par le vendeur qui les a faites.
- Les listes de produits et de vendeurs ne proposent que ceux qui ont des ventes sur la période choisie.
- L'affichage à l'écran n'a pas été contrôlé ; seuls les tests automatiques l'ont été.
