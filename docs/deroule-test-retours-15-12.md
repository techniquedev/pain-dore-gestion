# Déroulé de test : retours du 15/12

Le Pain Doré · blocs 1 à 4 · <https://paindore.onrender.com> · mot de passe de tous les comptes : variable `DEMO_PASSWORD` du serveur (demander à l'équipe)

Version corrigée du PDF `Deroule-test_retours-15-12.pdf`, d'après le code et les données de démo. Les saisies de la première version ont été rejouées dans l'ordre sur une démo neuve, par un test automatique. Depuis le 18/12, chaque site de production a son responsable : les étapes 8, 16 et 20 ont changé ; l'étape 7 commence aussi par le déblocage de la caisse de SITE-02 (7a à 7c). Ces règles sont couvertes par les tests de l'application, sans nouveau passage complet du déroulé. L'affichage dans le navigateur, lui, n'a pas été contrôlé. Les corrections sont résumées à la fin ; ce qui n'existe pas dans l'application est dans [non-developpe-15-12.md](non-developpe-15-12.md).

## Avant de commencer

- Vérifiez que la dernière CI est verte, que la dernière version est en ligne sur Render et que la démo a été remise à zéro (**DEMO_RESET**, ligne « Démo réinitialisée » dans les Logs).
- Faites tout le déroulé **le jour même de la remise à zéro** : les objectifs, les ventes du jour et les croissants (date limite le lendemain) en dépendent.
- Fenêtre de navigation privée, puis **Cmd + Maj + R** après chaque déploiement. Déconnectez-vous entre deux comptes.
- Faites les étapes **dans l'ordre** : chacune utilise le résultat des précédentes.
- Mettez une photo de pain, en **JPG ou PNG**, sur le Bureau (rebuts, étape 11).
- Notez chaque problème : étape, compte, écran, ce que vous attendiez.

La démo contient déjà des bons, des commandes, des demandes et des alertes. Quand une liste en montre plusieurs, l'étape dit lequel prendre.

## Bloc 1 : emplacements, sites, livraisons, caisse

| Étape 1 | Compte : **directeur@paindore.demo** |
|---|---|
| **Aller sur** | `/admin/sites` |
| **Faire** | 1. Sur les cartes SITE-01, SITE-02 et SITE-03, lisez la ligne « Production ». Pour voir les cases : **Modifier le site**, puis **Annuler**.<br>2. Allez sur `/admin/products`, onglet **Matières premières** : ouvrez **Levure boulangère**, puis **Arôme vanille / cacao**. |
| **Vérifier** | SITE-01 : boulangerie, pâtisserie, produits laitiers. SITE-02 : boulangerie, pâtisserie. SITE-03 : aucune.<br>Levure : seulement Boulangerie-Pâtisserie. Arôme : les trois emplacements, le principal étant Boulangerie-Pâtisserie. |

| Étape 2 | Compte : **magasinier.central@paindore.demo** |
|---|---|
| **Aller sur** | `/stocks/shelf` |
| **Faire** | 1. Lisez le lieu de départ : **Magasin général**, sans choix possible.<br>2. Choisissez l'article **Levure boulangère** et ouvrez la liste « Emplacement d'arrivée ».<br>3. Saisissez la quantité, puis **Mettre en rayon**.<br>4. Facultatif, avec `directeur@paindore.demo`, même écran : **Déplacer (correction)** montre un motif obligatoire. Ne validez pas, pour ne pas changer le stock des étapes suivantes. |
| **À saisir** | Quantité = **5** kg (le magasin en a 15) |
| **Vérifier** | Pour la levure, un seul emplacement est proposé : Boulangerie-Pâtisserie. Message « Mise en rayon enregistrée ».<br>Le magasinier n'a pas « Déplacer (correction) » : c'est réservé à la direction.<br>Facultatif : avec `gerant@paindore.demo` (SITE-02, sans magasin général), « Mise en rayon » n'est pas dans le menu. |

