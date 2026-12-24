# Serveur de production : PlanetHoster N0C

> **État au 24/12/2026 : en ligne avec les données de démonstration**, sur le compte N0C `utktmuez` (serveur
> `node173-eu.n0c.com`). Avant l'installation chez la cliente : `demo:purge`, puis `user:create-admin` (voir en bas).
> L'ancien compte (`ahodxant`, `node17-eu`, `paindore.aho-dev.com`) est abandonné : domaine inexistant, PHP 7.3.

Aucun secret dans ce document : mots de passe et clés sont dans le gestionnaire de mots de passe de l'équipe et dans
`~/pain-dore/.env` (droits 600) sur le serveur.

## Adresse et accès

- Adresse : https://paindore.horygin.com. La racine du sous-domaine, `~/paindore`, est un lien vers
  `~/pain-dore/public` : seul `public/` est servi, le code et le `.env` restent hors du web.
- SSH : `ssh -p 5022 -i ~/.ssh/n0c-pain-dore utktmuez@node173-eu.n0c.com` (clé ajoutée et autorisée dans N0C).
- Base : PostgreSQL 16, base `utktmuez_boulangerie`, utilisateur `utktmuez_paindore`, **hôte `localhost`, port 5432**.
  L'utilisateur ne peut pas créer de base : toute base (test de restauration…) se crée dans le panneau N0C.
- Compte partagé avec d'autres sites : ne rien modifier hors de `~/pain-dore`, `~/paindore`, `~/pain-dore-backup.sh`,
  `~/backups/pain-dore`, de la base `utktmuez_boulangerie` et des lignes cron Pain Doré.
- `.env` de production : `APP_ENV=production`, `APP_DEBUG=false`, `APP_ROLE=central`, `SESSION_LIFETIME=480`
  (session de 8 h), `SESSION_SECURE_COOKIE=true`, `LOG_LEVEL=warning`.

## PHP 8.4

Le compte est en PHP 8.4 (sélecteur N0C), pour le web comme pour la ligne de commande, avec `pdo_pgsql`, `bcmath`,
`intl` et `pcntl`. Les scripts appellent tout de même PHP 8.4 par son chemin, pour ne pas dépendre du sélecteur.
Ne pas définir `PHP_INI_SCAN_DIR` (utile sur l'ancien compte) : les extensions seraient chargées deux fois.

```bash
/opt/alt/php84/usr/bin/php artisan …
```

Composer : `~/pain-dore/composer.phar` (ignoré par git), lancé avec ce même PHP.

## Code

Dépôt public cloné en HTTPS dans `~/pain-dore`. Composer : `~/pain-dore/composer.phar` (ignoré par git).

## Mise à jour

```bash
cd ~/pain-dore && ./deploy.sh
```

`deploy.sh` : sauvegarde (`~/pain-dore-backup.sh`, la mise à jour est annulée s'il manque), maintenance (`artisan down`),
`git pull`, `composer install --no-dev`, `migrate --force`, caches, contrôles `inventory:verify` et `sales:verify`,
puis `artisan up`. En cas d'échec, le site reste en maintenance : vérifier, restaurer la sauvegarde si besoin, puis `artisan up`. **Les assets ne sont jamais compilés
sur le serveur** : depuis un poste, `npm run build`, puis envoyer `public/build`, `public/sw.js`,
`public/workbox-*.js` et `public/manifest.webmanifest` par `scp` (la commande est rappelée à la fin de `deploy.sh`).
Pas de script de remise à zéro en production.

## Sauvegardes et restauration

- Script : `scripts/n0c/pain-dore-backup.sh`, copié dans `~/pain-dore-backup.sh` (chmod 700). `pg_dump` compressé
  dans `~/backups/pain-dore`, conservé 14 jours. Identifiants lus dans `~/pain-dore/.env` : rien à recopier.
- Lignes cron à ajouter dans N0C (Avancé → Tâches cron) :

```
* * * * * cd ~/pain-dore && /opt/alt/php84/usr/bin/php artisan schedule:run >> /dev/null 2>&1
0 2 * * * ~/pain-dore-backup.sh >> ~/backups/pain-dore/backup.log 2>&1
```

- Restauration (base vidée au préalable par `demo:purge` ou par N0C) :

```bash
gunzip -c ~/backups/pain-dore/paindore-AAAAMMJJ-HHMMSS.sql.gz | PGPASSWORD='<mot de passe>' psql -h localhost -U utktmuez_paindore utktmuez_boulangerie
```

- **Essai de restauration** (fait en local le 23/12/2026 sur la démo, 64 tables, 1 610 lignes) : sauvegarde avec les
  options du script, restauration dans une base vierge, comparaison table par table (identiques), puis
  `inventory:verify` et `sales:verify` sur la base restaurée. À refaire sur N0C avant la mise en service, dans une
  base de test, et chronométrer.
- Les sauvegardes restent sur le serveur : **prévoir une copie hors du serveur** (autre machine ou stockage externe).

## Contrôles de cohérence

Chaque nuit, sur le central comme sur les sites : `inventory:verify` (02:30 ; stock = journal, lots ≤ stock) et
`sales:verify` (02:40 ; tickets, sessions, remises et versements = leur détail). Lecture seule. Un écart écrit une
ligne `CRITICAL` dans `laravel.log` et rend le code 1. Les contrôles d'une même ligne sont des contraintes CHECK.

## Journaux

`~/pain-dore/storage/logs/laravel.log` (niveau `warning`). Sauvegardes : `~/backups/pain-dore/backup.log`.

## Données de démonstration

Le DemoSeeder n'est chargé que pour la démonstration client.

**AVANT d'importer les vraies données du client, lancer `php artisan demo:purge` (avec le PHP 8.4 ci-dessus) : la
commande demande une confirmation puis le nom de la base, et vide TOUTES les données (`migrate:fresh` sans seeder).
Faire une sauvegarde juste avant. Créer ensuite le premier compte avec `php artisan user:create-admin`.**
