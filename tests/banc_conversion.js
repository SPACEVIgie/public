// Banc PLUGIN-LOT-E : mesure de conversion poussée dans window.dataLayer par assets/tunnel.js.
// Usage : node tests/banc_conversion.js <racine> — rc=1 si une vérification est rouge.
// Faux window, dataLayer et localStorage (banc_outils.js) : aucun réseau, aucun navigateur.
'use strict';
const fs = require('fs'), path = require('path');
const { monter, rep, attendre } = require('./banc_outils.js');
const racine = process.argv[2];
let vertes = 0, rouges = 0;
function dit(ok, nom, vu) {
  if (ok) { vertes++; console.log('VERT  ' + nom); } else { rouges++; console.log('ROUGE ' + nom + (vu !== undefined ? ' — vu : ' + String(vu).slice(0, 110) : '')); }
}
const SECRET = 'pi_banc_secret_NEDOITPASFUIR';
const RETOUR = '?redirect_status=succeeded&payment_intent=pi_banc&payment_intent_client_secret=' + SECRET;
const CLE = 'spr_paiement_reservation', NOM = 'sresa_paiement_confirme', PREFIXE = 'spr_conversion_';
const PERMIS = ['currency', 'event', 'transaction_id', 'value'];
const estVerif = (u) => u.indexOf('/tunnel/confirmer-paiement/') >= 0;
const OUI = () => rep(200, { confirme: true, numero_devis: 'DEV-0042' });
// monter() ne rend pas son faux window : on le reprend par une fonction née dans son contexte.
const fenetre = (m) => m.prise.render.constructor('return this')();
const couche = (m) => fenetre(m).dataLayer;
const envois = (m) => (couche(m) || []).filter((e) => e && e.event === NOM);
const reperes = (m) => Object.keys(m.local.d).filter((k) => k.indexOf(PREFIXE) === 0);
const vu = (m) => JSON.stringify(couche(m));
function pareil(e, attendu) {
  return !!e && JSON.stringify(Object.keys(e).sort()) === JSON.stringify(Object.keys(attendu).sort())
    && Object.keys(attendu).every((k) => e[k] === attendu[k]);
}
function panne(m) { m.local.getItem = m.local.setItem = () => { throw new Error('refus'); }; }
// Retour d'une redirection de paiement. avant(m) joue juste après le montage, AVANT la lecture de la réponse.
async function retour(reponse, avant, garde) {
  const m = monter({ racine, recherche: RETOUR, garde: garde || { [CLE]: '42' },
    reponse: (u) => (estVerif(u) ? reponse() : new Promise(() => {})) });
  if (avant) avant(m);
  await attendre();
  return m;
}
// Paiement sans redirection (doPayer), Stripe bouchonné ; fois = nombre de passages dans la même page.
async function direct(reponse, avant, fois) {
  const m = monter({ racine, recherche: '', reponse: (u) => (estVerif(u) ? reponse() : new Promise(() => {})) });
  await attendre();
  const s = m.prise.state;
  if (avant) avant(m, s);
  for (let i = 0; i < (fois || 1); i++) {
    s.step = 7; s.reservationId = 42; s.stripeClientSecret = SECRET; s.stripeElements = {};
    s.stripe = { confirmPayment() { return Promise.resolve({ paymentIntent: { status: 'succeeded' } }); } };
    m.prise.doPayer();
    await attendre();
  }
  return m;
}
// Écran final rendu SANS vérification de paiement (devis, demande, réservation sans paiement en ligne).
async function ecran(prepare) {
  const m = monter({ racine, recherche: '' });
  await attendre();
  const s = m.prise.state;
  s.step = 6; prepare(s);
  m.prise.render(); m.prise.render();
  return m;
}

