# Reprise du chantier PWA (branche `wip/pwa`)

Arrêt le 01/12/2026 en cours de travail. Rien n'est fusionné dans `main`.
Le code est complet fichier par fichier, mais **aucune vérification n'a encore été lancée** sur
l'ensemble : ni `npm run build`, ni `npm run test:js`, ni Pest, ni PHPStan, ni Pint, ni Lighthouse.
Seuls ont été vérifiés : `npm run types` (il restait une erreur, corrigée ensuite mais pas revérifiée),
`prettier --check` (vert) et `npm run lint` (3 erreurs `Buffer` dans `scripts/pwa-icons.mjs`, corrigées
par un import mais pas revérifiées).

## Choix déjà faits (à garder ou à rediscuter)

- **generateSW + script importé** : Workbox (vite-plugin-pwa 2.0, `generateSW`, `registerType: 'prompt'`)
  précache le shell. Les pages et réponses Inertia sont gérées par `public/sw-data.js`, écrit à la main et
  importé par `workbox.importScripts`, parce que generateSW ne permet pas de choisir le nom du cache
  au moment de la requête (exigence « caches nommés par utilisateur »). À noter comme écart dans le rapport.
- **Le service worker est écrit à la racine de `public/`** (`outDir: 'public'`, `buildBase: '/'`, portée `/`) ;
  fichiers générés ignorés par git (`/public/sw.js`, `/public/workbox-*.js`, `/public/manifest.webmanifest`).
- **Identité de l'utilisateur** : le middleware `TagOfflineUser` ajoute l'en-tête `X-PD-User` à chaque
  réponse authentifiée. Le SW range les pages dans `pd-pages-<id>` (dernier HTML complet, le « shell »)
  et `pd-inertia-<id>` (objets page Inertia, clé = `page.url`), garde l'utilisateur courant dans `pd-meta`.
  Si l'id change : caches de l'autre utilisateur supprimés. Réponse 200 sans en-tête (page de connexion) :
  toutes les données supprimées.
- **Hors ligne** : une navigation vers une page vue seulement par Inertia est reconstruite (shell + page
  injectée dans `data-page`). Une page jamais vue → `/offline.html` (statique, précachée). Une visite Inertia
  sans cache → réponse 409 `X-Inertia-Location: /offline.html?from=…`. La date des données arrive dans
  `props.offline_cached_at`.
- **Pas de route Laravel `/offline`** : page statique `public/offline.html` (routes inchangées).
- **Changer d'utilisateur hors connexion** : caches purgés tout de suite, drapeau `pd.pendingLogout` en
  localStorage, la session serveur est fermée au retour du réseau (`completePendingLogout`, appelé avant le
  rendu dans `app.tsx` et au retour en ligne dans `AppLayout`).