| Étape 3 | Compte : **gerant@paindore.demo** (gérant SITE-02) |
|---|---|
| **Aller sur** | `/stocks/deliveries` |
| **Faire** | 1. Ouvrez le bon « En cours de livraison » **BL-2026-0002**.<br>2. Remplissez la réception, puis **Valider la réception**. |
| **À saisir** | Nom du livreur = **Koffi**<br>**PF-0001** Pain standard (150 g) = **78** · **PF-0002** Pain standard (100 g) = **50** · **PF-0004** Pain découpé = **20**<br>Numéro de lot et DLC : laissez **vides**. Ces pains sont partis sans lot, les deux champs sont facultatifs. |
| **Vérifier** | Les quantités envoyées ne sont affichées ni avant ni après la réception, et rien ne signale l'écart. La réception passe sans lot ni DLC.<br>Facultatif, pour voir un lot prérempli : avec `directeur@paindore.demo`, créez un bon de **1** Yaourt vanille pot 125 ml, de SITE-01 « Produits laitiers » vers SITE-02, puis **Valider l'envoi**. Avec `gerant@paindore.demo`, ouvrez ce bon : le lot et la DLC sont remplis et non modifiables, seules les quantités se saisissent. Recevez **1** : aucune alerte.<br>Facultatif : avec `agent.site2@paindore.demo`, il n'y a pas de menu Boutique, et `/shop/register` est refusé. |

| Étape 4 | Compte : **directeur@paindore.demo** |
|---|---|
| **Aller sur** | `/alerts` |
| **Faire** | 1. Dans l'onglet **Ouvertes**, lisez la ligne « Écart de livraison » de **BL-2026-0002** (SITE-02). Celle de BL-2026-0001 vient de la démo.<br>2. Cliquez sur **BL-2026-0002**. |
| **Vérifier** | Colonne Détail : Pain standard 150 g, envoyé 80, reçu 78, écart 2 (manquant). Le lien ouvre le bon. |

| Étape 5 | Compte : **caissiere.site1@paindore.demo** |
|---|---|
| **Aller sur** | `/shop/register` |
| **Faire** | 1. La caisse de SITE-01 est déjà ouverte. Faites un seul ticket avec les trois produits : chacun vient d'un emplacement différent.<br>2. Choisissez **Espèces**, puis **Encaisser**. |
| **À saisir** | Pain standard 150 g × **5** · Pain découpé 115 g × **3** · Yaourt vanille pot 125 ml × **2** · montant reçu = **5 000** FCFA |
| **Vérifier** | Un seul ticket, total **1 495 FCFA**, monnaie à rendre **3 505 FCFA**. |

## Bloc 2 : « Mes ventes »

| Étape 6 | Compte : **caissiere.site1@paindore.demo** |
|---|---|
| **Aller sur** | `/shop/my-sales` |
| **Faire** | 1. Retrouvez, en haut, les 3 lignes du ticket de l'étape 5.<br>2. Filtrez sur le produit **Yaourt vanille pot 125 ml**. |
| **Vérifier** | Une ligne par produit, avec heure, ticket, quantité, montant et paiement.<br>En bas, « Total par produit » donne des quantités, sans montant. Avec le filtre : **19** yaourts (17 de la démo + 2). |

