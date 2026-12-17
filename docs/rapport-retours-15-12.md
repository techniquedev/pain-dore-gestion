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

## Bloc 3 : production (17/12/2026)

La production se fait sur chaque site où elle est cochée. La démo en a deux : SITE-01 et SITE-02.

### Fait

1. **Responsable de production** (nouveau rôle) : il fixe chaque jour les objectifs par site et par produit, voit l'écart entre le réel et l'objectif, gère les commandes, et reçoit et traite les alertes de production de tous les sites.
2. **Demande de matières** : le responsable de production la fait pour l'atelier d'un site (ou la direction, s'il est absent), le magasinier général prépare et envoie le bon de sortie, l'atelier confirme la réception. Un bon peut couvrir plusieurs jours : le reste attend dans l'atelier, qui déclare chaque jour ce qu'il utilise.
3. **Boulanger** : on dit de nouveau « pâtons ». Il déclare les matières utilisées et les pâtons par format, puis les remet à l'enfourneur de son site. Le rendement par sac est conservé. Le raccourci depuis un bon de sortie reste : il remplit la saisie, qui mène maintenant aux pâtons et non plus directement à la cuisson.
4. **Enfourneur** (rôle recréé, boulangerie seulement) : il confirme les pâtons reçus, puis déclare les pains cuits et les rebuts, avec motif et photo. S'il manque des pâtons, ou s'il y en a trop, une alerte part à la direction et au responsable de production.
5. **Répartition par site** : l'enfourneur répartit les pains cuits entre les sites, le sien compris. Le gérant ou l'agent du site compte et confirme ce qu'il reçoit, sans voir la quantité envoyée. Un écart crée une alerte.
6. **Pâtisserie** : même circuit, sans enfourneur. Le pâtissier déclare sa production et ses rebuts (motif et photo), puis répartit. Les yaourts et les glaces ne sont plus chez lui.
7. **Commandes simples** : client, produits, quantités, date de livraison et site de production. Elles sont saisies par le responsable de production, ou par une caissière s'il est absent. Le boulanger ou le pâtissier du site choisi les voit dans « À produire » et les marque prêtes.

**Ce qui change pour le stock** : les pains et les pâtisseries n'entrent en stock, et ne se vendent, qu'une fois leur réception confirmée par le site, y compris sur le site qui les a faits.

### Écrans

Chemins à ajouter à `https://paindore.onrender.com`, après la mise en ligne, qui n'est pas encore faite.

| Écran | Chemin | Pour qui |
|---|---|---|
| Objectifs du jour | `/production/targets` | responsable de production, direction |
| Commandes | `/production/orders` | responsable de production, direction, caissière |
| Demandes de matières | `/production/requests` | responsable de production, direction |
| Sorties vers les ateliers | `/stocks/issues` | magasinier général, gérant, direction |
| À produire | `/production/todo` | boulanger, pâtissier |
| Réception des matières | `/production/materials` | boulanger, pâtissier |
| Nouvelle pétrissée | `/production/kneading` | boulanger |
| Four | `/production/oven` | enfourneur |
| Nouvelle production | `/production/run` | pâtissier |
| Répartition par site | `/production/dispatch` | enfourneur, pâtissier |
| Réception de la production | `/production/arrivals` | gérant, agent commercial |
| Alertes | `/alerts` | direction ; responsable de production (production : lire, prendre en charge, clôturer) ; gérant (son site, lecture) |

### Comptes de démo

Le mot de passe de démo n'a pas changé.

| Compte | À essayer |
|---|---|
| `responsable.production@paindore.demo` (nouveau) | fixer les objectifs, faire une demande de matières, saisir une commande, prendre en charge et clôturer une alerte de production |
| `magasinier.central@paindore.demo` | préparer le bon de la demande en attente pour la pâtisserie de SITE-02 |
| `boulanger@paindore.demo` | confirmer le bon reçu, déclarer des pâtons, les remettre à l'enfourneur |
| `enfourneur@paindore.demo` (nouveau) | déclarer la cuisson du lot au four sur SITE-01, puis répartir les pains |
| `enfourneur.site2@paindore.demo` (nouveau) | confirmer les pâtons remis sur SITE-02 |
| `patissiere@paindore.demo` | répartir les croissants restants |
| `gerant.site1@paindore.demo` | confirmer les croissants envoyés par SITE-02 |
| `caissiere@paindore.demo` | saisir une commande en l'absence du responsable de production |
| `directeur@paindore.demo` | lire et traiter toutes les alertes, faire une demande de matières |

### Limites

- Entre la répartition et la confirmation du site, les pièces n'apparaissent dans aucun stock.
- Le gérant d'un site de production voit le total de ses lots : pour lui, la réception n'est pas tout à fait à l'aveugle.
- Un lot peut rester en partie « À répartir » : rien n'oblige à tout envoyer le jour même.
- Le magasin général ne sert un atelier que sur demande du responsable de production ou de la direction. Le gérant sert encore l'atelier de son site depuis le stock de ce site.
- Le responsable de production ne voit ni ne traite les alertes d'argent, de bons de livraison et de péremption : elles restent à la direction.
- La caissière ne peut ni modifier ni annuler une commande. Une commande n'a ni montant, ni acompte, ni état « livrée » : la vente passe par la caisse.
- L'affichage à l'écran n'a pas été contrôlé ; seuls les tests automatiques l'ont été.

### À confirmer

- Le contrôle des matières, entre ce qui est sorti et ce qui est utilisé, se fait à la fin du dernier jour couvert par le bon.
- Une alerte de production close par le responsable de production ne se rouvre pas, même par la direction, qui voit son nom et son commentaire.

## Bloc 4 : produits laitiers (17/12/2026)

### Fait

1. **Producteur laitier** (nouveau rôle) : il fabrique les yaourts et les glaces pour tous les sites, à la place du pâtissier. Il n'y en a qu'un à la fois, rattaché à un site où la production de produits laitiers est cochée.
2. **Demande du gérant** : il choisit les produits et les quantités pour son site. La direction valide, ou refuse avec un motif que le gérant peut lire.
3. **Production** : le producteur voit les demandes validées de tous les sites, avec le total à produire par produit. Il déclare les matières utilisées, les quantités obtenues et la date limite de chaque lot. Aucun rendement n'est attendu.
4. **Livraison** : il indique ce qu'il envoie à chaque site. L'écran rappelle ce que chaque site attend encore.
5. **Réception** : le gérant compte et déclare ce qu'il a reçu, sans voir la quantité envoyée. Les produits entrent alors en stock. Un écart crée une alerte au responsable de production et à la direction.

### Écrans

Chemins à ajouter à `https://paindore.onrender.com`, après la mise en ligne, qui n'est pas encore faite.

| Écran | Chemin | Pour qui |
|---|---|---|
| Demandes de produits laitiers (nouveau) | `/production/dairy-requests` | gérant, direction, producteur laitier |
| Réception des matières | `/production/materials` | producteur laitier |
| Nouvelle production | `/production/run` | producteur laitier |
| Répartition par site | `/production/dispatch` | producteur laitier |
| Réception de la production | `/production/arrivals` | gérant, agent commercial |
| Alertes | `/alerts` | responsable de production, direction |

### Comptes de démo

Le mot de passe de démo n'a pas changé.

| Compte | À essayer |
|---|---|
| `gerant@paindore.demo` | faire une demande pour SITE-02, retrouver celle qui attend la direction |
| `directeur@paindore.demo` | valider ou refuser la demande de SITE-02, lire l'alerte des 2 yaourts manquants |
| `laitier@paindore.demo` (nouveau) | voir la demande validée de SITE-01, déclarer une production, la livrer ; répartir les 10 yaourts restants |
| `gerant.site1@paindore.demo` | confirmer ce que le producteur vient d'envoyer |
| `responsable.production@paindore.demo` | traiter l'alerte d'écart, demander des matières pour l'atelier laitier |

### Limites

- La direction valide ou refuse une demande entière : elle ne change pas les quantités.
- Une demande n'a pas de date souhaitée ; le gérant peut l'écrire en commentaire.
- Le gérant sait que sa demande est terminée, mais pas combien le producteur a envoyé : il doit compter.
- Pour changer de producteur laitier, il faut d'abord désactiver le compte de l'ancien.
- Le producteur ne demande pas ses matières lui-même : le responsable de production ou la direction le fait, comme pour les autres ateliers.
- L'affichage à l'écran n'a pas été contrôlé ; seuls les tests automatiques l'ont été.

### À confirmer

- Le producteur peut livrer plus que ce qui est demandé, ou livrer un site qui n'a rien demandé.
- Il peut terminer une demande sans livrer le reste, avec un motif que seules la direction et lui voient.
- La date limite vient de la fiche du produit (dans la démo, 21 jours pour les yaourts et 180 pour les glaces). Le producteur peut l'avancer, pas la repousser.
