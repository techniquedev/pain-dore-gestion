# Référence maquette — Le Pain Doré

Source : maquette https://boulangerie-aqzl.onrender.com/ (espace Directeur Général), relevée le 30/11/2026.
La maquette utilise le nom fictif « Délice Plus » : on garde « Le Pain Doré ». Les données sont des exemples de démonstration.
À lire avec docs/cahier-des-charges-v1.pdf (cahier des charges fonctionnel, US-xx, RG-xx, matrice B.3).

## 1. Design (valeurs relevées dans le navigateur)

### Application (espace DG, à appliquer partout sauf la connexion)
| Élément | Valeur |
|---|---|
| Police | Inter, 15 px de base |
| Texte principal | #122238 |
| Texte secondaire (sous-titres, libellés de cartes) | #667085 |
| Libellés de groupe du menu | #98A2B3, 12 px / 600 |
| Bordures | #E6EAF0 |
| En-tête de tableau | fond #F8FAFC, 12 px / 600, texte #122238 |
| Cellule de tableau | 14 px / 400, padding 14 px 16 px |
| Carte | fond blanc, radius 14 px, bordure 1 px #E6EAF0, padding 20 px 24 px, sans ombre |
| Libellé de carte KPI | 13 px / 500, #667085 |
| Valeur de carte KPI | 30 px / 700, #122238 |
| Titre de section | 16 px / 600 |
| Bouton / onglet actif plein | fond #F28A2E, texte blanc, 14 px / 600, radius 10 px, padding 10 px 12 px |
| Filtre segmenté actif | texte #C96A12 sur fond #FFF3E6, 13 px / 600, radius 10 px, padding 9 px 14 px |
| Lien d'action (« Traiter ») | #F28A2E, 15 px / 600 |
| Badge (pilule) | radius 999 px, 12 px / 600, padding 4 px 10 px |
| Badge « Moyenne » (avertissement) | texte #9A6208, fond #FFF3DF |
| Badge « Haute » (neutre) | texte #344054, fond #EEF2F6 |
| Badge « Synchronisé » | texte #1F9D68, fond blanc, 13 px / 500 |

### Page de connexion (style « boulangerie »)
Police DM Sans ; brun #6B4423 (bouton), #3B2A1F (fond gauche), accent #B9804A / #E08A2E, titre #9A4F1C, fond doux #FAF7F3, bordure #ECE5DA.
Gauche : photo de pains + « La boulangerie, pilotée simplement. » + « Une vue claire de vos ventes, stocks et opérations, du fournil jusqu'à chaque boutique. »
Droite : « Connexion », champs Identifiant et Mot de passe (œil pour afficher), bouton « Se connecter ».

## 2. Structure de l'application

- Barre d'icônes à gauche (~64 px) : 7 groupes. Panneau de sous-menu (~224 px) listant les écrans du groupe.
- Barre du haut : « Directeur Général · Direction Générale » (petit, gris), nom (15 px / 600), « 30/11/2026 19:21 · Africa/Porto-Novo », badge « Synchronisé », bouton « En ligne », bouton « Changer d'utilisateur ».

### Menu complet du Directeur Général (pour savoir où chaque écran futur se place)
| Groupe | Écrans | Semaine du calendrier |
|---|---|---|
| Pilotage | Tableau de bord · Performance & Rentabilité · Alertes · Rapports · Trésorerie · Notifications | tableau de bord S2 (partiel), reste S6–S7 |
| Production | Production · Cuisson & rebuts · Plan & besoins | S3 |
| Stocks | Magasin & stocks · Bordereaux (BDL) · Inventaires · Invendus & pertes · Qualité & froid | Magasin & stocks S2, le reste plus tard |
| Boutique | Caisse · Remise des recettes | S4 |
| Commercial | Commandes clients · Crédit grossistes · Tournée livreur | S5 |
| Achats & dépenses | Dépenses · Achats fournisseurs | S6 |
| Administration | Produits & tarifs · Sites, tiers, seuils · Rôles & droits · Journal d'audit | S2 (sauf tiers et journal) |

