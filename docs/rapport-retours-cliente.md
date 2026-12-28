# Rapport : retours de la cliente du 03/12 (07/12/2026)

## Fait

1. **Codes automatiques** : plus aucun champ « code » à saisir, sur aucun formulaire.
2. **Rôles** : contrôleur supprimé (rôle et compte de démo), agent commercial ajouté.
3. **Produits** : « + Produit fini » et « + Matière première ». Le magasinier central crée et modifie sans voir de prix.
4. **Stock des produits finis** : deux onglets dans Magasin & stocks ; « Nouveau mouvement » accepte les deux types.
5. **Bon de livraison** : création, envoi, réception à l'aveugle, page imprimable pour le livreur.
6. **Alertes** : écran dédié, carte et section du tableau de bord réelles.
7. **Confidentialité** : appliquée côté serveur, un test par règle.
8. **Évolution mensuelle** : courbe et tableau par mois, 12 derniers mois.
9. **Démo** : nouveaux codes, deux agents, un bon en cours vers SITE-02, un bon reçu à SITE-03 avec un écart et son alerte.

## URL des écrans

Recette : `https://paindore.onrender.com`, suivi du chemin.

| Écran | Chemin | Pour qui |
|---|---|---|
| Produits & tarifs | `/admin/products` | direction, gérant (lecture), magasinier central (sans prix) |
| Magasin & stocks | `/stocks`, `/stocks?tab=finished` | tous les rôles du stock |
| Mouvements | `/stocks/movements` | tous les rôles du stock |
| Bons de livraison | `/stocks/deliveries` | direction, magasinier central, agent commercial |
| Bon du livreur | `/stocks/deliveries/<id>/print` | les mêmes, une fois le bon envoyé |
| Évolution | `/stocks/evolution` | tous les rôles du stock |
| Alertes | `/alerts` | direction |

## Comptes de démo (mot de passe : variable `DEMO_PASSWORD` du serveur)

| Compte | Rôle dans le parcours |
|---|---|
| `directeur@paindore.demo` | crée le bon, voit les montants, les écarts et les alertes |
| `magasinier.central@paindore.demo` | valide l'envoi, crée des produits |
| `agent.site2@paindore.demo` | réceptionne le bon en cours vers SITE-02 |
| `agent.site3@paindore.demo` | a réceptionné le bon avec écart |

Les autres comptes ne changent pas. `controleur@paindore.demo` ne peut plus se connecter.

## Écarts et limites

- **Gérant, achats et magasiniers ne voient plus aucun montant**, y compris le coût des recettes : application stricte de la règle « direction seulement ».
- Un emplacement ne peut plus changer de site (son code contient celui du site).
- Les abîmés entrent en stock puis sortent aussitôt en « Perte à réception » : deux mouvements, stock final juste.
- **Photos** : Render gratuit n'a pas de disque persistant, elles y sont perdues à chaque redéploiement ou redémarrage.
- La démo n'a qu'un mois de mouvements : la courbe d'Évolution n'y montre qu'un point.
- Aucune vérification visuelle, comme demandé : les écrans sont typés et compilés, et leurs données sont testées, mais personne ne les a encore regardés.

## Points à décider

> Tranchés le 07/12/2026 : voir « réponses aux points à décider » dans docs/decisions.md.

1. **Déduction possible** : les niveaux de stock et l'Évolution restent visibles en quantités. En comparant avant et après une réception, les achats (tous les sites) ou le gérant (son site) peuvent retrouver la quantité reçue. Faut-il leur restreindre ces écrans ?
2. **Plusieurs agents par site** : un agent ne voit pas les quantités reçues saisies par son collègue. À garder ?
3. **Erreur sur un bon** : il n'existe ni modification ni annulation. Qui doit pouvoir annuler, et jusqu'à quelle étape ?
4. **Valeurs de l'Évolution** : calculées au coût actuel pour tous les mois. Faut-il le coût de l'époque ?
5. **Évolution sur tous les sites** : une livraison compte en sortie au départ et en entrée à l'arrivée. Faut-il neutraliser ces transferts ?
