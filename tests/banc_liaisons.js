// Banc des liaisons intitulé-champ du tunnel (lot B3). Usage : node banc_liaisons.js <racine du plugin>
// Faux navigateur de banc_outils.js : ni réseau ni navigateur. Chaque écran est rendu par le fichier
// du dépôt tel quel, puis le HTML produit est lu : for/id, aria-label, aria-labelledby, ids en double.
const { monter } = require('./banc_outils.js');
const racine = process.argv[2];
let verts = 0, rouges = 0;
const dit = (ok, nom) => { ok ? verts++ : rouges++; console.log((ok ? 'VERT  ' : 'ROUGE ') + nom); };
const clair = (t) => String(t).replace(/<[^>]*>/g, '').replace(/&#0?39;|&apos;/g, "'").replace(/&quot;/g, '"')
  .replace(/&lt;/g, '<').replace(/&gt;/g, '>').replace(/&amp;/g, '&').replace(/\s+/g, ' ').trim();
function attrs(brut) {
  const a = {}; let m; const re = /([a-zA-Z][a-zA-Z0-9-]*)(?:="([^"]*)")?/g;
  while ((m = re.exec(brut))) a[m[1]] = m[2] === undefined ? '' : clair(m[2]);
  return a;
}
function lire(html) {
  const champs = [], intitules = [], ids = {}, groupes = []; let m;
  const reC = /<(input|select|textarea)\b([^>]*)>/g;
  while ((m = reC.exec(html))) champs.push(Object.assign({ balise: m[1] }, attrs(m[2])));
  const reL = /<label\b([^>]*)>([\s\S]*?)<\/label>/g;
  while ((m = reL.exec(html))) intitules.push(Object.assign({ texte: clair(m[2]), enveloppe: /<(input|select|textarea)\b/.test(m[2]) }, attrs(m[1])));
  const reI = /<[a-zA-Z][^>]*?\sid="([^"]*)"/g;
  while ((m = reI.exec(html))) ids[m[1]] = (ids[m[1]] || 0) + 1;
  const reG = /<div\b([^>]*\brole="radiogroup"[^>]*)>([\s\S]*?)<\/div><\/div>/g;
  while ((m = reG.exec(html))) groupes.push(Object.assign({ radios: (m[2].match(/<input type="radio"/g) || []).length }, attrs(m[1])));
  return { champs, intitules, ids, groupes };
}
const cat = { amenagements: [{ id: 1, nom: 'En U', prix_ht: 10 }], restauration: [], pauses: [
  { id: 5, nom: 'Café', prix_ht: 5, unite_facturation: 'personne' }, { id: 6, nom: 'Plateau', prix_ht: 50, unite_facturation: 'forfait' }] };
