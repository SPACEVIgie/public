// Banc PLUGIN-LOT-A : écran final du paiement en ligne et retour de redirection.
// Usage : node banc_paiement_retour.js <racine du plugin> ; rc=1 dès qu'une vérification est rouge.
'use strict';
const { monter, rep, attendre } = require('./banc_outils.js');
const racine = process.argv[2];
let vertes = 0, rouges = 0;
function dit(ok, nom, vu) {
  if (ok) { vertes++; console.log('VERT  ' + nom); } else { rouges++; console.log('ROUGE ' + nom + (vu !== undefined ? ' — vu : ' + String(vu).slice(0, 90) : '')); }
}
const T = {
  attente: 'Vérification du paiement…', ok: 'Paiement confirmé',
  cours: "Votre paiement est en cours de vérification. Vous recevrez un courriel de confirmation dès qu'il sera validé.",
  inconnu: "Votre paiement n'a pas pu être confirmé pour le moment. Si vous avez été débité, vous recevrez un courriel de confirmation ; sinon vous pouvez réessayer ou nous contacter.",
  neutre: 'Retrouvez la suite de votre réservation dans le courriel qui vous a été envoyé.',
};
const SECRET = 'pi_banc_secret_NEDOITPASFUIR';
const RETOUR = '?autre=1&redirect_status=succeeded&payment_intent=pi_banc&payment_intent_client_secret=' + SECRET;
const CLE = 'spr_paiement_reservation';
const estVerif = (u) => u.indexOf('/tunnel/confirmer-paiement/') >= 0;
const CAS = [
  ['R1 payé', () => rep(200, { confirme: true, numero_devis: 'DEV-0042' }), 'ok'],
  ['R2 déjà confirmé', () => rep(200, { confirme: true, numero_devis: 'DEV-0042' }), 'ok'],
  ['R3 processing', () => rep(200, { confirme: false, statut_stripe: 'processing' }), 'cours'],
  ['R4 autre statut', () => rep(200, { confirme: false, statut_stripe: 'requires_payment_method' }), 'inconnu'],
  ['R5 404', () => rep(404, { error: 'Réservation introuvable' }), 'inconnu'],
  ['R6 400', () => rep(400, { error: 'sans paiement en ligne' }), 'inconnu'],
  ['R7 503', () => rep(503, { error: 'Paiement en ligne indisponible' }), 'inconnu'],
  ['R8 500', () => rep(500, { error: 'Erreur serveur' }), 'inconnu'],
  ['X1 réseau coupé', () => Promise.reject(new TypeError('réseau')), 'inconnu'],
  ['X2 corps illisible', () => rep(200, 'ILLISIBLE'), 'inconnu'],
  ['X3 201 confirme vrai', () => rep(201, { confirme: true, numero_devis: 'DEV-0042' }), 'inconnu'],
  ['X4 confirme en texte', () => rep(200, { confirme: 'true', numero_devis: 'DEV-0042' }), 'inconnu'],
  ['X5 fetch lève', () => { throw new Error('refus'); }, 'inconnu'],
  ['X6 processing mais confirme absent', () => rep(200, { statut_stripe: 'processing' }), 'inconnu'],
];
function verdict(nom, m, attendu) {
  const texte = m.texte(), titre = m.titre();
  if (attendu === 'ok') {
    dit(titre === T.ok, nom + ' : titre « Paiement confirmé »', titre);
    dit(texte.indexOf('DEV-0042') >= 0, nom + ' : la référence rendue par le serveur est affichée', texte);
  } else {
    dit(texte.indexOf(T[attendu]) >= 0, nom + ' : texte attendu (' + attendu + ')', texte);
    dit(texte.indexOf(T.ok) < 0 && texte.indexOf('confirmée') < 0, nom + ' : ni « Paiement confirmé » ni « confirmée »', texte);
  }
  dit(m.annonce() === titre && !!titre, nom + ' : l\'annonce vocale reprend le titre affiché', m.annonce());
  dit(!/r[ée]tractation/i.test(m.root.innerHTML), nom + ' : mot proscrit absent');
}
(async () => {
  // ---- Retour de redirection AVEC identifiant gardé : chaque réponse du serveur ----
  for (const [nom, reponse, attendu] of CAS) {
    const m = monter({ racine, recherche: RETOUR, garde: { [CLE]: '42' }, reponse: (u) => (estVerif(u) ? reponse() : new Promise(() => {})) });
    await attendre();
    const v = m.appels.filter((a) => estVerif(a.url));
    dit(v.length === 1 && /\/tunnel\/confirmer-paiement\/42$/.test(v[0].url) && v[0].opts.method === 'POST', nom + ' : un seul appel POST, réservation 42', v.map((a) => a.url));
    dit(v.length === 1 && v[0].ecran.indexOf(T.attente) >= 0 && v[0].ecran.indexOf(T.ok) < 0, nom + ' : pendant l\'attente, « Vérification du paiement… » et pas « confirmé »');
    verdict(nom, m, attendu);
    dit(m.root.innerHTML.indexOf('spr-steps') < 0 && m.appels.length === v.length, nom + ' : le tunnel ne repart pas à l\'étape 1', m.appels.length);
    dit(m.adresses.length === 1 && m.adresses[0] === '/reserver/?autre=1', nom + ' : adresse nettoyée, le reste gardé', m.adresses);
    dit(!(CLE in m.session.d), nom + ' : identifiant oublié après lecture');
    const fuite = JSON.stringify([m.appels.map((a) => [a.url, a.opts.body, a.opts.headers]), m.journal, m.session.d, m.local.d, m.root.innerHTML]);
    dit(fuite.indexOf(SECRET) < 0 && fuite.indexOf('pi_banc') < 0 && m.journal.length === 0, nom + ' : paramètres de retour ni journalisés, ni gardés, ni envoyés');
  }
  // ---- Retour de redirection SANS identifiant utilisable ----
  for (const [nom, garde, panne] of [['N1 rien de gardé', {}, false], ['N2 identifiant non entier', { [CLE]: '42;x' }, false], ['N3 stockage refusé', {}, true]]) {
    const m = monter({ racine, recherche: RETOUR, garde, panneStockage: panne });
    await attendre();
    dit(m.titre() === T.neutre, nom + ' : écran neutre', m.titre());
    dit(m.appels.length === 0 && m.root.innerHTML.indexOf('spr-steps') < 0, nom + ' : aucun appel, pas d\'étape 1', m.appels.length);
    dit(m.adresses[0] === '/reserver/?autre=1', nom + ' : adresse nettoyée', m.adresses);
    dit(panne || !(CLE in m.session.d), nom + ' : rien ne reste gardé');
  }
  for (const [nom, q] of [['N4 redirect_status seul', '?redirect_status=failed'], ['N5 client_secret seul', '?payment_intent_client_secret=' + SECRET]]) {
    const m = monter({ racine, recherche: q });
    await attendre();
    dit(m.titre() === T.neutre && m.adresses[0] === '/reserver/', nom + ' : écran neutre, adresse nettoyée', m.adresses);
  }
  // ---- Arrivée ordinaire : rien ne change ----
  {
    const m = monter({ racine, recherche: '?autre=1', garde: { [CLE]: '42' } });
    await attendre();
    dit(m.appels.length > 0 && !m.appels.some((a) => estVerif(a.url)), 'O1 arrivée ordinaire : démarrage habituel, aucune vérification de paiement', m.appels.map((a) => a.url));
    dit(m.adresses.length === 0 && m.prise.state.step === 1, 'O1 arrivée ordinaire : adresse intacte, étape 1', m.prise.state.step);
  }
  // ---- Écran final hors vérification : le mode « en ligne » ne suffit plus à écrire « confirmé » ----
  {
    const m = monter({ racine, recherche: '' });
    const s = m.prise.state;
    s.modePaiement = 'en_ligne'; s.resultat = { reservation: { numero_devis: 'DEV-7', statut_paiement: 'en_attente' } }; s.step = 6; m.prise.render();
    dit(m.titre() === 'Demande envoyée', 'E1 mode en ligne sans verdict : pas « Paiement confirmé »', m.titre());
    s.resultat.reservation.statut_paiement = 'paye'; m.prise.render();
    dit(m.titre() === T.ok, 'E2 réservation rendue payée par le serveur : « Paiement confirmé »', m.titre());
  }
  require('./banc_paiement_direct.js')({ racine, dit, verdict, T, CLE, estVerif, SECRET }).then(() => {
    console.log((rouges ? 'ROUGE' : 'VERT') + ' : ' + vertes + ' vertes, ' + rouges + ' rouges');
    process.exit(rouges ? 1 : 0);
  });
})().catch((e) => { console.log('ROUGE banc interrompu : ' + (e && e.stack || e).toString().slice(0, 300)); process.exit(1); });