### Écrans par rôle (page « Rôles & droits » de la maquette)
| Rôle | Écrans |
|---|---|
| Directeur Général | tous |
| Magasinier central | Magasin & stocks · Bordereaux (BDL) · Achats fournisseurs · Inventaires · Notifications |
| Contrôleur central | Tableau de bord · Performance & Rentabilité · Alertes · Inventaires · Qualité & froid · Production · Bordereaux (BDL) · Rapports · Journal d'audit · Notifications |
| Responsable Service Achats | Dépenses · Achats fournisseurs · Magasin & stocks · Notifications |
| Boulanger | Accueil · Réception des matières · Nouvelle pétrissée · Mes lots de production · Rapports de cuisson · Historique et rendement |
| Enfourneur | Accueil · Lots reçus du boulanger · Saisie de cuisson · Mes cuissons · Suivi des rebuts · Historique et audit |
| Magasinier de site | Accueil · Réceptions fournisseurs · Sorties vers les ateliers · État des stocks et seuils · Suivi des bons et rapprochements · Historique et piste d'audit |
| Boutiquier | Accueil · Réception à l'aveugle · Suivi de mes réceptions · Stock vendant · Invendus, pertes et retours · Historique et piste d'audit |
| Caissière | Vente · Caisse · Remise des recettes · Notifications |
| Pâtissier / Opératrice yaourts-glaces | Accueil · Réception des matières · Nouvelle production · Mes lots et péremptions · Stocks d'atelier et produits finis · Historique, rendements et audit |
| Livreur | Accueil · Mon chargement · Livraisons et ventes · Encaissements et carburant · Fin de tournée · Historique et audit |

## 3. Tableau de bord DG

Titre « Tableau de bord » ; sous-titre « Période : 26/10/2026 — vue consolidée des 3 sites ou par site ».
Filtres : [Vue consolidée (3 sites)] [SITE 1] [SITE 2] [SITE 3] · [Jour] [Mois] [Année] · sélecteur de date.

Cartes KPI (5) :
1. Ventes boutiques — 418 000 FCFA — « SITE 1 169 500 · SITE 2 105 000 · SITE 3 143 500 » (S4)
2. Encaissements tournées (espèces / Mobile Money) — 0 / 0 FCFA (S5)
3. Rendement boulangerie — 547 EPS/sac — « 9 sacs · seuil 400 » (S3)
4. Alertes ouvertes — 8 — « Visibles Direction et Contrôleur uniquement »
5. Dépenses validées / en attente — 45 000 / 65 000 FCFA (S6)

Sections (tableaux) :
- Production — « Boulangerie, pâtisserie, yaourts et crèmes glacées » : Site · Pétrissées · Pâtons · Rendement · Pains conformes / rebuts · Pâtisserie · Yaourts · Glaces (S3)
- Magasins de site et boutiques — onglets Magasins / Bordereaux : Site · Matières sous le minimum · Valeur stock magasin · Bons en attente / écarts · BDL en transit / avec écart · Références en rupture · Pertes boutique (S2 pour les 2 premières colonnes)
- Tournées des livreurs : Site · Tournée · Livreur · Statut · Livré · Encaissé · Équilibrage (S5)
- Alertes ouvertes — « Jamais visibles par les opérateurs concernés » — lien « Traiter » : N° · Type · Gravité · Détail · Statut

## 4. Administration › Produits & tarifs

Titre « Produits, recettes et tarifs » ; sous-titre « Grilles détail / gros — historique daté, prix gérés par la Direction uniquement ».
Colonnes : Code · Produit · Catégorie · Format · Prix détail · Prix gros · Recette · Coût de revient.

| Code | Produit | Catégorie | Format | Détail | Gros | Recette | Coût |
|---|---|---|---|---|---|---|---|
| PF-01 | Pain standard | Boulangerie | 150 g | 150 | 130 | R-BOUL-01 | 92 |
| PF-02 | Pain standard | Boulangerie | 100 g | 100 | 85 | R-BOUL-01 (EPS) | 63 |
| PF-03 | Pain standard | Boulangerie | 50 g | 50 | 45 | R-BOUL-01 (EPS) | 32 |
| PF-04 | Pain découpé | Boulangerie | 115 g | 115 | 100 | R-BOUL-01 (EPS) | 72 |
| PF-05 | Croissant | Viennoiserie | 70 g | 350 | 300 | Pâte feuilletée (farine, margarine, sucre, œufs) | 168 |
| PF-06 | Pain au chocolat | Viennoiserie | 80 g | 400 | 350 | Idem + cacao | 195 |
| PF-07 | Éclair vanille | Pâtisserie | pièce | 500 | 420 | Pâte à choux, crème vanille | 240 |
| PF-08 | Beignet sucré | Pâtisserie | pièce | 150 | 120 | Farine, sucre, huile, levure | 65 |
| PF-09 | Gâteau moyen 20 cm | Pâtisserie | pièce | 15 000 | — | Sur commande | 7 800 |
| PF-10 | Gâteau 2 étages | Pâtisserie | pièce | 25 000 | — | Sur commande, décoration personnalisable | 13 500 |
| PF-11 | Yaourt vanille | Yaourt | pot 125 ml | 200 | 170 | Lait, sucre, arôme, pot | 98 |
| PF-12 | Yaourt nature | Yaourt | pot 125 ml | 175 | 150 | Lait, pot | 82 |
| PF-13 | Yaourt grand format | Yaourt | pot 500 ml | 750 | 650 | — | 360 |
| PF-14 | Crème glacée cornet | Glace | cornet 100 ml | 300 | 250 | Lait, sucre, arôme, cône | 140 |
| PF-15 | Crème glacée pot | Glace | pot 125 ml | 500 | 430 | — | 225 |
| PF-16 | Crème glacée bac familial | Glace | 1 L | 3 000 | 2 600 | — | 1 350 |

