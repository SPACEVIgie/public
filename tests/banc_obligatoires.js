// Banc 2.7.11 à 2.7.14 : champs obligatoires signalés (étiquette « * », required, mention), et réponses du
// serveur que le tunnel ignorait. Usage : node banc_obligatoires.js <racine du plugin>
'use strict';
const fs = require('fs'), path = require('path');
const { monter, rep, attendre } = require('./banc_outils.js');
const racine = process.argv[2];
let vertes = 0, rouges = 0;
const dit = (ok, nom, vu) => { ok ? vertes++ : rouges++; console.log((ok ? 'VERT  ' : 'ROUGE ') + nom + (!ok && vu !== undefined ? ' — vu : ' + JSON.stringify(vu).slice(0, 160) : '')); };
const cat = { amenagements: [], restauration: [], pauses: [{ id: 5, nom: 'Café', prix_ht: 5, unite_facturation: 'personne' }] };
const tarif = { tarif_ht_net: 100, tarif_ttc: 120 };
const salle = { id: 3, nom: 'Salle A', capacite: 10, tarif };
const dispo = { espaces: [salle], taille_demandee: { id: 1 } };
const base = (s) => { s.search.date = '2027-01-12'; s.search.capaciteMin = '4'; s.disponibilite = dispo; s.selectedEspaceId = 3; s.optionsCatalogue = cat; };
const ECRANS = [
  ['recherche', (s) => { s.step = 1; }, ['spr-date', 'spr-capacite']],
  ['recherche à l\'heure', (s) => { s.step = 1; s.search.unite = 'heure'; }, ['spr-date', 'spr-capacite', 'spr-heure-debut', 'spr-heure-fin']],
  ['recherche, date ajoutée', (s) => { s.step = 1; s.datesSupp = [{ key: 1, date: '', unite: 'journee' }]; }, ['spr-date', 'spr-capacite', 'spr-md-date-1']],
  ['salle', (s) => { base(s); s.step = 2; }, []],
  ['options', (s) => { base(s); s.step = 3; }, []],
  ['pause', (s) => { base(s); s.step = 3; s.pauseModal = { formule_id: 5, nombre_personnes: 4, heure_pause: '10:00' }; }, ['spr-pause-effectif', 'spr-pause-heure']],
  ['professionnel', (s) => { base(s); s.step = 4; s.optionsPaiement = {}; s.contact.type = 'professionnel'; }, ['spr-c-siret', 'spr-c-nom', 'spr-c-raison', 'spr-c-adresse', 'spr-c-email', 'spr-c-telephone']],
  ['particulier', (s) => { base(s); s.step = 4; s.optionsPaiement = {}; s.contact.type = 'particulier'; }, ['spr-c-raison', 'spr-c-email', 'spr-c-telephone']],
  ['récapitulatif', (s) => { base(s); s.step = 5; }, ['spr-cgps-toggle']],
];
(async () => {
  for (const [nom, prep, attendus] of ECRANS) {
    const m = monter({ racine }); prep(m.prise.state); m.prise.render();
    const html = m.root.innerHTML;
    const requis = [...html.matchAll(/<input[^>]*\brequired\b[^>]*>/g)].map((x) => (/ id="([^"]*)"/.exec(x[0]) || [])[1]).filter(Boolean).sort();
    dit(JSON.stringify(requis) === JSON.stringify([...attendus].sort()), nom + ' : required sur les champs exigés, et eux seuls', requis);
    for (const id of attendus.filter((x) => x !== 'spr-cgps-toggle')) {
      const l = new RegExp('<label for="' + id + '">([^<]*)</label>').exec(html);
      dit(!!l && / \*$/.test(l[1]), nom + ' / ' + id + ' : « * » dans l\'étiquette', l && l[1]);
    }
    const etoiles = [...html.matchAll(/<label for="([^"]*)">[^<]* \*<\/label>/g)].map((x) => x[1]);
    dit(etoiles.every((id) => attendus.includes(id)), nom + ' : pas de « * » sur un champ facultatif', etoiles);
    const mentions = html.split('* Champ obligatoire').length - 1;
    const attendu = nom === 'salle' || nom === 'options' ? 0 : 1;
    dit(mentions === attendu, nom + ' : mention « * Champ obligatoire » ' + attendu + ' fois', mentions);
  }
  { // conditions générales : le nom lu contient le lien et l'astérisque
    const m = monter({ racine }); base(m.prise.state); m.prise.state.step = 5; m.prise.render();
    const n = /id="spr-cgps-texte">([\s\S]*?)<\/div>/.exec(m.root.innerHTML);
    dit(/aria-labelledby="spr-cgps-texte"/.test(m.root.innerHTML) && n && n[1].replace(/<[^>]*>/g, '') === "J'ai lu et j'accepte les conditions générales de prestations de services *", 'conditions générales : nom complet', n && n[1]);
  }
  { // bureaux
    const m = monter({ racine }); base(m.prise.state); m.prise.state.step = 2; m.prise.state.search.typeReservation = 'bureau'; m.prise.render();
    dit(m.root.innerHTML.includes('chaque bureau est affiché à son tarif'), 'étape Salle : texte des bureaux');
  }
  { // lien expiré en cours de route
    let options = 0;
    const m = monter({ racine, reponse: (u, o) => {
      if (/options-paiement/.test(u)) { options++; return rep(200, JSON.parse(o.body).token ? { identifie: false, session_expiree: true } : { identifie: false, paiement_en_ligne_disponible: true }); }
      if (/tunnel\/options/.test(u)) return rep(200, cat);
      if (/disponibilite/.test(u)) return rep(200, Object.assign({ identifie: false }, dispo));
      return new Promise(() => {});
    } });
    const s = m.prise.state; base(s); s.token = 'jeton'; s.identifie = true; s.step = 4;
    m.prise.optionsPaiement(); await attendre();
    const relue = m.appels.filter((a) => /tunnel\/disponibilite/.test(a.url));
    dit(/lien de connexion a expiré/.test(m.texte()), 'lien expiré : le client est prévenu', m.texte());
    dit(relue.length === 1 && !/token=/.test(relue[0].url), 'lien expiré : prix relus une fois, sans jeton', relue.map((a) => a.url));
    dit(options === 2 && s.step === 4 && s.token === null, 'lien expiré : étape gardée, pas de boucle', [options, s.step, s.token]);
  }
  { // refus d'un champ à l'envoi, et espaces retirés
    const m = monter({ racine, reponse: (u) => (/reserver/.test(u) ? rep(400, { error: 'Le champ « adresse électronique » n\'est pas accepté : adresse électronique invalide.', motif: 'champ_invalide', champ: 'email' }) : new Promise(() => {})) });
    const s = m.prise.state; base(s); s.optionsPaiement = {}; s.step = 5; s.cgpsAcceptees = true;
    Object.assign(s.contact, { type: 'particulier', raison_sociale: '  Marie  ', email: 'marie@x', telephone: '0612345678' });
    m.prise.reserver(); await attendre();
    const envoi = m.appels.filter((a) => /reserver/.test(a.url));
    dit(envoi.length === 1 && JSON.parse(envoi[0].opts.body).contact.raison_sociale === 'Marie', 'envoi : coordonnées sans espaces autour');
    dit(s.step === 4 && /adresse électronique invalide/.test(m.texte()), 'refus d\'un champ : retour à l\'étape Paiement avec la phrase du serveur', [s.step]);
  }
  { // (2.7.12) champs refusés : marqués, rattachés au message, marque levée à la saisie
    const marque = (m, id, precis = true) => { const c = m.champ(id); return !!c && c.attrs['aria-invalid'] === 'true' && c.attrs['aria-describedby'] === (precis ? id + '-erreur' : 'spr-erreur'); };
    let m = monter({ racine, champs: true }), s = m.prise.state;
    m.prise.rechercher();
    dit(/id="spr-erreur"/.test(m.root.innerHTML) && marque(m, 'spr-date') && marque(m, 'spr-capacite'), 'recherche vide : date et effectif marqués');
    dit(m.actif() === m.champ('spr-date'), 'recherche vide : focus sur la date');
    m.champ('spr-date').ecoutes.input();
    dit(marque(m, 'spr-date'), 'champ touché mais encore vide : la marque reste');
    m.champ('spr-date').value = '2027-02-09'; m.champ('spr-date').ecoutes.input();
    dit(!marque(m, 'spr-date') && marque(m, 'spr-capacite'), 'date modifiée : sa marque est levée, pas l\'autre');
    m.prise.render();
    dit(!marque(m, 'spr-date') && marque(m, 'spr-capacite'), 'rendu suivant : la marque levée ne revient pas');
    s.error = null; m.prise.render();
    dit(!marque(m, 'spr-capacite'), 'message effacé : plus aucune marque');
    s.search.date = '2027-02-09'; s.search.capaciteMin = 4; m.prise.ajouterDate(); m.prise.ajouterDate();
    s.datesSupp[0].date = '2027-02-09'; m.prise.rechercherMulti();
    dit(!marque(m, 'spr-md-date-' + s.datesSupp[0].key) && marque(m, 'spr-md-date-' + s.datesSupp[1].key), 'date ajoutée vide : elle seule est marquée');
    s.datesSupp[1].date = '2027-02-10'; m.prise.rechercherMulti();
    dit(marque(m, 'spr-md-date-' + s.datesSupp[0].key, false) && !marque(m, 'spr-date', false), 'date en double : la répétition est marquée');
    m = monter({ racine, champs: true }); s = m.prise.state; base(s); s.step = 4; s.optionsPaiement = {}; m.prise.render();
    m.champ('spr-btn-continuer4').onclick();
    dit(marque(m, 'spr-c-type', false), 'professionnel ou particulier non choisi : groupe marqué');
    s.contact.type = 'particulier'; m.prise.render(); m.champ('spr-btn-continuer4').onclick();
    dit(marque(m, 'spr-c-raison') && marque(m, 'spr-c-email') && !marque(m, 'spr-c-telephone'), 'particulier : nom et e-mail marqués');
    for (const [mail, passe] of [['abc', false], ['a@b', false], ['a b@c.fr', false], [' nom@exemple.fr ', true], ['a+b@sous.exemple.com', true]]) {
      Object.assign(s.contact, { raison_sociale: 'Marie', email: mail, telephone: '0612345678' }); s.step = 4; s.error = null; m.prise.render();
      m.champ('spr-btn-continuer4').onclick();
      dit(passe ? s.step === 5 : s.step === 4 && marque(m, 'spr-c-email', false) && /nom@exemple\.fr/.test(s.error), 'e-mail « ' + mail + ' » ' + (passe ? 'accepté' : 'refusé avec un exemple'), [s.step, s.error]);
    }
    m = monter({ racine, champs: true }); s = m.prise.state; base(s); s.step = 5; m.prise.render();
    const casse = () => /id="spr-cgps-toggle"[^>]*aria-invalid="true" aria-describedby="spr-cgps-erreur"/.test(m.root.innerHTML) && /id="spr-cgps-erreur"/.test(m.root.innerHTML);
    dit(!casse(), 'conditions générales : rien avant l\'envoi');
    m.prise.reserver(); dit(casse(), 'conditions générales non acceptées : case rattachée au message');
  }
  { // (2.7.14) résultat de la recherche annoncé
    const espaces = (n) => Array.from({ length: n }, (_, i) => Object.assign({}, salle, { id: i + 1 }));
    let reponse;
    const m = monter({ racine, reponse: (u) => (/tunnel\/disponibilite/.test(u) ? rep(200, reponse) : new Promise(() => {})) });
    const s = m.prise.state; s.search.date = '2027-02-11'; s.search.capaciteMin = 6;
    const chercher = async (r) => { reponse = r; s.step = 1; m.prise.render(); m.prise.rechercher(); await attendre(); return m.annonce(); };
    const attendu = async (r, texte, nom) => { const a = await chercher(r); dit(a === texte, nom, a); };
    await attendu({ espaces: espaces(4) }, 'Étape 2 sur 5 : Salle. 4 espaces disponibles.', 'annonce : quatre espaces');
    await attendu({ espaces: espaces(1) }, 'Étape 2 sur 5 : Salle. 1 espace disponible.', 'annonce : un espace');
    await attendu({ espaces: [] }, 'Étape 2 sur 5 : Salle. Aucune disponibilité. Essayez une autre date, ou laissez-nous vos coordonnées.', 'annonce : aucune disponibilité');
    // (2.7.18) accord au féminin, dans l'annonce et au bandeau
    s.search.typeReservation = 'salle_reunion';
    await attendu({ espaces: espaces(2), type_repli: 'bureau' }, 'Étape 2 sur 5 : Salle. Aucune salle de réunion ne convient, mais ces bureaux sont libres. 2 espaces disponibles.', 'annonce : aucune salle, des bureaux libres');
    dit(m.texte().includes('Aucune salle de réunion ne convient, mais ces bureaux sont libres.'), 'bandeau : aucune salle, des bureaux libres');
    s.search.typeReservation = 'bureau';
    await attendu({ espaces: espaces(2), type_repli: 'salle_reunion' }, 'Étape 2 sur 5 : Salle. Aucun bureau ne convient, mais ces salles de réunion sont libres. 2 espaces disponibles.', 'annonce : autre type proposé');
    dit(m.texte().includes('Aucun bureau ne convient, mais ces salles de réunion sont libres.'), 'bandeau : même phrase');
    reponse = { espaces: espaces(3) }; m.prise.rechercher(null, true); await attendre();
    dit(m.annonce() === '3 espaces disponibles.', 'même étape, autre résultat : résultat redit', m.annonce());
    s.step = 3; s.optionsCatalogue = cat; m.prise.render();
    dit(m.annonce() === 'Étape 3 sur 5 : Options', 'autre étape : pas de résultat', m.annonce());
  }
  { // (2.7.22) « mon espace » : la demande d'annulation ne part qu'après « Oui »
    const src = fs.readFileSync(path.join(racine, 'assets', 'mon-espace.js'), 'utf8');
    dit((src.match(/doAnnuler\b/g) || []).length === 2 && /btnAnnulerOui\.onclick = doAnnuler;/.test(src), 'annulation : envoyée par le seul bouton « Oui »');
    dit(/annulationConfirm !== 'question'\) return;/.test(src), 'annulation : rien ne part sans la question');
  }
  { // (2.7.20) remplissage automatique, groupes de choix nommés, liens des fiches
    const ecran = (prep) => { const m = monter({ racine }); base(m.prise.state); prep(m.prise.state); m.prise.render(); return m.root.innerHTML; };
    const auto = (html) => [...html.matchAll(/<input[^>]* id="(spr-c-[a-z]+)"[^>]*>/g)].map((x) => x[1].slice(6) + '=' + ((/ autocomplete="([^"]*)"/.exec(x[0]) || [])[1] || '-')).sort().join(' ');
    const contact = (type) => ecran((s) => { s.step = 4; s.optionsPaiement = {}; s.contact.type = type; });
    const pro = contact('professionnel'), part = contact('particulier');
    dit(auto(pro) === 'adresse=address-line1 email=email nom=name raison=organization siret=- telephone=tel', 'professionnel : remplissage automatique', auto(pro));
    dit(auto(part) === 'email=email raison=name telephone=tel', 'particulier : remplissage automatique', auto(part));
    // Tout bouton radio est dans un groupe nommé : le groupe ouvert juste avant lui est du bon nom.
    const groupe = (html, nom) => { const i = html.indexOf('name="' + nom + '"'); const g = html.slice(0, i).match(/<div[^>]*role="radiogroup"[^>]*>/g); return i > 0 && g ? (/ aria-label="([^"]*)"/.exec(g[g.length - 1]) || [])[1] : null; };
    dit(groupe(pro, 'spr-mode') === 'Mode de paiement', 'mode de paiement : groupe nommé', groupe(pro, 'spr-mode'));
    const salles = (type, repli) => ecran((s) => { s.step = 2; s.search.typeReservation = type; s.disponibilite = Object.assign({}, dispo, { type_repli: repli, espaces: [
      Object.assign({}, salle, { nom: 'L\'ANSE "B"', url_fiche_site: 'https://s-pace.fr/a/' }), Object.assign({}, salle, { id: 4, nom: 'OSLO', url_fiche_site: 'https://s-pace.fr/b/' })] }); });
    const liens = (html) => [...html.matchAll(/<a class="spr-room-fiche"[^>]* aria-label="([^"]*)">([^<]*)</g)].map((x) => x[1] + '|' + x[2]).join(' ; ');
    const attendus = (t) => t + ' L&#39;ANSE &quot;B&quot;|' + t + ' ; ' + t + ' OSLO|' + t;
    dit(groupe(salles('salle_reunion'), 'spr-espace') === 'Choisissez votre espace', 'choix de l\'espace : groupe nommé');
    for (const [t, r, texte] of [['salle_reunion', null, 'Voir la salle ↗'], ['bureau', null, 'Voir le bureau ↗'], ['salle_reunion', 'bureau', 'Voir le bureau ↗'], ['bureau', 'salle_reunion', 'Voir la salle ↗']]) {
      const vu = liens(salles(t, r)); dit(vu === attendus(texte), 'fiche, ' + t + (r ? ' puis repli ' + r : '') + ' : « ' + texte + ' » et le nom', vu);
    }
  }
  { // (2.7.17) plateaux repas : proposés, envoyés et facturés aux seules dates qui couvrent 12:30
    const catR = { amenagements: [], pauses: [], restauration: [{ id: 3, prix_ht: 10, taux_tva: 10, unite_facturation: 'par_personne' }] };
    const essai = (prep, nb) => {
      const m = monter({ racine }), s = m.prise.state; base(s); s.optionsCatalogue = catR; s.selectedRestauration = nb; prep(s.search, s);
      const total = m.prise.montant(), ht = m.prise.montantHt(); s.selectedRestauration = 0; const sans = m.prise.montant(), sansHt = m.prise.montantHt(); s.selectedRestauration = nb;
      const ecran = (n) => { s.step = n; m.prise.render(); return m.texte(); };
      const t3 = ecran(3), propose = / id="spr-restau-plus"/.test(m.root.innerHTML);
      return { envoi: m.prise.payload().options.restauration.map((r) => r.date_jour + ' ' + r.heure_livraison).join(', '),
        ttc: Math.round((total - sans) * 100) / 100, ht: Math.round((ht - sansHt) * 100) / 100, propose, t3, t5: ecran(5) };
    };
    const D = '2027-01-12', D2 = '2027-01-11';
    const demi = (p) => (r) => { r.unite = 'demi_journee'; r.demiPeriode = p; };
    const heures = (a, b) => (r) => { r.unite = 'heure'; r.heureDebut = a; r.heureFin = b; };
    const plus = (p, sup) => (r, s) => { p(r); s.datesSupp = [Object.assign({ key: 'k', date: D2 }, sup)]; s.disponibiliteMulti = Object.assign({ parJour: [] }, dispo); };
    const jour = (r) => { r.unite = 'journee'; };
    for (const [nom, prep, dates] of [
      ['journée', jour, [D]], ['matinée finissant à 12:30', demi('matin'), [D]], ['11:00–13:00', heures('11:00', '13:00'), [D]],
      ['12:30–14:00', heures('12:30', '14:00'), [D]], ['après-midi', demi('apresmidi'), []], ['12:45–15:00', heures('12:45', '15:00'), []],
      ['09:00–11:00', heures('09:00', '11:00'), []], ['deux journées', plus(jour, { unite: 'journee' }), [D, D2]],
      ['après-midi puis journée', plus(demi('apresmidi'), { unite: 'journee' }), [D2]],
      ['deux après-midi', plus(demi('apresmidi'), { unite: 'demi_journee', demiPeriode: 'apresmidi' }), []],
    ]) {
      const v = essai(prep, 4), n = dates.length;
      dit(v.envoi === dates.map((d) => d + ' 12:30').join(', ') && v.ttc === 44 * n && v.ht === 40 * n && v.propose === n > 0
        && (n ? /Livraison à 12:30/.test(v.t3) && /Plateaux repas \(4\) — Livraison à 12:30/.test(v.t5) : /Plateaux repas retirés/.test(v.t3) && !/Plateaux/.test(v.t5)),
      'plateaux, ' + nom + ' : ' + (n ? n + ' date(s), ' + 44 * n + ' €' : 'ni proposés, ni envoyés, ni facturés'), v);
    }
    const p = essai(plus(demi('apresmidi'), { unite: 'journee' }), 4);
    dit(/seulement le 11 janvier 2027/.test(p.t3) && /sauf les plateaux repas/.test(p.t3) && !/Options \(2 dates\)/.test(p.t5), 'plateaux à une date sur deux : la date est dite, le récapitulatif ne dit pas « 2 dates »', p.t5);
    const z = essai(demi('apresmidi'), 0); dit(!z.envoi && !z.propose && !/lateau/.test(z.t3 + z.t5), 'après-midi, rien choisi : pas de plateau à l\'écran', z);
  }
  { // (2.7.16) titres d'étape : de vrais titres pour un lecteur d'écran
    for (const [f, classe, n] of [['tunnel', 'spr-title', 13], ['mon-espace', 'spme-title', 5]]) {
      const src = fs.readFileSync(path.join(racine, 'assets', f + '.js'), 'utf8');
      const titres = src.match(new RegExp('<div class="' + classe + '"[^>]*', 'g')) || [];
      dit(titres.length === n && titres.every((t) => / role="heading" aria-level="2"/.test(t)), f + '.js : ' + n + ' titres de niveau 2', titres);
    }
  }
  { // (2.7.12) étiquettes reliées, dans tous les scripts
    for (const f of ['tunnel', 'disponibilite', 'mon-espace', 'barre']) {
      const src = fs.readFileSync(path.join(racine, 'assets', f + '.js'), 'utf8').replace(/^\s*\/\/.*$/gm, '');
      const nus = (src.match(/<label[ >][^>]*>/g) || []).filter((l) => !/ for=| class="spr-(payment|nanr|espace|option|room|check)|id="spr-c-type-label"/.test(l));
      dit(nus.length === 0, f + '.js : aucune étiquette sans champ', nus);
    }
  }
  { // payé, dossier clos
    const m = monter({ racine, recherche: '?redirect_status=succeeded', garde: { spr_paiement_reservation: '42' }, reponse: () => rep(200, { confirme: true, dossier_clos: true, numero_devis: 'DEV-1', montant_ttc: 120 }) });
    await attendre();
    dit(/Votre paiement a bien été reçu/.test(m.texte()) && !/confirmée?\b/.test(m.texte()), 'payé sur dossier clos : pas de « confirmé »', m.texte());
  }
  console.log((rouges ? 'ROUGE' : 'VERT') + ' : ' + vertes + ' vertes, ' + rouges + ' rouges');
  process.exit(rouges ? 1 : 0);
})().catch((e) => { console.log('ROUGE banc interrompu : ' + e.stack); process.exit(1); });