- **Cibles tactiles** : variante Tailwind maison `touch:` (`@custom-variant touch (@media (pointer: coarse))`
  dans `app.css`, Tailwind 4.0.8 n'a pas `pointer-coarse`), appliquée à Button, Input, Select, NativeSelect,
  SegmentedControl, liens du menu.

## État par partie du prompt

### 1. Installation — fait, non vérifié
- Fait : `vite.config.js` (VitePWA), `resources/pwa/manifest.js` (manifeste exact du prompt), logo
  `resources/pwa/logo.svg` (épi orange sur #122238), script `npm run pwa:icons` (`scripts/pwa-icons.mjs`,
  sharp) → `public/pwa-192x192.png`, `pwa-512x512.png`, `maskable-icon-512x512.png`,
  `apple-touch-icon-180x180.png`, `favicon.svg`, `favicon.ico` ; `<head>` de `resources/views/app.blade.php`
  (manifeste, theme-color, icônes, méta Apple) ; menu utilisateur (clic sur le nom, `top-bar.tsx`) avec
  « Installer l'application » (`resources/js/pwa/install.ts`) et aide iPhone (dialogue).
- Reste : vérifier que le build produit `public/sw.js` + `public/manifest.webmanifest` ; vérifier le type MIME
  du manifeste sous `php artisan serve` ; ajouter dans `public/.htaccess` `AddType application/manifest+json
  .webmanifest` et `Cache-Control: no-cache` pour `sw.js` et `sw-data.js`.

### 2. Hors connexion, lecture seule — fait, non vérifié
- Fait : `public/sw-data.js`, `public/offline.html`, `app/Http/Middleware/TagOfflineUser.php` (+ `bootstrap/app.php`),
  `resources/js/pwa/online-status.ts` (`useOnline`, ping HEAD `/up` toutes les 30 s),
  `resources/js/components/app/connection.tsx` (indicateur « En ligne »/« Hors ligne » + bandeau
  « Hors connexion — données du …, consultation uniquement »), `resources/js/shared/online-only.tsx`
  (`OnlineOnly` pour les boutons/liens, `OnlineFieldset` pour les formulaires, infobulle
  « Indisponible hors connexion »), appliqués à tous les écrans : accueil, stocks (index, mouvements,
  dialogue de mouvement, minimum), produits (index, fiche, prix, coût), recettes (fiche, formulaire), sites
  et emplacements, comptes (liste, création), paramètres (profil, mot de passe), pages de connexion.
- Reste : relire le diff de chaque écran (les enveloppes ont été posées par script, puis prettier) ;
  test manuel dans Chrome (DevTools > Network > Offline) ; vérifier qu'aucun bouton d'écriture n'a été oublié
  (`grep -n "router.post\|post(\|put(\|patch(" resources/js`).

### 3. Sécurité tablette partagée — fait, non vérifié
- Fait : `resources/js/pwa/offline-data.ts` (`purgeOfflineData`, `purgeOtherUsers`, délai max 2 s),
  `resources/js/pwa/session.ts` (`switchUser` : purge AVANT `router.post(logout)` ; `forgetOtherUsers`),
  bouton « Changer d'utilisateur » de `top-bar.tsx` ; purge par le SW (en-tête X-PD-User / page invité),
  durée de vie 24 h (en-tête `X-PD-Cached-At`, balayage à l'activation).
- Reste : test manuel A → déconnexion → B, puis hors ligne avec B (Application > Cache Storage).

### 4. Mise à jour — fait, non vérifié
- Fait : `resources/js/components/app/pwa-update-prompt.tsx` (`useRegisterSW`, bandeau « Une nouvelle version
  est disponible » + « Mettre à jour », vérification toutes les heures), monté dans `app.tsx`.
- Reste : test manuel (build, recharger, rebuild, voir le bandeau).

### 5. Ergonomie mobile et tablette — commencé
- Fait : cibles 44 px sur écran tactile (composants de base), marges du `<main>` réduites sur téléphone,
  barre du haut compacte (heure masquée sous 1280 px, « Synchronisé » sous 768 px). Les tableaux
  (`DataTable`) défilaient déjà horizontalement. Saisies numériques : `inputMode="decimal"` déjà présent
  sur les quantités.
- Reste : `DialogContent` (`resources/js/components/ui/dialog.tsx`) : ajouter
  `w-[calc(100%-1.5rem)] max-h-[calc(100svh-2rem)] overflow-y-auto` (dialogue de mouvement trop haut sur
  téléphone) ; passer chaque écran en 360, 768 et 1024 px (DevTools, mode appareil) ; cases à cocher
  (`size-4`) : rendre la ligne entière de 44 px ; décider cartes ou défilement pour les tableaux sur téléphone.

### 6. Démonstration sur téléphone (03/12) — à faire
- `docs/demo-pwa.md` : `winget install --id Cloudflare.cloudflared`, `npm run build`, `php artisan serve`,
  `cloudflared tunnel --url http://localhost:8000`, ouvrir l'URL https://….trycloudflare.com sur le téléphone.
- Réglages Laravel : `bootstrap/app.php` → `$middleware->trustProxies(at: '*', headers: X-Forwarded-*)`
  (seulement si `TRUSTED_PROXIES` est défini, pour ne pas changer le localhost) ; `APP_URL` de l'URL du
  tunnel pendant la démo ; `SESSION_SECURE_COOKIE=true` pendant la démo seulement (laisser vide en local).
  Vérifier que Ziggy (`@routes`) génère bien des URL en https derrière le tunnel.
- `ARCHITECTURE.md` : il n'y a pas de section « PWA mobile » ni « À vérifier » au sens du prompt (seulement
  « À vérifier sur le compte PlanetHoster ») : créer la section « PWA mobile » et ajouter le point
  « http://pain-dore.local ne permet pas le service worker : certificat local (autorité interne installée
  sur les tablettes) avant l'installation en boutique ».

### 7. Qualité — à faire
- Tests JS écrits mais **jamais lancés** : `tests/js/sw-data.test.mjs` (12 tests du SW),
  `tests/js/offline-data.test.mjs` (purge), `tests/js/pwa-manifest.test.mjs` (manifeste, icônes, Blade,
  page hors ligne), `tests/js/support/fake-caches.mjs`. Attention : `npm run test:js` utilise le motif
  `tests/js/*.test.mjs`, le dossier `support/` n'est pas exécuté (voulu).
- Tests Pest à écrire : `tests/Feature/PwaTest.php` : en-tête `X-PD-User` présent si connecté, absent sur
  `/login` ; après build, `public/manifest.webmanifest` valide et `public/sw.js` contenant `sw-data.js` et
  `offline.html` (échec si `CI` est défini, sinon test ignoré quand le build manque) ; liste des routes
  inchangée (48 routes, aucune nouvelle).
- Puis : pest (seulement les fichiers liés), phpstan, pint --test, lint, types, test:js, build ; Lighthouse
  en localhost (build + `php artisan serve`, sans fichier `public/hot`) ; `docs/rapport-pwa.md` ;
  commits par lot sur une branche propre, push, attendre le résultat de la CI.

## Prochaine action exacte à la reprise

```bash
git checkout wip/pwa
npm ci
npm run types && npm run lint && npm run test:js
```

Corriger ce qui échoue (les tests du SW n'ont jamais tourné), puis `npm run build` et vérifier que
`public/sw.js` et `public/manifest.webmanifest` existent. Ensuite : partie 5 (dialogue), Pest, partie 6,
Lighthouse, rapport.
