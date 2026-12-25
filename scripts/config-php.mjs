// Écrit dist/api/_config.php au moment de la mise en ligne (GitHub Actions), à partir des secrets.
// Rien de secret n'est jamais écrit dans le dépôt.
import { writeFileSync, mkdirSync } from 'node:fs';
import { pbkdf2Sync, randomBytes } from 'node:crypto';

const lit = (s) => `'${String(s ?? '').replace(/\\/g, '\\\\').replace(/'/g, "\\'")}'`;
const ouvert = String(process.env.PUBLIC_FORMULAIRES ?? '').trim().toLowerCase() === 'ouvert';

// Page de gestion des événements (/gestion/) : seule l'empreinte du mot de passe part sur le serveur.
// Vide ou trop court : la page reste fermée. Chaque mise en ligne déconnecte la page de gestion (nouveau sel).
const motDePasse = String(process.env.GESTION_MOT_DE_PASSE ?? '');
let gestion = '';
if (motDePasse.length >= 12) {
  const sel = randomBytes(16).toString('hex');
  gestion = `pbkdf2$300000$${sel}$${pbkdf2Sync(motDePasse, sel, 300000, 32, 'sha256').toString('hex')}`;
} else if (motDePasse) {
  console.log('::warning::GESTION_MOT_DE_PASSE fait moins de 12 caractères : la page de gestion reste fermée.');
}
const config = {
  ouvert: ouvert ? 'true' : 'false',
  mysql_hote: lit(process.env.MYSQL_HOTE || 'localhost'),
  mysql_base: lit(process.env.MYSQL_BASE),
  mysql_utilisateur: lit(process.env.MYSQL_UTILISATEUR),
  mysql_mdp: lit(process.env.MYSQL_MOT_DE_PASSE),
  email: lit(process.env.FORMULAIRES_EMAIL || 'contact@entrepreneuriat.sn'),
  expediteur: lit(process.env.FORMULAIRES_EXPEDITEUR || 'site@entrepreneuriat.sn'),
  sel: lit(process.env.FORMULAIRES_SEL || process.env.GITHUB_REPOSITORY || 'es'),
  gestion: lit(gestion),
};
mkdirSync('dist/api', { recursive: true });
writeFileSync(
  'dist/api/_config.php',
  `<?php\n// Généré à la mise en ligne. Ne pas modifier sur le serveur.\nreturn [\n${Object.entries(config).map(([k, v]) => `  '${k}' => ${v},`).join('\n')}\n];\n`,
  { mode: 0o640 },
);
console.log(`_config.php écrit : formulaires ${ouvert ? 'OUVERTS' : 'fermés'}, base MySQL ${process.env.MYSQL_BASE ? 'renseignée' : 'absente'}, page de gestion ${gestion ? 'ouverte' : 'fermée'}.`);
