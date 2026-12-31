// Faux navigateur minimal pour éprouver assets/tunnel.js sans réseau ni navigateur réel.
// Le code éprouvé est le fichier tel quel ; seule une prise d'essai est ajoutée EN MÉMOIRE avant
// l'appel final à init() (window.__banc), rien n'est écrit sur le disque.
'use strict';
const fs = require('fs'), vm = require('vm'), path = require('path');

function decoder(t) {
  return t.replace(/<[^>]*>/g, '').replace(/&#39;/g, "'").replace(/&quot;/g, '"')
    .replace(/&lt;/g, '<').replace(/&gt;/g, '>').replace(/&amp;/g, '&').trim();
}
function element() {
  return {
    innerHTML: '', textContent: '', className: '', attrs: {}, disabled: false,
    classList: { add() {}, remove() {}, toggle() {}, contains() { return false; } },
    setAttribute(k, v) { this.attrs[k] = v; }, getAttribute(k) { return this.attrs[k] || null; },
    addEventListener() {}, removeEventListener() {}, appendChild() {}, insertBefore() {}, focus() {},
    querySelectorAll() { return []; },
    querySelector(sel) {
      if (sel !== '.spr-title') return null;
      const m = /<div class="spr-title"[^>]*>([\s\S]*?)<\/div>/.exec(this.innerHTML);
      return m ? { textContent: decoder(m[1]) } : null;
    },
  };
}
function stockage(panne) {
  const d = {};
  return {
    d,
    getItem(k) { if (panne) throw new Error('refus'); return Object.prototype.hasOwnProperty.call(d, k) ? d[k] : null; },
    setItem(k, v) { if (panne) throw new Error('refus'); d[k] = String(v); },
    removeItem(k) { if (panne) throw new Error('refus'); delete d[k]; },
  };
}

// o : { racine, recherche, garde (objet posé en sessionStorage), panneStockage, reponse(url, opts) }
function monter(o) {
  const root = element(); root.parentNode = element();
  const zone = [];           // éléments créés (la zone d'annonce en fait partie)
  const appels = [], adresses = [], journal = [];
  const session = stockage(o.panneStockage), local = stockage(false);
  Object.assign(session.d, o.garde || {});
  const location = { search: o.recherche || '', pathname: '/reserver/', hash: '', protocol: 'https:', host: 'site.test',
    href: 'https://site.test/reserver/' + (o.recherche || '') };
  const history = { state: null, replaceState(s, t, u) { adresses.push(u); location.search = u.indexOf('?') >= 0 ? u.slice(u.indexOf('?')) : ''; } };
  const champs = { html: null, vus: {} };
  const document = {
    // o.champs : un élément factice par id présent à l'écran, neuf à chaque rendu (comme le vrai DOM).
    getElementById(id) {
      if (id === 'space-reservation-app') return root;
      if (!o.champs || root.innerHTML.indexOf(' id="' + id + '"') < 0) return null;
      if (champs.html !== root.innerHTML) { champs.html = root.innerHTML; champs.vus = {}; }
      return champs.vus[id] || (champs.vus[id] = Object.assign(element(), { parentNode: element(),
        value: '', ecoutes: {}, addEventListener(t, f) { this.ecoutes[t] = f; },
        removeAttribute(k) { delete this.attrs[k]; }, focus() { document.activeElement = this; },
      }));
    },
    querySelector() { return null; }, querySelectorAll() { return []; },
    addEventListener() {}, createElement() { const e = element(); zone.push(e); return e; },
    body: element(), head: element(), documentElement: element(),
  };
  const dit = (...a) => journal.push(a.map(String).join(' '));
  const window = {
    SpaceReservationConfig: { apiUrl: 'https://api.test/sresa/api', pageUrl: 'https://site.test/reserver/', apiKey: 'cle-de-banc' },
    location, history, sessionStorage: session, localStorage: local, document,
    addEventListener() {}, removeEventListener() {}, setTimeout, clearTimeout, URLSearchParams, Promise,
    console: { log: dit, warn: dit, error: dit, info: dit, debug: dit },
    fetch(url, opts) {
      appels.push({ url: String(url), opts: opts || {}, ecran: root.innerHTML });
      return o.reponse ? o.reponse(String(url), opts || {}) : new Promise(() => {});
    },
  };
  window.window = window;
  let source = fs.readFileSync(path.join(o.racine, 'assets', 'tunnel.js'), 'utf8');
  const fin = '  init();\n})();';
  if (source.split(fin).length !== 2) throw new Error('fin de fichier inattendue');
  source = source.replace(fin, '  window.__banc = { state: state, render: render, doPayer: (typeof doPayer === "function" ? doPayer : null), rechercherMulti: doRechercheMulti, montant: montantSelection, montantHt: montantSelectionHt, payload: construirePayload, ajouterDate: ajouterDateSupp, optionsPaiement: chargerOptionsPaiement, reserver: doReserver, rechercher: doRecherche };\n' + fin);
  vm.runInContext(source, vm.createContext(window), { filename: 'tunnel.js' });
  return {
    champ(id) { return document.getElementById(id); }, actif() { return document.activeElement; },
    root, session, local, appels, adresses, journal, prise: window.__banc,
    titre() { const t = root.querySelector('.spr-title'); return t ? t.textContent : null; },
    texte() { return decoder(root.innerHTML.replace(/<\/div>/g, ' </div>')).replace(/\s+/g, ' '); },
    annonce() { const z = zone.find((e) => e.attrs['aria-live']); return z ? z.textContent : null; },
  };
}
// Réponse de serveur simulée : corps = objet, ou 'ILLISIBLE'.
function rep(statut, corps) {
  return Promise.resolve({ status: statut, ok: statut >= 200 && statut < 300,
    json() { return corps === 'ILLISIBLE' ? Promise.reject(new SyntaxError('corps')) : Promise.resolve(corps); } });
}
const pause = () => new Promise((r) => setImmediate(r));
async function attendre() { for (let i = 0; i < 12; i++) await pause(); }
module.exports = { monter, rep, attendre };
