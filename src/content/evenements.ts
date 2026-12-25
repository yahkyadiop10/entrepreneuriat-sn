// Textes fixes de l'espace « À ne pas manquer ». Les événements eux-mêmes viennent de la page de gestion (docs/evenements.md).
import type { Lang } from '../i18n/routes';

export const EVENEMENTS = {
  fr: {
    titre: 'À ne pas manquer',
    intro: 'Événements, programmes et formations proposés par nos partenaires.',
    par: 'Par {x}',
    sponsorise: 'Sponsorisé',
    unJour: '{a}',
    commence: 'À partir du {a}',
    periode: 'Du {a} au {b}',
    limite: 'Inscription avant le {a}',
    savoir: 'En savoir plus',
    nouvelOnglet: '(nouvel onglet)',
    precedent: 'Événements précédents',
    suivant: 'Événements suivants',
    popup: 'Événement phare',
    fermer: 'Fermer',
  },
  en: {
    titre: 'Not to be missed',
    intro: 'Events, programmes and training offered by our partners.',
    par: 'By {x}',
    sponsorise: 'Sponsored',
    unJour: '{a}',
    commence: 'From {a}',
    periode: '{a} to {b}',
    limite: 'Register by {a}',
    savoir: 'Learn more',
    nouvelOnglet: '(new tab)',
    precedent: 'Previous events',
    suivant: 'Next events',
    popup: 'Featured event',
    fermer: 'Close',
  },
} satisfies Record<Lang, Record<string, string>>;
