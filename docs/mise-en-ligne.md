# Mise en ligne

Le site est un site statique Astro. Il est construit par GitHub Actions et envoyé par FTPS sur l'hébergement mutualisé LWS (décision D5). Depuis le 16/12/2026, tout passe par GitHub et LWS : plus de Vercel ni de Neon.

## Le circuit

1. Chaque modification se fait sur une branche, puis dans une demande de fusion (pull request).
2. **Contrôles** (`.github/workflows/ci.yml`) : vérification des types, construction, puis `npm run verifier` (langue de chaque page, liens internes, un seul titre h1, balises hreflang).
3. **Mise en ligne** (`.github/workflows/deploy.yml`) : à chaque fusion dans `main`, le site est reconstruit, passe les contrôles de production, puis est envoyé sur LWS.

Les contrôles de production refusent l'envoi s'il reste un lien cassé ou un crochet `[À COMPLÉTER]`, `[TO COMPLETE]` ou `[PROPOSITION]` dans une page (pages légales en brouillon).

## Secrets à saisir (une seule fois)

Dans GitHub : dépôt → **Settings** → **Secrets and variables** → **Actions** → **New repository secret**.

| Nom | Valeur |
|---|---|
| `FTP_SERVER` | serveur FTP indiqué dans l'espace client LWS |
| `FTP_USERNAME` | identifiant FTP |
| `FTP_PASSWORD` | mot de passe FTP |
| `FTP_SERVER_DIR` | `./` : l'accès FTP de LWS s'ouvre déjà dans `htdocs` (avec `/htdocs/`, le site tombe dans `htdocs/htdocs` et la page affiche « Forbidden ») |
| `MYSQL_HOTE`, `MYSQL_BASE`, `MYSQL_UTILISATEUR`, `MYSQL_MOT_DE_PASSE` | base MySQL de LWS, pour les formulaires (voir `docs/formulaires.md`) |
| `GESTION_MOT_DE_PASSE` | mot de passe de la page de gestion des événements, 12 caractères au minimum (voir `docs/evenements.md`) |

Les formulaires restent fermés tant que la variable GitHub `FORMULAIRES` ne vaut pas `ouvert` (déclaration CDP d'abord).

Ces identifiants ne doivent jamais être écrits dans le code, ni envoyés dans une conversation. Tant qu'ils sont absents, l'envoi vers LWS est simplement sauté.

## Le fichier .htaccess

`public/.htaccess` est copié tel quel sur LWS. Il force `https://entrepreneuriat.sn` sans `www` (D8), sert la page 404 dans la bonne langue et règle le cache.

## En local

```bash
npm install
npm run dev        # http://localhost:4321
npm run build && npm run verifier
```
