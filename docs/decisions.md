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
