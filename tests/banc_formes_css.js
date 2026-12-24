// Banc des formes du tunnel (lot D) : ronds, cases et rangée du SIRET. Usage : node banc_formes_css.js <racine du plugin>
// Ni réseau ni navigateur : assets/tunnel.css est lu tel quel, découpé en règles, puis une cascade
// réduite (poids du sélecteur, puis ordre) dit quelle déclaration l'emporte pour un élément décrit par
// sa lignée. Ce que le banc ne voit pas : les feuilles du thème et de la page, et le rendu réel.
// Des mutants (règle retirée, règle affaiblie) doivent le faire rougir : sinon il ne prouve rien.
const fs = require('fs');
const path = require('path');
const racine = process.argv[2];
if (!racine) { console.log('ROUGE usage : node banc_formes_css.js <racine du plugin>'); process.exit(1); }
const source = fs.readFileSync(path.join(racine, 'assets', 'tunnel.css'), 'utf8');

// --- Lecture de la feuille -------------------------------------------------------------------
function hors(texte, sep) { // découpe sur sep, hors parenthèses
  const out = []; let prof = 0, cur = '';
  for (const c of texte) {
    if (c === '(') prof++; else if (c === ')') prof--;
    if (c === sep && prof === 0) { out.push(cur); cur = ''; } else cur += c;
  }
  out.push(cur); return out.map((s) => s.trim()).filter(Boolean);
}
function regles(css) { // [{sel, decl:{prop:valeur}, rang}] ; les blocs @media sont aplatis
  const nu = css.replace(/\/\*[\s\S]*?\*\//g, ''); const out = []; let rang = 0;
  const re = /([^{}]+)\{([^{}]*)\}/g; let m;
  while ((m = re.exec(nu))) {
    const tete = m[1].trim(); if (tete.startsWith('@')) continue;
    const decl = {};
    for (const d of hors(m[2], ';')) { const i = d.indexOf(':'); if (i > 0) decl[d.slice(0, i).trim()] = d.slice(i + 1).trim(); }
    for (const sel of hors(tete.replace(/^[^{}]*\{/, ''), ',')) out.push({ sel, decl, rang: rang++ });
  }
  return out;
}
function composes(sel) { // 'a > b c' -> [{brut, lien}] ; lien = lien avec le composé PRÉCÉDENT
  const jetons = sel.replace(/\s*>\s*/g, ' > ').split(/\s+/).filter(Boolean); const out = []; let lien = ' ';
  for (const j of jetons) { if (j === '>') { lien = '>'; continue; } out.push(lire(j, lien)); lien = ' '; }
  return out;
}
function lire(brut, lien) {
  const c = { brut, lien, tag: null, id: null, cls: [], attrs: [], pseudo: false }; let m;
  const re = /^([a-zA-Z][\w-]*|\*)|\.([\w-]+)|#([\w-]+)|\[([\w-]+)(?:="([^"]*)")?\]|(::?[\w-]+(?:\([^)]*\))?)/g;
  while ((m = re.exec(brut))) {
    if (m[1]) c.tag = m[1] === '*' ? null : m[1]; else if (m[2]) c.cls.push(m[2]); else if (m[3]) c.id = m[3];
    else if (m[4]) c.attrs.push([m[4], m[5]]); else if (m[6]) c.pseudo = true;
  }
  return c;
}
function poids(sel) { // [ids, classes + attributs, éléments] ; les pseudos ne sont pas comptés (écartés avant)
  const p = [0, 0, 0];
  for (const c of composes(sel)) { if (c.id) p[0]++; p[1] += c.cls.length + c.attrs.length; if (c.tag) p[2]++; }
  return p;
}
const cmp = (a, b) => a[0] - b[0] || a[1] - b[1] || a[2] - b[2];
function va(c, el) {
  if (c.pseudo) return false; // un état (:focus, ::placeholder) n'est pas l'élément au repos
  if (c.tag && c.tag !== el.tag) return false;
  if (c.id && c.id !== el.id) return false;
  if (!c.cls.every((k) => (el.cls || []).includes(k))) return false;
  return c.attrs.every(([n, v]) => el.attrs && n in el.attrs && (v === undefined || el.attrs[n] === v));
}
function convient(sel, lignee) { // lignee : de la racine à l'élément
  const cs = composes(sel);
  const essai = (ic, ie) => {
    if (!va(cs[ic], lignee[ie])) return false;
    if (ic === 0) return true;
    if (cs[ic].lien === '>') return ie > 0 && essai(ic - 1, ie - 1);
    for (let k = ie - 1; k >= 0; k--) if (essai(ic - 1, k)) return true;
    return false;
  };
  return essai(cs.length - 1, lignee.length - 1);
}
function gagne(rs, lignee, prop) { // la règle qui l'emporte pour cette propriété, ou null
  let g = null;
  for (const r of rs) {
    if (!(prop in r.decl) || !convient(r.sel, lignee)) continue;
    if (!g || cmp(poids(r.sel), poids(g.sel)) >= 0) g = r;
  }
  return g;
}
function flex(v) { // raccourci flex -> {grow, shrink, base}
  if (v === 'none') return { grow: 0, shrink: 0, base: 'auto' };
  const t = hors(v, ' ');
  if (t.length === 1 && /^[\d.]+$/.test(t[0])) return { grow: +t[0], shrink: 1, base: '0%' };
  return { grow: +t[0], shrink: t[1] === undefined ? 1 : +t[1], base: t[2] === undefined ? '0%' : t[2] };
}

// --- Les éléments éprouvés, décrits par leur lignée (d'après le HTML que produit tunnel.js) ----
const RACINE = { tag: 'div', cls: ['spr-app', 'sresa-montage', 'sresa-montage--tunnel'] };
const d = (...cls) => ({ tag: 'div', cls });
const champ = (type, id) => ({ tag: 'input', id, cls: [], attrs: { type } });
const ROND = [RACINE, d('spr-field'), d('spr-payment-choice'), { tag: 'label', cls: ['spr-payment-option'] }, champ('radio')];
const CASE = [RACINE, d('spr-field'), { tag: 'label', cls: ['spr-checkbox-line'] }, champ('checkbox')];
const RANGEE_SIRET = [RACINE, d('spr-grid-2'), d('spr-field'), d('spr-identify-row')];
const SIRET = RANGEE_SIRET.concat([champ('text', 'spr-c-siret')]);
const EMAIL_BLOC = [RACINE, d('spr-identify-box'), d('spr-identify-row'), champ('email', 'spr-identify-email')];
const EMAIL_BLOC_EN_CHAMP = [RACINE, d('spr-field'), d('spr-identify-box'), d('spr-identify-row'), champ('email', 'spr-siret-connu-email')];
const CODE = [RACINE, d('spr-code-row'), champ('text')];
// (lot D2) Le choix « Professionnel / Particulier » : un label-rangée dans un champ, et le libellé du champ.
const OPTION = [RACINE, d('spr-field'), d('spr-payment-choice'), { tag: 'label', cls: ['spr-payment-option'] }];
const LIBELLE = [RACINE, d('spr-field'), { tag: 'label', id: 'spr-c-type-label', cls: [] }];
// Une règle de page du type « .xxx .spr-field label » pèse elle aussi [0,2,1].
// Une règle de page du type « .xxx .spr-field input » pèse [0,2,1] : il faut la dépasser.
const POIDS_PAGE = [0, 2, 1];
// 14 chiffres x 0,65 em x 16 px + 2 x 16 px de marge intérieure + 2 px de bordure.
const BESOIN_SIRET = 14 * 0.65 * 16 + 2 * 16 + 2;

function verifier(css) {
  const rs = regles(css); const out = []; const dit = (ok, nom) => out.push([!!ok, nom]);
  for (const [nom, lignee] of [['rond (radio)', ROND], ['case à cocher', CASE]]) {
    const l = gagne(rs, lignee, 'width');
    dit(l && l.decl.width === 'auto', nom + ' : la largeur qui l\'emporte est « auto » (' + (l ? l.decl.width + ', ' + l.sel : 'aucune règle') + ')');
    dit(l && /\.sresa-montage--tunnel/.test(l.sel), nom + ' : cette règle porte le poids du montage');
    dit(l && cmp(poids(l.sel), POIDS_PAGE) > 0, nom + ' : elle dépasse une règle de page « .xxx .spr-field input »');
    const f = gagne(rs, lignee, 'flex'); const fx = f ? flex(f.decl.flex) : null;
    dit(fx && fx.grow === 0 && fx.shrink === 0 && fx.base === 'auto', nom + ' : ni étirement ni rétrécissement (flex ' + (f ? f.decl.flex : 'absent') + ')');
    const h = gagne(rs, lignee, 'min-height');
    dit(h && h.decl['min-height'] === '0' && cmp(poids(h.sel), POIDS_PAGE) > 0, nom + ' : hauteur minimale remise à zéro, au-dessus d\'une règle de page');
    const p = gagne(rs, lignee, 'padding');
    dit(p && p.decl.padding === '0' && cmp(poids(p.sel), POIDS_PAGE) > 0, nom + ' : marge intérieure remise à zéro, au-dessus d\'une règle de page');
  }
  const w = gagne(rs, RANGEE_SIRET, 'flex-wrap');
  dit(w && w.decl['flex-wrap'] === 'wrap', 'SIRET : la rangée passe à la ligne (flex-wrap ' + (w ? w.decl['flex-wrap'] : 'absent') + ')');
  dit(w && /\.sresa-montage--tunnel/.test(w.sel), 'SIRET : cette règle porte le poids du montage');
  const a = gagne(rs, RANGEE_SIRET, 'display');
  dit(a && a.decl.display === 'flex', 'SIRET : la rangée reste une rangée flex');
  const s = gagne(rs, SIRET, 'flex'); const sx = s ? flex(s.decl.flex) : null;
  const m = sx ? /^var\(--sresa-siret-champ-base,\s*([\d.]+)px\)$/.exec(sx.base) : null;
  dit(m, 'SIRET : la largeur de base du champ est la variable --sresa-siret-champ-base (' + (sx ? sx.base : 'aucune') + ')');
  dit(m && +m[1] >= BESOIN_SIRET, 'SIRET : la base couvre 14 chiffres et 2 x 16 px de marge intérieure (' + (m ? m[1] : '?') + ' px pour ' + BESOIN_SIRET.toFixed(1) + ')');
  dit(m && +m[1] >= 190 && +m[1] <= 210, 'SIRET : la base est entre 190 et 210 px');
  dit(sx && sx.grow === 1 && sx.shrink === 1, 'SIRET : le champ s\'étire et peut céder (flex ' + (s ? s.decl.flex : 'absent') + ')');
  dit(s && /\.sresa-montage--tunnel/.test(s.sel), 'SIRET : cette règle porte le poids du montage');
  const n = gagne(rs, SIRET, 'min-width');
  dit(n && /^0(px)?$/.test(n.decl['min-width']), 'SIRET : le champ peut passer sous sa base dans une colonne plus étroite (min-width 0)');
  // Voisins : rien ne doit avoir bougé.
  for (const [nom, lignee, attendu] of [['e-mail du bloc « Déjà client ? »', EMAIL_BLOC, 'var(--sresa-identify-champ-min, 180px)'],
    ['e-mail d\'un bloc posé dans un champ', EMAIL_BLOC_EN_CHAMP, 'var(--sresa-identify-champ-min, 180px)'],
    ['code promo', CODE, 'var(--sresa-code-champ-base, 110px)']]) {
    const v = gagne(rs, lignee, 'flex'); const vx = v ? flex(v.decl.flex) : null;
    dit(vx && vx.base === attendu, 'voisin, ' + nom + ' : base inchangée (' + (vx ? vx.base : 'aucune') + ')');
  }
  // (lot D2) Choix « Professionnel / Particulier » : le rond À CÔTÉ du texte, pas au-dessus.
  const od = gagne(rs, OPTION, 'display');
  dit(od && od.decl.display === 'flex', 'option : l\'affichage qui l\'emporte est « flex » (' + (od ? od.decl.display + ', ' + od.sel : 'aucune règle') + ')');
  dit(od && /\.spr-app\.sresa-montage--tunnel/.test(od.sel), 'option : cette règle porte le poids du montage');
  dit(od && cmp(poids(od.sel), POIDS_PAGE) > 0, 'option : elle dépasse « .spr-field label » et une règle de page « .xxx .spr-field label »');
  const oa = gagne(rs, OPTION, 'align-items');
  dit(oa && oa.decl['align-items'] === 'center' && cmp(poids(oa.sel), POIDS_PAGE) > 0, 'option : rond et texte centrés en hauteur, au-dessus d\'une règle de page (align-items ' + (oa ? oa.decl['align-items'] : 'absent') + ')');
  const og = gagne(rs, OPTION, 'gap');
  dit(og && !/^0(px)?$/.test(og.decl.gap) && cmp(poids(og.sel), POIDS_PAGE) > 0, 'option : un écart entre le rond et le texte, au-dessus d\'une règle de page (gap ' + (og ? og.decl.gap : 'absent') + ')');
  const ol = gagne(rs, LIBELLE, 'display');
  dit(ol && ol.decl.display === 'block' && ol.sel === '.spr-field label', 'voisin, libellé du champ : reste un bloc (' + (ol ? ol.decl.display + ', ' + ol.sel : 'aucune règle') + ')');
  return out;
}

let verts = 0, rouges = 0;
const dit = (ok, nom) => { ok ? verts++ : rouges++; console.log((ok ? 'VERT  ' : 'ROUGE ') + nom); };
for (const [ok, nom] of verifier(source)) dit(ok, nom);

// --- Mutants : chacun doit faire rougir au moins une vérification ------------------------------
const R_RONDS = /\.spr-app\.sresa-montage--tunnel input\[type="radio"\],\s*\.spr-app\.sresa-montage--tunnel input\[type="checkbox"\] \{[^}]*\}/;
const R_WRAP = /\.sresa-montage--tunnel \.spr-field > \.spr-identify-row \{[^}]*\}/;
const R_BASE = /(\.sresa-montage--tunnel \.spr-field > \.spr-identify-row input \{ flex: )1 1 var\(--sresa-siret-champ-base, [\d.]+px\)/;
const R_OPTION = /\.spr-app\.sresa-montage--tunnel \.spr-field \.spr-payment-option \{[^}]*\}/;
const MUTANTS = [
  ['règle des ronds et des cases retirée', (c) => c.replace(R_RONDS, '')],
  ['ronds et cases : largeur affaiblie (100 %)', (c) => c.replace(R_RONDS, (r) => r.replace('width: auto', 'width: 100%'))],
  ['ronds et cases : poids du montage retiré', (c) => c.replace(R_RONDS, (r) => r.split('.spr-app.sresa-montage--tunnel ').join(''))],
  ['ronds et cases : étirement rendu (flex 1)', (c) => c.replace(R_RONDS, (r) => r.replace('flex: 0 0 auto', 'flex: 1'))],
  ['SIRET : retour à la ligne retiré', (c) => c.replace(R_WRAP, '')],
  ['SIRET : base affaiblie (47 px)', (c) => c.replace(R_BASE, '$11 1 var(--sresa-siret-champ-base, 47px)')],
  ['SIRET : base retirée (flex 1)', (c) => c.replace(R_BASE, '$11')],
  ['SIRET : règle étendue aux blocs (sans « > »)', (c) => c.split('.spr-field > .spr-identify-row').join('.spr-field .spr-identify-row')],
  ['option : règle retirée', (c) => c.replace(R_OPTION, '')],
  ['option : spécificité retirée (.spr-payment-option seul)', (c) => c.replace(R_OPTION, (r) => r.replace('.spr-app.sresa-montage--tunnel .spr-field ', ''))],
  ['option : display retiré', (c) => c.replace(R_OPTION, (r) => r.replace('display: flex; ', ''))],
  ['option : alignement retiré', (c) => c.replace(R_OPTION, (r) => r.replace('align-items: center; ', ''))],
  ['option : écart retiré', (c) => c.replace(R_OPTION, (r) => r.replace(/ gap: [^;]*;/, ''))],
];
for (const [nom, muter] of MUTANTS) {
  const mute = muter(source);
  if (mute === source) { dit(false, 'mutant « ' + nom + ' » : inopérant, la feuille n\'a pas changé'); continue; }
  const tombees = verifier(mute).filter(([ok]) => !ok).length;
  dit(tombees > 0, 'mutant « ' + nom + ' » : le banc rougit (' + tombees + ' vérification(s))');
}
console.log((rouges ? 'ROUGE' : 'VERT') + ' : ' + verts + ' vertes, ' + rouges + ' rouges');
process.exit(rouges ? 1 : 0);
