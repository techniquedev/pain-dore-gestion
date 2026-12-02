# Rapport : PWA mobile (installation, consultation hors connexion en lecture seule)

Références : cahier des charges (§4 supports mobiles, US-01, US-12 crit. 3, ENF-01, ENF-02, ENF-03, ENF-05),
docs/architecture-technique-v1.pdf (section « PWA mobile »), résumé dans ARCHITECTURE.md (section « PWA mobile »).

## Ce qui est fait

### 1. Installation
- `vite-plugin-pwa` 2.0 (Workbox 7), stratégie `generateSW`, enregistrement en mode « prompt ».
- Manifeste (`resources/pwa/manifest.js`) : « Le Pain Doré — Gestion » / « Pain Doré », `lang fr`,
  `standalone`, `start_url /dashboard`, `scope /`, `theme_color #122238`, `background_color #FFFFFF`,
  `orientation any`. Il est écrit dans `public/manifest.webmanifest` au build.
- Logo original : épi de blé orange #F28A2E sur #122238 (`resources/pwa/logo.svg`). `npm run pwa:icons`
  produit les icônes 192, 512, maskable 512, Apple 180, `favicon.svg` et `favicon.ico` (commitées dans `public/`).
- `<head>` : manifeste, `theme-color`, favicons, `apple-touch-icon`, méta Apple.
- Menu utilisateur (clic sur le nom, en haut) : « Installer l'application » quand le navigateur émet
  `beforeinstallprompt` ; sur iPhone/iPad, « Installer sur iPhone / iPad » ouvre l'aide Partager › Sur l'écran d'accueil.

### 2. Hors connexion, lecture seule
- Précache Workbox : JS, CSS, polices (sous-ensembles latin et latin-ext), icônes, `public/offline.html` (60 fichiers, 972 Kio).
- Pages et réponses Inertia : `public/sw-data.js`, importé par le service worker. Réseau d'abord avec un délai de
  3 s (ENF-03), repli sur la dernière version mise en cache. Jamais de cache pour POST/PUT/PATCH/DELETE (non
  interceptés), connexion et mots de passe, réponses autres que 200 (401, 403, 419, erreurs), rechargements partiels.
  Une page vue seulement par navigation Inertia s'ouvre aussi hors connexion après un rechargement : le HTML est
  reconstruit à partir du dernier HTML complet. Une page jamais vue affiche `/offline.html` (« Réessayer » ramène
  à la page demandée).
- Indicateur réel dans la barre du haut : « En ligne » (vert) / « Hors ligne » (orange), calculé à partir de
  `navigator.onLine` et d'une requête HEAD sur `/up` toutes les 30 s (et au retour du réseau ou de l'onglet).
- Bandeau « Hors connexion — données du 01/12/2026 17:04, consultation uniquement ». La date est celle de la
  réponse mise en cache, transmise par le service worker dans `props.offline_cached_at`. Quand le réseau est lent et
  que le cache est servi alors qu'on est en ligne : « Connexion lente — données du … ».
- Écritures désactivées hors connexion, avec l'infobulle « Indisponible hors connexion » : `OnlineOnly` (boutons
  et liens) et `OnlineFieldset` (formulaires), dans `resources/js/shared/online-only.tsx`. Écrans couverts :
  accueil, Magasin & stocks (nouveau mouvement, minimum par site), Mouvements, Produits (catégorie, nouveau produit,
  fiche, prix, coût de référence), fiches techniques, Sites et emplacements (création, modification, activation),
  Comptes (création, déblocage, désactivation, réactivation), Paramètres (profil, mot de passe), pages de connexion.
- Le badge « Synchronisé » reste statique.

### 3. Sécurité sur tablette partagée
- « Changer d'utilisateur » vide les caches de données (Cache Storage, sauf le précache du shell) **avant** la
  déconnexion. La purge dure au plus 2 s, la déconnexion n'est jamais bloquée.
- Caches nommés par utilisateur : `pd-pages-<id>` et `pd-inertia-<id>`. L'identité vient de l'en-tête `X-PD-User`
  (middleware `TagOfflineUser`). Quand un autre utilisateur se connecte, les caches du précédent sont supprimés,
  par le service worker et par la page. La page de connexion (réponse sans utilisateur) vide toutes les données.