const salle = { id: 3, nom: 'Salle A', capacite: 10, disponible: true, prix_ht: 100, prix_ttc: 120, tarif: { prix_ht: 100, prix_ttc: 120, total_ht: 100, total_ttc: 120 } };
const F = (id, texte) => ({ id, par: 'for', texte });
// Les écrans, la préparation de l'état, et les liaisons attendues (texte visible compris).
const ECRANS = [
  ['recherche demi-journée', (s) => { s.step = 1; s.search.unite = 'demi_journee';
    s.datesSupp = [{ key: 'k1', date: '2027-01-12', unite: 'demi_journee', demiPeriode: 'matin' }, { key: 'k2', date: '2027-02-03', unite: 'demi_journee', demiPeriode: 'matin' },
      { key: 'k3', date: '', unite: 'demi_journee', demiPeriode: 'matin' }]; },
    [F('spr-demi', 'Période'),
      { id: 'spr-md-periode-k1', par: 'for+aria', texte: 'Période', nom: 'Période (12 janvier 2027)' },
      { id: 'spr-md-periode-k2', par: 'for+aria', texte: 'Période', nom: 'Période (3 février 2027)' },
      { id: 'spr-md-periode-k3', par: 'for+aria', texte: 'Période', nom: 'Période' }]],
  ['recherche à l\'heure', (s) => { s.step = 1; s.search.unite = 'heure'; },
    [F('spr-heure-debut', 'Heure de début *'), F('spr-heure-fin', 'Heure de fin *')]],
  ['salle (code promo)', (s) => { s.step = 2; s.search.date = '2027-01-12'; s.disponibilite = { espaces: [salle] }; },
    [F('spr-code-input', 'Code promo')]],
  ['options', (s) => { s.step = 3; s.optionsCatalogue = cat; }, [F('spr-amenagement', 'Aménagement')]],
  ['pause à la personne', (s) => { s.step = 3; s.optionsCatalogue = cat; s.pauseModal = { formule_id: 5, nombre_personnes: 4, heure_pause: '10:00' }; },
    [F('spr-pause-formule', 'Formule'), F('spr-pause-effectif', 'Effectif (personnes) *'), F('spr-pause-heure', 'Heure *')]],
  ['pause au forfait', (s) => { s.step = 3; s.optionsCatalogue = cat; s.pauseModal = { formule_id: 6, nombre_personnes: 1, heure_pause: '10:00' }; },
    [F('spr-pause-formule', 'Formule'), F('spr-pause-effectif', 'Nombre de lots *'), F('spr-pause-heure', 'Heure *')]],
  ['coordonnées professionnel', (s) => { s.step = 4; s.contact.type = 'professionnel'; s.horaireAnticipe.avant = true; s.horaireAnticipe.apres = true; },
    [{ id: 'spr-c-type-label', par: 'groupe', texte: 'Vous réservez en tant que *' },
      F('spr-c-siret', 'SIRET *'), F('spr-c-nom', 'Nom du contact *'), F('spr-c-raison', 'Raison sociale *'),
      F('spr-c-adresse', 'Adresse de facturation *'), F('spr-c-telephone', 'Téléphone *'),
      F('spr-ha-avant-heure', 'Heure d\'arrivée souhaitée (facultatif)'), F('spr-ha-apres-heure', 'Heure de départ souhaitée (facultatif)'),
      F('spr-commentaire', 'Commentaire (optionnel)')]],
  ['coordonnées particulier', (s) => { s.step = 4; s.contact.type = 'particulier'; },
    [{ id: 'spr-c-type-label', par: 'groupe', texte: 'Vous réservez en tant que *' },
      F('spr-c-raison', 'Nom complet *'), F('spr-c-telephone', 'Téléphone *'), F('spr-commentaire', 'Commentaire (optionnel)')]],
];
let liaisons = 0;
for (const [nom, prep, attendus] of ECRANS) {
  let d;
  try { const m = monter({ racine }); prep(m.prise.state); m.prise.render(); d = lire(m.root.innerHTML); }
  catch (e) { dit(false, nom + ' : rendu impossible (' + String(e.message).slice(0, 80) + ')'); continue; }
  const doubles = Object.keys(d.ids).filter((k) => d.ids[k] > 1);
  dit(doubles.length === 0, nom + ' : aucun id en double' + (doubles.length ? ' (' + doubles.join(', ') + ')' : ''));
  const orphelins = d.intitules.filter((l) => l.for !== undefined && d.champs.filter((c) => c.id === l.for).length !== 1);
  dit(orphelins.length === 0, nom + ' : chaque for désigne un champ et un seul');
  const nus = d.intitules.filter((l) => l.for === undefined && !l.enveloppe && !d.groupes.some((g) => l.id && g['aria-labelledby'] === l.id));
  dit(nus.length === 0, nom + ' : aucun intitulé laissé sans champ' + (nus.length ? ' (' + nus.map((l) => l.texte).join(', ') + ')' : ''));
  const saisies = d.champs.filter((c) => c.type !== 'radio' && c.type !== 'checkbox' && c.type !== 'hidden');
  const muets = saisies.filter((c) => !(c['aria-label'] || d.intitules.some((l) => c.id && l.for === c.id && l.texte)));
  dit(muets.length === 0, nom + ' : chaque champ de saisie a un nom' + (muets.length ? ' (' + muets.map((c) => c.id || c.class).join(', ') + ')' : ''));
  const masques = saisies.filter((c) => c['aria-label'] !== undefined && d.intitules.some((l) => c.id && l.for === c.id)
    && !attendus.some((x) => x.id === c.id && x.par === 'for+aria'));
  dit(masques.length === 0, nom + ' : aucun aria-label ne masque un intitulé relié' + (masques.length ? ' (' + masques.map((c) => c.id).join(', ') + ')' : ''));
  for (const a of attendus) {
    liaisons++;
    const champ = d.champs.filter((c) => c.id === a.id), lies = d.intitules.filter((l) => l.for === a.id);
    const t = nom + ' / ' + a.id + ' : ';
    if (a.par === 'groupe') {
      const titre = d.intitules.filter((l) => l.id === a.id), g = d.groupes.filter((x) => x['aria-labelledby'] === a.id);
      dit(titre.length === 1 && titre[0].texte === a.texte && d.ids[a.id] === 1, t + 'le titre du groupe existe une fois et dit « ' + a.texte + ' »');
      dit(g.length === 1 && g[0].radios === 2, t + 'un groupe de 2 boutons radio porte aria-labelledby vers ce titre');
      continue;
    }
    dit(champ.length === 1 && d.ids[a.id] === 1, t + 'le champ existe une fois');
    if (a.par !== 'aria') dit(lies.length === 1 && lies[0].texte === a.texte, t + 'un seul intitulé for, texte « ' + a.texte + ' »');
    if (a.par !== 'for') dit(champ.length === 1 && champ[0]['aria-label'] === a.nom, t + 'aria-label « ' + a.nom + ' »');
    else dit(champ.length === 1 && champ[0]['aria-label'] === undefined, t + 'pas d\'aria-label qui masquerait l\'intitulé');
  }
}
dit(liaisons === 27, 'bilan : 27 liaisons éprouvées sur 8 écrans (' + liaisons + ')');
console.log((rouges ? 'ROUGE' : 'VERT') + ' : ' + verts + ' vertes, ' + rouges + ' rouges');
process.exit(rouges ? 1 : 0);
