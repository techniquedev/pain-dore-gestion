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