- Durée de vie : 24 h au plus, puis l'entrée est supprimée.
- « Changer d'utilisateur » hors connexion : les données de l'appareil sont effacées tout de suite et
  `/offline.html` s'affiche. La session du serveur est fermée au retour du réseau, avant tout affichage.

### 4. Mise à jour
- Bandeau « Une nouvelle version est disponible » avec un bouton « Mettre à jour ». La vérification se fait au
  chargement puis toutes les heures, une tablette restant ouverte toute la journée. Au passage à la nouvelle
  version, le HTML en cache (qui pointe vers les anciens fichiers JS) est oublié.

### 5. Ergonomie mobile et tablette
- Cibles de 44 px sur les écrans tactiles, grâce à la variante `touch:` (`@media (pointer: coarse)`) : boutons,
  champs, listes, choix segmentés, liens du menu, éléments du menu utilisateur. Le rendu sur ordinateur est inchangé.
- Dialogues : largeur de l'écran moins 1,5 rem et défilement interne. Le dialogue « Nouveau mouvement » tient
  sur un téléphone.
- Barre du haut compacte : l'heure n'apparaît qu'à partir de 1280 px et « Synchronisé » à partir de 768 px ;
  « Changer d'utilisateur » devient une icône sur téléphone.
- Tableaux : défilement horizontal (déjà en place dans `DataTable`) ; quantités en `inputMode="decimal"` (déjà en place).

### 6. Démonstration sur téléphone
- `docs/demo-pwa.md` : `winget install --id Cloudflare.cloudflared`, `npm run build`,
  `cloudflared tunnel --url http://localhost:8000`, déroulé de la démo et retour à l'état local.
- `TRUSTED_PROXIES` (nouvelle clé `app.trusted_proxies`, middleware `App\Http\Middleware\TrustProxies`) et
  `SESSION_SECURE_COOKIE` sont **vides par défaut**, donc rien ne change en localhost. On les renseigne seulement
  pendant la démo. `APP_URL` peut rester `http://localhost`.
- `public/.htaccess` : type `application/manifest+json` et `Cache-Control: no-cache` pour `sw.js`, `sw-data.js`
  et le manifeste.
- ARCHITECTURE.md : nouvelle section « PWA mobile » (texte du PDF et mise en œuvre), renvoi au PDF en tête, et
  « À vérifier avant l'installation en boutique » : le HTTP de `http://pain-dore.local` interdit le service worker,
  il faudra un certificat local.

## Vérifications

| Vérification | Résultat |
|---|---|
| `npm run types` | vert |
| `npm run lint` | vert |
| `prettier --check resources/` | vert |
| `npm run test:js` | 24/24 : 12 tests du service worker (cache par utilisateur, purge, 24 h, délai de 3 s, page hors connexion, aucun cache pour 401/403/419/500 et la connexion), 5 de la purge, 4 du manifeste et des icônes, 3 de formats |
| `npm run build` | vert : `public/sw.js`, `public/workbox-*.js`, `public/manifest.webmanifest` |
| Pest (fichiers liés seulement) | 23/23 : `tests/Feature/PwaTest.php` (en-tête `X-PD-User`, proxys de confiance, routes inchangées, manifeste et service worker du build), `tests/Feature/Auth`, `tests/Feature/Settings`, `DashboardTest` |
| PHPStan niveau 8 | aucune erreur |
| Pint `--test` | vert |
| Serveur local (`curl`) | manifeste `200 application/manifest+json` ; `sw.js`, `sw-data.js`, `offline.html`, icônes `200` ; `X-PD-User` présent une fois connecté, absent sur `/login` |
| **Lighthouse / installabilité** | **non fait** : l'extension Chrome n'était pas connectée, je n'ai pas pu piloter le navigateur |
| **Écrans en 360 / 768 / 1024 px** | **non fait** pour la même raison (les modifications sont faites dans le code, pas vérifiées à l'œil) |

## Comment tester

### Sur PC (localhost)
1. `npm run build`, supprimer `public/hot` s'il existe, puis `php artisan serve` (avec `APP_ROLE=central PAIN_DORE_SITE_ID=`
   comme aux lots précédents). Se connecter avec un compte `…@paindore.demo`.
