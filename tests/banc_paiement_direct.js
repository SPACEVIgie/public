// Suite du banc PLUGIN-LOT-A : paiement SANS redirection (doPayer), Stripe bouchonné.
'use strict';
const { monter, rep, attendre } = require('./banc_outils.js');
module.exports = async function ({ racine, dit, verdict, T, CLE, estVerif, SECRET }) {
  // resultat = ce que rend stripe.confirmPayment ; reponse = ce que rend le serveur
  async function payer(resultat, reponse) {
    const m = monter({ racine, recherche: '', reponse: (u) => (estVerif(u) ? reponse() : new Promise(() => {})) });
    await attendre();
    const s = m.prise.state, vu = {};
    s.step = 7; s.reservationId = 42; s.stripeClientSecret = SECRET; s.stripeElements = {};
    s.stripe = { confirmPayment(p) { vu.garde = Object.assign({}, m.session.d); vu.params = p; return typeof resultat === 'function' ? resultat() : Promise.resolve(resultat); } };
    m.prise.doPayer();
    await attendre();
    return { m, s, vu, verifs: m.appels.filter((a) => estVerif(a.url)) };
  }
  if (!monter({ racine, recherche: '' }).prise.doPayer) { dit(false, 'D0 doPayer introuvable'); return; }
  const CAS = [
    ['D1 Stripe succeeded, serveur confirme', 'succeeded', () => rep(200, { confirme: true, numero_devis: 'DEV-0042' }), 'ok'],
    ['D2 Stripe processing, serveur processing', 'processing', () => rep(200, { confirme: false, statut_stripe: 'processing' }), 'cours'],
    ['D3 Stripe succeeded, serveur 500', 'succeeded', () => rep(500, { error: 'Erreur serveur' }), 'inconnu'],
    ['D4 Stripe succeeded, réseau coupé', 'succeeded', () => Promise.reject(new TypeError('réseau')), 'inconnu'],
    ['D5 Stripe processing, serveur 503', 'processing', () => rep(503, { error: 'indisponible' }), 'inconnu'],
  ];
  for (const [nom, statut, reponse, attendu] of CAS) {
    const { m, s, vu, verifs } = await payer({ paymentIntent: { status: statut } }, reponse);
    dit(JSON.stringify(vu.garde) === JSON.stringify({ [CLE]: '42' }), nom + ' : avant l\'appel à Stripe, seul l\'identifiant 42 est gardé', JSON.stringify(vu.garde));
    dit(!(CLE in m.session.d), nom + ' : sans redirection, l\'identifiant est oublié');
    dit(verifs.length === 1 && /\/confirmer-paiement\/42$/.test(verifs[0].url), nom + ' : le serveur est interrogé une fois', verifs.length);
    dit(verifs.length === 1 && verifs[0].ecran.indexOf(T.attente) >= 0 && verifs[0].ecran.indexOf(T.ok) < 0, nom + ' : attente affichée, pas « confirmé »');
    dit(s.step === 6, nom + ' : écran final', s.step);
    verdict(nom, m, attendu);
    dit(JSON.stringify([m.session.d, m.local.d, m.journal]).indexOf(SECRET) < 0, nom + ' : client_secret ni gardé ni journalisé');
  }
  for (const [nom, resultat] of [
    ['D6 Stripe refuse', { error: { message: 'Carte refusée' } }],
    ['D7 Stripe requires_action', { paymentIntent: { status: 'requires_action' } }],
    ['D8 Stripe sans paymentIntent', {}],
  ]) {
    const { m, s, verifs } = await payer(resultat, () => rep(200, { confirme: true, numero_devis: 'DEV-0042' }));
    dit(verifs.length === 0 && s.step === 7 && s.verifPaiement == null, nom + ' : pas d\'écran final, serveur non interrogé', s.step);
    dit(m.root.innerHTML.indexOf(T.ok) < 0 && !(CLE in m.session.d), nom + ' : pas de « confirmé », rien de gardé');
  }
};