(montants en FCFA ; « EPS » = équivalent pain standard de 146 g, cahier RG-01 : 1 sac de farine ≥ 400 EPS)

## 5. Stocks › Magasin & stocks

Titre « Magasin et stocks » ; sous-titre « Magasin central (MAG-MP) et magasins des 3 sites — stocks valorisés au prix moyen pondéré (CMP) ».
Cartes : « Valeur du stock matières » (1 759 900 FCFA) ; « Références sous le minimum » (1 — Levure boulangère — « Réappro : Levure boulangère (3 / min 4). Proposer un bon de commande »).

Tableau « Magasin central (MAG-MP) — matières premières » : Code · Matière · Unité d'achat · Stock · Minimum · CMP · Valeur · État (Disponible / Sous le minimum).

| Code | Matière | Unité d'achat | Stock | Minimum | CMP (FCFA) |
|---|---|---|---|---|---|
| MP-01 | Farine de blé type 55 | Sac de 50 kg | 27 | 10 sacs | 28 500 |
| MP-02 | Levure boulangère | Carton de 10 sachets de 500 g | 3 | 4 cartons | 9 000 |
| MP-03 | Sel alimentaire | Sac de 25 kg | 5 | 2 sacs | 8 000 |
| MP-04 | Sucre en poudre | Sac de 50 kg | 6 | 3 sacs | 32 000 |
| MP-05 | Lait en poudre | Carton de 25 kg | 4 | 2 cartons | 72 000 |
| MP-06 | Œufs frais | Plateau de 30 | 24 | 10 plateaux | 3 600 |
| MP-07 | Margarine / beurre | Carton de 10 kg | 7 | 3 cartons | 18 000 |
| MP-08 | Glace (eau glacée) | Bloc de 20 kg | 12 | 5 blocs | 1 000 |
| MP-09 | Arôme vanille / cacao | Litre / kg | 6 | 2 | 6 500 |
| MP-10 | Pots yaourt 125 ml + opercules | Carton de 1 000 | 3 | 1 carton | 25 000 |
| MP-11 | Cônes et pots glace | Carton de 500 | 2 | 1 carton | 17 500 |
| MP-12 | Sachets papier pain | Paquet de 100 | 35 | 10 paquets | 2 000 |

Tableau « Magasins de site — stock disponible » (« Calculé à partir des mouvements de chaque site (réceptions, bons de sortie, contre-écritures) ») : Matière · SITE 1 · SITE 2 · SITE 3 · Minimum (par site). Exemple : Farine 19,52 sacs (min 10 sacs) ; Levure 24,85 kg (min 20 kg) ; Sel 103,5 kg (min 50 kg) ; Sucre 130,82 kg (min 150 kg) ; Lait en poudre 34,44 kg (min 50 kg) ; Œufs 150 unités (min 300) ; Margarine 26,25 kg (min 30 kg).
Le stock magasin central est affiché en unités d'achat ; le stock des sites en unité de stock (kg, unités), sauf la farine en sacs.

## 6. Administration › Sites, tiers, seuils

« Sites et emplacements » : Code · Site · Statut · Emplacements de stock.
- SIT-01 SITE 1 — Unité de production et magasin central — MAG-MP (Magasin central (Direction Générale)) · MAG-S1 (Magasin matières du site) · CF-01 (Chambre froide) · ATL-B (Atelier boulangerie) · ATL-P (Atelier pâtisserie) · ATL-YG (Atelier yaourts/glaces) · STK-PF (Stock produits finis) · STK-V1 (Stock vendant boutique) · CAISSE-1 (Caisse boutique)
- SIT-02 SITE 2 (Boutique A) — MAG-S2 · CF-02 · ATL-B · ATL-P · ATL-YG · STK-PF · STK-VA (Stock vendant A) · CF-A (Chambre froide boutique A) · CAISSE-A
- SIT-03 SITE 3 (Boutique B) — MAG-S3 · CF-03 · ATL-B · ATL-P · ATL-YG · STK-PF · STK-VB (Stock vendant B) · CF-B (Chambre froide boutique B) · CAISSE-B
- SIT-04 Boutique C — Désactivé — « Historique conservé »
(Les caisses sont des emplacements de la semaine 4, pas des stocks de marchandises.)

Autres blocs de cette page, pour plus tard : Fournisseurs (S6), Clients grossistes (S5), Livreurs (S5), Seuils et paramètres de contrôle (« Toute modification est tracée en audit » : Paramètre · Valeur globale · Surcharge ; ex. rendement minimum boulangerie 400 EPS/sac).
