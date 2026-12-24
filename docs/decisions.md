# Décisions d'architecture

Chaque décision est datée. Une décision plus récente l'emporte sur le document de référence (docs/architecture-technique-v1.pdf).

## 03/12/2026 : un seul moteur, PostgreSQL

**Décision de l'équipe** : passer de MariaDB à PostgreSQL partout (postes de développement, serveurs de site, central, CI). Cette décision remplace le principe 5 du document de référence (« un seul moteur SQL (MariaDB) »). Le principe d'un seul moteur reste.

**Ce qui change**

- Identifiants : type natif `uuid` au lieu de `BINARY(16)`. Les UUIDv7 restent générés par l'application (`Id::generate()`) et circulent en texte du code à la base : `Id::toBytes` / `Id::fromBytes`, le cast `BinaryUuid` et le `UuidBuilder` sont supprimés. Le trait `UsesBinaryUuid` devient `UsesUuid`. La signature des Actions ne change pas.
- Migrations réécrites (rien n'est en production) : macros `uuidPrimary()`, `uuidRef()` et `commonColumns()` en `uuid` ; listes fermées (`enum`) remplacées par des `varchar` avec une contrainte CHECK nommée ; montants protégés par `CHECK (amount >= 0)`, puisque PostgreSQL n'a pas d'entiers non signés ; `MODIFY` remplacé par `->change()`. Les migrations restent réversibles (vérifié en CI).
- Concurrence : `SELECT … FOR UPDATE` est gardé. `Transaction::run()` rejoue sur SQLSTATE 40001 (sérialisation) et 40P01 (interblocage), reconnus au code et non au message, que PostgreSQL traduit selon la langue du serveur.
- CI : service PostgreSQL 16 (port 5432). Environnement local : port 5433.

**À vérifier** : PostgreSQL 16 disponible chez l'hébergeur du central, qui n'est pas encore choisi.

**Retour arrière** : le tag `avant-postgres` marque le dernier état sur MariaDB.

## 07/12/2026 : retours de la cliente du 03/12

**Codes** : attribués par le système, par type, sous verrou. Un emplacement ne change plus de site, puisque son code contient celui du site.

**Rôles** : le contrôleur central disparaît. L'agent commercial (`sales_agent`) réceptionne les livraisons de son site et y suit le stock en quantités. Le boutiquier garde le rayon ; invendus et pertes viendront plus tard.

**Confidentialité**, appliquée côté serveur : montants en FCFA pour la direction seulement (gérant, achats et magasiniers ne les reçoivent plus) ; quantités envoyées pour le magasinier central et la direction ; quantités reçues pour l'agent qui les saisit et la direction ; écarts et alertes pour la direction.

**Produits** : le magasinier central crée et modifie les fiches, sans aucun prix. Un nouveau produit commence à un stock de 0.

**Bon de livraison** : direction (demande) → magasinier central (envoi) → agent commercial (réception à l'aveugle). Un seul envoi, une seule réception.

- Les lignes vivent dans `stock_transfer_lines` : cette décision remplace le principe « pas de table de lignes de transfert ».
- Écart = envoyé − reçu, abîmés compris dans le reçu. Les abîmés entrent par `transfer_in`, puis sortent aussitôt en « Perte à réception » : le stock final ne compte que le bon état, et la perte reste tracée.
- Un article envoyé à 0 disparaît du bon. Lot et DLC sont obligatoires pour un périssable reçu.
- Le message de fin de réception est le même avec ou sans écart.

**Alertes** : une par bon au plus. Écart : gravité élevée ; abîmés seuls : gravité moyenne. Une alerte close ne se rouvre pas.

**Évolution mensuelle** : calculée depuis `stock_movements`, mois de Porto-Novo, 12 derniers mois. Les montants utilisent le coût actuel du produit.

## 07/12/2026 : réponses aux points à décider

Ces décisions complètent la section précédente et l'emportent sur elle.

**Visibilité**

- Achats : niveaux, mouvements et évolution des matières premières seulement. Ni produits finis, ni bons de livraison, ni mouvements liés à un bon (permission `inventory.level.view_finished`, que les achats n'ont pas).
- Un bon « En cours de livraison » n'est visible que de la direction, du magasinier central et de l'agent commercial du site destinataire, qui voit les articles sans quantités. Ses lignes sont absentes du journal des mouvements pour les autres rôles.
- Le gérant garde la vue du stock de son site. **Risque accepté** : en comparant avant et après une réception, il peut déduire la quantité reçue.
- Agents d'un même site : après réception, tous voient les quantités reçues et l'auteur de la réception, jamais l'envoyé ni l'écart. Avant réception, aucune quantité. Leur historique se limite à la création, l'envoi et la réception, car une demande de modification révélerait les quantités envoyées.

**Cycle de vie d'un bon**

| Statut | Action | Qui | Résultat |
|---|---|---|---|
| À préparer | Modifier les articles et quantités (motif) | direction | À préparer |
| À préparer | Annuler (motif) | direction | Annulé |
| À préparer | Demander une modification (quantités, motif, commentaire) | magasinier central | Modification demandée |
| À préparer | Envoyer exactement les quantités du bon | magasinier central, direction | En cours de livraison |
| Modification demandée | Accepter : les quantités proposées remplacent celles du bon | direction | À préparer |
| Modification demandée | Refuser (commentaire) | direction | Annulé |
| En cours de livraison | Annuler (motif) : contre-mouvements vers le magasin central | direction | Annulé |
| En cours de livraison | Réceptionner à l'aveugle | agent commercial du site | Réceptionné |

- Réceptionné et Annulé sont définitifs. Une erreur sur un bon réceptionné se corrige par un ajustement de stock de la direction, avec motif.
- Rien n'est supprimé : un article retiré garde sa ligne à 0, et `stock_transfer_events` garde chaque étape (avant et après, motif, commentaire, auteur, date).
- Précisions de mise en œuvre : la modification d'un bon porte sur ses articles et quantités ; pour changer de site, annuler et recréer. Une demande qui met tout à 0 ne peut qu'être refusée. Une action sur un bon modifié depuis son affichage est refusée. Un bon annulé disparaît de la liste de l'agent.

**Évolution**

- Valeurs, direction seulement : chaque mois au coût de référence en vigueur à la fin du mois (`product_costs`). Produit fini : recette actuelle, aux coûts des matières de cette date. Un mois sans coût connu n'a pas de montant.
- Vue consolidée : les transferts entre sites sont neutralisés. La marchandise en route reste dans le stock, qui peut donc dépasser la somme des niveaux des sites ; à la réception, seul l'écart compte, en sortie ou en entrée.
- Vue d'un site : colonnes « Reçu du magasin central » et « Envoyé aux boutiques » (net des annulations). La seconde est réservée à qui voit les quantités envoyées, et les achats n'ont aucune des deux ; pour eux, ces quantités restent dans les entrées et sorties.

## 07/12/2026 : semaine 3, production et rendement

- **Vocabulaire** : à l'écran, le « pâton » du cahier des charges devient « baguette » : « baguettes façonnées » avant cuisson, « baguettes cuites » après.
- **Enfourneur supprimé** (`oven_operator` : rôle, permissions, compte de démo) : le boulanger fait la pétrissée et la cuisson. Compensation du contrôle perdu : photo obligatoire pour tout rebut et alerte sur le taux de rebut ; le contrôle aval reste la réception à l'aveugle des bons de livraison.
- **Achats** : la direction peut faire tout ce que fait le responsable achats. Le rôle `purchasing` pourra être retiré si la cliente ne le retient pas.

Choix de mise en œuvre :

- La direction lit la production et règle les seuils, mais ne saisit ni pétrissée, ni cuisson, ni production (B.3).
- Bon de sortie (`BS-`) : le stock bouge à la confirmation seulement, et l'émetteur ne peut pas confirmer son propre bon.
- Farine comptée en sacs de 50 kg : deux sacs de 25 kg valent un sac.
- Seuils par site, sinon tous sites, sinon `config/pain_dore.php`. Écart sorti / consommé : 0 % par défaut, donc tout écart ouvre une alerte (à confirmer).
- Comparaison à la recette seulement si tous les produits de la fabrication en ont une. Un périssable sans durée de conservation est refusé.

## 08/12/2026 : lots par date limite et alertes de péremption

**Demandé** : proposer d'abord les lots dont la date limite est la plus proche (US-23 crit. 2), au choix de l'utilisateur ; alertes à J-2 et J-1 pour la direction et le gérant du site, dans la commande du soir.

Choix de mise en œuvre :

- `stock_lots` garde le reste de chaque lot daté, par emplacement. Un lot y entre par la production (si elle a une date limite) ou par la réception d'un bon. Le stock sans date limite connue reste « sans lot » : entrées manuelles, stock de départ.
- **Pain : pas de suivi de péremption** (conservation 2 jours). Ni lot daté en stock, ni alerte, ni blocage, à la production comme à la réception ; le lot et la DLC saisis à la réception restent sur le bon.
- L'utilisateur choisit le lot à prendre en premier. S'il ne suffit pas, les suivants complètent par date limite, puis le stock sans lot.
- **Lot périmé bloqué (à confirmer par la cliente)** : interdit pour un bon de livraison, une sortie vers un atelier et une vente. Sa seule sortie est le rebut, avec motif (« Nouveau mouvement », type Rebut). Périmé = lendemain de la date limite.
- Le blocage est dans `RecordStockMovement` : il vaut aussi pour la consommation en production et la sortie manuelle, et vaudra pour la caisse. L'ajustement de la direction, avec motif, reste possible : il corrige un comptage.
- Une alerte par lot, par emplacement et par échéance : J-2 moyenne, J-1 élevée.
- Le gérant lit les péremptions de ses sites (`inventory.expiry.view`) et aucune autre alerte. La direction seule les traite.

## 08/12/2026 : semaine 4, caisse et ventes

**Demandé** : session de caisse, vente en espèces ou Mobile Money, ticket 80 mm, annulation par la direction ou le gérant. Pas de facture e-MECeF : `sales.fiscal_data` et le bas du ticket lui sont réservés, et le ticket porte la mention « Ce ticket n'est pas une facture normalisée ».

Choix faits en l'absence de réponse de la cliente (**à confirmer**) :

- **Une caisse par personne** : boutiquier et caissière ouvrent chacun la leur, une seule à la fois (RG-07). Les caisses ne sont pas nommées (CAISSE-A, CAISSE-B). La direction et le gérant ne vendent pas.
- **Clôture à l'aveugle** (US-28) : comptage par coupure. « Son total » est le montant que la personne a compté. Elle ne reçoit ni total de ses ventes, ni attendu, ni écart, avant comme après la clôture. **Risque accepté** : elle voit ses tickets et peut les additionner à la main.
- **Écart** = compté − (fond + ventes en espèces). Le Mobile Money est totalisé à part, sans comptage. Tolérance de 0 FCFA (`config/pain_dore.php`) : tout écart ouvre une alerte à la direction.
- **Annulation tant que la caisse du vendeur est ouverte**. Après la clôture, les chiffres sont figés et l'annulation est refusée. Les espèces rendues sortent de la caisse qui a vendu. Un lot périmé entre-temps reprend sa place et reste bloqué.
- **Gérant** : il voit les tickets de son site avec leurs montants, pour pouvoir les annuler. C'est une exception à la règle « montants pour la direction seulement ». Il ne voit ni chiffre d'affaires, ni session, ni écart.
- **Prix détail pour tous**, sans remise. Le prix est lu au catalogue à la vente et figé sur le ticket ; un produit sans prix détail n'est pas vendable.
- **Un seul mode de paiement par ticket** : ni carte, ni paiement mixte. Une référence Mobile Money ne paie qu'un ticket ; elle n'est pas vérifiée auprès de l'opérateur.
- **Stock** : la vente sort du « Stock de vente » choisi à l'ouverture, à la pièce entière. Elle est refusée sous zéro même pour un produit dont le stock peut être négatif : la dérogation de RG-04 ne vaut pas en caisse.
- **Chiffre d'affaires** : tickets non annulés, au jour de la vente (heure de Porto-Novo).

## 08/12/2026 : compléments de la semaine 4

**Demandé** : mise en rayon, remise des recettes (US-30), clôture d'une caisse oubliée, rapport de clôture en 80 mm, tolérance d'écart réglable. Cette section l'emporte sur la précédente.

Choix faits en l'absence de réponse de la cliente (**à confirmer**) :

- **Remise** : compté = fond laissé dans le tiroir + montant remis. Une seule remise par session, par la personne qui a compté, confirmée par une autre (gérant du site ou direction).
- **Confirmation à l'aveugle** : le gérant saisit ce qu'il reçoit sans voir le montant remis. Tout écart ouvre une alerte à la direction ; la tolérance ne vaut que pour la clôture.
- **Caisse oubliée** : motif obligatoire, signé par la personne qui compte. Si c'est le gérant, il remet ensuite la recette à une autre personne habilitée. Si c'est la direction, elle a déjà tout l'argent, fond compris : la remise est confirmée d'office.
- **Rapport de clôture** : pour la direction et la personne qui a compté. Il montre les ventes, les espèces et le Mobile Money, ce qui remplace « aucun total de ses ventes, avant comme après la clôture ». La clôture reste à l'aveugle. **Risque** : une fois la caisse clôturée, la caissière peut calculer son écart.
- **Gérant** : il voit les sessions de son site et leur fond, pour clôturer une caisse oubliée. Il ne voit ni les totaux, ni l'écart, ni le comptage d'un autre.
- **Tolérance** : colonne `max_cash_gap` de `production_thresholds`, pour tous les sites ou par site. Sales la lit par le contrat `CashTolerance`.
- **Mise en rayon** : immédiate, sans double validation, à la pièce entière. Elle ne compte ni en entrée ni en sortie dans l'évolution du stock d'un site.

## 10/12/2026 : qui réceptionne un bon de livraison

**Demandé** : seul un utilisateur du site destinataire, avec le droit de réception, réceptionne un bon. La direction et le magasinier central ne réceptionnent jamais, même s'ils ont créé ou envoyé le bon. Cette section l'emporte sur les précédentes.

- `inventory.delivery.receive` quitte le rôle Directeur Général (migration `director_never_receives`).
- Le serveur refuse (403) la réception, même par appel direct de l'Action, à qui porte la portée tous sites, le droit de créer ou d'envoyer des bons, ou a lui-même créé ou envoyé ce bon. Un rôle d'agent commercial ajouté sur le site n'y change rien.
- Le bouton « Réceptionner » n'apparaît que pour ces utilisateurs. La direction garde le suivi : état, écarts, historique, demandes de modification, annulation avant réception.
- Démo : un bon « En cours de livraison » vers SITE-02 reste toujours à réceptionner par agent.site2 ; le jeu de démo le recrée s'il n'y en a plus.

## 10/12/2026 : consommation au-delà du stock de l'atelier

**Demandé** : à la pétrissée et à la production pâtisserie, le boulanger déclare ce qu'il a réellement utilisé, pas ce qu'il a reçu. Cette section l'emporte sur les précédentes.

- « Ajouter une matière » est toujours visible et propose toutes les matières premières actives du catalogue (hors celles déjà affichées), avec le stock de l'atelier (0 si aucun).
- **Quantité au-delà du stock de l'atelier : acceptée.** Le stock de l'atelier descend à 0, jamais en négatif. L'excédent est enregistré comme « consommé sans sortie » (`production_run_inputs.unissued_quantity`, compris dans la quantité consommée) et affiché sur le lot.
- Une alerte `unissued_consumption` (élevée) part à la direction : matière, quantité, lot, boulanger. L'écran prévient avant validation, ligne par ligne et au-dessus du bouton.
- **Contrôle sorti / consommé** (fin de journée) : le consommé sans sortie est retiré du consommé comparé, puisqu'il est déjà signalé ; il reste rappelé dans la phrase d'un écart.

## 10/12/2026 : remise des recettes en deux étapes

**Demandé** : la recette passe de la caissière au gérant du site, puis du gérant à la direction. Chaque étape est confirmée à l'aveugle. Cette section l'emporte sur les précédentes, dont « confirmée par une autre (gérant du site ou direction) » du 08/12/2026.

- **Étape 1, vendeur → gérant** : seul le gérant du site confirme, en saisissant le montant reçu sans voir le montant remis. Le gérant du site est le compte actif qui porte `sales.handover.confirm` sur ce site : ce droit quitte la direction (migration `handover_chain_permissions`).
- **Site sans gérant actif** : la direction confirme l'étape 1 elle-même (`sales.remittance.confirm`). L'argent est alors arrivé, aucun versement ne suit. Démo : SITE-03.
- **Caisse oubliée comptée par le gérant** : il a déjà l'argent. Sa remise est confirmée d'office à l'étape 1 (sans écart) et il la verse ensuite à la direction. Comptée par la direction : remise confirmée d'office, comme avant.
- **Étape 2, gérant → direction** : bloc « Remettre à la direction » de l'écran Remise des recettes, un par site. Il regroupe toutes les remises que le gérant a reçues et pas encore versées, sans choix possible. Montant versé = somme de ce qu'il a reçu, affiché au gérant à ce moment seulement. Le versement porte un numéro `VR-2026-0001` (table `cash_remittances`).
- **La direction confirme le versement** en saisissant le montant reçu, sans voir le montant versé. On ne confirme pas son propre versement.
- **Écarts** : tout écart, à chaque étape, ouvre une alerte élevée réservée à la direction : `handover_gap` (sujet : la session) et `remittance_gap` (sujet : le versement, avec la liste des remises). La tolérance de caisse ne s'applique pas. Le gérant ne voit ni les écarts ni ces alertes, et reçoit le même message quel que soit l'écart.
- **Historique** : chaque remise montre qui l'a remise et quand, qui l'a reçue et quand, puis son versement à la direction (numéro, versé par, reçu par, dates), « Chez le gérant » ou « Reçue par la Direction ». Les montants (remis, fond laissé, reçu, écart, versé, reçu par la direction) n'y figurent que pour la direction : la caissière et le gérant ne voient plus de montant dans l'historique. Le vendeur voit toujours son montant compté au moment de remettre.
- **Données existantes** : les remises confirmées avant ce changement sont considérées comme arrivées ; elles ne sont pas à verser.
- **Démo (SITE-01)** : une remise versée et reçue juste par la direction ; une remise reçue avec 500 F de manquant (alerte), versée, à confirmer par la direction ; une remise à confirmer par le gérant ; la caisse ouverte avec ses ventes.

## 10/12/2026 : remise des recettes, deux confirmations indépendantes

**Demandé** : le gérant du site et la direction confirment chacun une remise, indépendamment et dans n'importe quel ordre. Cette section l'emporte sur « Remise des recettes en deux étapes » du même jour.

- **Deux confirmations** : `cash_handovers.received_*` pour le gérant, `direction_*` pour la direction (migration `handover_dual_confirmation`). La confirmation de l'un ne retire pas le champ à l'autre. On ne confirme pas sa propre remise.
- **Droits** : `sales.handover.confirm` revient à la direction (migration `director_confirms_handovers`). Qui porte aussi `sales.remittance.confirm` confirme côté direction, les autres côté gérant. Sur un site sans gérant actif, la direction confirme seule.
- **Gérant** (règle remplacée le 16/12/2026) : il voit le montant annoncé par le vendeur, compte, puis saisit le montant reçu. Il arbitre ainsi en cas de problème entre caisses. **Direction** : elle voit le montant annoncé par le vendeur, compte, puis saisit le montant reçu ; pour un versement, elle voit le montant annoncé par le gérant.
- **Écarts** : chaque montant saisi est comparé au montant remis. Tout écart ouvre une alerte `handover_gap` à la direction, avec l'écart, qui a remis et qui a confirmé (gérant du site ou direction). Le gérant ne voit jamais ces alertes.
- **« Remettre à la direction »** : regroupe les remises que le gérant a reçues, sauf celles que la direction a déjà confirmées (l'argent est chez elle). Une remise déjà versée ne se confirme plus côté direction : la direction confirme le versement.
- **À faire** (tableau de bord) : les remises que personne n'a encore confirmées, les remises à verser, les versements à confirmer. Une remise déjà confirmée par l'autre côté reste confirmable sans être comptée.
- **Historique** : les deux confirmations éventuelles (qui, date), puis le versement. Le montant annoncé est visible du gérant et de la direction ; le fond laissé, les montants reçus et les écarts, de la direction seulement.
- **Données existantes** : les remises confirmées qui n'étaient pas à verser (reçues par la direction, ou antérieures à la chaîne) passent du côté direction.
- **Démo (SITE-01)** : ajout d'une remise reçue juste par la direction elle-même, que le gérant peut encore confirmer et qui n'est pas à verser.

## 16/12/2026 : chaque vendeur voit le montant attendu de sa caisse

**Demandé** (retour de la cliente) : la caissière et le boutiquier voient le montant attendu de leur propre caisse avant de la clôturer. Cette section l'emporte sur « Clôture à l'aveugle » du 08/12/2026.

- **Exception limitée** : `expected_amount` (fond + ventes en espèces non annulées) n'est envoyé au vendeur que sur `/shop/register`, pour sa propre session ouverte. Il disparaît dès la clôture.
- **Toujours réservés à la direction** : l'écart, l'attendu des sessions clôturées, les montants des remises dans l'historique. Un vendeur ne voit rien des autres caisses, même au même point de vente.
- **Conséquence** : le vendeur connaît l'attendu et son comptage, il peut donc calculer son écart. L'écart ouvre toujours une alerte à la direction.
- Test : `tests/Feature/ConfidentialityTest.php`.

## 16/12/2026 : fond de caisse contrôlé à l'ouverture

**Demandé** : la vendeuse compte le fond trouvé dans le tiroir. S'il diffère du fond laissé à la clôture précédente du même tiroir, le gérant du site et la direction reçoivent une alerte.

- **Même tiroir = même point de vente** (stock de vente) : les caisses ne sont pas nommées (08/12/2026). La première ouverture qui suit une clôture est comparée au fond laissé (`cash_handovers.kept_amount`). **Limite** : avec plusieurs tiroirs au même point de vente, les caisses peuvent être comparées entre elles ; il faudrait alors nommer les caisses.
- **Alerte `opening_gap`** (élevée), sans tolérance : écart, fond laissé et fond trouvé, les deux vendeuses, heures de clôture et d'ouverture (et qui a compté, pour une caisse oubliée).
- **Remise faite après l'ouverture suivante** (caisse oubliée) : le contrôle a lieu à ce moment, quand le fond laissé est connu.
- **Gérant** : il lit ces alertes pour son site (`sales.session.close_other`), montants compris, avec un rappel à l'accueil. C'est une exception à « fond laissé réservé à la direction ». La direction les traite.
- **Vendeuse** : l'ouverture est acceptée et rien ne lui signale l'écart.

## 17/12/2026 : trois emplacements par site, un seul magasin général

**Demandé** (retours de la cliente du 15/12, bloc 1). Cette section l'emporte sur les précédentes, sur les décisions des 07, 08 et 10/12/2026 qui parlent du magasinier de site ou des anciens types d'emplacement, et sur la maquette de référence.

**Emplacements**

- Chaque site a les trois mêmes emplacements : **Boulangerie-Pâtisserie**, **Alimentation générale**, **Produits laitiers** (`Shared\Domain\StockLocation`). Ils remplacent magasin matières, chambre froide, stock de produits finis et stock de vente.
- **Magasin général** : un seul, sur l'unique site principal (index unique `uq_warehouses_central_store`). Le type du site principal ne change plus.
- Les lieux de stock sont créés par le système avec le site (`ArrangeSite`) : plus d'ajout, de renommage ni de désactivation à la main. Un bureau (Direction Générale) n'a pas d'emplacement tant qu'aucune production n'y est cochée.

**Production par site**

- Trois cases sur la fiche du site : boulangerie, pâtisserie, produits laitiers. Une case cochée ouvre l'atelier correspondant, sur n'importe quel site. Une case décochée le ferme, s'il est vide et sans bon de sortie en attente.
- La production entre dans l'emplacement principal du produit, sur le site qui fabrique.

**Emplacements autorisés d'un produit**

- La fiche produit porte un ou plusieurs emplacements autorisés et un emplacement principal, obligatoire, choisi parmi eux et proposé par défaut. On ne retire pas un emplacement où il reste du stock, ou où une livraison est attendue.
- **Contrôle unique dans `RecordStockMovement`** : toute quantité qui entre dans un emplacement non autorisé est refusée, quelle que soit l'opération (entrée, réception, mise en rayon, production, annulation). Les bons sont aussi contrôlés dès leur création.
- **Une sortie n'est jamais refusée pour ce motif** : il faut pouvoir vider un emplacement. « Sortie vers un emplacement non autorisé » est refusée à l'arrivée.
- Le magasin général et les ateliers acceptent tous les produits.
- Reprise du catalogue existant : tout en Boulangerie-Pâtisserie ; yaourts et glaces en Produits laitiers (principal) et Boulangerie-Pâtisserie. **À confirmer par la cliente**, produit par produit.

**Rôles**

- Le rôle « Magasinier de site » est supprimé (migration `site_productions`). Ses comptes perdent ce rôle.
- **Gérant**, sur son site : réceptionne les livraisons à l'aveugle comme l'agent commercial, sort les matières vers les ateliers, met en rayon, enregistre sorties et rebuts. Il ne saisit pas d'entrée, et ne voit toujours ni les quantités envoyées ni les écarts de livraison.
- **Magasinier général** (ancien « Magasinier central ») : ajoute les sorties vers les ateliers et la mise en rayon du site principal.

**Bons de livraison**

- Départ : le magasin général, ou un emplacement d'un site de production. Arrivée : un autre site. Dans un même site, on fait une mise en rayon.
- L'emplacement d'arrivée est choisi **article par article** (`stock_transfer_lines.to_warehouse_id`), et non plus pour tout le bon.
- Tout écart de réception (manquant, surplus, abîmé) ouvre une alerte à la direction : produit, envoyé, reçu, écart et son sens, avec le lien vers le bon. Il reste une alerte par bon, qui liste tous les articles concernés.

**Caisse** : elle vend les trois emplacements du site. Voir « une seule caisse par site », ci-dessous.

**Données existantes** (migration `three_locations_per_site`) : le stock de vente d'un site devient Boulangerie-Pâtisserie ; les autres anciens emplacements sont vidés par des mouvements au journal, vers le magasin général (site principal) ou l'emplacement principal du produit (autres sites), puis fermés et masqués. Les lots suivent. Un atelier qui a servi coche la production de son site. Le retour arrière rétablit le schéma, pas l'ancien rangement.

## 17/12/2026 : une seule caisse par site, qui vend les trois emplacements

**Demandé** (retours de la cliente du 15/12, bloc 1, correction). Cette section l'emporte sur les décisions précédentes qui lient une caisse à un stock de vente ou à un emplacement, ou qui admettent plusieurs caisses au même point de vente (08/12 et 16/12/2026).

- **Une caisse par site** : une seule session ouverte à la fois. La personne suivante ouvre après la clôture de la précédente ; une caisse oubliée est clôturée par le gérant ou la direction, comme avant. Les sessions déjà ouvertes au moment de la mise à jour continuent jusqu'à leur clôture.
- **Plus de choix d'emplacement à l'ouverture** : la session est liée au site (migration `one_register_per_site`, `cash_sessions.warehouse_id` supprimé). Un vendeur rattaché à plusieurs sites choisit seulement le site.
- **Un même ticket** réunit des produits des trois emplacements. L'écran affiche, par produit, le total vendable de ses emplacements autorisés.
- **Sortie du stock** : l'emplacement principal du produit d'abord, puis ses autres emplacements autorisés. Une ligne peut donc sortir de plusieurs emplacements : un mouvement par emplacement, une seule ligne sur le ticket.
- **Lots** : dans chaque emplacement, la date limite la plus proche part d'abord et un lot périmé ne se vend pas. L'emplacement principal passe avant la date limite : un lot plus proche de sa date, rangé dans un autre emplacement, part après.
- **Stock insuffisant** : la vente est refusée si le total des emplacements autorisés ne suffit pas. Le stock resté dans un emplacement non autorisé n'est pas vendable.
- **Annulation** : chaque article revient dans l'emplacement et le lot d'où il est sorti.
- **Fond à l'ouverture** : il est comparé au fond laissé à la dernière clôture du site.
- **Toujours valable** : la caisse vend les produits finis qui ont un prix détail.
- **Démo (SITE-01)** : le pain découpé est aussi autorisé en Alimentation générale et y est mis en rayon ; les yaourts se vendent depuis les Produits laitiers, sans mise en rayon. Le premier ticket de la caisse ouverte réunit les trois emplacements.

## 17/12/2026 : l'agent commercial ne vend pas en caisse

Cette section remplace trois règles sur l'agent commercial, retirées des sections concernées : ses ventes (08/12), le prix détail pour lui (08/12) et l'attendu de sa caisse (16/12). Elles venaient de nos hypothèses, pas de la cliente.

- **Aucun accès à la caisse** : ni vente, ni sessions, ni remise des recettes, ni tickets. `sales.sale.create` quitte le rôle `sales_agent` (migration `sales_agent_never_sells`) : le serveur refuse, et le groupe Boutique disparaît de son menu. Seuls le boutiquier et la caissière vendent.
- **Il garde** la réception à l'aveugle des livraisons de son site (quantités reçues, abîmés, livreur) et le stock de son site en quantités, sans aucun montant.
- **Semaine 5** : il prendra la partie Commercial de la maquette (commandes clients, crédit grossistes, tournées). Rien n'est encore ouvert.
- **Données existantes** : ses ventes passées restent dans l'historique. Une caisse qu'il aurait laissée ouverte est clôturée par le gérant ou la direction, comme une caisse oubliée. **Limite** : s'il a clôturé sa caisse sans remettre la recette, il ne peut plus la déclarer.
- **Démo** : `agent.site2` réceptionne et ne vend plus. Le boutiquier a vendu sur SITE-02 (caisse clôturée, remise à confirmer par le gérant). Nouveau compte `caissiere.site3` pour la caisse de SITE-03.

## 17/12/2026 : écran « Mes ventes », une ligne par produit vendu

**Demandé** (retour 3.2 de la cliente) : le vendeur retrouve ses produits vendus sans ouvrir chaque ticket. Les règles de clôture, d'attendu et de remise ne changent pas.

- **Même visibilité que les tickets** (`SalesAccess::visibleSales`, commun aux deux écrans) : le vendeur voit ses ventes, le gérant celles de son site, la direction toutes. Pas de nouvelle permission. Le filtre par vendeur est ignoré pour qui ne voit que les siennes.
- **Montants** : celui de la ligne, comme sur le ticket. Les totaux par produit sont des quantités, jamais des montants : un cumul serait un chiffre d'affaires, réservé à la direction.
- **Annulations** : affichées barrées avec leur motif, au jour de la vente, et exclues des totaux.

## 17/12/2026 : production, du pâton au site destinataire

**Demandé** (retours de la cliente du 15/12, bloc 3). Cette section l'emporte sur celles des 07/12, 08/12 et 10/12/2026 pour : le mot « baguettes », la cuisson faite par le boulanger, la cuisson lancée depuis un bon de sortie, l'égalité obligatoire à la cuisson, l'entrée en stock dès la cuisson, et le bon de sortie d'un seul jour.

**Rôles**

- **Responsable de production** (`production_manager`) : objectifs, demandes de matières, commandes et lecture de la production sur tous les sites de production, quel que soit le site de son compte. Il lit les alertes de production ; les traiter reste à la direction. Il ne fabrique pas.
- **Enfourneur** (`oven_operator`) recréé, pour la boulangerie seulement. Le boulanger n'a plus accès au four.
- Les sites de production sont ceux dont la production est cochée (bloc 1), pas seulement le site principal.

**Matières**

- Demande (`DM-`) du responsable pour l'atelier d'un site, puis bon (`BS-`) du magasinier général, puis réception par l'atelier. Le magasin général ne sert un atelier que sur demande. Les quantités du bon peuvent différer de celles de la demande.
- Le gérant sert toujours l'atelier de son propre site depuis les emplacements de ce site, sans demande.
- Une demande et son bon couvrent de 1 à 31 jours. Le reste demeure dans l'atelier ; l'écart sorti / consommé n'est contrôlé qu'à la fin du dernier jour couvert.

**Boulangerie**

- On dit « pâtons » avant la cuisson, « pains cuits » après. Le rendement par sac se mesure sur les pâtons déclarés.
- Le boulanger peut partir d'un bon confirmé pour préremplir sa pétrissée. Un même bon sert à plusieurs pétrissées.
- États d'un lot : Pâtons faits, Remis à l'enfourneur, Au four, À répartir, Envoyé aux sites, Clôturé.
- Pâtons remis ≠ reçus, ou reçus ≠ cuits + rebuts : la saisie est acceptée et ouvre une alerte `dough_gap`, pour la direction et le responsable de production. Motif et photo restent obligatoires pour tout rebut.

**Répartition par site**

- L'enfourneur (pains) ou le pâtissier répartit les pièces conformes entre les sites, le sien compris, en une ou plusieurs fois, jamais plus que le lot (`RP-`).
- **Le stock n'entre qu'à la réception**, pour la quantité comptée, dans l'emplacement principal du produit, avec le lot et sa date limite. Le gérant ou l'agent du site compte à l'aveugle. Un écart ouvre une alerte `dispatch_gap`, sans être montré à celui qui réceptionne. Qui a réparti ne réceptionne pas.
- Le bon de livraison (`BL-`) reste le circuit des produits déjà en stock.

**Pâtisserie** : même circuit, sans enfourneur ni pâtons. Le pâtissier ne fait plus les yaourts ni les glaces : leur droit (`production.dairy.operate`) existe, mais aucun rôle ne l'a avant le bloc 4.

**Objectifs** : par site, jour et produit. Réel = pièces conformes du jour. Un jour passé ne se modifie plus.

**Commandes** (`CM-`) : client, produits, quantités, date de livraison, site de production. Chaque ligne va au boulanger ou au pâtissier du site, qui la marque prête. Aucun montant. Une caissière en saisit si elle coche « Responsable de production absent », et ne voit que les siennes ; elle ne les modifie pas.

**Données existantes** (migrations `production_circuit_roles`, `material_requests`, `production_circuit`) : les lots terminés restent en stock et sont clôturés ; ceux au four comptent tous leurs pâtons comme reçus ; les autres attendent la remise du boulanger. Le retour arrière rétablit le schéma, sans les objectifs, commandes, demandes et répartitions.

**Démo** : deux sites de production (SITE-01, SITE-02). Nouveaux comptes `responsable.production`, `enfourneur` (SITE-01) et `enfourneur.site2`. Les yaourts de la démo viennent d'une entrée en stock.

## 17/12/2026 : alertes de production et demandes de matières, qui peut agir

Cette section l'emporte sur la précédente pour le traitement des alertes de production et l'auteur d'une demande de matières.

- **Alertes de production** : le responsable de production les prend en charge et les clôture, avec un commentaire, sur tous les sites (nouvelle permission `inventory.alert.manage_production`, migration `production_alert_handling`). Types concernés : rendement, rebuts, écart avec la recette, écart de consommation, consommé sans sortie de stock, pâtons non retrouvés (`dough_gap`), écart sur la production reçue (`dispatch_gap`).
- **Toutes les autres alertes restent à la direction** : argent (caisse, fond, remise, versement), bons de livraison (`BL-`) et péremptions. Le type est contrôlé par l'Action, pas seulement par l'écran. La direction peut toujours traiter les alertes de production.
- **Demande de matières** : la direction peut aussi la faire, pour l'atelier de tout site, si le responsable de production est absent. Elle avait déjà le droit (`inventory.request.create`) ; un test le garantit maintenant. Aucune case « absent » à cocher, contrairement à la caissière pour les commandes. La suite du circuit ne change pas.
- **Menu Production** : la vue d'ensemble `/production` revient en premier, comme dans la maquette, avant les objectifs du jour.

## 17/12/2026 : produits laitiers, de la demande du site à sa réception

**Demandé** (retours de la cliente du 15/12, bloc 4). Cette section l'emporte sur les précédentes pour les yaourts et les glaces : droit sans titulaire, comparaison à la recette, démo par entrée en stock.

**Producteur laitier** (`dairy_producer`)

- Un seul compte actif pour tous les sites, rattaché à un site dont la production laitière est cochée. `DairyProducerGuard` le contrôle quand on attribue un rôle, quand on réactive un compte ou un site, et quand on modifie la fiche d'un site. Pour le remplacer : désactiver son compte, puis créer le nouveau.
- Il reprend les yaourts et les glaces du pâtissier et sert tous les sites.

**Demande** (`DL-`, table `dairy_requests`)

- Le gérant la fait pour son site, qu'il fabrique ou non des produits laitiers. Il peut l'annuler, avec un motif, tant que la direction n'a pas décidé.
- La direction seule valide, ou refuse avec un motif que le gérant lit. Elle ne change pas les quantités et ne fait pas de demande elle-même.
- États : À valider, Validée, Refusée, Annulée, Terminée. Le producteur ne voit que les demandes validées et terminées.

**Production**

- **Pas de rendement fixe** : aucune comparaison à la recette, donc aucune alerte `recipe_gap`. La recette sert seulement à proposer les matières. Restent le contrôle des matières sorties et utilisées, le motif et la photo des rebuts, et l'alerte sur le taux de rebut.
- Le numéro de lot est attribué par le système. La date limite vient de la durée de conservation du produit ; le producteur peut l'avancer, pas la repousser.
- Les matières arrivent par le circuit du bloc 3 : demande du responsable de production ou de la direction, puis bon du magasinier général.

**Livraison et réception**

- Même mécanisme que les pains et la pâtisserie : répartition par site (`RP-`), réception à l'aveugle, entrée en stock à la réception. Tout écart ouvre une alerte `dispatch_gap`, pour le responsable de production et la direction. L'agent commercial du site peut aussi réceptionner, comme dans le bloc 3.
- Un envoi s'impute aux demandes validées du site, la plus ancienne d'abord. Une demande entièrement servie est terminée.
- Le producteur peut livrer plus que le demandé, ou un site sans demande : sa production n'est pas fixe. Il peut aussi terminer une demande sans livrer le reste, avec un motif. **À confirmer par la cliente.**
- Le gérant ne reçoit ni la quantité livrée, ni le motif d'un reste non livré : l'un comme l'autre lui dirait ce qui a été envoyé.

**Migrations** : `dairy_producer_role`, `dairy_requests`.

**Démo** : compte `laitier` (SITE-01). Hier, deux demandes servies avec 210 yaourts pour 200 demandés, dont 2 manquants à SITE-02 (alerte) ; 10 restent à répartir. Aujourd'hui, une demande validée et une demande à valider.

## 18/12/2026 : mise en rayon depuis le magasin général seulement, déplacements réservés à la direction

**Demandé.** Cette section l'emporte sur les précédentes, dont celles du 17/12/2026 qui laissaient le gérant mettre en rayon sur son site et partir d'un emplacement.

- **Mise en rayon** (`inventory.shelf.stock`) : le départ est toujours le magasin général du site principal. Il n'est plus choisi ni envoyé par l'écran. Le magasinier général, le gérant du site principal et la direction la font.
- **Arrivée article par article**, comme pour un bon de livraison : seuls les emplacements autorisés par la fiche produit sont proposés, le principal par défaut. Le serveur refuse les autres.
- **Déplacement d'un emplacement à un autre** (`inventory.shelf.move`, migration `shelf_move_permission`) : correction d'un mauvais rangement, sur tout site, réservée à la direction, avec un motif obligatoire. Le motif est gardé dans le journal des mouvements (« Changement d'emplacement : … ») et dans l'audit. Un lot périmé ne se déplace pas : il se met au rebut.
- **Sites sans magasin général** : la mise en rayon n'y a plus d'usage, car les livraisons et la production y entrent directement dans l'emplacement de chaque article. L'écran disparaît du menu de leur gérant et lui est refusé. Le rôle « Gérant » garde le droit, qui ne sert que sur le site principal (`Permissions::MAIN_SITE_ONLY`) : le tableau « Rôles & droits » affiche donc toujours cet écran pour ce rôle.
- Comme avant, ces deux opérations ne comptent ni en entrée ni en sortie dans l'évolution du stock d'un site.

## 18/12/2026 : création, suppression et archivage des articles

**Demandé.** « Article » désigne un produit fini ou une matière première.

**Doublons**, à la création et au renommage seulement

- Comparaison sans majuscules, accents ni espaces en trop, produits finis et matières confondus, articles archivés compris.
- **Nom proche** : un nom contenu dans l'autre (au début d'un mot), ou au moins la moitié des mots du nom le plus court en commun. Les nombres, les mots de moins de 3 lettres et les mots de liaison ne comptent pas. L'écran affiche « Un article proche existe déjà : nom, code » (3 au plus) et demande une confirmation.
- **Nom identique à un article actif** : refusé par l'Action, même confirmé. Les fiches existantes de même nom (les « Pain standard » de 150, 100 et 50 g) restent modifiables ; un nouveau format doit porter un nom distinct, par exemple « Pain standard 200 g ».

**Emplacements proposés par catégorie** (`product_categories.default_locations`, migration `category_default_locations`)

- Choisir la catégorie coche ses emplacements à la création d'un article ; le premier est proposé comme principal. Tout reste modifiable. Les fiches existantes ne changent pas.
- Reprise : catégories de l'atelier laitier, ou dont le nom contient lait, yaourt ou glace, en Produits laitiers ; épicerie, boisson ou alimentation en Alimentation générale ; le reste en Boulangerie-Pâtisserie. Ils se choisissent à la création d'une catégorie ; il n'y a pas encore d'écran pour les changer ensuite.

**Suppression et archivage** (migration `product_removal_permissions`)

- `catalog.product.delete` (direction, magasinier général) : supprimer ou archiver. `catalog.product.restore` (direction) : voir les articles archivés et les réactiver.
- **Article jamais utilisé** : suppression réelle, avec ses prix, ses coûts, ses minimums et sa photo. La fiche supprimée est gardée dans le journal d'audit. Son code n'est jamais réutilisé.
- **Article utilisé** (mouvement, lot, stock, vente, bon, demande, recette, production, commande, objectif) : suppression refusée, l'écran propose d'archiver. Un produit fini lié à une fiche technique compte comme utilisé ; pour supprimer une erreur de saisie, retirer d'abord la recette de sa fiche.
- **Archivé** = `is_active` à faux : il remplace « inactif » et la case « Produit actif » de la fiche. L'article disparaît des listes et des choix, sa fiche n'est plus modifiable, son historique reste.
- **Précision ajoutée** : l'archivage est refusé tant qu'il reste du stock, ou un bon, une demande, un lot, une réception ou une commande en cours, car un article archivé ne peut plus bouger. Le message dit ce qui bloque.
- Une réactivation est refusée si un article actif porte le même nom et le même format.
- Chaque module déclare ce qu'il sait d'un article par le contrat `ProductUsage` ; les clés étrangères restent le dernier filet. Un test échoue si une nouvelle table cite un article sans être déclarée.

## 18/12/2026 : réception d'un bon lot par lot, lot et DLC repris de l'envoi

**Demandé.** Cette section l'emporte sur « Lot et DLC sont obligatoires pour un périssable reçu » (07/12/2026).

- **Une ligne par lot envoyé.** À l'envoi, la ligne d'un article est découpée selon les lots réellement sortis du stock. Le site voit le numéro de lot et la DLC, préremplis et non modifiables ; le serveur ignore toute autre valeur. Il saisit les quantités reçues, les abîmés et le livreur.
- **Toujours à l'aveugle** : les quantités envoyées, au total comme par lot, ne sont pas dans la réponse du serveur. Le site apprend seulement quels lots arrivent.
- **Article parti sans lot** (stock sans lot, dont le pain) : une ligne sans lot, où lot et DLC restent facultatifs pour un périssable. La péremption n'est suivie en stock que si les deux sont saisis. Un article parti en partie avec lot et en partie sans a les deux lignes.
- **Écart et abîmés par lot** : l'alerte cite le lot. Deux lots inversés au comptage donnent donc deux écarts, même si le total est juste.
- Un lot saisi à la réception reste réservé au site et à la direction ; les lots envoyés sont visibles de tous ceux qui voient le bon. Le bon du livreur garde une ligne par article.
- **Réception de la production** (`/production/arrivals`) : inchangée. Elle ne demande ni lot ni DLC, qui viennent déjà du lot de production.

**Migration** `delivery_lines_per_lot` : les bons en cours de livraison sont découpés d'après leurs lots sortis ; les bons déjà reçus ne changent pas.

## 18/12/2026 : un responsable de production par site

**Demandé.** Cette section l'emporte sur celles du 17/12/2026 qui donnaient au responsable de production tous les sites de production.

- **Boulangerie et pâtisserie** : chaque site de production a son propre responsable de production (`production_manager`). Le site de son compte fixe ce qu'il voit et gère : lots et rendements, objectifs, demandes de matières (ateliers de ce site seulement), commandes, alertes de production. Le serveur refuse tout autre site, y compris pour déplacer une commande d'un site à l'autre.
- **Direction** : elle voit et gère tous les sites, comme avant.
- **Caissière** : inchangé. En l'absence du responsable, elle saisit une commande pour tout site de production.
- **Produits laitiers** : toujours un seul producteur pour tous les sites. Les matières de son atelier sont demandées par le responsable du site de l'atelier, ou par la direction.
- **Alertes** : une alerte de production va à la direction et au responsable du site de l'alerte. Pour un écart de réception (`dispatch_gap`), laitier ou non, c'est le **site qui reçoit**. S'il n'a pas de responsable (SITE-03), la direction seule la reçoit. Quand le lot vient d'un autre site, le responsable traite l'alerte sans pouvoir ouvrir la fiche du lot.
- **Demande de matières** : la demande et son bon affichent « Depuis : Magasin général (SITE-01) » et « Vers : atelier · site ». Le bon d'une demande part toujours du magasin général vers l'atelier demandé ; le serveur le contrôle.
- **Sortie sans demande** : le gérant peut toujours servir l'atelier de son site depuis un emplacement de ce site. Ce circuit n'a pas été retiré. **À confirmer par la cliente.**

**Droits** : la permission `production.batch.view_all_sites` est supprimée (migration `production_manager_per_site`). Un compte existant garde seulement le site auquel il est rattaché : créer un compte pour chaque autre site de production.

**Démo** : `responsable.production` (SITE-01) et `responsable.production.site2` (SITE-02).

## 18/12/2026 : un seul circuit de sortie vers les ateliers

**Demandé.** Cette section l'emporte sur toutes les précédentes qui laissaient le gérant, ou le magasinier général sans demande, servir un atelier depuis un emplacement. Elle répond au point « Sortie sans demande » de la section précédente.

- **Circuit unique** : demande (`DM-`) du responsable de production ou de la direction, bon (`BS-`) du magasinier général au départ du magasin général, puis confirmation par l'atelier.
- **Gérant** : il ne sert plus l'atelier de son site. L'écran « Sorties vers les ateliers » disparaît de son menu et le serveur le lui refuse (il perd `inventory.issue.create`).
- **Magasinier général** : il ne sort rien vers un atelier sans demande, même depuis un emplacement du site principal.
- **Sortie directe** (`inventory.issue.direct`, direction seulement) : pour les cas exceptionnels, sans demande, avec un motif obligatoire. Le motif est gardé sur le bon (`workshop_issues.direct_reason`), affiché aux deux côtés, et dans l'audit. L'atelier confirme comme d'habitude.
- **Départ d'une sortie directe** : le magasin général, vers l'atelier de tout site, ou un emplacement, vers un atelier du même site. Ce second cas permet d'utiliser des matières déjà rangées dans un site.

**Données existantes** (migration `direct_workshop_issues`) : les bons déjà émis sans demande restent, sans motif ; l'atelier peut encore confirmer ou refuser ceux qui attendent.

**Démo** : hier, une sortie directe de la direction, 10 kg de farine vers la pâtisserie de SITE-02, confirmée.

## 18/12/2026 : contrôleur de caisse et caisses bloquées

**Demandé.** Cette section l'emporte sur les précédentes pour la clôture avec un écart et pour la tolérance d'écart de caisse (08/12/2026).

**Contrôleur** (`cash_controller`)

- Un seul compte actif par site (`ControllerGuard`, contrôlé quand on attribue le rôle et quand on réactive un compte), pour la caisse seulement. Pour le remplacer : désactiver son compte, puis créer le nouveau.
- Il lit les alertes de caisse de son site (`inventory.alert.view_cash`) : écart de clôture (`cash_gap`), de fond (`opening_gap`) et de remise (`handover_gap`), montants compris. Les traiter et les clôturer reste à la direction. L'écart de versement du gérant à la direction (`remittance_gap`) n'en fait pas partie.
- Il ne vend pas, et n'ouvre ni les tickets, ni les sessions, ni les remises.

**Blocage**

- Un comptage différent de l'attendu, même d'1 FCFA, bloque aussitôt la caisse (`cash_sessions.status = blocked`) et ouvre l'alerte `cash_gap`. La recette n'est pas remise. On ne recompte plus pour clôturer avec un écart.
- **Plus de tolérance** : le réglage « Écart de caisse toléré » et sa colonne `max_cash_gap` sont supprimés.
- La personne qui a compté lit « Montant non conforme : caisse bloquée » et donne une explication obligatoire, une seule fois : erreur de comptage, montant mal saisi ou autre, avec un texte. Elle voit son propre montant, jamais l'écart.
- **Caisse oubliée** : même règle pour le gérant ou la direction qui la compte ; l'explication se donne sur « Sessions de caisse ».
- Tant que la caisse est bloquée : ni ouverture, ni vente, ni annulation de ticket, ni remise. Tous les vendeurs du site voient le blocage sur l'écran Caisse.

**Déblocage**

- Le contrôleur du site seulement (`sales.block.release`), jamais la direction, ni une personne qui a tenu ou compté cette caisse. Il saisit ce qui s'est passé, comment c'est résolu et le montant final constaté.
- L'explication doit être donnée avant. **Précision ajoutée** : si le compte de la personne qui a compté est désactivé, le rapport suffit, sinon la caisse du site resterait bloquée.
- Le montant final devient le comptage officiel (`cash_sessions.counted_amount`). La personne qui avait compté remet ensuite la recette calculée dessus. S'il diffère encore de l'attendu, l'écart reste visible de la direction, sans nouvelle alerte.
- Le montant saisi à la clôture et son détail par coupure restent dans `cash_blocks`, sans modification. Ils figurent dans l'historique, et le montant sur la session et le rapport de clôture.
- Le site peut ensuite ouvrir une caisse normalement, avec le contrôle du fond.

**Écran « Caisses bloquées »** (`/shop/blocks`, `sales.block.view`) : le contrôleur voit son site, la direction tous les sites, avec l'historique.

**Limite** : un site sans contrôleur actif ne peut pas débloquer sa caisse. Créer un compte pour chaque site avant la mise en service.

**Données existantes** (migrations `cash_controller_role`, `drop_cash_gap_threshold`, `cash_blocks`) : les caisses déjà clôturées avec un écart ne changent pas.

**Démo** : `controleur.site1`, `controleur.site2` et `controleur.site3`. Sur SITE-02, la caissière a saisi 10 700 FCFA au lieu de 20 700 : caisse bloquée, expliquée, à débloquer.

## 24/12/2026 : livraison pilote sur un seul site, VODJE

**Décision** : la première livraison chez la cliente porte sur un seul site, VODJE. Le central en ligne (paindore.horygin.com) ne garde que ce site et ses 4 comptes : Directrice Générale, magasinier, caissière et gérant (pour les essais). La démo multi-sites reste pour le développement local.

**Mise en place** : `php artisan site:pilote` sur une base vierge (`migrate:fresh`, puis le catalogue : `db:seed --class="App\Modules\Catalog\Database\Seeders\DemoSeeder"`). La commande crée le site comme site principal (magasin général et 3 emplacements, sans atelier de production) et les 4 comptes. Les mots de passe et les PIN sont tirés au hasard et affichés une seule fois, jamais dans le dépôt. Elle refuse de tourner s'il existe déjà un site.

**Page de connexion** : `PAIN_DORE_SITE_LABEL` dans `.env` affiche « Site de … ». Sans valeur, rien n'est affiché.

**Parcours visé** : le magasinier entre le stock au magasin général et le met en rayon, la caissière vend, la directrice voit tout, de partout.

## 24/12/2026 : la directrice et le gérant débloquent les caisses

**Décision** : en plus du contrôleur, la Directrice Générale (tous les sites) et le gérant (son site) débloquent une caisse bloquée, avec le même rapport et le même montant final. Le gérant voit aussi l'écran « Caisses bloquées ». La règle de la décision du 18/12 ne change pas : la caisse est débloquée par une autre personne que celle qui l'a tenue ou comptée, après son explication.

**Bases existantes** : la migration `cash_block_release_director_manager` relance IdentitySeeder.

## 24/12/2026 : connexion par PIN sur un poste activé

**Décision** : après une connexion par e-mail et mot de passe (case « Me connecter avec mon PIN la prochaine fois sur ce poste », cochée par défaut), le poste propose les noms des comptes activés et demande le PIN seul. Le PIN ne sert que sur un poste activé : la liste vit dans un cookie chiffré, et sans lui le PIN ne permet rien depuis Internet.

**Règles** : 5 erreurs verrouillent le compte, comme pour le mot de passe. Le compte sort du poste si son mot de passe ou son PIN change, s'il est désactivé, ou par « Retirer de ce poste ». 8 comptes au plus par poste.

## 24/12/2026 : identifiant de connexion court

**Décision** : on se connecte avec son identifiant (`directrice`, `magasinier`, `caissiere`, `gerant`) ou son adresse e-mail complète. L'identifiant est la partie de l'adresse avant « @ » ; si deux comptes la partagent, seule l'adresse complète est acceptée. Les adresses ne changent pas en base.

## 24/12/2026 : écran d'inventaire

**Décision** : « Stocks › Inventaire ». Le magasinier compte le magasin général ou un rayon, à l'aveugle (ni stock théorique ni écart). La directrice voit les écarts, puis valide ou annule. La validation applique au stock actuel l'écart constaté au comptage (compté − théorique) : les ventes faites entre-temps restent. Un article laissé vide n'est pas compté. Un seul inventaire en attente par emplacement. L'auteur peut annuler le sien.

**Limite** : en ligne ou sur le central seulement, comme les autres écrans de stock ; un inventaire ne crée pas de lots datés.
