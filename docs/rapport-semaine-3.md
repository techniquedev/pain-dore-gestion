# Rapport : semaine 3, production et rendement (08/12/2026)

## Fait

1. **Enfourneur supprimé** : rôle, permissions et compte de démo. Le boulanger fait la pétrissée et la cuisson.
2. **Sorties vers les ateliers** : bon `BS-`, émis par le magasinier de site, confirmé ou refusé (motif) par l'atelier. Le stock bouge à la confirmation.
3. **Pétrissée** : matières consommées, baguettes façonnées par format, calcul EPS et rendement par sac, lot `LOT-`, mise au four.
4. **Cuisson** : le compte doit être juste (façonnées = conformes + rebuts), avec motif et photo pour chaque rebut. Les baguettes conformes entrent en stock et le lot se clôture.
5. **Pâtisserie, yaourts, glaces** : un lot par produit avec date limite, entrée en stock, comparaison à la recette.
6. **Contrôle de consommation** : commande `production:check-consumption`, planifiée chaque jour à 23 h 30.
7. **Alertes de la direction** : rendement bas, taux de rebut, écart avec la recette, écart de consommation.
8. **Seuils** : réglables par la direction, pour tous les sites ou par site (écran Production).
9. **Tableau de bord** : carte « Rendement boulangerie » et section « Production » réelles.
10. **Lots par date limite** : le lot le plus proche de sa date limite est proposé pour un bon de livraison ou une sortie ; l'utilisateur peut en choisir un autre.
11. **Alertes de péremption** : à J-2 et J-1 pour les lots en stock, dans la commande de 23 h 30. La direction les traite, le gérant lit celles de son site.

## URL des écrans

Recette : `https://paindore.onrender.com`, suivi du chemin.

| Écran | Chemin | Pour qui |
|---|---|---|
| Production | `/production` | direction, gérant (son site, lecture) |
| Réception des matières | `/production/materials` | boulanger, pâtissier |
| Nouvelle pétrissée | `/production/kneading` | boulanger |
| Cuisson | `/production/oven` | boulanger |
| Mes lots | `/production/my-batches` | boulanger |
| Suivi des rebuts | `/production/scraps` | boulanger |
| Historique et rendement | `/production/yields` | boulanger |
| Nouvelle production | `/production/run` | pâtissier |
| Mes lots et péremptions | `/production/expiries` | pâtissier |
| Stocks d'atelier | `/production/stock` | pâtissier |
| Sorties vers les ateliers | `/stocks/issues` | magasinier de site, direction |
| Alertes | `/alerts` | direction, gérant (péremptions de son site, lecture) |

## Comptes de démo (mot de passe : variable `DEMO_PASSWORD` du serveur)

| Compte | À essayer |
|---|---|
| `magasinier.site1@paindore.demo` (nouveau) | créer une sortie vers un atelier |
| `boulanger@paindore.demo` | confirmer le bon en attente, déclarer la cuisson du lot au four |
| `patissiere@paindore.demo` | voir le lot de yaourts et sa date limite |
| `gerant.site1@paindore.demo` (nouveau) | lire la production de SITE-01 |
| `directeur@paindore.demo` | lots, rendements, seuils, deux alertes de production |

`enfourneur@paindore.demo` ne peut plus se connecter.

## Écarts et limites

- **Render gratuit n'a pas de planificateur** : le contrôle de 23 h 30 n'y tourne pas. Il faut lancer la commande à la main, ou attendre le serveur définitif.
- **Photos** : perdues à chaque redéploiement ou redémarrage de Render.
- La production se saisit en ligne, sur le central, qui attribue les numéros. Un serveur de site ne peut pas encore le faire.
- La direction ne saisit pas de production (B.3) : elle lit, règle les seuils et traite les alertes.
- « Mes lots », rebuts et rendements montrent les lots que la personne a pétris, cuits ou fabriqués. « Cuisson » montre ceux de tout le site.
- Lots suivis : ceux qui ont une date limite, issus de la production ou d'une réception de bon. Le pain et les entrées manuelles (achats) n'en ont pas : ni proposition, ni alerte.
- Aucune vérification visuelle, comme demandé : les écrans sont typés et compilés, leurs données sont testées, mais personne ne les a encore regardés.

## Points à décider

1. **Écart sorti / consommé** : 0 % par défaut, donc une matière sortie mais gardée pour le lendemain ouvre une alerte. Quelle tolérance ?
2. **Durées de conservation** : boulangerie et viennoiserie 2 jours, pâtisserie 3, yaourts 21, glaces 180. Ce sont des valeurs de démo, à confirmer par la cliente.
3. **Sacs de farine** : le rendement compte en sacs de 50 kg (deux sacs de 25 kg valent un sac). D'accord ?
4. **Rôle Achats** : à garder ou à retirer ? La direction a déjà tous ses droits.
