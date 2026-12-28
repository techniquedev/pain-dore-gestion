# Rapport : semaine 4, caisse et ventes en boutique (08/12/2026)

## Fait

1. **Module Sales** : écritures par quatre Actions (ouvrir, vendre, annuler, clôturer). Prix du Catalog et stock d'Inventory par des contrats Shared.
2. **Session de caisse** : ouverture avec fond, clôture à l'aveugle avec comptage par coupure. L'écart va à la direction, avec une alerte. La caissière ne voit que le total qu'elle a compté.
3. **Vente** : grille de produits, recherche, filtre par catégorie, panier. Espèces avec monnaie à rendre, ou Mobile Money (MTN, Moov, Celtiis) avec référence obligatoire.
4. **Ticket** : numéro `TK-` automatique, jamais réutilisé. Impression par le navigateur en 80 mm.
5. **Stock** : le point de vente baisse à chaque vente. Vente refusée sans stock, date limite la plus proche d'abord, lots périmés refusés.
6. **Annulation** : direction ou gérant du site, avec motif. Les articles reviennent dans leurs lots.
7. **Agent commercial** : même écran et mêmes règles, sur son site.
8. **Tableau de bord** : chiffre d'affaires du jour et de la période, tickets et annulations, par site.
9. **Démo sur SITE-01** : une caisse ouverte (fond de 20 000 FCFA) et quatre ventes, dont une en Mobile Money et une annulée.

Les tests vérifient que le stock ne passe jamais sous zéro, y compris quand 10 caisses vendent en même temps les 6 dernières pièces.

## Compléments

1. **Mise en rayon** : du stock de produits finis au stock de vente du même site. Les lots suivent, date limite la plus proche d'abord, lots périmés refusés.
2. **Remise des recettes** (US-30) : la personne qui a compté remet les espèces, moins le fond laissé dans le tiroir. Le gérant ou la direction saisit ce qu'il reçoit, sans voir le montant remis. Tout écart ouvre une alerte à la direction.
3. **Caisse oubliée** : le gérant du site ou la direction clôture la caisse d'un vendeur, avec son comptage et un motif.
4. **Rapport de clôture** en 80 mm : ventes, espèces, Mobile Money par opérateur, comptage par coupure. L'attendu et l'écart ne s'impriment que pour la direction.
5. **Tolérance d'écart de caisse** : réglée par la direction avec les seuils de production, pour tous les sites ou par site. 0 FCFA par défaut.

## URL des écrans

Recette : `https://paindore.onrender.com`, suivi du chemin. Ces écrans y seront après le push.

| Écran | Chemin | Pour qui |
|---|---|---|
| Caisse | `/shop/register` | boutiquier, caissière, agent commercial |
| Tickets | `/shop/sales` | vendeurs (les leurs), gérant (son site), direction |
| Ticket à imprimer | `/shop/sales/{id}`, depuis la caisse ou la liste | idem |
| Sessions de caisse | `/shop/sessions` | vendeurs (leurs comptages), gérant (caisses de son site, sans montants comptés), direction (écarts) |
| Rapport de clôture | `/shop/sessions/{id}/report`, depuis les sessions | personne qui a compté, direction |
| Remise des recettes | `/shop/handovers` | vendeurs, gérant, direction |
| Mise en rayon | `/stocks/shelf` | magasinier de site, gérant, direction |
| Tolérance d'écart | `/production`, « Seuils de contrôle » | direction |
| Tableau de bord | `/overview` | direction |
| Alertes | `/alerts` | direction (écarts de caisse et de remise) |

## Comptes de démo (mot de passe : variable `DEMO_PASSWORD` du serveur)

| Compte | À essayer |
|---|---|
| `caissiere.site1@paindore.demo` (nouveau) | vendre, imprimer un ticket, clôturer la caisse, imprimer le rapport, remettre la recette |
| `magasinier.site1@paindore.demo` | mettre en rayon sur SITE-01 |
| `gerant.site1@paindore.demo` | annuler un ticket de SITE-01, clôturer la caisse de la caissière, confirmer une remise |
| `directeur@paindore.demo` | chiffre d'affaires, écarts et alertes, tolérance d'écart |
| `agent.site2@paindore.demo` | réceptionner le bon en cours, puis vendre sur SITE-02 |
| `boutiquier@paindore.demo`, `caissiere@paindore.demo` | ouvrir une caisse sur SITE-02, après la réception du bon |

## Écarts et limites

- **Pas de vente hors connexion** : le central attribue les numéros. Une coupure d'Internet arrête la caisse.
- **Remise des recettes** : le dépôt en banque avec photo du reçu (US-30, critère 2) n'est pas fait, car il n'était pas demandé.
- **Remise** : une fois enregistrée, ni le montant remis ni le montant reçu ne se corrigent. Un écart se traite par l'alerte.
- **Anciennes caisses** : celles clôturées avant cette version apparaissent « à remettre » chez la personne qui les tenait.
- Aucune vérification visuelle, comme demandé. Le ticket et le rapport n'ont pas été essayés sur une vraie imprimante de 80 mm.

## Points à décider

1. **Annulation après clôture** : refusée aujourd'hui. Faut-il la permettre à la direction, et de quelle caisse sort le remboursement ?
2. **Rapport de la caissière** : il montre ses ventes en espèces, comme demandé. Après la clôture, elle peut donc calculer son écart (compté − fond − espèces). D'accord, ou faut-il réserver le rapport à la direction ?
3. **Tolérance d'écart** : 0 FCFA tant que la direction ne la règle pas. Quel montant ?
4. **Caisse par personne ou par poste** : deux vendeurs peuvent-ils partager un tiroir ?
5. **Gérant** : d'accord pour qu'il voie les montants des tickets de son site ?
6. **Agent commercial** : prix détail pour lui aussi, ou prix gros ?
7. **Dépôt en banque** (US-30) : à faire, et qui dépose ?
8. **Lot périmé bloqué** : toujours à confirmer par la cliente, et appliqué aussi en caisse.