| Étape 7a | Compte : **boutiquier@paindore.demo**, puis **controleur.site2@paindore.demo** (SITE-02) |
|---|---|
| **Aller sur** | `/shop/register`, puis `/shop/blocks` |
| **Faire** | 1. Avec le boutiquier, lisez l'écran Caisse : la démo laisse la caisse de SITE-02 bloquée.<br>2. Avec le contrôleur, sur `/alerts`, lisez l'alerte « Écart de caisse ».<br>3. Sur « Caisses bloquées », lisez l'attendu, le montant saisi et l'explication de la caissière, puis **Débloquer**. |
| **À saisir** | Ce qui s'est passé = **Un billet de 10 000 oublié à la saisie** · Comment c'est résolu = **Tiroir recompté avec la caissière**<br>Montant final constaté = **20 700** |
| **Vérifier** | Boutiquier : « Caisse bloquée », sans montant ni bouton d'ouverture.<br>Contrôleur : attendu 20 700 FCFA, saisi 10 700 FCFA, écart -10 000 FCFA. Son menu n'a que « Alertes » et « Caisses bloquées », et il ne peut pas traiter l'alerte.<br>Après le déblocage, la caisse passe dans l'historique, avec le rapport, et le montant saisi reste 10 700 FCFA.<br>Facultatif : `directeur@paindore.demo` voit tout sur `/shop/blocks`, sans bouton « Débloquer ». `controleur.site1@paindore.demo` n'y voit rien. |

| Étape 7b | Compte : **caissiere@paindore.demo** (SITE-02) |
|---|---|
| **Aller sur** | `/shop/handovers` |
| **Faire** | 1. Remettez la recette de la caisse débloquée. |
| **À saisir** | Fond laissé dans le tiroir = **20 000** |
| **Vérifier** | Le montant compté est 20 700 FCFA, celui du contrôleur : 700 FCFA à remettre. |