2. Chrome DevTools › Application › Manifest : aucune erreur, icônes affichées ; Service workers : `sw.js` actif.
   Le menu utilisateur propose « Installer l'application ».
3. **Lighthouse** (à faire, résultat à noter) : DevTools › Lighthouse. Les versions récentes n'ont plus de
   catégorie « PWA » : l'installabilité se lit dans Application › Manifest (« Installability ») et dans l'icône
   d'installation de la barre d'adresse.
4. Ouvrir 2 ou 3 écrans, puis DevTools › Network › Offline : indicateur « Hors ligne », bandeau daté, boutons
   d'écriture grisés avec l'infobulle, écrans déjà vus disponibles (y compris après F5), écran jamais vu : page
   hors connexion.
5. Application › Cache Storage : `pd-inertia-<id>`, `pd-pages-<id>`, `pd-meta`. Cliquer sur « Changer d'utilisateur »
   (en ligne) : ces caches disparaissent, le précache `workbox-precache-…` reste.
6. Mise à jour : modifier un texte, `npm run build`, recharger : le bandeau « Une nouvelle version est disponible » s'affiche.
7. Mobile : DevTools › mode appareil, 360, 768 et 1024 px.

### Sur téléphone (tunnel HTTPS)
Suivre `docs/demo-pwa.md`.

## Écarts et choix

- **Les pages ne passent pas par les stratégies Workbox** : avec `generateSW`, le nom du cache est fixé au build et
  ne peut pas dépendre de l'utilisateur. La stratégie « réseau d'abord » est donc écrite à la main dans
  `public/sw-data.js` et importée par le service worker généré. Workbox garde le précache, le nettoyage des
  versions et la mise à jour.
- **`/offline` est une page statique** (`/offline.html`) et non une route Laravel, pour qu'aucune route ne change
  (vérifié par un test).
- **Manifeste écrit par un petit plugin** dans `vite.config.js` : vite-plugin-pwa le plaçait dans `public/build/`,
  hors de la portée `/`.
- **ARCHITECTURE.md n'avait pas de section « PWA mobile »** : elle est ajoutée à partir du PDF.
- **Fenêtre de course connue** : une réponse partie avant la déconnexion et arrivée juste après pourrait remettre
  en cache une page de l'utilisateur précédent. Trois protections limitent ce risque : la connexion suivante vide
  tout, les caches sont nommés par utilisateur, et l'arrivée d'un autre utilisateur purge les caches du précédent.
- **Pour l'ergonomie mobile**, on a choisi le défilement horizontal des tableaux plutôt qu'un affichage en cartes
  (voir les points à décider).

## Points à décider

1. **Jetons Sanctum « pour la PWA »** : le PDF prévoit des sessions pour les écrans et des jetons pour la PWA. La PWA
   actuelle est la même application Inertia, donc elle utilise la session (8 h). Faut-il des jetons quand la double
   file d'attente arrivera, ou mettre le PDF à jour ?
2. **Deux origines** : sur le Wi-Fi de la boutique, la PWA parle au serveur de site, et à l'extérieur au central.
   Ce sont deux adresses, donc deux installations et deux caches séparés sur le téléphone. Il faut décider d'un
   nom d'hôte et d'un certificat pour les sites (autorité interne installée sur les tablettes), sans quoi il n'y a
   pas de PWA en boutique.
3. **Tableaux sur téléphone** : garder le défilement horizontal ou passer en cartes pour les écrans de saisie terrain
   (production, caisse, réceptions, à partir de S3).
4. **Durée de 24 h** : convient-elle au livreur (tournée de la veille) et au DG (consultation le matin) ?
5. **Lighthouse et vérification visuelle en 360/768/1024 px** : à faire avec l'extension Chrome connectée, ou à la
   main avant la démo du 03/12.