(async () => {
  // ── A. Un envoi, et un seul, sur confirme:true ────────────────────────────────────────────────
  let m = await retour(OUI);
  dit(m.titre() === 'Paiement confirmé', 'A1 retour confirmé : titre « Paiement confirmé »', m.titre());
  dit(envois(m).length === 1 && couche(m).length === 1, 'A1 un seul objet dans dataLayer (créé car absent)', vu(m));
  dit(pareil(envois(m)[0], { event: NOM, transaction_id: 'DEV-0042', currency: 'EUR' }), 'A1 event, transaction_id, currency exacts ; pas de value (montant_ttc absent)', vu(m));
  dit(reperes(m).length === 1 && reperes(m)[0] === PREFIXE + 'DEV-0042', 'A1 repère posé en localStorage, clé dérivée de la référence', reperes(m));
  m.prise.render(); m.prise.render();
  dit(envois(m).length === 1, 'A1 re-rendre l\'écran ne renvoie rien', vu(m));
  dit(m.appels.every((a) => a.url.indexOf('https://api.test/') === 0), 'A1 aucun appel hors de l\'API du tunnel', m.appels.map((a) => a.url).join(' '));
  dit(vu(m).indexOf(SECRET) < 0 && vu(m).indexOf('cle-de-banc') < 0, 'A1 ni secret de paiement ni clé dans dataLayer', vu(m));

  m = await retour(() => rep(200, { confirme: true, numero_devis: 'DEV-0042', montant_ttc: 120.5 }));
  dit(envois(m).length === 1 && pareil(envois(m)[0], { event: NOM, transaction_id: 'DEV-0042', value: 120.5, currency: 'EUR' }), 'A2 montant_ttc nombre : les quatre champs exacts, value en nombre', vu(m));

  for (const [nom, corps] of [
    ['texte', { montant_ttc: '120.50' }], ['null', { montant_ttc: null }], ['objet', { montant_ttc: { ttc: 120.5 } }], ['booléen', { montant_ttc: true }],
    ['absent, autres champs chiffrés', { montant: 99, total_ttc: 99, tarif_ttc: 99, value: 99, amount: 9900, prix: 99 }],
  ]) {
    m = await retour(() => rep(200, Object.assign({ confirme: true, numero_devis: 'DEV-0042' }, corps)));
    dit(envois(m).length === 1 && pareil(envois(m)[0], { event: NOM, transaction_id: 'DEV-0042', currency: 'EUR' }), 'A3 montant_ttc ' + nom + ' : envoi SANS value', vu(m));
  }

  m = await retour(OUI, (x) => { fenetre(x).dataLayer = [{ event: 'autre' }]; });
  dit(couche(m).length === 2 && couche(m)[0].event === 'autre' && envois(m).length === 1, 'A4 dataLayer déjà présent : conservé, un objet ajouté', vu(m));

  m = await direct(OUI);
  dit(m.titre() === 'Paiement confirmé' && envois(m).length === 1 && pareil(envois(m)[0], { event: NOM, transaction_id: 'DEV-0042', currency: 'EUR' }), 'A5 paiement sans redirection confirmé : un envoi exact', vu(m));
  m = await direct(() => rep(200, { confirme: true }), (x, s) => { s.resultat = { reservation: { numero_devis: 'DEV-0077', email: 'a@b.test', nom: 'Dupont' } }; });
  dit(envois(m).length === 1 && pareil(envois(m)[0], { event: NOM, transaction_id: 'DEV-0077', currency: 'EUR' }), 'A6 réponse sans numero_devis : référence connue du tunnel, rien d\'autre', vu(m));
  m = await retour(() => rep(200, { confirme: true }));
  dit(envois(m).length === 0 && reperes(m).length === 0, 'A7 aucune référence connue : aucun envoi', vu(m));

  // ── B. Rien ne part ailleurs ─────────────────────────────────────────────────────────────────
  const RIEN = [
    ['neutre (retour sans réservation gardée)', () => retour(OUI, null, { autre: '1' })],
    ['attente (réponse pas encore lue)', () => retour(() => new Promise(() => {}))],
    ['en cours (processing)', () => retour(() => rep(200, { confirme: false, statut_stripe: 'processing', numero_devis: 'DEV-0042' }))],
    ['erreur 404', () => retour(() => rep(404, { error: 'x' }))],
    ['erreur 500', () => retour(() => rep(500, { confirme: true, numero_devis: 'DEV-0042' }))],
    ['201 confirme vrai', () => retour(() => rep(201, { confirme: true, numero_devis: 'DEV-0042' }))],
    ['confirme en texte', () => retour(() => rep(200, { confirme: 'true', numero_devis: 'DEV-0042' }))],
    ['réseau coupé', () => retour(() => Promise.reject(new TypeError('réseau')))],
    ['corps illisible', () => retour(() => rep(200, 'ILLISIBLE'))],
    ['direct, serveur 500', () => direct(() => rep(500, { error: 'x' }))],
    ['direct en cours, référence connue du tunnel', () => direct(() => rep(200, { confirme: false, statut_stripe: 'processing' }), (x, st) => { st.resultat = { reservation: { numero_devis: 'DEV-0077' } }; })],
    ['direct en erreur, référence connue du tunnel', () => direct(() => rep(503, { error: 'x' }), (x, st) => { st.resultat = { reservation: { numero_devis: 'DEV-0077' } }; })],
    ['demande de devis à revoir', () => ecran((s) => { s.aRevoir = true; s.resultat = { reservation: { numero_devis: 'DEV-0042' } }; })],
    ['demande envoyée sans paiement en ligne', () => ecran((s) => { s.resultat = { reservation: { numero_devis: 'DEV-0042' } }; })],
    ['réservation déjà payée, sans confirmation lue', () => ecran((s) => { s.resultat = { reservation: { numero_devis: 'DEV-0042', statut_paiement: 'paye' } }; })],
  ];
  for (const [nom, joue] of RIEN) {
    m = await joue();
    dit(couche(m) === undefined && reperes(m).length === 0, 'B ' + nom + ' : ni dataLayer ni repère', vu(m) + ' ' + reperes(m));
  }

  // ── C. Une seule fois par réservation ────────────────────────────────────────────────────────
  const premier = await retour(OUI);
  m = await retour(OUI, (x) => { Object.assign(x.local.d, premier.local.d); });
  dit(m.titre() === 'Paiement confirmé' && couche(m) === undefined, 'C1 retour arrière (même réservation, repère présent) : écran confirmé, aucun envoi', vu(m));
  m = await retour(OUI, (x) => { Object.assign(x.local.d, premier.local.d); }, Object.assign({ autre: '1' }, premier.session.d));
  dit(couche(m) === undefined, 'C2 rechargement de la page : aucun envoi', vu(m));
  m = await retour(() => rep(200, { confirme: true, numero_devis: 'DEV-0043' }), (x) => { Object.assign(x.local.d, premier.local.d); });
  dit(envois(m).length === 1 && envois(m)[0].transaction_id === 'DEV-0043', 'C3 autre réservation : son envoi part', vu(m));
  m = await retour(OUI, panne);
  dit(envois(m).length === 1 && pareil(envois(m)[0], { event: NOM, transaction_id: 'DEV-0042', currency: 'EUR' }), 'C4 localStorage lève : l\'envoi part quand même, écran confirmé', vu(m));
  dit(m.titre() === 'Paiement confirmé', 'C4 localStorage lève : titre « Paiement confirmé »', m.titre());
  m = await direct(OUI, panne, 2);
  dit(m.appels.filter((a) => estVerif(a.url)).length === 2 && envois(m).length === 1, 'C5 localStorage lève, deux confirmations dans la même page : un seul envoi (repli mémoire)', vu(m));
  m = await direct(OUI, null, 2);
  dit(envois(m).length === 1, 'C6 deux confirmations dans la même page : un seul envoi', vu(m));

  // ── D. Aucune clé hors des quatre, nulle part ; le plugin ne charge rien ─────────────────────
  const tous = [];
  for (const joue of [() => retour(OUI), () => direct(OUI), () => retour(() => rep(200, { confirme: true, numero_devis: 'DEV-0042', montant_ttc: 80, email: 'a@b.test', nom: 'Dupont', telephone: '0600000000', siret: '1', token: 't' }))]) {
    tous.push.apply(tous, couche(await joue()) || []);
  }
  const cles = Array.from(new Set([].concat.apply([], tous.map((e) => Object.keys(e))))).sort();
  dit(tous.length === 3 && cles.every((k) => PERMIS.indexOf(k) >= 0), 'D1 aucune clé hors de event, transaction_id, value, currency', cles);
  dit(JSON.stringify(tous).search(/a@b\.test|Dupont|0600000000/) < 0, 'D2 aucune donnée personnelle de la réponse ne passe', JSON.stringify(tous));
  const source = fs.readFileSync(path.join(racine, 'assets', 'tunnel.js'), 'utf8');
  dit(!/gtag\(|googletagmanager|google-analytics|document\.cookie/.test(source), 'D3 le tunnel ne charge ni gtag ni GTM et n\'écrit aucun cookie');
  dit(source.split('dataLayer.push(').length === 2, 'D4 un seul dataLayer.push dans le tunnel', source.split('dataLayer.push(').length - 1);

  console.log('banc_conversion : ' + vertes + ' vertes, ' + rouges + ' rouges');
  process.exit(rouges ? 1 : 0);
})().catch((e) => { console.log('ROUGE banc interrompu : ' + (e && e.stack || e).toString().slice(0, 300)); process.exit(1); });
