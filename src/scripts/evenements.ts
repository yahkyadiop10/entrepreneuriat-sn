// Espace « À ne pas manquer » de l'accueil. Les textes passent par textContent : rien de ce qui est saisi n'est lu comme du HTML.

type Evenement = {
  id: number; langue: string; type: string; titre: string; texte: string; organisateur: string;
  image: string | null; largeur: number; hauteur: number; alt: string;
  debut: string; fin: string | null; commence: boolean; limite: string | null;
  lien: string; bouton: string; lienInfo: string | null; sponsorise: boolean;
};
type Reponse = { cartes: Evenement[]; popup: Evenement | null };

const CLE = 'es-popup';
const PAUSE = 7 * 24 * 3600 * 1000;   // fermé : pas avant 7 jours
const DELAI = 6000;

const lire = (s: () => Storage, cle: string) => { try { return s().getItem(cle); } catch { return null; } };
const ecrire = (s: () => Storage, cle: string, v: string) => { try { s().setItem(cle, v); } catch { /* navigation privée */ } };

export async function initEvenements() {
  const section = document.getElementById('evenements')!;
  const panneau = document.getElementById('evenement-phare')!;
  const modele = document.getElementById('modele-evenement') as HTMLTemplateElement;
  const T: Record<string, string> = JSON.parse(section.dataset.textes!);
  const langue = document.documentElement.lang;

  let r: Reponse;
  try {
    const reponse = await fetch(`/api/evenements.php?langue=${langue}`);
    if (!reponse.ok) throw new Error(String(reponse.status));
    r = await reponse.json();
  } catch { section.hidden = true; return; }

  const format = new Intl.DateTimeFormat(langue === 'fr' ? 'fr-FR' : 'en-GB', { day: 'numeric', month: 'long', year: 'numeric', timeZone: 'UTC' });
  const jour = (d: string) => format.format(new Date(d + 'T00:00:00Z')).replace(/^1 (?=\D)/, langue === 'fr' ? '1er ' : '1 ');

  const creer = (e: Evenement, popup = false) => {
    const li = (modele.content.cloneNode(true) as DocumentFragment).firstElementChild as HTMLElement;
    const c = (nom: string) => li.querySelector<HTMLElement>(`[data-c="${nom}"]`)!;
    const poser = (nom: string, texte: string | null) => { if (texte) c(nom).textContent = texte; else c(nom).remove(); };
    const img = li.querySelector('img')!;
    if (e.image) {
      img.width = e.largeur; img.height = e.hauteur; img.alt = e.alt;
      img.classList.toggle('entiere', e.largeur < e.hauteur * 1.2);
      img.src = e.image;
    } else img.remove();
    poser('type', e.type);
    if (!e.sponsorise) c('sponsorise').remove();
    poser('titre', e.titre);
    poser('texte', e.texte);
    const modeleDate = e.fin && e.fin !== e.debut ? T.periode : e.commence ? T.commence : T.unJour;
    poser('date', modeleDate.replace('{a}', jour(e.debut)).replace('{b}', e.fin ? jour(e.fin) : ''));
    poser('limite', e.limite && T.limite.replace('{a}', jour(e.limite)));
    poser('organisateur', T.par.replace('{x}', () => e.organisateur));
    if (e.langue !== langue) for (const n of ['titre', 'texte']) c(n).lang = e.langue;
    poser('bouton', e.bouton);
    for (const [nom, adresse] of [['lien', e.lien], ['lienInfo', e.lienInfo]] as const) {
      const a = c(nom) as HTMLAnchorElement;
      if (!adresse || !/^https?:\/\//i.test(adresse)) { a.remove(); continue; }
      a.href = adresse;
      if (e.sponsorise) a.rel = 'sponsored noopener';
      const suite = document.createElement('span');   // lu par les lecteurs d'écran : de quel événement il s'agit
      suite.className = 'visuellement-cache';
      suite.textContent = ` : ${e.titre} ${T.nouvelOnglet}`;
      a.append(suite);
    }
    if (popup) {
      const boite = document.createElement('div');
      boite.className = li.className;
      for (const n of li.getAttributeNames()) if (n.startsWith('data-astro')) boite.setAttribute(n, '');
      boite.append(...li.childNodes);
      return boite;
    }
    return li;
  };

  if (r.cartes.length) {
    const piste = section.querySelector<HTMLElement>('.evenements__piste')!;
    piste.classList.toggle('seul', r.cartes.length === 1);
    piste.replaceChildren(...r.cartes.map((e) => creer(e)));
    delete section.dataset.attente;
    if (r.cartes.length > 1) carrousel(section, piste);
  } else section.hidden = true;
  if (r.popup) programmerPopup(panneau, r.popup, () => creer(r.popup!, true));
}

function carrousel(section: HTMLElement, piste: HTMLElement) {
  const fleches = section.querySelector<HTMLElement>('.evenements__fleches')!;
  const boutons = [...fleches.querySelectorAll<HTMLButtonElement>('button')];
  const maj = () => {
    const max = piste.scrollWidth - piste.clientWidth;
    fleches.hidden = max < 4;
    boutons[0].disabled = piste.scrollLeft < 4;
    boutons[1].disabled = piste.scrollLeft > max - 4;
  };
  boutons.forEach((b) => b.addEventListener('click', () => {
    const pas = (piste.firstElementChild as HTMLElement).offsetWidth + 16;
    piste.scrollBy({ left: Number(b.dataset.sens) * Math.max(pas, Math.floor(piste.clientWidth / pas) * pas) });
  }));
  piste.addEventListener('scroll', maj, { passive: true });
  new ResizeObserver(maj).observe(piste);
  maj();
}

function programmerPopup(panneau: HTMLElement, e: Evenement, contenu: () => HTMLElement) {
  // Déjà fermé il y a moins de 7 jours, ou déjà montré pendant cette visite : on ne revient pas.
  const [id, quand] = (lire(() => localStorage, CLE) ?? '').split(':');
  if (id === String(e.id) && Date.now() - Number(quand) < PAUSE) return;
  if (lire(() => sessionStorage, CLE) === String(e.id)) return;

  const fermer = () => {
    panneau.hidden = true;
    document.removeEventListener('keydown', echap);
    ecrire(() => localStorage, CLE, `${e.id}:${Date.now()}`);
  };
  const echap = (ev: KeyboardEvent) => { if (ev.key === 'Escape') fermer(); };

  setTimeout(() => {
    panneau.querySelector('.phare__contenu')!.replaceChildren(contenu());
    panneau.querySelector('.phare__fermer')!.addEventListener('click', fermer);
    panneau.querySelectorAll('a').forEach((a) => a.addEventListener('click', fermer));
    document.addEventListener('keydown', echap);
    panneau.hidden = false;
    ecrire(() => sessionStorage, CLE, String(e.id));
  }, DELAI);
}
