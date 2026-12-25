# Espace « À ne pas manquer »

Des cartes d'événements sur l'accueil et un popup pour l'événement phare, en français et en anglais. Tout se gère depuis **https://entrepreneuriat.sn/gestion/**.

## Ouvrir la page de gestion (une seule fois)

1. GitHub : dépôt → **Settings** → **Secrets and variables** → **Actions** → **New repository secret**.
2. Nom : `GESTION_MOT_DE_PASSE`. Valeur : un mot de passe long, **12 caractères au minimum**, utilisé nulle part ailleurs. Le mieux : un mot de passe généré au hasard par votre gestionnaire de mots de passe.
3. Relancez la mise en ligne (onglet **Actions** → « Mise en ligne (LWS) » → **Run workflow**).

Pour changer le mot de passe : modifiez le secret et relancez la mise en ligne. Le mot de passe lui-même n'arrive jamais sur le serveur, seulement une empreinte. Chaque mise en ligne déconnecte la page de gestion. Après 5 erreurs, l'accès est bloqué 15 minutes pour cette adresse. Si la page annonce « Trop d'essais » alors que vous n'avez rien tapé, c'est que LWS masque l'adresse des visiteurs : prévenez Claude, le réglage est à adapter (le même point vaut pour les formulaires).

## Règles d'affichage

- **Visibilité** : les dates sont vérifiées à chaque visite, à l'heure de Dakar. Sans date « Visible jusqu'au », l'événement disparaît après son dernier jour (ou après son premier jour s'il n'a pas de date de fin).
- **Cartes** : triées par date de début. Une seule : carte large. Plusieurs : carrousel. Aucune : la section disparaît.
- **Popup** : accueil seulement, après 6 secondes, une fois par visite. Fermé, il ne revient pas pendant 7 jours pour le même événement. Il montre le **phare** ; si le phare n'est pas dans sa période, l'événement coché « Dans le popup » le plus proche prend le relais.
- **Mise en avant payante** : la mention « Sponsorisé » s'affiche sur la carte et le popup. Le montant et les modalités ne sont pas gérés ici.
- **Changements** : visibles en une minute environ.

## Fichiers

| Fichier | Rôle |
|---|---|
| `public/gestion/` | Page de gestion : connexion (`_acces.php`), formulaire et affiches (`_saisie.php`), écrans (`index.php`) |
| `public/api/_evenements.php` | Tables, règles de visibilité, premier événement |
| `public/api/evenements.php` | Événements du jour, lus par l'accueil |
| `public/medias/evenements/` | Affiches. Celles importées (`ev-….webp`) n'existent que sur LWS : la mise en ligne n'y touche pas |
| `src/components/ANePasManquer.astro`, `src/scripts/evenements.ts` | Section et popup de l'accueil |
| `src/content/evenements.ts` | Textes fixes, français et anglais |

Les tables `evenements` et `evenements_reglages` se créent seules, dans la même base MySQL que les formulaires. Si la base ne répond pas, seul le premier événement (Green Founders Fellowship) s'affiche, jusqu'au 15 janvier 2027. `/api/evenements.php` donne alors un code dans `panne` : `1045` identifiants refusés, `2002` serveur injoignable, `1044` accès à la base refusé, `config` secrets absents.
