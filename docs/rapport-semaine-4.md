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

## URL des écrans

Recette : `https://paindore.onrender.com`, suivi du chemin. Ces écrans y seront après le push.

| Écran | Chemin | Pour qui |
|---|---|---|
| Caisse | `/shop/register` | boutiquier, caissière, agent commercial |
| Tickets | `/shop/sales` | vendeurs (les leurs), gérant (son site), direction |
| Ticket à imprimer | `/shop/sales/{id}`, depuis la caisse ou la liste | idem |
| Sessions de caisse | `/shop/sessions` | vendeurs (leurs comptages), direction (écarts) |
| Tableau de bord | `/overview` | direction |
| Alertes | `/alerts` | direction (écarts de caisse) |

## Comptes de démo (mot de passe `Demo@2026`)

| Compte | À essayer |
|---|---|
| `caissiere.site1@paindore.demo` (nouveau) | vendre, imprimer un ticket, clôturer la caisse |
| `gerant.site1@paindore.demo` | annuler un ticket de SITE-01 |
| `directeur@paindore.demo` | chiffre d'affaires, écart et alerte après la clôture |
| `agent.site2@paindore.demo` | réceptionner le bon en cours, puis vendre sur SITE-02 |
| `boutiquier@paindore.demo`, `caissiere@paindore.demo` | ouvrir une caisse sur SITE-02, après la réception du bon |

## Écarts et limites

- **Pas de vente hors connexion** : le central attribue les numéros. Une coupure d'Internet arrête la caisse.
- **Mise en rayon sur SITE-01** : aucun écran ne déplace un produit du stock de produits finis vers le stock de vente en gardant son lot. Une sortie puis une entrée manuelles marchent, mais le lot est perdu. La démo le fait par programme.
- **Caisse oubliée** : seule la personne qui l'a ouverte peut la clôturer.
- **Tolérance d'écart** : dans la configuration, sans écran de réglage (US-16).
- **Rapport de clôture** : les chiffres sont archivés et visibles dans « Sessions de caisse », sans document « Z » à imprimer. Le détail par coupure est enregistré, mais pas affiché.
- **Remise des recettes** (US-30) : pas faite, car elle n'était pas dans la demande. La maquette la prévoit en S4.
- Aucune vérification visuelle, comme demandé. Le ticket n'a pas été essayé sur une vraie imprimante de 80 mm.

## Points à décider

1. **Annulation après clôture** : refusée aujourd'hui. Faut-il la permettre à la direction, et de quelle caisse sort le remboursement ?
2. **Total de la caissière** : elle ne voit que son comptage. Doit-elle aussi voir le total de ses ventes, au risque de connaître l'attendu ?
3. **Tolérance d'écart** : 0 FCFA, donc tout écart ouvre une alerte. Quel montant ?
4. **Caisse par personne ou par poste** : deux vendeurs peuvent-ils partager un tiroir ?
5. **Gérant** : d'accord pour qu'il voie les montants des tickets de son site ?
6. **Agent commercial** : prix détail pour lui aussi, ou prix gros ?
7. **Remise des recettes** : à faire maintenant ou avec la semaine 5 ?
8. **Lot périmé bloqué** : toujours à confirmer par la cliente, et appliqué aussi en caisse.