| Étape 7c | Compte : **boutiquier@paindore.demo** (SITE-02) |
|---|---|
| **Aller sur** | `/shop/register` |
| **Faire** | 1. Ouvrez la caisse : les précédentes sont clôturées, donc aucun ticket de SITE-02 n'est annulable.<br>2. Faites un ticket en espèces et **laissez la caisse ouverte**. |
| **À saisir** | Fond trouvé dans le tiroir = **20 000** (autre montant : alerte d'écart de fond)<br>Pain standard 150 g × **4** · Croissant 70 g × **2** · montant reçu = **2 000** FCFA |
| **Vérifier** | Total **1 300 FCFA**, monnaie à rendre **700 FCFA**. |

| Étape 7d | Compte : **gerant@paindore.demo** |
|---|---|
| **Aller sur** | `/shop/my-sales` |
| **Faire** | 1. Filtrez par vendeur : **Boutiquier Boutique A (démo)**.<br>2. Sur `/shop/sales`, cliquez sur le numéro du ticket de l'étape 7c (ou sur **Voir**) : sa fiche s'ouvre dans le même onglet.<br>3. Cliquez sur **Imprimer le ticket** : la version 80 mm s'ouvre dans un nouvel onglet. Fermez-le.<br>4. Sur la fiche, cliquez sur **Annuler le ticket**, saisissez le motif et confirmez. Le bouton **Annuler** de la liste fait la même chose.<br>5. Revenez à la liste et ouvrez le ticket de 12 croissants (celui de 2 croissants est de la caissière, étape 7a), puis retournez sur « Mes ventes ». |
| **À saisir** | Motif = **Erreur de saisie** |
| **Vérifier** | La fiche montre numéro, date et heure, site, vendeur, lignes, paiement et état **Valide**. Après l'annulation : état **Annulé**, avec le motif, qui et quand.<br>Sur « Mes ventes », les 2 lignes du ticket annulé sont barrées, avec le motif, et ne comptent pas dans les totaux.<br>Le ticket de 12 croissants n'a pas de bouton **Annuler** dans la liste. Sur sa fiche, le bouton est grisé, avec « Caisse clôturée : annulation impossible ». |

| Étape 7e | Compte : **boutiquier@paindore.demo**, puis **controleur.site2@paindore.demo** (SITE-02), facultatif |
|---|---|
| **Aller sur** | `/shop/register`, puis `/shop/blocks` |
| **Faire** | 1. Avec le boutiquier : **Clôturer ma caisse**, avec un montant faux, puis validez.<br>2. Donnez l'explication, puis **Envoyer l'explication**.<br>3. Avec le contrôleur : **Débloquer**, avec un rapport et le bon montant. |
| **À saisir** | Comptage = 1 billet de **10 000** (attendu 20 000, le ticket étant annulé) · type = **Montant mal saisi** · texte = **Un seul billet saisi au lieu de deux**<br>Montant final constaté = **20 000** |
| **Vérifier** | « Montant non conforme : caisse bloquée » s'affiche tout de suite, avec l'explication à remplir. Tant que la caisse est bloquée, `caissiere@paindore.demo` ne peut pas l'ouvrir. |

## Bloc 3 : production

| Étape 8a | Compte : **responsable.production@paindore.demo** (SITE-01) |
|---|---|
| **Aller sur** | `/production/targets` |
| **Faire** | 1. Remplacez les objectifs déjà saisis par la démo, puis **Enregistrer les objectifs**.<br>2. Sur `/production/requests` : **Nouvelle demande**, **Atelier boulangerie · SITE-01**. Lisez les lignes « Depuis » et « Vers », puis **Envoyer la demande**.<br>3. Sur `/production/orders` : **Nouvelle commande**, puis **Transmettre à l'atelier**. Le site est déjà rempli. |
| **À saisir** | **Objectifs :** SITE-01 · Pain standard 150 g = **500** (au lieu de 600)<br>**Demande :** Farine de blé type 55 = **2**, unité **Sac de 50 kg** · Levure boulangère = **1** kg · Sel alimentaire = **2** kg · Glace (eau glacée) = **10** kg · 1 jour couvert<br>**Commande :** client = **Hôtel du Lac** · livraison = **demain** · site = **SITE-01** · Pain standard 150 g × **100** |
| **Vérifier** | Un message confirme chaque saisie. La demande est dans l'onglet « À préparer », la commande aussi.<br>La demande affiche « Depuis : Magasin général (SITE-01) » et « Vers : Atelier boulangerie · SITE-01 · Unité de production et magasin général ».<br>Il ne voit que SITE-01 : un seul tableau d'objectifs, les trois ateliers de SITE-01, aucune commande de SITE-02. |

| Étape 8b | Compte : **responsable.production.site2@paindore.demo** (SITE-02) |
|---|---|
| **Aller sur** | `/production/targets` |
| **Faire** | 1. Remplacez l'objectif, puis **Enregistrer les objectifs**.<br>2. Sur `/production/requests`, ouvrez la liste des ateliers dans **Nouvelle demande**, puis **Fermer** sans envoyer. |
| **À saisir** | SITE-02 · Pain standard 150 g = **300** (au lieu de 800) |
| **Vérifier** | Il ne voit que SITE-02. Deux ateliers sont proposés : boulangerie et pâtisserie. La demande de l'étape 8a n'est pas dans sa liste ; celle de la pâtisserie SITE-02 vient de la démo. |

| Étape 9 | Compte : **magasinier.central@paindore.demo** |
|---|---|
| **Aller sur** | `/stocks/issues` |
| **Faire** | 1. Sous « Demandes à préparer au magasin général », prenez celle de l'**Atelier boulangerie, SITE-01**. L'autre (pâtisserie, SITE-02) vient de la démo.<br>2. **Préparer le bon**, puis **Émettre le bon**, sans rien changer. |
| **Vérifier** | La demande et le bon affichent « Depuis : Magasin général (SITE-01) » et « Vers : » l'atelier et son site.<br>Le bon reprend les matières demandées ; la farine est en kg (100 kg = 2 sacs). Il passe dans « À confirmer ».<br>Aucun bouton « Sortie directe » : il est réservé à la direction, avec un motif. Dans la démo, le bon de 10 kg de farine vers la pâtisserie de SITE-02, sous « Confirmés », en est un exemple. |

| Étape 10 | Compte : **boulanger@paindore.demo** |
|---|---|
| **Aller sur** | `/production/materials` |
| **Faire** | 1. Deux bons attendent. Cliquez sur **Confirmer** pour celui de l'étape 9 : **10 kg de glace**. L'autre (20 kg) vient de la démo.<br>2. Sur `/production/todo` : retrouvez la commande **Hôtel du Lac** de 100 pains. Celle de 120 pains, « Hôtel du Lac (démonstration) », vient de la démo.<br>3. Sur `/production/kneading` : laissez « Saisir moi-même les matières », remplissez, puis **Enregistrer les pâtons**.<br>4. L'écran « Mes lots » s'ouvre : **Remettre à l'enfourneur**. |
| **À saisir** | **Matières :** Farine de blé type 55 = **1** sac · Levure boulangère = **0,5** kg · Sel alimentaire = **1** kg · Glace (eau glacée) = **10** kg · Sucre : vide<br>**Pâtons :** Pain standard 150 g = **500** (autres formats vides) |
| **Vérifier** | L'écran parle de « pâtons ». Le rendement s'affiche avant la validation : **513,7 EPS par sac**. |

| Étape 11 | Compte : **enfourneur@paindore.demo** |
|---|---|
| **Aller sur** | `/production/oven` |
| **Faire** | 1. Sous « Pâtons à confirmer », saisissez **500**, puis **Confirmer les pâtons reçus**.<br>2. Sous « Au four », prenez le lot de **500** pâtons (celui de 1 100 vient de la démo) : **Déclarer la cuisson**.<br>3. Saisissez les pains, puis **Ajouter un rebut** sans photo. Ajoutez ensuite la photo, puis **Valider la cuisson**.<br>4. L'écran `/production/dispatch` s'ouvre : répartissez, puis **Envoyer aux sites**. |
| **À saisir** | **Cuisson :** pains cuits conformes = **485** · rebuts = **15** · motif = **Brûlé** · photo du Bureau<br>**Répartition :** SITE-01 = **385** · SITE-02 = **100** · SITE-03 : vide (total 485) |
| **Vérifier** | Sans photo, le bouton « Valider la cuisson » reste grisé et un texte rappelle que la photo est obligatoire. Avec la photo, la cuisson est enregistrée.<br>15 rebuts sur 500 font 3 %, au-dessus du seuil de 2 % : une alerte « Taux de rebut élevé » part, sans que l'enfourneur en soit averti. |

| Étape 12 | Compte : **gerant.site1@paindore.demo** |
|---|---|
| **Aller sur** | `/production/arrivals` |
| **Faire** | 1. Deux envois attendent. Prenez celui du **Pain standard 150 g**, envoyé par l'enfourneur. Celui des croissants vient de la démo.<br>2. **Confirmer la réception**. |
| **À saisir** | Reçu = **385** |
| **Vérifier** | Compte exact : aucune alerte. |

| Étape 13 | Compte : **gerant@paindore.demo** (SITE-02) |
|---|---|
| **Aller sur** | `/production/arrivals` |
| **Faire** | 1. Confirmez l'arrivée du Pain standard 150 g. |
| **À saisir** | Reçu = **98** (2 de moins : alerte attendue, visible à l'étape 16) |
| **Vérifier** | Le gérant ne voit pas la quantité envoyée, et rien ne lui signale l'écart. |

| Étape 14 | Compte : **patissiere@paindore.demo** |
|---|---|
| **Aller sur** | `/production/dispatch` |
| **Faire** | 1. Répartissez les croissants restants de la démo, puis **Envoyer aux sites**. |
| **À saisir** | SITE-01 = **48** · autres sites : vide |
| **Vérifier** | Le lot disparaît de la liste. Les croissants n'entrent en stock qu'après la réception par `gerant.site1@paindore.demo`. |

| Étape 15 | Compte : **caissiere@paindore.demo** |
|---|---|
| **Aller sur** | `/production/orders` |
| **Faire** | 1. **Nouvelle commande**. Cochez **Responsable de production absent**, puis **Transmettre à l'atelier**.<br>2. Connectez-vous avec `patissiere.site2@paindore.demo` et allez sur `/production/todo`. |
| **À saisir** | Client = **Mme Agossou** · livraison = **demain** · site = **SITE-02** · Croissant 70 g × **20** |
| **Vérifier** | Sans la case cochée, la commande ne part pas.<br>La commande de Mme Agossou apparaît dans « À produire » de SITE-02, à côté de celle de Mme Adjovi (démo). |

| Étape 16 | Compte : **responsable.production.site2@paindore.demo** (SITE-02, le site qui a reçu) |
|---|---|
| **Aller sur** | `/alerts` |
| **Faire** | 1. Prenez l'alerte « Écart sur la production reçue » de SITE-02 dont le détail dit **100 envoyés, 98 reçus**. L'autre, 80 yaourts envoyés et 78 reçus, vient de la démo.<br>2. **Traiter**, puis **Clôturer**. |
| **À saisir** | Commentaire de clôture = **2 pains tombés pendant le transport, vérifié avec le livreur.** |
| **Vérifier** | L'alerte passe dans l'onglet « Closes », avec le nom et le commentaire.<br>Il ne voit ni alerte d'argent, ni alerte de bon de livraison (celle de l'étape 4 est absente), ni le taux de rebut de SITE-01 (étape 11). Le numéro du lot n'est pas un lien : ce lot est fabriqué à SITE-01.<br>Facultatif : avec `responsable.production@paindore.demo` (SITE-01), c'est l'inverse : le taux de rebut est là, pas cet écart. |

## Bloc 4 : produits laitiers

| Étape 17 | Compte : **gerant@paindore.demo** (SITE-02) |
|---|---|
| **Aller sur** | `/production/dairy-requests` |
| **Faire** | 1. **Nouvelle demande**, puis **Envoyer à la direction**. Le site n'est pas demandé : c'est SITE-02. |
| **À saisir** | Yaourt vanille pot 125 ml = **30** · Crème glacée cornet = **10** · commentaire = **Pour samedi** |
| **Vérifier** | La demande est dans « À valider », à côté d'une demande de la démo (« Pour le week-end. »). |

| Étape 18 | Compte : **directeur@paindore.demo** |
|---|---|
| **Aller sur** | `/production/dairy-requests` |
| **Faire** | 1. Cliquez sur **Valider** pour la demande « **Pour samedi** » de SITE-02. Laissez l'autre, « Pour le week-end. ». |
| **Vérifier** | La demande passe dans l'onglet « Validées ». |

| Étape 19 | Compte : **laitier@paindore.demo** |
|---|---|
| **Aller sur** | `/production/run` |
| **Faire** | 1. Catégorie **Yaourt** : remplissez, puis essayez une date limite plus tardive d'un jour et **Valider la production**.<br>2. Mettez une date limite plus proche d'un jour que celle proposée, puis **Valider la production**.<br>3. Revenez sur `/production/run`, catégorie **Glace** : remplissez, gardez la date proposée et validez.<br>4. Sur `/production/dispatch` : livrez SITE-02 depuis chacun des deux nouveaux lots, avec **Envoyer aux sites** à chaque fois. Laissez le lot de yaourts de la démo (10 à répartir). |
| **À saisir** | **Yaourt :** Yaourt vanille pot 125 ml = **40** · Lait en poudre = **1** kg · Sucre en poudre = **0,5** kg · Arôme vanille / cacao = **0,02** L · Pots yaourt 125 ml + opercules = **40**<br>**Glace :** Crème glacée cornet = **10** · Lait en poudre = **1** kg · Sucre en poudre = **0,5** kg<br>**Livraison SITE-02 :** lot de 40 yaourts = **30** · lot de 10 glaces = **10** |
| **Vérifier** | Date plus tardive : refusée (au-delà des 21 jours de conservation). Date plus proche : acceptée.<br>L'écran de répartition rappelle, pour SITE-02, 30 yaourts et 10 glaces demandés.<br>N'ajoutez pas « Cônes et pots glace » : l'atelier n'en a pas, ce serait signalé par une alerte. |

| Étape 20 | Compte : **gerant@paindore.demo** (SITE-02) |
|---|---|
| **Aller sur** | `/production/arrivals` |
| **Faire** | 1. Il y a **deux envois**, un par lot : confirmez les yaourts, puis les glaces.<br>2. Allez sur `/production/dairy-requests`, onglet **Terminées**. |
| **À saisir** | Yaourt vanille = **28** (2 de moins : alerte attendue) · Crème glacée cornet = **10** |
| **Vérifier** | Les quantités envoyées ne sont pas affichées. La demande « Pour samedi » est terminée.<br>Facultatif : l'alerte (30 envoyés, 28 reçus) est visible de la direction et de `responsable.production.site2@paindore.demo`, pas du responsable de SITE-01. |

| Étape 21 | Compte : **directeur@paindore.demo** |
|---|---|
| **Aller sur** | `/alerts` |
| **Faire** | 1. Onglet **Ouvertes** : retrouvez la réception du bon (étape 3), le taux de rebut (étape 11) et les yaourts (étape 20 : 30 envoyés, 28 reçus).<br>2. Onglet **Closes** : retrouvez la livraison du pain (étape 13), clôturée à l'étape 16.<br>3. Déconnectez-vous, puis essayez de vous connecter avec `magasinier.site1@paindore.demo`. |
| **Vérifier** | Les 4 alertes sont là, avec celles de la démo.<br>La connexion est refusée : « Adresse e-mail ou mot de passe incorrect. » |

## Ce qui a été corrigé par rapport au PDF

| Étape | Correction |
|---|---|
| 2 | Mise à jour du 18/12 : départ toujours du magasin général, et seuls les emplacements autorisés sont proposés. L'essai refusé vers « Produits laitiers » n'est donc plus possible à l'écran. |
| 3 | Quantités reçues 78, 50 et 20 au lieu de 18, 10 et 10 (le bon en envoie 80, 50 et 20). Le livreur est obligatoire. Mise à jour du 18/12 : lot et DLC viennent de l'envoi, une ligne par lot ; ils sont facultatifs pour un article parti sans lot. |
| 5, 6 | Le yaourt en stock est « Yaourt vanille pot 125 ml ». « Mes ventes » montre le montant de chaque ligne ; seuls les totaux sont sans montant. |
| 7 | Étape 7c ajoutée (ancienne 7a) : sans elle, aucun ticket de SITE-02 n'est annulable. Mise à jour du 18/12 : contrôleur de caisse et caisse bloquée (7a, 7b et 7e) ; l'ancienne 7b devient 7d. |
| 8 à 13, 15 à 18 | Noms exacts des matières et des boutons, et comment reconnaître ses saisies parmi celles de la démo. |
| 8, 9, 16, 20 | Mise à jour du 18/12 : un responsable de production par site. L'étape 8 est coupée en deux (8a et 8b), l'étape 16 passe au responsable de SITE-02. « Depuis » et « Vers » sont affichés sur les demandes de matières et leurs bons. |
| 11 | Motif « Brûlé » au lieu de « Pains brûlés ». Sans photo, le bouton reste grisé. Une alerte de rebut en plus est normale. |
| 14 | Quantité précisée : 48 croissants. |
| 15 | Case « Responsable de production absent » obligatoire. Le compte du pâtissier de SITE-02 est `patissiere.site2@`. |
| 19, 20 | Deux productions et deux envois au lieu d'un. Lait en poudre en kg au lieu de lait en litres. |
| 21 | L'alerte de l'étape 13 est dans « Closes », puisqu'elle est clôturée à l'étape 16. |
