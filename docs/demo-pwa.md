# Démonstration de la PWA sur téléphone (Windows)

Une PWA (installation, hors connexion) exige **HTTPS**, sauf sur `localhost`. Pour la montrer sur un
téléphone depuis le poste de développement, on ouvre un **tunnel HTTPS temporaire** avec Cloudflare
(`cloudflared`, sans compte) vers `php artisan serve`.

> Règle d'architecture (docs/architecture-technique-v1.pdf) : un serveur de site n'est **jamais** exposé à
> internet. Le tunnel se lance uniquement sur un poste de développement avec une base de démonstration
> (`DemoSeeder`), jamais sur un serveur de boutique ni avec des données réelles. On le ferme après la démo.

## 1. Installer cloudflared (une fois)

Dans PowerShell :

```powershell
winget install --id Cloudflare.cloudflared
```

Fermer et rouvrir le terminal, puis vérifier : `cloudflared --version`.

## 2. Préparer l'application

```bash
npm run build            # le service worker et le manifeste ne sont produits que par le build
rm -f public/hot         # sinon Laravel sert les fichiers du serveur Vite (pas de PWA)
```

Dans `.env`, **pour la durée de la démo seulement** :

```dotenv
TRUSTED_PROXIES=*          # Laravel lit X-Forwarded-Proto/Host du tunnel : URL en https
SESSION_SECURE_COOKIE=true # cookie de session envoyé en HTTPS uniquement
```

`APP_URL` peut rester `http://localhost` : les URL des pages, des fichiers et de Ziggy sont calculées à
partir de la requête (donc de l'adresse du tunnel) dès que le proxy est de confiance. Mettre l'adresse du
tunnel dans `APP_URL` n'est utile que pour les liens produits hors requête (mails, commandes artisan).

Puis : `php artisan config:clear`.

## 3. Lancer

Terminal 1 :

```bash
php artisan serve
```

Terminal 2 :

```powershell
cloudflared tunnel --url http://localhost:8000
```

`cloudflared` affiche une adresse du type `https://xxxx-xxxx.trycloudflare.com`. L'ouvrir sur le
téléphone (4G ou autre Wi-Fi : le téléphone n'a pas besoin d'être sur le réseau du PC).

## 4. Montrer

1. Se connecter (compte de démonstration).
2. **Android (Chrome)** : menu utilisateur (nom en haut) › « Installer l'application ».
   **iPhone (Safari)** : menu utilisateur › « Installer sur iPhone / iPad », puis Partager › Sur l'écran d'accueil.
3. Ouvrir l'application installée, parcourir le tableau de bord, Magasin & stocks, Mouvements.
4. Passer le téléphone en mode avion : l'indicateur passe à « Hors ligne », le bandeau « Hors connexion —
   données du …, consultation uniquement » apparaît, les pages déjà vues s'affichent, les boutons d'écriture
   sont grisés (« Indisponible hors connexion »), une page jamais vue affiche la page hors connexion.
5. Réactiver le réseau : « En ligne » revient en 30 s au plus (aussitôt au retour sur l'application).
6. « Changer d'utilisateur » : les données hors connexion de l'appareil sont effacées.

## 5. Après la démo

- Fermer `cloudflared` (Ctrl+C) : l'adresse cesse d'exister.
- Remettre dans `.env` : `TRUSTED_PROXIES=` et `SESSION_SECURE_COOKIE=` (vides), puis `php artisan config:clear`.
  Sans cela, en `http://localhost` le cookie « secure » n'est pas renvoyé par le navigateur et la connexion
  échoue (erreur 419).

## Limites

- L'adresse `trycloudflare.com` change à chaque lancement : l'application installée sur le téléphone est liée
  à cette adresse et ne fonctionnera plus après la démo (la désinstaller).
- Le tunnel passe par internet : compter 1 à 2 s de plus par page qu'en local.
