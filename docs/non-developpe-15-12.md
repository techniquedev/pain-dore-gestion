# Retours du 15/12 : dans le déroulé, mais pas développé

Relevé du 17/12/2026, en comparant le PDF `Deroule-test_retours-15-12.pdf` au code et aux données de démo. Le déroulé corrigé ([deroule-test-retours-15-12.md](deroule-test-retours-15-12.md)) contourne chacun de ces points.

| Étape | Ce que dit le PDF | Ce qui manque |
|---|---|---|
| 4, 16 | « Ouvrez l'alerte » | Il n'y a pas de fiche d'alerte à ouvrir. Tout est sur la ligne de la liste : détail, statut, boutons, et un lien vers le bon ou le lot. |
| 19 | Déclarer Yaourt = 40 et Glace = 10 dans une même production | Une production ne porte que sur une catégorie. Le serveur refuse les deux ensemble ; il faut deux saisies. |
| 19 | Utiliser « les matières proposées » | Le producteur laitier voit les noms des matières et le stock de l'atelier, mais aucune quantité proposée. Les glaces n'ont pas de fiche technique dans la démo : l'écran liste alors les matières en stock dans l'atelier. |
| 19 | Lait = 10 L | Pas de lait liquide dans le catalogue de démo, seulement « Lait en poudre », en kg. Il manque une donnée, pas une fonction : la direction ou le magasinier général peut créer la fiche. |
| 19, 20 | Livrer yaourts et glaces à SITE-02, puis confirmer « l'arrivée » | Pas d'envoi groupé de plusieurs lots : chaque lot part dans son propre envoi, et le gérant confirme chaque envoi séparément. |

Toutes les autres étapes du PDF correspondent à une fonction existante. Leurs erreurs portaient sur les noms, les quantités ou l'ordre ; elles sont corrigées dans le déroulé.
