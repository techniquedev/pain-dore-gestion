# Serveur de production : PlanetHoster N0C

> **État au 03/12/2026 : déploiement suspendu.** Deux blocages : `paindore.aho-dev.com` n'a pas d'enregistrement
> DNS, et le web du compte est en PHP 7.3 (N0C ne permet pas de choisir PHP par domaine ; aucun `.htaccess` testé
> n'a forcé PHP 8.4). La recette tourne sur Render en attendant : docs/deploiement-render.md.
> Fait sur le serveur : clé SSH du poste, clé de déploiement GitHub dans `~/pain-dore/.deploy/`. Rien d'autre.

Aucun secret dans ce document : mots de passe et clés sont dans le gestionnaire de mots de passe de l'équipe et dans
`~/pain-dore/.env` (droits 600) sur le serveur.

## Adresse et accès

- Adresse : https://paindore.aho-dev.com (racine du document : `~/pain-dore/public`, HTTPS par N0C).
- SSH : `ssh -p 5022 -i ~/.ssh/n0c-pain-dore ahodxant@node17-eu.n0c.com` (clé ajoutée dans `~/.ssh/authorized_keys`).
- Base : PostgreSQL 16, base `ahodxant_paindore`, utilisateur `ahodxant_paindore_app`, **hôte `localhost`, port 5432**
  (`node17-eu.n0c.com:5432` refuse la connexion ; 5022 est le port SSH).
- Compte partagé : ne rien modifier hors de `~/pain-dore`, de la base `ahodxant_paindore` et des lignes cron Pain Doré.

## PHP 8.4 sur un compte resté en 7.3

La commande `php` du compte est en 7.3. Toujours appeler PHP 8.4 par son chemin, avec les extensions cochées dans
le sélecteur N0C :

```bash
export PHP_INI_SCAN_DIR=/opt/alt/php84/link/conf:/etc/cl.php.d/alt-php84
/opt/alt/php84/usr/bin/php artisan …
```

Composer : `~/pain-dore/composer.phar` (ignoré par git), lancé avec ce même PHP.

## Code

Dépôt cloné dans `~/pain-dore` avec la clé de déploiement en lecture seule `~/pain-dore/.deploy/github`
(dossier 700, clé 600, ignoré par git, hors de `public/` donc jamais servi).

## Mise à jour

```bash
cd ~/pain-dore && ./deploy.sh
```

`deploy.sh` : `git pull`, `composer install --no-dev`, `migrate --force`, caches. **Les assets ne sont jamais compilés
sur le serveur** : depuis un poste, `npm run build`, puis envoyer `public/build`, `public/sw.js`,
`public/workbox-*.js` et `public/manifest.webmanifest` par `scp` (la commande est rappelée à la fin de `deploy.sh`).
Pas de script de remise à zéro en production.

## Sauvegardes et restauration

- Script : `scripts/n0c/pain-dore-backup.sh`, copié dans `~/pain-dore-backup.sh` (chmod 700). `pg_dump` compressé
  dans `~/backups/pain-dore`, conservé 14 jours. Mot de passe dans `~/pain-dore/.pgpass` (600) :
  `localhost:5432:ahodxant_paindore:ahodxant_paindore_app:<mot de passe>`.
- Lignes cron à ajouter dans N0C (Avancé → Tâches cron) :

```
* * * * * cd ~/pain-dore && PHP_INI_SCAN_DIR=/opt/alt/php84/link/conf:/etc/cl.php.d/alt-php84 /opt/alt/php84/usr/bin/php artisan schedule:run >> /dev/null 2>&1
0 2 * * * ~/pain-dore-backup.sh >> ~/backups/pain-dore/backup.log 2>&1
```

- Restauration (base vidée au préalable par `demo:purge` ou par N0C) :

```bash
gunzip -c ~/backups/pain-dore/paindore-AAAAMMJJ-HHMMSS.sql.gz | PGPASSFILE=~/pain-dore/.pgpass psql -h localhost -U ahodxant_paindore_app ahodxant_paindore
```

## Journaux

`~/pain-dore/storage/logs/laravel.log` (niveau `warning`). Sauvegardes : `~/backups/pain-dore/backup.log`.

## Données de démonstration

Le DemoSeeder n'est chargé que pour la démonstration client.

**AVANT d'importer les vraies données du client, lancer `php artisan demo:purge` (avec le PHP 8.4 ci-dessus) : la
commande demande une confirmation puis le nom de la base, et vide TOUTES les données (`migrate:fresh` sans seeder).
Faire une sauvegarde juste avant. Créer ensuite le premier compte avec `php artisan user:create-admin`.**
