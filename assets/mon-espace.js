(function () {
  'use strict';

  // [space_mon_espace] (1.5.0 — réécrit) — l'espace client COMPLET, sur le site : email → lien reçu
  // (ramène ICI) → liste des réservations → détail → demande d'annulation. Même mécanisme que
  // l'identification du tunnel (assets/tunnel.js) : lien magique par email, token lu en
  // ?space_token=, résolu côté serveur par resoudreCompte() (middleware/clientAuth.js) — routes
  // routes/espaceClient.js (demander-lien, moi, reservations, reservations/:id, .../annuler), AUCUNE
  // dupliquée ici.

  var cfg = window.SpaceMonEspaceConfig || {};
  var API_URL = (cfg.apiUrl || 'https://portail.s-pace.fr/sresa/api').replace(/\/$/, '');
  var API_KEY = cfg.apiKey || '';
  var PAGE_URL = cfg.pageUrl || window.location.href.split('?')[0];
  // (1.5.0) URL de retour du lien magique — réglage « URL de retour du lien magique » (vide →
  // repli sur cette page elle-même, cf. s-pace-reservation.php space_reservation_config_commune()).
  var RETURN_URL = cfg.magicReturnUrl || PAGE_URL;
  // (1.6.0) Bouton « Nouvelle réservation » → réglage « URL de la page de réservation ». Vide →
  // pas de bouton (cf. s-pace-reservation.php space_mon_espace_enqueue_assets() : pas de
  // destination devinée, une URL fausse enverrait le client sur une page 404).
  var RESERVATION_URL = cfg.reservationUrl || '';

  var root = document.getElementById('space-mon-espace-app');
  if (!root) return;

  // (2.3.0) L'identité gardée d'une page à l'autre — window.SpaceIdentite (assets/identite.js, chargé
  // AVANT ce fichier, le même que pour le tunnel). Sans lui (script absent d'une page servie par un
  // cache ancien), ces trois fonctions retombent sur le comportement d'avant : le jeton ne vit que
  // dans l'adresse de la page.
  var identite = window.SpaceIdentite || null;
  function jetonArrivee() {
    if (identite) return identite.arrivee();
    return new URLSearchParams(window.location.search).get('space_token') || null;
  }
  function lienIdentifie(url) {
    if (identite) return identite.lien(url);
    if (!state.token) return url;
    return url + (url.indexOf('?') >= 0 ? '&' : '?') + 'space_token=' + encodeURIComponent(state.token);
  }
  function oublierIdentite() {
    if (identite) identite.oublier();
  }

  // (30/08, module partagé) — window.SresaEspaceClientCore est chargé AVANT ce fichier (dépendance
  // wp_enqueue_script posée par s-pace-reservation.php), depuis le même fichier que la page autonome
  // S-RESA (portail.s-pace.fr/sresa/espace-client.js). Il porte désormais les deux gestes libre-
  // service « Modifier l'effectif »/« Supprimer un jour » (jusqu'ici absents d'ici, cf. incident
  // 69eff8a : deux implémentations divergent toujours) et le vocabulaire traduit "Participants".
  // AUCUNE logique de verrou/palier n'est recopiée ici — seul l'appel au cœur + le rendu.
  //
  // WordPress garantit l'ORDRE de chargement des deux scripts, pas le SUCCÈS du fetch réseau
  // externe (le portail peut être indisponible) : on teste donc window.SresaEspaceClientCore À
  // L'USAGE (dans render()/les actions), jamais une seule fois au chargement. Sans lui : les deux
  // contrôles sont masqués avec un message, TOUT LE RESTE de la page (liste, détail, annulation,
  // montant HT, motif) continue de fonctionner à l'identique — jamais de page blanche.
  function coreDisponible() { return !!window.SresaEspaceClientCore; }
  function apiBaseClient() { return API_URL + '/client'; }

  var MOIS = ['janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'];

  var LABELS_RESERVATION = {
    option: 'Option posée', simulation: 'Simulation', devis_envoye: 'Devis envoyé',
    confirme: 'Confirmée', annulee: 'Annulée', non_confirmee: 'Non confirmée',
  };
  var LABELS_PAIEMENT = {
    en_attente: 'En attente', paye: 'Payé', rembourse: 'Remboursé',
    partiellement_rembourse: 'Partiellement remboursé', echec: 'Échec',
  };
  var LABELS_ANNULATION = {
    demande_annulation_client: "Demande d'annulation en cours",
    annulee_client: 'Annulée (à votre demande)',
    annulee_interne: 'Annulée (par notre équipe)',
  };
  var LABELS_JOUR = { a_definir: 'À définir', definitif: 'Définitif' };

  // (2.3.0) Le créneau d'UN jour, tel que GET /client/reservations/:id le sert (routes/espaceClient.js) :
  // par jour, `unite_jour` (journee | demi_journee | heure, ou vide) et `jour_creneau` (matin |
  // apres_midi, vide hors demi-journée) ; par réservation, `resa_unite_choisie`, `resa_heure_debut`,
  // `resa_heure_fin` (« HH:MM »). Les heures n'existent QUE sur la réservation, pas sur le jour : elles
  // ne sont écrites que pour un jour à l'heure d'une réservation elle-même à l'heure.
  // Le créneau se lit PAR JOUR (une réservation peut mêler des matins et une journée entière) — la
  // durée de la réservation ne remplace jamais celle d'un jour qui n'en porte pas.
  // Valeur absente ou inconnue : '' (rien n'est écrit), jamais un mot deviné.
  var LABELS_CRENEAU = { matin: 'Matin', apres_midi: 'Après-midi' };
  function estHeure(texte) { return typeof texte === 'string' && /^([01][0-9]|2[0-3]):[0-5][0-9]$/.test(texte); }
  function libelleCreneauJour(j, d) {
    if (!j) return '';
    if (j.unite_jour === 'journee') return 'Journée';
    if (j.unite_jour === 'demi_journee') {
      return Object.prototype.hasOwnProperty.call(LABELS_CRENEAU, j.jour_creneau) ? LABELS_CRENEAU[j.jour_creneau] : 'Demi-journée';
    }
    if (j.unite_jour === 'heure') {
      if (d && d.resa_unite_choisie === 'heure' && estHeure(d.resa_heure_debut) && estHeure(d.resa_heure_fin)) {
        return d.resa_heure_debut + '–' + d.resa_heure_fin;
      }
      return '';
    }
    return '';
  }

  var state = {
    vue: 'email', // email | envoye | liste | detail | erreur
    token: null,
    email: '',
    erreur: null,
    info: null, // (2.3.0) message neutre de l'écran d'accueil (« Vous êtes déconnecté(e). »)
    loading: false,
    moi: null,
    reservations: [],
    detail: null,
    annulationMotif: '',
    annulationEnvoyee: null, // { palier } après succès
    annulationConfirm: null, // (2.7.22) null | 'question' | 'envoi' : la demande ne part qu'après « Oui »
    annulationErreur: null,
    effectifRefus: null, // (2.7.22) { jourId, texte } : effectif refusé, dit à côté de son champ
    // (30/08) un seul geste jour à la fois affiché en confirmation deux-temps inline (même patron
    // que annulationMotif/annulationEnvoyee ci-dessus, jamais de modale) :
    // { jourId, loading:true } | { jourId, confirmingDelete:true, libelleHtml } | { jourId, deleting:true } | { jourId, error }
    jourSupprConfirm: null,
    // (30/08, gestes 3 & 4) — au plus UNE zone "pauses" OU "aménagement" ouverte à la fois (un seul
    // jour), même principe que jourSupprConfirm ci-dessus : évite plusieurs formulaires actifs en
    // même temps sur un écran mobile étroit.
    pausesJourId: null, // jour dont le panneau pauses est ouvert (ou null)
    pausesListe: null, // pauses du jour ouvert, une fois chargées
    pauseAjoutConfirm: null, // { confirmingAjout:true, message } | { ajoutEnCours:true } | { error }
    pauseRetraitConfirm: null, // { pauseId, confirmingRetrait:true, message } | { pauseId, retraitEnCours:true } | { pauseId, error }
    formulesPause: null, // catalogue mis en cache (statique pour la session)
    amenagementJourId: null, // jour dont le panneau aménagement est ouvert (ou null)
    amenagementApercu: null, // { mail4DejaEnvoye } du jour ouvert
    amenagementCatalogue: null, // catalogue mis en cache
    amenagementMsg: null, // message d'erreur du panneau ouvert
    // (2.5.0) « Ajouter à mon agenda » : panneau ouvert ou non, grille des créneaux en cours de
    // demande, et la grille publique GET /tunnel/creneaux une fois reçue (gardée pour la session).
    agendaOuvert: false,
    agendaChargement: false,
    creneaux: null,
  };

  function api(path, opts) {
    opts = opts || {};
    var headers = { 'Content-Type': 'application/json' };
    if (API_KEY) headers['X-Space-Api-Key'] = API_KEY;
    return fetch(API_URL + path, Object.assign({ headers: headers, cache: 'no-store' }, opts))
      .then(function (res) {
        return res.json().catch(function () { return {}; }).then(function (data) {
          if (!res.ok) { var e = new Error(data.error || 'Erreur serveur'); e.status = res.status; throw e; }
          return data;
        });
      });
  }

  // (2.7.22, RGAA 11.10) Champs refusés : un message par champ, relié par aria-describedby.
  var NOMBRE_ATTENDU = 'Indiquez un nombre de personnes, par exemple 10.';
  var HEURE_ATTENDUE = 'Indiquez l\'heure de la pause, par exemple 10:30.';
  // Le texte saisi → un entier au moins égal à `min`, ou null. Un champ vide n'est pas un zéro.
  function lireNombre(texte, min) {
    var t = String(texte == null ? '' : texte).trim();
    return /^[0-9]{1,6}$/.test(t) && Number(t) >= min ? Number(t) : null;
  }
  function attrsRefus(refuse, idMessage) {
    return refuse ? ' aria-invalid="true" aria-describedby="' + idMessage + '"' : '';
  }
  function messageRefus(refuse, idMessage, texte) {
    return refuse ? h(['<div class="spme-banner spme-error spme-champ-refus" id="', idMessage, '">', esc(texte), '</div>']) : '';
  }
  // Après render() : la marque et le message partent dès que la valeur convient ; `oublier` met l'état à jour.
  function leverALaSaisie(champ, valide, oublier) {
    if (!champ || !champ.getAttribute('aria-invalid')) return;
    champ.addEventListener('input', function () {
      if (!valide(champ.value) || !champ.getAttribute('aria-invalid')) return;
      var message = document.getElementById(champ.getAttribute('aria-describedby'));
      champ.removeAttribute('aria-invalid');
      champ.removeAttribute('aria-describedby');
      if (message) message.parentNode.removeChild(message);
      oublier();
    });
  }
  // Une seule question à la fois à l'écran : en ouvrir une referme les autres.
  function fermerQuestions() {
    state.annulationConfirm = null; state.annulationErreur = null; state.effectifRefus = null;
    state.jourSupprConfirm = null; state.pauseAjoutConfirm = null; state.pauseRetraitConfirm = null;
  }

  function withToken(path) {
    return path + (path.indexOf('?') >= 0 ? '&' : '?') + 'token=' + encodeURIComponent(state.token);
  }

  function esc(str) {
    if (str == null) return '';
    return String(str).replace(/[&<>"']/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
    });
  }

  function h(strings) {
    var args = Array.prototype.slice.call(arguments, 1);
    return strings.reduce(function (acc, s, i) { return acc + s + (args[i] !== undefined ? args[i] : ''); }, '');
  }

  function formatDateFr(iso) {
    if (!iso) return '';
    var d = new Date(String(iso).slice(0, 10) + 'T00:00:00');
    if (isNaN(d.getTime())) return String(iso).slice(0, 10);
    return d.getDate() + ' ' + MOIS[d.getMonth()] + ' ' + d.getFullYear();
  }

  // (30/08, régression du 29/08) — la LISTE d'une réservation affichait r.date_debut/r.date_fin
  // (reservations_salles, un seul bloc — le même défaut « 23 novembre » pour une résa de 4 jours
  // jusqu'au 14 décembre que côté serveur, cf. routes/espaceClient.js) jusqu'à ce que le correctif du
  // 29/08 (commit s-pace-suite 69eff8a) fasse porter GET /client/reservations par premier_jour/
  // dernier_jour/nb_jours (agrégés depuis sresa_jours) à la place — SANS ces deux champs, qui
  // n'existent plus du tout sur cette route. Ce fichier n'avait pas suivi (dernier commit avant celui-
  // ci : 25/08, montant HT) : formatDateFr(r.date_debut) retournait '' (undefined), d'où l'absence
  // totale de date constatée le 29/08 au soir — numéro + statut seuls. Même calcul que
  // portail/sresa/public/espace-client.js::labelPeriode (l'autre écran, déjà à jour depuis le 29/08) :
  // une seule date si un seul jour, sinon toujours "N journées, du … au …", même si les jours sont
  // consécutifs (un intervalle seul laisserait croire à une occupation continue).
  function formatPeriode(r) {
    if (!r.premier_jour) return '';
    if (Number(r.nb_jours) <= 1) return formatDateFr(r.premier_jour);
    return r.nb_jours + ' journées, du ' + formatDateFr(r.premier_jour) + ' au ' + formatDateFr(r.dernier_jour);
  }

  // (30/08, module partagé) — periodeLabel/paiementLabel préfèrent désormais le calcul du cœur
  // partagé (identique à celui d'espace-client.js — plus jamais un 5e endroit qui recopie le même
  // calcul, cf. commentaire au-dessus). formatPeriode/LABELS_PAIEMENT restent le repli si le
  // portail est indisponible (dégradation propre, jamais de page blanche).
  function periodeLabel(r) {
    return coreDisponible() ? window.SresaEspaceClientCore.labelPeriode(r) : formatPeriode(r);
  }

  // paiementLabel corrige au passage un écart réel avec la page autonome : ce fichier ne lisait
  // que statut_paiement (valeur technique de base), jamais mode_paiement — une réservation réglée
  // sur facture/crédit salle/gratuite affichait donc "En attente" ici, à tort (le paiement Stripe
  // n'est simplement pas le canal utilisé). window.SresaEspaceClientCore.labelPaiement vérifie
  // mode_paiement EN PREMIER, exactement comme espace-client.js.
  function paiementLabel(d) {
    if (coreDisponible()) return window.SresaEspaceClientCore.labelPaiement(d);
    return LABELS_PAIEMENT[d.statut_paiement] || d.statut_paiement || '—';
  }

  // (C1f) Montants au format français, À L'AFFICHAGE seulement : TOUJOURS deux décimales, virgule
  // décimale, espace insécable pour les milliers et autour de « € » — « 135,00 », « 12,50 », « 1 250,50 ».
  // Les règles de [space_valeur] avec decimales="2" (includes/class-sresa-valeur.php, Sresa_Valeur : lire,
  // nombre, plus_un, milliers), reprises telles quelles : l'arrondi au plus proche, le demi vers le haut,
  // se fait sur les CHIFFRES. Format FIXE : il ne dépend pas de la langue du navigateur.
  // 🔴 Rien n'est calculé, envoyé ni enregistré avec ces textes : ils ne servent qu'à être LUS. Tout
  // calcul continue de se faire sur les nombres, comme avant.
  // Ce bloc (de INSECABLE à eurosFr) est le MÊME dans assets/tunnel.js et assets/mon-espace.js : deux
  // scripts chargés sur deux pages différentes, sans fichier commun. Le modifier dans l'un, c'est le
  // modifier dans l'autre.
  var INSECABLE = '\u00A0';

  // Un montant → [signe, partie entière, partie décimale], ou null s'il est illisible (texte, vide,
  // virgule, exposant, infini…) : une valeur illisible n'est PAS un zéro. Un nombre est d'abord écrit
  // avec six décimales, ce qui efface le bruit de calcul (96.00000000000001 → « 96.000000 »).
  function lireMontant(valeur) {
    var brut;
    if (typeof valeur === 'number') {
      if (!isFinite(valeur) || Math.abs(valeur) >= 1e12) return null;
      brut = valeur.toFixed(6);
    } else if (typeof valeur === 'string') {
      brut = valeur;
    } else {
      return null;
    }
    var m = /^(-?)([0-9]{1,12})(?:\.([0-9]{1,6}))?$/.exec(brut);
    if (!m) return null;
    var entier = m[2].replace(/^0+/, '');
    return [m[1], entier === '' ? '0' : entier, m[3] || ''];
  }

  // Ajoute 1 à une suite de chiffres (retenue comprise : « 999 » → « 1000 »).
  function plusUn(chiffres) {
    var t = chiffres.split('');
    for (var i = t.length - 1; i >= 0; i--) {
      if (t[i] !== '9') { t[i] = String(Number(t[i]) + 1); return t.join(''); }
      t[i] = '0';
    }
    return '1' + t.join('');
  }

  // « 1250 », « 5 » → « 1 250,50 » ; « 80 », « » → « 80,00 » : toujours deux décimales.
  function nombreFr(entier, fraction) {
    while (fraction.length < 3) fraction += '0';
    var chiffres = entier + fraction.slice(0, 2);
    if (fraction.charAt(2) >= '5') chiffres = plusUn(chiffres);
    var ent = chiffres.slice(0, -2);
    var groupes = [];
    for (var fin = ent.length; fin > 0; fin -= 3) groupes.unshift(ent.slice(Math.max(0, fin - 3), fin));
    return groupes.join(INSECABLE) + ',' + chiffres.slice(-2);
  }

  // Le nombre à afficher, sans unité : « 1 250,50 » — ou '' s'il est illisible (jamais « NaN »).
  // Un montant négatif garde son signe devant la valeur absolue (« -12,50 ») ; un montant qui
  // s'arrondit à zéro n'en porte pas.
  function montantFr(valeur) {
    var lu = lireMontant(valeur);
    if (!lu) return '';
    var texte = nombreFr(lu[1], lu[2]);
    return (lu[0] && /[1-9]/.test(texte) ? '-' : '') + texte;
  }

  // « 162,00 € TTC », « 135,00 € HT », « 60,00 € » (sans unité) — ou null si le montant est illisible.
  function eurosFr(valeur, unite) {
    var texte = montantFr(valeur);
    if (texte === '') return null;
    return texte + INSECABLE + '€' + (unite ? INSECABLE + unite : '');
  }

  // (25/08, §4) TTC toujours affiché ; HT en information QUAND il est fiable. Un montant_ttc
  // MANUEL (staff, cf. précédent du 16/08 — « le miroir HT/TTC n'était pas un bug, le tarif était
  // manuel ») n'a pas de contrepartie HT fiable : mieux vaut alors ne montrer QUE le TTC que
  // d'afficher un HT halluciné à côté d'un montant qu'il ne recalcule plus.
  function fmtMontant(ttc, ht) {
    if (ttc == null) return null;
    var ttcFr = eurosFr(Number(ttc), 'TTC');
    if (ttcFr === null) return null; // (C1f) montant illisible : aucune ligne « Montant », jamais « NaN »
    return { ttc: ttcFr, ht: ht != null ? eurosFr(Number(ht), 'HT') : null };
  }

  // ===================== RENDU =====================
  function render() {
    var body = '';
    if (state.vue === 'email') body = renderEmail();
    else if (state.vue === 'envoye') body = renderEnvoye();
    else if (state.vue === 'erreur') body = renderErreur();
    else if (state.vue === 'liste') body = renderListe();
    else if (state.vue === 'detail') body = renderDetail();
    else body = '<div class="spme-loading">Chargement…</div>';

    var focusAvant = repererFocus();
    root.innerHTML = body;
    bind();
    placerFocus(focusAvant);
    annoncer();
  }

  // (2.7.15, RGAA 7.5 et 12.8) render() réécrit tout l'écran. Même règle que dans le tunnel : le focus
  // retrouve l'élément équivalent, va au titre d'un nouvel écran, et le résultat d'un geste est dit.
  // Rien ne bouge tant que le visiteur n'a rien fait ici, ni s'il est ailleurs dans la page.
  var visiteurActif = false, vueRendue = null, focusEnAttente = null, origine = null, confirmationVue = null, rouverture = false;
  ['click', 'keydown', 'change'].forEach(function (t) { root.addEventListener(t, function () { visiteurActif = true; }, true); });

  function signature(el) {
    return el.id || [el.className, el.getAttribute('data-jour-id'), el.getAttribute('data-pause-id'), el.getAttribute('data-id')].join('|');
  }
  // Rend false si le focus est ailleurs dans la page, sinon la signature à retrouver (ou null).
  function repererFocus() {
    var el = document.activeElement;
    if (!el || el === document.body || el === root) return focusEnAttente;
    return root.contains(el) ? signature(el) : false;
  }
  function trouver(sig) {
    var tous = sig ? root.querySelectorAll('input, select, textarea, button, a, [role="button"], .spme-title') : [];
    for (var i = 0; i < tous.length; i++) if (signature(tous[i]) === sig) return tous[i];
    return null;
  }
  function placerFocus(avant) {
    focusEnAttente = null;
    if (!visiteurActif || avant === false) { vueRendue = state.vue; return; }
    if (state.vue === 'chargement') { focusEnAttente = avant; return; }
    var nouvelleVue = vueRendue !== state.vue;
    vueRendue = state.vue;
    // La fiche est relue puis son panneau rouvert aussitôt : on attend le panneau.
    if (rouverture && state.vue === 'detail') { focusEnAttente = avant; return; }
    var cible = trouver(avant);
    if (!cible && state.annulationEnvoyee && /spme-btn-annuler/.test(avant)) cible = root.querySelector('.spme-ok:last-child');
    // Une question (« Oui, supprimer ce jour ») vient d'apparaître : le focus va à son texte, jamais sur le
    // bouton qui valide. Une fois la question partie, il revient au bouton de départ.
    var question = root.querySelector('.spme-annuler-box p:not(.spme-attente)');
    var cle = question ? question.textContent : null;
    if (cle && cle !== confirmationVue) { origine = origine || avant; cible = question; }
    confirmationVue = cle;
    if (!cible && root.querySelector('.spme-attente') && !nouvelleVue) { origine = origine || avant; focusEnAttente = avant; return; }
    if (!cible) cible = trouver(origine);
    if (cible && cible.disabled) { focusEnAttente = avant; return; }
    if (!question && !root.querySelector('.spme-attente')) origine = null;
    if (!cible && !nouvelleVue && !avant) return;
    if (!cible) cible = (!nouvelleVue && root.querySelector('.spme-error, [aria-expanded="true"]')) || root.querySelector('.spme-title');
    if (!cible) return;
    if (!/^(INPUT|SELECT|TEXTAREA|BUTTON|A)$/.test(cible.tagName) && !cible.hasAttribute('tabindex')) cible.setAttribute('tabindex', '-1');
    cible.focus(nouvelleVue ? undefined : { preventScroll: true });
  }

  var zoneAnnonce = null, attenteAnnonce = null, vueDite = null, messagesDits = [], aDire = '';
  var MODIFICATION_FAITE = 'Modification enregistrée.';
  function compter(n, un, plusieurs) { return n === 1 ? '1 ' + un : n + ' ' + plusieurs; }
  function texteVue() {
    if (state.vue === 'liste') {
      var n = state.reservations.length;
      if (!n) return 'Mes réservations. Aucune réservation trouvée pour ce compte.';
      var annulees = state.reservations.filter(estAnnulee).length;
      var passees = state.reservations.filter(function (r) { return !estAnnulee(r) && r.est_passee; }).length;
      return 'Mes réservations : ' + [[n - annulees - passees, 'à venir', 'à venir'], [passees, 'passée', 'passées'], [annulees, 'annulée', 'annulées']]
        .filter(function (x) { return x[0]; }).map(function (x) { return compter(x[0], x[1], x[2]); }).join(', ') + '.';
    }
    if (state.vue === 'detail' && state.detail) {
      return 'Réservation ' + (state.detail.espace_nom || state.detail.numero_devis || '') + ', '
        + (LABELS_RESERVATION[state.detail.statut_reservation] || state.detail.statut_reservation || '') + '.';
    }
    return 'Mon espace S-PACE.';
  }
  function annoncer() {
    if (!zoneAnnonce) {
      zoneAnnonce = document.createElement('div');
      zoneAnnonce.className = 'spme-annonce';
      zoneAnnonce.setAttribute('aria-live', 'polite');
      zoneAnnonce.setAttribute('aria-atomic', 'true');
      root.parentNode.insertBefore(zoneAnnonce, root.nextSibling);
    }
    if (state.vue === 'chargement') { if (vueDite === null) vueDite = 'chargement'; return; }
    var change = vueDite !== state.vue, premier = vueDite === null, dits = [];
    // Nouvel écran : son titre et ses messages de réussite ou d'erreur. Même écran : tout message neuf.
    var messages = Array.prototype.map.call(root.querySelectorAll('.spme-banner, .spme-annuler-box p:not(.spme-attente)'), function (x) {
      return { texte: x.textContent, fort: /spme-(ok|error)/.test(x.className) };
    });
    if (change) dits.push(texteVue());
    else if (aDire) dits.push(aDire);
    messages.forEach(function (m) { if (change ? m.fort : messagesDits.indexOf(m.texte) < 0) dits.push(m.texte); });
    messagesDits = messages.map(function (m) { return m.texte; });
    vueDite = state.vue; aDire = '';
    if (premier || !dits.length) return;
    clearTimeout(attenteAnnonce);
    zoneAnnonce.textContent = ''; // un texte identique est redit
    attenteAnnonce = setTimeout(function () { zoneAnnonce.textContent = dits.join(' '); }, 200);
  }

  var EMAIL_MANQUANT = 'Merci de renseigner votre email.';
  // (2.7.13) Même règle et même phrase que dans le tunnel (assets/tunnel.js, emailRefus).
  var EMAIL_INVALIDE = 'Merci d\'indiquer une adresse e-mail valide, par exemple nom@exemple.fr.';
  var EMAIL_SERVEUR = /^[^\s@]+@[^\s@]+\.[A-Za-z]{2,}$/;
  // (2.7.12) Nom du champ e-mail (il n'avait que son exemple grisé), et refus rattaché au champ.
  function attrsEmail() {
    return ' aria-label="Adresse e-mail" autocomplete="email"'
      + (state.erreur && (state.erreur === EMAIL_MANQUANT || state.erreur === EMAIL_INVALIDE) ? ' aria-invalid="true" aria-describedby="spme-erreur"' : '');
  }

  function renderEmail() {
    return h(['<div class="spme-card">',
      '<div class="spme-title" role="heading" aria-level="2">Mon espace S-PACE</div>',
      '<p class="spme-text">Retrouvez vos réservations, leur statut et vos demandes d\'annulation. ',
      'Indiquez votre email, vous recevez un lien de connexion valable 2 heures — aucun mot de passe.</p>',
      state.info ? h(['<div class="spme-banner spme-ok">', esc(state.info), '</div>']) : '',
      state.erreur ? h(['<div class="spme-banner spme-error" id="spme-erreur">', esc(state.erreur), '</div>']) : '',
      '<div class="spme-identify-row">',
      '<input type="email" class="spme-email-input"', attrsEmail(), ' placeholder="votre@email.fr" value="', esc(state.email), '">',
      '<button class="spme-btn spme-primary spme-btn-envoyer"', state.loading ? ' disabled' : '', '>',
      state.loading ? 'Envoi…' : 'Recevoir mon lien', '</button>',
      '</div></div>']);
  }

  function renderEnvoye() {
    return h(['<div class="spme-card">',
      '<div class="spme-title" role="heading" aria-level="2">Mon espace S-PACE</div>',
      '<div class="spme-banner spme-ok">Email envoyé ! Cliquez sur le lien reçu (valable 2 heures) pour retrouver vos réservations ici.</div>',
      '</div>']);
  }

  function renderErreur() {
    return h(['<div class="spme-card">',
      '<div class="spme-title" role="heading" aria-level="2">Mon espace S-PACE</div>',
      '<div class="spme-banner spme-error" id="spme-erreur">', esc(state.erreur || 'Lien invalide ou expiré.'), '</div>',
      '<p class="spme-text">Redemandez un lien de connexion ci-dessous.</p>',
      '<div class="spme-identify-row">',
      '<input type="email" class="spme-email-input"', attrsEmail(), ' placeholder="votre@email.fr" value="', esc(state.email), '">',
      '<button class="spme-btn spme-primary spme-btn-envoyer"', state.loading ? ' disabled' : '', '>',
      state.loading ? 'Envoi…' : 'Recevoir mon lien', '</button>',
      '</div></div>']);
  }

  // Lien vers le tunnel de réservation, IDENTIFIÉ. Cf. réglage « URL de la page de réservation ».
  // (2.3.0) Le jeton n'est plus écrit dans ce lien quand il est rangé dans le navigateur et que le
  // tunnel est sur le même site : le tunnel le relit lui-même (assets/identite.js). Il n'y est
  // remis que si le rangement a échoué (navigation privée…) ou si le tunnel est sur un autre site —
  // alors, comme avant, en ?space_token=, que tunnel.js lit au chargement.
  function lienNouvelleReservation() {
    if (!RESERVATION_URL) return null;
    return lienIdentifie(RESERVATION_URL);
  }

  // (2.3.0) Les deux boutons de l'espace ouvert, les MÊMES sur la liste et sur le détail d'une
  // réservation : « + Nouvelle réservation » (si la page de réservation est réglée) et « Se déconnecter ».
  function renderBoutonsSession() {
    var lienResa = lienNouvelleReservation();
    return h(['<div class="spme-session">',
      lienResa ? h(['<a class="spme-btn spme-primary spme-btn-nouvelle" href="', esc(lienResa), '">+ Nouvelle réservation</a>']) : '',
      '<button class="spme-btn spme-ghost spme-btn-deconnexion">Se déconnecter</button>',
      '</div>']);
  }

  // (2.4.0) Une réservation est ANNULÉE quand son état le dit (`statut_reservation` = annulee) ou que
  // son annulation est prononcée (`statut_annulation` = annulee_client | annulee_interne). Une DEMANDE
  // d'annulation en cours (demande_annulation_client) n'est pas une annulation : la réservation tient.
  function estAnnulee(r) {
    return !!r && (r.statut_reservation === 'annulee'
      || r.statut_annulation === 'annulee_client' || r.statut_annulation === 'annulee_interne');
  }

  function renderListe() {
    var entete = h(['<div class="spme-header">',
      '<div>',
      '<div class="spme-title" role="heading" aria-level="2">Mes réservations</div>',
      state.moi && state.moi.raison_sociale ? h(['<div class="spme-sub">', esc(state.moi.raison_sociale), '</div>']) : '',
      '</div>',
      renderBoutonsSession(),
      '</div>']);
    // Erreur venue du détail (ex. réservation devenue inaccessible) : affichée ici puis effacée,
    // pour ne pas la répéter à chaque retour sur la liste.
    var erreurHtml = state.erreur ? h(['<div class="spme-banner spme-error">', esc(state.erreur), '</div>']) : '';
    state.erreur = null;

    if (!state.reservations.length) {
      return h(['<div class="spme-card">', entete, erreurHtml,
        '<p class="spme-text">Aucune réservation trouvée pour ce compte.</p></div>']);
    }

    // (2.4.0) Une réservation ANNULÉE ne porte plus qu'UNE pastille — « Annulée par notre équipe » si
    // c'est l'équipe qui l'a annulée, « Annulée » sinon — au lieu de deux (« Annulée » puis « Annulée
    // (par notre équipe) »), dont la seconde sortait de la carte sur téléphone. Les autres réservations
    // gardent leurs pastilles d'avant (état, puis « Demande d'annulation en cours » le cas échéant).
    // La référence est dans son propre élément : elle ne se coupe pas en son milieu (mon-espace.css).
    function ligneResa(r) {
      var pastilles;
      if (estAnnulee(r)) {
        var parEquipe = r.statut_annulation === 'annulee_interne';
        pastilles = h(['<span class="spme-badge spme-badge-warn spme-badge-annulee" data-par="', parEquipe ? 'equipe' : 'autre', '">',
          parEquipe ? 'Annulée par notre équipe' : 'Annulée', '</span>']);
      } else {
        pastilles = h(['<span class="spme-badge">', esc(LABELS_RESERVATION[r.statut_reservation] || r.statut_reservation), '</span>',
          r.statut_annulation && LABELS_ANNULATION[r.statut_annulation]
            ? h(['<span class="spme-badge spme-badge-warn">', esc(LABELS_ANNULATION[r.statut_annulation]), '</span>']) : '']);
      }
      return h(['<div class="spme-resa-row" role="button" tabindex="0" data-id="', r.id, '">',
        '<div class="spme-resa-main">',
        '<div class="spme-resa-titre">', esc(r.espace_nom || 'Réservation'), ' — <span class="spme-resa-ref">', esc(r.numero_devis || ('#' + r.id)), '</span></div>',
        '<div class="spme-resa-dates">', esc(periodeLabel(r)), '</div></div>',
        '<div class="spme-resa-statuts">', pastilles, '</div></div>']);
    }

    // Ordre : plus proche au plus lointain, passées à part (même tri que
    // portail/sresa/public/espace-client.js::afficherListe, posé le 29/08 — l'API renvoie déjà
    // est_passee calculé côté SQL sur CURRENT_DATE, jamais new Date() ici, cf. piège UTC+2 pg). "À
    // venir" inclut les réservations en cours, triées du plus proche au plus lointain ; "Passées",
    // séparées, du plus récent au plus ancien.
    // (2.4.0) Les réservations ANNULÉES ont leur propre groupe, après « Passées » : elles ne sont plus
    // rangées sous « À venir » (ni sous « Passées »). Elles restent TOUTES visibles et s'ouvrent comme
    // les autres ; de la plus récente à la plus ancienne.
    var aVenir = state.reservations.filter(function (r) { return !estAnnulee(r) && !r.est_passee; })
      .sort(function (a, b) { return a.premier_jour < b.premier_jour ? -1 : 1; });
    var passees = state.reservations.filter(function (r) { return !estAnnulee(r) && r.est_passee; })
      .sort(function (a, b) { return a.dernier_jour > b.dernier_jour ? -1 : 1; });
    var annulees = state.reservations.filter(estAnnulee)
      .sort(function (a, b) { return a.premier_jour > b.premier_jour ? -1 : 1; });

    function section(titre, liste, groupe) {
      return liste.length ? h(['<h3 class="spme-section-titre" data-groupe="', groupe, '">', titre, '</h3>', liste.map(ligneResa).join('')]) : '';
    }

    var lignes = section('À venir', aVenir, 'a-venir') + section('Passées', passees, 'passees') + section('Annulées', annulees, 'annulees');

    return h(['<div class="spme-card">', entete, erreurHtml, '<div class="spme-resa-list">', lignes, '</div></div>']);
  }

  // Zone de confirmation deux-temps pour la suppression d'un jour (Cran 3, PRINCIPES.md — jamais
  // de modale). Même patron que le bloc annulation ci-dessous, scopé à CE jour plutôt qu'à toute
  // la fiche. libelleHtml vient de window.SresaEspaceClientCore.apercuSuppressionJour — DÉJÀ du
  // HTML sûr (même construction que le lien CGPS d'espace-client.js), jamais ré-échappé ici.
  function renderJourSupprZone(jourId) {
    var action = state.jourSupprConfirm;
    if (!action || action.jourId !== jourId) return '';
    if (action.loading) return '<p class="spme-text spme-attente">Calcul en cours…</p>';
    if (action.deleting) return '<p class="spme-text spme-attente">Suppression…</p>';
    if (action.error) return h(['<div class="spme-banner spme-error">', esc(action.error), '</div>']);
    if (action.confirmingDelete) {
      return h(['<div class="spme-annuler-box">',
        '<p class="spme-text">', action.libelleHtml, '</p>',
        '<button class="spme-btn spme-btn-danger spme-btn-jour-suppr-confirmer" data-jour-id="', jourId, '">Oui, supprimer ce jour</button>',
        '<button class="spme-btn spme-btn-jour-suppr-annuler" data-jour-id="', jourId, '">Non</button>',
        '</div>']);
    }
    return '';
  }

  // ===================== GESTES 3 (pauses) & 4 (aménagement), 30/08 =====================
  // Même famille que renderJourSupprZone ci-dessus : appellent UNIQUEMENT
  // window.SresaEspaceClientCore, aucune règle de verrou recopiée, AUCUN montant affiché (décision
  // Olivier 30/08 — les aperçus ne portent qu'un texte fixe). Geste 3 = confirmation en deux temps
  // (un effet réel : stock à l'échéance, facturation complémentaire) ; geste 4 = simple clic (aucun
  // effet prix/stock), comme le geste 2 (effectif).

  function renderPausesZone(jourId) {
    if (state.pausesJourId !== jourId) return '';
    if (!state.pausesListe) return '<p class="spme-text spme-attente">Chargement…</p>';
    var lignes = state.pausesListe.map(function (p) {
      var retraitZone = '';
      var rc = state.pauseRetraitConfirm;
      if (rc && rc.pauseId === p.id) {
        if (rc.retraitEnCours) retraitZone = '<p class="spme-text spme-attente">Retrait…</p>';
        else if (rc.error) retraitZone = h(['<div class="spme-banner spme-error">', esc(rc.error), '</div>']);
        else if (rc.confirmingRetrait) {
          retraitZone = h(['<div class="spme-annuler-box">',
            '<p class="spme-text">', esc(rc.message), '</p>',
            '<button class="spme-btn spme-btn-danger spme-btn-pause-retrait-confirmer" data-pause-id="', p.id, '" data-jour-id="', jourId, '">Oui, retirer cette pause</button>',
            '<button class="spme-btn spme-btn-pause-retrait-annuler">Non</button>',
            '</div>']);
        }
      }
      var boutonRetrait = p.peut_retirer && !(rc && rc.pauseId === p.id)
        ? h(['<button class="spme-btn spme-btn-danger spme-btn-pause-retrait" data-pause-id="', p.id, '" data-jour-id="', jourId, '" aria-label="', esc('Retirer la pause de ' + String(p.heure_pause).slice(0, 5) + ', ' + p.formule_nom), '">Retirer</button>'])
        : (p.peut_retirer ? '' : '<span class="spme-sub">déjà réalisée</span>');
      return h(['<div class="spme-jour-row"><span>', esc(String(p.heure_pause).slice(0, 5)), ' — ', esc(p.formule_nom), ' (', p.nombre_personnes, ' pers.)</span>', boutonRetrait, '</div>', retraitZone]);
    }).join('') || '<p class="spme-text">Aucune pause sur ce jour.</p>';

    // (2.7.15) La question « Oui, ajouter cette pause » réécrit le formulaire : la saisie y est remise.
    // Sans cela, la liste revenait à la première formule, et c'est elle qui était ajoutée.
    var saisie = state.pauseAjoutConfirm && state._pauseAjoutValeurs && state._pauseAjoutValeurs.jourId === jourId ? state._pauseAjoutValeurs : null;
    var refus = (state.pauseAjoutConfirm && state.pauseAjoutConfirm.refus) || {};
    var formules = state.formulesPause || [];
    var options = formules.map(function (f) { return h(['<option value="', f.id, '"', saisie && String(saisie.formuleId) === String(f.id) ? ' selected' : '', '>', esc(f.nom), '</option>']); }).join('');
    var ajoutZone = '';
    var ac = state.pauseAjoutConfirm;
    if (ac) {
      if (ac.refus) ajoutZone = '';
      else if (ac.ajoutEnCours) ajoutZone = '<p class="spme-text spme-attente">Ajout…</p>';
      else if (ac.error) ajoutZone = h(['<div class="spme-banner spme-error">', esc(ac.error), '</div>']);
      else if (ac.confirmingAjout) {
        ajoutZone = h(['<div class="spme-annuler-box">',
          '<p class="spme-text">', esc(ac.message), '</p>',
          '<button class="spme-btn spme-btn-primary spme-btn-pause-ajout-confirmer" data-jour-id="', jourId, '">Oui, ajouter cette pause</button>',
          '<button class="spme-btn spme-btn-pause-ajout-annuler">Non</button>',
          '</div>']);
      }
    }
    return h(['<div class="spme-jours-gestion">', lignes,
      '<div class="spme-identify-title" style="margin-top:10px;">Ajouter une pause</div>',
      // (2.7.22, RGAA 11.1) Étiquettes visibles : les champs n'avaient qu'un nom caché, et « Effectif » était coupé.
      '<label class="spme-etiquette" for="spme-pause-formule-', jourId, '">Formule</label>',
      '<select class="spme-select spme-pause-formule" id="spme-pause-formule-', jourId, '" data-jour-id="', jourId, '">', options, '</select>',
      '<div class="spme-pause-champs">',
      '<div class="spme-champ"><label class="spme-etiquette" for="spme-pause-heure-', jourId, '">Heure</label>',
      '<input type="time" class="spme-pause-heure" id="spme-pause-heure-', jourId, '" data-jour-id="', jourId, '"', attrsRefus(refus.heure, 'spme-pause-heure-refus'), ' value="', saisie ? esc(saisie.heurePause) : '10:30', '"></div>',
      '<div class="spme-champ"><label class="spme-etiquette" for="spme-pause-effectif-', jourId, '">Nombre de personnes</label>',
      '<input type="number" min="1" class="spme-effectif-input spme-pause-effectif" id="spme-pause-effectif-', jourId, '" data-jour-id="', jourId, '"', attrsRefus(refus.effectif, 'spme-pause-effectif-refus'), ' value="', saisie ? esc(saisie.effectifTexte) : '', '"></div>',
      '</div>',
      messageRefus(refus.heure, 'spme-pause-heure-refus', HEURE_ATTENDUE),
      messageRefus(refus.effectif, 'spme-pause-effectif-refus', NOMBRE_ATTENDU),
      '<div>',
      '<button class="spme-btn spme-btn-pause-ajout-demander" data-jour-id="', jourId, '">Ajouter cette pause</button>',
      '</div>', ajoutZone, '</div>']);
  }

  function renderAmenagementZone(jourId) {
    if (state.amenagementJourId !== jourId) return '';
    if (state.amenagementMsg) return h(['<div class="spme-banner spme-error">', esc(state.amenagementMsg), '</div>']);
    if (!state.amenagementApercu || !state.amenagementCatalogue) return '<p class="spme-text spme-attente">Chargement…</p>';
    var jour = (state.detail.jours || []).filter(function (j) { return j.id === jourId; })[0];
    var options = ['<option value="">Aucun (configuration standard)</option>'].concat(
      state.amenagementCatalogue.map(function (a) {
        var selected = jour && jour.amenagement_id === a.id ? ' selected' : '';
        return h(['<option value="', a.id, '"', selected, '>', esc(a.nom), '</option>']);
      })
    ).join('');
    var avert = state.amenagementApercu.mail4DejaEnvoye
      ? '<div class="spme-banner spme-info">Les consignes de préparation ont déjà été envoyées pour cette réservation — notre équipe vous confirmera le nouvel aménagement si nécessaire.</div>'
      : '';
    return h(['<div class="spme-jours-gestion">', avert,
      '<label class="spme-identify-title" for="spme-amenagement-', jourId, '">Aménagement de la salle</label>',
      '<select class="spme-select spme-amenagement-select" id="spme-amenagement-', jourId, '" data-jour-id="', jourId, '">', options, '</select>',
      '<button class="spme-btn spme-btn-amenagement-maj" data-jour-id="', jourId, '" aria-label="', esc('Mettre à jour l\'aménagement' + (jour ? ' du ' + formatDateFr(jour.date_jour) : '')), '" style="margin-top:8px;">Mettre à jour</button>',
      '</div>']);
  }

  // (30/08 soir, § « jamais un mur » — décision Olivier : « J-1 oui, mais un message du type :
  // appelez-nous, on trouvera une solution ») — le motif est calculé UNE SEULE FOIS, dans le cœur
  // partagé (window.SresaEspaceClientCore.motifEffectifIndisponible/motifJourSuppressionIndisponible,
  // portail/sresa/public/espace-client.js), pour qu'espace-client.js ET cette page affichent
  // EXACTEMENT le même texte — jamais recopié ici (même argument que l'incident 69eff8a cité plus
  // haut : deux implémentations divergent toujours à terme). Avant ce correctif, cette page grisait
  // déjà les boutons (peutEditerEffectif/peutSupprimerCeJour ci-dessous) mais n'affichait AUCUN motif
  // nulle part — un bouton grisé, ou carrément absent, sans un mot pour expliquer pourquoi.
  // La vérification `typeof … === 'function'` protège seulement contre un script de cœur en cache
  // encore ancien (CDN/Autoptimize) le temps que le nouveau se propage — jamais un scénario normal.
  function motifBannerHtml(motif) {
    if (!motif) return '';
    var classe = motif.classe === 'ok' ? 'spme-ok' : 'spme-info';
    return h(['<div class="spme-banner ', classe, '" style="margin-top:8px;">', esc(motif.texte), '</div>']);
  }

  // (2.6.0) Réservation ANNULÉE : le montant retenu, tel que GET /client/reservations/:id le sert au
  // premier niveau (`frais_annulation_ttc`, un nombre). 0 est une valeur : « Aucun frais ». Champ
  // absent, nul, négatif ou autre chose qu'un nombre (annulation ancienne, montant inconnu) : aucune
  // ligne — on n'affiche pas ce qu'on ne sait pas. Jamais sur une réservation qui n'est pas annulée,
  // demande d'annulation en cours comprise. Seul le DÉTAIL porte ce champ : la liste ne le lit pas.
  function renderFraisAnnulation(d) {
    if (!estAnnulee(d)) return '';
    var frais = d.frais_annulation_ttc;
    if (typeof frais !== 'number' || frais < 0) return '';
    var texte = frais === 0 ? 'Aucun frais' : eurosFr(frais, 'TTC');
    if (!texte) return '';
    return h(['<div class="spme-detail-line spme-detail-frais"><span>Frais d\'annulation retenus</span><span>', esc(texte), '</span></div>']);
  }

  // ===================== AGENDA (2.5.0) =====================
  // « Ajouter à mon agenda », sur le détail d'une réservation CONFIRMÉE, À VENIR et NON ANNULÉE : un
  // fichier .ics, un lien Google Agenda et UN lien Outlook (compte professionnel). Tout est composé ICI,
  // dans le navigateur, à partir de ce que GET /client/reservations/:id a déjà servi — aucune route
  // neuve, rien n'est écrit nulle part.
  //  - Le bouton n'existe QUE si `statut_reservation` vaut exactement 'confirme'. Tout autre état —
  //    option, simulation, devis envoyé, non confirmée, annulée, état inconnu, vide ou absent — : pas de
  //    bouton. Un état que ce script ne connaît pas ne l'affiche jamais.
  //  - UN événement PAR JOUR de la réservation (jamais une plage qui couvrirait les jours intermédiaires) ;
  //    un jour déjà passé (avant `aujourdhui_iso`, la date du SERVEUR) n'est pas proposé.
  //  - Heures de Paris. Elles viennent de la réservation pour un jour à l'heure, sinon de la grille
  //    publique GET /tunnel/creneaux (les six horaires matin / après-midi / journée), demandée AU CLIC
  //    seulement. Grille absente, refusée ou créneau inconnu : l'événement dure la journée entière — une
  //    heure n'est jamais devinée.
  //  - L'événement ne porte QUE : le nom de l'espace, la référence, la date, le créneau, la phrase d'avis
  //    et l'adresse de cette page. JAMAIS le code d'accès, ni un jeton, ni un nom, ni un montant.
  //  - L'événement est une copie : il ne suit ni une modification ni une annulation. L'écran le dit.
  //  - (2.5.1) Le LIEU de l'événement est l'adresse de la salle (`adresse_salle`, que l'API sert pour une
  //    réservation confirmée), jamais le nom de la salle seul. TOUT OU RIEN : adresse absente, nulle ou
  //    vide — pas de bouton, pas de fichier, pas de lien.
  var AGENDA_AVIS = "L'événement ajouté à votre agenda ne suit pas une modification ou une annulation de la réservation.";

  function deuxChiffres(n) { return (n < 10 ? '0' : '') + n; }

  // 'AAAA-MM-JJ' d'un jour, ou '' si la date n'est pas une vraie date (jamais un événement à une date devinée).
  function dateIsoJour(j) {
    var t = j && j.date_jour != null ? String(j.date_jour).slice(0, 10) : '';
    if (!/^[0-9]{4}-[0-9]{2}-[0-9]{2}$/.test(t)) return '';
    var d = new Date(Date.UTC(Number(t.slice(0, 4)), Number(t.slice(5, 7)) - 1, Number(t.slice(8, 10))));
    if (isNaN(d.getTime()) || d.getUTCDate() !== Number(t.slice(8, 10)) || d.getUTCMonth() !== Number(t.slice(5, 7)) - 1) return '';
    return t;
  }

  function lendemainIso(iso) {
    var d = new Date(Date.UTC(Number(iso.slice(0, 4)), Number(iso.slice(5, 7)) - 1, Number(iso.slice(8, 10)) + 1));
    return d.getUTCFullYear() + '-' + deuxChiffres(d.getUTCMonth() + 1) + '-' + deuxChiffres(d.getUTCDate());
  }

  // { debut, fin } en « HH:MM » (heure de Paris) pour UN jour, ou null : journée entière.
  function bornesAgendaJour(j, d) {
    var g = state.creneaux || {};
    var debut = '';
    var fin = '';
    if (j.unite_jour === 'journee') { debut = g.journee_debut; fin = g.journee_fin; }
    else if (j.unite_jour === 'demi_journee') {
      if (j.jour_creneau === 'matin') { debut = g.matin_debut; fin = g.matin_fin; }
      else if (j.jour_creneau === 'apres_midi') { debut = g.apresmidi_debut; fin = g.apresmidi_fin; }
    } else if (j.unite_jour === 'heure' && d && d.resa_unite_choisie === 'heure') {
      debut = d.resa_heure_debut; fin = d.resa_heure_fin;
    }
    if (!estHeure(debut) || !estHeure(fin) || !(fin > debut)) return null;
    return { debut: debut, fin: fin };
  }

  // Seul l'état 'confirme' ouvre le bouton (liste des états : LABELS_RESERVATION, plus haut).
  function estConfirmee(d) {
    return !!d && d.statut_reservation === 'confirme';
  }

  // (2.6.0) Une demande d'annulation est en cours (LABELS_ANNULATION, plus haut) : le bouton n'est pas
  // proposé, que le serveur serve encore l'adresse de la salle ou non — la règle ne dépend plus de lui.
  function annulationDemandee(d) {
    return !!d && d.statut_annulation === 'demande_annulation_client';
  }

  // (2.5.1) L'adresse de la salle, sur UNE ligne (une adresse saisie sur deux lignes reste une adresse) ;
  // '' si l'API ne l'a pas servie : absente, nulle, vide, ou autre chose qu'un texte.
  function adresseAgenda(d) {
    if (!d || typeof d.adresse_salle !== 'string') return '';
    var morceaux = [];
    d.adresse_salle.split(/[\r\n]+/).forEach(function (m) {
      m = m.replace(/\s+/g, ' ').replace(/^[ ,]+|[ ,]+$/g, '');
      if (m) morceaux.push(m);
    });
    return morceaux.join(', ');
  }

  // Les jours à proposer : aucun pour une réservation non confirmée, annulée ou passée — ni (2.5.1)
  // pour une réservation dont l'adresse de la salle n'est pas servie.
  function joursAgenda(d) {
    if (!estConfirmee(d) || estAnnulee(d) || d.est_passee) return [];
    if (annulationDemandee(d)) return [];
    if (!adresseAgenda(d)) return [];
    var aujourdhui = /^[0-9]{4}-[0-9]{2}-[0-9]{2}$/.test(String(d.aujourdhui_iso || '')) ? String(d.aujourdhui_iso) : '';
    var liste = [];
    (d.jours || []).forEach(function (j) {
      var iso = dateIsoJour(j);
      if (!iso) return;
      if (aujourdhui && iso < aujourdhui) return;
      liste.push({ id: j.id, iso: iso, bornes: bornesAgendaJour(j, d), creneau: libelleCreneauJour(j, d) });
    });
    return liste;
  }

  // La grille n'est utile que si un jour proposé est une journée ou une demi-journée.
  function agendaDemandeGrille(d) {
    return (d.jours || []).some(function (j) { return j.unite_jour === 'journee' || j.unite_jour === 'demi_journee'; });
  }

  function texteAgenda(d, e) {
    var ref = d.numero_devis || ('#' + d.id);
    var lignes = ['Réservation ' + ref + '.'];
    if (!e.bornes && e.creneau) lignes.push('Créneau : ' + e.creneau + '.');
    lignes.push(AGENDA_AVIS);
    if (cfg.pageUrl) lignes.push('Mon espace : ' + PAGE_URL);
    // (2.6.0) Même intitulé que l'événement joint au courriel de confirmation.
    return { titre: 'Réservation de salle S-PACE — ' + (d.espace_nom || ref), lieu: adresseAgenda(d), description: lignes.join('\n') };
  }

  // --- Fichier .ics (RFC 5545) : texte échappé, lignes pliées à 75 octets, fins de ligne CRLF.
  function icsTexte(t) {
    return String(t).replace(/\\/g, '\\\\').replace(/;/g, '\\;').replace(/,/g, '\\,').replace(/\r?\n/g, '\\n');
  }
  function icsPlier(ligne) {
    var sortie = [];
    var courante = '';
    var octets = 0;
    for (var i = 0; i < ligne.length; i++) {
      var code = ligne.charCodeAt(i);
      var morceau = ligne.charAt(i);
      var poids = code < 0x80 ? 1 : (code < 0x800 ? 2 : 3);
      if (code >= 0xD800 && code <= 0xDBFF && i + 1 < ligne.length) { morceau += ligne.charAt(i + 1); i++; poids = 4; }
      if (octets + poids > 75) { sortie.push(courante); courante = ' '; octets = 1; }
      courante += morceau; octets += poids;
    }
    sortie.push(courante);
    return sortie;
  }
  function icsDate(iso) { return iso.replace(/-/g, ''); }
  function icsHeure(hhmm) { return hhmm.replace(':', '') + '00'; }
  function icsFichier(d, liste) {
    var n = new Date(Date.now());
    var horodatage = n.getUTCFullYear() + deuxChiffres(n.getUTCMonth() + 1) + deuxChiffres(n.getUTCDate())
      + 'T' + deuxChiffres(n.getUTCHours()) + deuxChiffres(n.getUTCMinutes()) + deuxChiffres(n.getUTCSeconds()) + 'Z';
    var lignes = ['BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//S-PACE//Reservation//FR', 'CALSCALE:GREGORIAN',
      'BEGIN:VTIMEZONE', 'TZID:Europe/Paris',
      'BEGIN:DAYLIGHT', 'TZOFFSETFROM:+0100', 'TZOFFSETTO:+0200', 'TZNAME:CEST', 'DTSTART:19700329T020000',
      'RRULE:FREQ=YEARLY;BYMONTH=3;BYDAY=-1SU', 'END:DAYLIGHT',
      'BEGIN:STANDARD', 'TZOFFSETFROM:+0200', 'TZOFFSETTO:+0100', 'TZNAME:CET', 'DTSTART:19701025T030000',
      'RRULE:FREQ=YEARLY;BYMONTH=10;BYDAY=-1SU', 'END:STANDARD',
      'END:VTIMEZONE'];
    liste.forEach(function (e) {
      var t = texteAgenda(d, e);
      lignes.push('BEGIN:VEVENT');
      lignes.push('UID:sresa-' + String(d.id).replace(/[^0-9A-Za-z]/g, '') + '-' + e.iso + '-' + String(e.id == null ? '' : e.id).replace(/[^0-9A-Za-z]/g, '') + '@s-pace-reservation');
      lignes.push('DTSTAMP:' + horodatage);
      if (e.bornes) {
        lignes.push('DTSTART;TZID=Europe/Paris:' + icsDate(e.iso) + 'T' + icsHeure(e.bornes.debut));
        lignes.push('DTEND;TZID=Europe/Paris:' + icsDate(e.iso) + 'T' + icsHeure(e.bornes.fin));
      } else {
        lignes.push('DTSTART;VALUE=DATE:' + icsDate(e.iso));
        lignes.push('DTEND;VALUE=DATE:' + icsDate(lendemainIso(e.iso)));
      }
      lignes.push('SUMMARY:' + icsTexte(t.titre));
      if (t.lieu) lignes.push('LOCATION:' + icsTexte(t.lieu));
      lignes.push('DESCRIPTION:' + icsTexte(t.description));
      lignes.push('END:VEVENT');
    });
    lignes.push('END:VCALENDAR');
    var pliees = [];
    lignes.forEach(function (l) { pliees = pliees.concat(icsPlier(l)); });
    return pliees.join('\r\n') + '\r\n';
  }
  function lienIcs(d, liste) {
    return 'data:text/calendar;charset=utf-8,' + encodeURIComponent(icsFichier(d, liste));
  }
  function nomIcs(d, liste) {
    var ref = String(d.numero_devis || d.id).replace(/[^0-9A-Za-z_-]/g, '');
    return 'reservation-' + (ref || 's-pace') + (liste.length === 1 ? '-' + liste[0].iso : '') + '.ics';
  }

  // --- Liens des agendas en ligne. Google lit le fuseau (`ctz`) ; Outlook lit un décalage écrit dans l'heure.
  function lienGoogle(d, e) {
    var t = texteAgenda(d, e);
    var dates = e.bornes
      ? icsDate(e.iso) + 'T' + icsHeure(e.bornes.debut) + '/' + icsDate(e.iso) + 'T' + icsHeure(e.bornes.fin)
      : icsDate(e.iso) + '/' + icsDate(lendemainIso(e.iso));
    return 'https://calendar.google.com/calendar/render?action=TEMPLATE'
      + '&text=' + encodeURIComponent(t.titre)
      + '&dates=' + dates
      + (e.bornes ? '&ctz=' + encodeURIComponent('Europe/Paris') : '')
      + '&details=' + encodeURIComponent(t.description)
      + (t.lieu ? '&location=' + encodeURIComponent(t.lieu) : '');
  }
  // Décalage de Paris à une date et une heure données : heure d'été du dernier dimanche de mars
  // (3 h) au dernier dimanche d'octobre (3 h).
  function decalageParis(iso, hhmm) {
    var annee = Number(iso.slice(0, 4));
    var mois = Number(iso.slice(5, 7));
    var jour = Number(iso.slice(8, 10));
    function dernierDimanche(m) {
      var fin = new Date(Date.UTC(annee, m, 0));
      return fin.getUTCDate() - fin.getUTCDay();
    }
    var ete;
    if (mois < 3 || mois > 10) ete = false;
    else if (mois > 3 && mois < 10) ete = true;
    else if (mois === 3) { var dm = dernierDimanche(3); ete = jour > dm || (jour === dm && hhmm >= '03:00'); }
    else { var dz = dernierDimanche(10); ete = jour < dz || (jour === dz && hhmm < '03:00'); }
    return ete ? '+02:00' : '+01:00';
  }
  function lienOutlook(d, e, base) {
    var t = texteAgenda(d, e);
    var quand = e.bornes
      ? '&startdt=' + encodeURIComponent(e.iso + 'T' + e.bornes.debut + ':00' + decalageParis(e.iso, e.bornes.debut))
        + '&enddt=' + encodeURIComponent(e.iso + 'T' + e.bornes.fin + ':00' + decalageParis(e.iso, e.bornes.fin))
      : '&allday=true&startdt=' + e.iso + '&enddt=' + lendemainIso(e.iso);
    return base + '?path=' + encodeURIComponent('/calendar/action/compose') + '&rru=addevent'
      + '&subject=' + encodeURIComponent(t.titre)
      + quand
      + '&body=' + encodeURIComponent(t.description.replace(/\n/g, ' '))
      + (t.lieu ? '&location=' + encodeURIComponent(t.lieu) : '');
  }
  // UN seul lien Outlook : celui du compte professionnel (Microsoft 365).
  var OUTLOOK_PRO = 'https://outlook.office.com/calendar/deeplink/compose';

  function renderAgenda(d) {
    var liste = joursAgenda(d);
    if (!liste.length) return '';
    var bouton = h(['<button type="button" class="spme-btn spme-btn-agenda" aria-expanded="', state.agendaOuvert ? 'true' : 'false', '"',
      state.agendaChargement ? ' disabled' : '', '>', state.agendaChargement ? 'Préparation…' : 'Ajouter à mon agenda', '</button>']);
    if (!state.agendaOuvert) return h(['<div class="spme-agenda">', bouton, '</div>']);
    function lienExterne(href, genre, libelle, date) {
      return h(['<a class="spme-btn spme-agenda-lien" data-agenda="', genre, '" href="', esc(href), '" target="_blank" rel="noopener noreferrer" aria-label="', esc(libelle + ', ' + date), '">', libelle, '</a>']);
    }
    var lignes = liste.map(function (e) {
      var quand = e.bornes ? (e.bornes.debut + '–' + e.bornes.fin) : (e.creneau || 'Journée entière');
      return h(['<div class="spme-agenda-jour" data-jour="', e.iso, '">',
        '<div class="spme-agenda-date">', esc(formatDateFr(e.iso)), ' — ', esc(quand), '</div>',
        '<div class="spme-agenda-liens">',
        '<a class="spme-btn spme-agenda-lien" data-agenda="ics" href="', esc(lienIcs(d, [e])), '" download="', esc(nomIcs(d, [e])), '" type="text/calendar" aria-label="', esc('Fichier .ics, ' + formatDateFr(e.iso)), '">Fichier .ics</a>',
        lienExterne(lienGoogle(d, e), 'google', 'Google Agenda', formatDateFr(e.iso)),
        lienExterne(lienOutlook(d, e, OUTLOOK_PRO), 'outlook', 'Outlook', formatDateFr(e.iso)),
        '</div></div>']);
    }).join('');
    var tous = liste.length > 1 ? h(['<div class="spme-agenda-jour spme-agenda-tous">',
      '<div class="spme-agenda-date">Les ', liste.length, ' jours en une fois</div>',
      '<div class="spme-agenda-liens">',
      '<a class="spme-btn spme-agenda-lien" data-agenda="ics-tous" href="', esc(lienIcs(d, liste)), '" download="', esc(nomIcs(d, liste)), '" type="text/calendar">Fichier .ics (', liste.length, ' événements)</a>',
      '</div></div>']) : '';
    return h(['<div class="spme-agenda">', bouton,
      '<div class="spme-agenda-panneau">',
      '<div class="spme-identify-title">', liste.length > 1 ? 'Un événement par jour de réservation' : 'Ajouter cette réservation à votre agenda', '</div>',
      lignes, tous,
      '<p class="spme-agenda-avis">', esc(AGENDA_AVIS), '</p>',
      '</div></div>']);
  }

  // Ouvre ou referme le panneau. À l'ouverture, la grille des créneaux est demandée une fois (si un jour
  // en a besoin) ; qu'elle arrive ou non, le panneau s'ouvre — sans elle, journée entière.
  function doToggleAgenda() {
    if (!state.detail || state.agendaChargement) return;
    if (!joursAgenda(state.detail).length) return; // non confirmée, annulée, passée, sans jour lisible : aucun geste, aucun appel
    if (state.agendaOuvert) { state.agendaOuvert = false; render(); return; }
    if (state.creneaux || !agendaDemandeGrille(state.detail)) { state.agendaOuvert = true; render(); return; }
    var id = state.detail.id;
    state.agendaChargement = true;
    render();
    var fini = function (grille) {
      state.agendaChargement = false;
      if (grille && typeof grille === 'object') state.creneaux = grille;
      if (state.vue !== 'detail' || !state.detail || state.detail.id !== id) return;
      state.agendaOuvert = true;
      render();
    };
    api('/tunnel/creneaux').then(fini, function () { fini(null); });
  }

  // (2.7.22) La réservation et ce que l'annulation coûte ou rend, AVANT l'envoi. Les montants viennent du
  // serveur (`annulation_apercu`, GET /client/reservations/:id), les mêmes que sur la page de S-RESA :
  // rien n'est calculé ici. Aperçu absent ou illisible : l'écran dit que l'équipe calculera.
  function questionAnnulation(d) {
    var dates = (d.jours || []).map(function (j) { return String(j.date_jour || '').slice(0, 10); }).filter(Boolean).sort();
    var periode = formatPeriode({ premier_jour: dates[0], dernier_jour: dates[dates.length - 1], nb_jours: dates.length });
    var quoi = [d.espace_nom, d.numero_devis || ('#' + d.id), periode].filter(Boolean).join(', ');
    return 'Demander l\'annulation de cette réservation (' + quoi + ') ? ' + remboursementPrevu(d);
  }
  function remboursementPrevu(d) {
    var a = d.annulation_apercu;
    if (d.mode_paiement === 'gratuit' || (a && a.gratuite)) return 'Cette réservation est gratuite : rien ne vous sera facturé.';
    var inconnu = 'Notre équipe calculera le remboursement éventuel.';
    if (!a || typeof a.pourcentage_rembourse !== 'number') return inconnu;
    var facture = eurosFr(a.montant_facture, 'TTC'), rendu = eurosFr(a.montant_rembourse, 'TTC');
    if (!facture || !rendu) return inconnu;
    if (a.non_remboursable) return 'Tarif non remboursable : aucun remboursement prévu, ' + facture + ' restent facturés.';
    if (a.pourcentage_rembourse <= 0) return 'Aucun remboursement prévu à ce délai : ' + facture + ' restent facturés.';
    // Le pourcentage est celui de la SALLE : une option pas encore commandée est rendue en entier, une option
    // déjà commandée reste due (même décomposition que pour la suppression d'un jour).
    var o = a.options || {};
    var engagees = Number(o.engagees) > 0, inconnues = Number(o.indeterminees) > 0;
    if (a.pourcentage_rembourse >= 100 && !engagees && !inconnues) return 'Remboursement ou recrédit prévu : la totalité, ' + rendu + '. Rien ne sera facturé.';
    return 'Remboursement ou recrédit prévu : ' + rendu + ' (salle : ' + String(a.pourcentage_rembourse).replace('.', ',') + ' % remboursés'
      + (Number(o.non_engagees) > 0 ? ' ; options : ' + eurosFr(Number(o.non_engagees), 'TTC') + ' rendues' : '') + ').'
      + (Number(a.montant_facture) > 0 ? ' ' + facture + ' restent facturés.' : '')
      + (engagees ? ' ' + eurosFr(Number(o.engagees), 'TTC') + ' d\'options déjà commandées restent dues.' : '')
      + (inconnues ? ' ' + eurosFr(Number(o.indeterminees), 'TTC') + ' d\'autres options seront examinées par notre équipe.' : '');
  }

  function renderDetail() {
    var d = state.detail;
    if (!d) return '<div class="spme-loading">Chargement…</div>';

    var core = coreDisponible();
    // (30/08) fenêtre/verrous du geste effectif au niveau RÉSERVATION (même prédicat que
    // espace-client.js::effectifModifiable — jamais recalculé ici). "Supprimer ce jour" est un
    // prédicat PAR JOUR (window.SresaEspaceClientCore.jourSupprimable), évalué jour par jour
    // ci-dessous. Toutes les AUTRES règles (NANR, tarif fixé à la main, commande déjà partie,
    // stock déjà décrémenté…) restent arbitrées côté SERVEUR, jamais devinées ici.
    var peutEditerEffectif = core && window.SresaEspaceClientCore.effectifModifiable(d);
    var gestesIndisponibles = !core && d.statut_annulation === 'active';
    var motifEffectif = core && typeof window.SresaEspaceClientCore.motifEffectifIndisponible === 'function'
      ? window.SresaEspaceClientCore.motifEffectifIndisponible(d) : null;
    var motifJourSuppr = core && typeof window.SresaEspaceClientCore.motifJourSuppressionIndisponible === 'function'
      ? window.SresaEspaceClientCore.motifJourSuppressionIndisponible(d) : null;
    // (2.4.0) UN SEUL encadré à la fois. Pour une réservation annulée, ou dont l'annulation est
    // demandée, les deux motifs disent la même chose deux fois de suite (« … Appelez-nous » puis la
    // variante « … vous ne pouvez pas supprimer un jour en ligne ») : seul le premier, celui de la
    // réservation entière, est affiché. Deux motifs au texte identique n'en font qu'un. Aucun texte
    // n'est changé : ils viennent du cœur partagé, tels quels. Hors de ce cas (tarif non remboursable,
    // commande partie…), les deux motifs, qui ne disent pas la même chose, restent affichés.
    if (motifEffectif && motifJourSuppr
      && (d.statut_annulation !== 'active' || d.statut_reservation === 'annulee' || motifEffectif.texte === motifJourSuppr.texte)) {
      motifJourSuppr = null;
    }

    // (2.5.0) Réservation ANNULÉE : ses jours restent lisibles (date, créneau, effectif), mais sans la
    // pastille « Définitif » / « À définir » ni aucune commande de modification (effectif, jour, pauses,
    // aménagement) — il n'y a plus rien à modifier.
    var annulee = estAnnulee(d);
    var jours = (d.jours || []).map(function (j) {
      var valeur = j.nombre_personnes_definitif != null ? j.nombre_personnes_definitif : j.nombre_personnes_devis;
      var peutSupprimerCeJour = core && window.SresaEspaceClientCore.jourSupprimable(d, j);
      var afficherBoutonSuppr = peutSupprimerCeJour && !(state.jourSupprConfirm && state.jourSupprConfirm.jourId === j.id);
      var creneau = libelleCreneauJour(j, d);
      // (2.7.22, RGAA 11.9) Sur plusieurs jours, les mêmes boutons se répètent : leur nom porte la date.
      var le = formatDateFr(j.date_jour);
      var refus = state.effectifRefus && state.effectifRefus.jourId === j.id ? state.effectifRefus : null;
      var idRefus = 'spme-effectif-refus-' + j.id;
      return h(['<div class="spme-jour-row"><span>', esc(formatDateFr(j.date_jour)),
        creneau ? h([' — <span class="spme-jour-creneau">', esc(creneau), '</span>']) : '', '</span>',
        '<span>', esc(valeur), ' pers.</span>',
        annulee ? '' : h(['<span class="spme-badge spme-badge-sm">', esc(LABELS_JOUR[j.statut_jour] || j.statut_jour || ''), '</span>']),
        '</div>',
        core && !annulee ? h(['<div class="spme-jour-gestes">',
          '<input type="number" min="0" class="spme-effectif-input" aria-label="Effectif du ', esc(formatDateFr(j.date_jour)), '" data-jour-id="', j.id, '"', attrsRefus(refus, idRefus), ' value="', esc(refus ? refus.texte : valeur), '"', peutEditerEffectif ? '' : ' disabled', '>',
          '<button class="spme-btn spme-btn-effectif" data-jour-id="', j.id, '" aria-label="', esc('Mettre à jour l\'effectif du ' + le), '"', peutEditerEffectif ? '' : ' disabled', '>Mettre à jour</button>',
          afficherBoutonSuppr ? h(['<button class="spme-btn spme-btn-danger spme-btn-jour-suppr" data-jour-id="', j.id, '" aria-label="', esc('Supprimer ce jour, ' + le), '">Supprimer ce jour</button>']) : '',
          '</div>',
          messageRefus(refus, idRefus, NOMBRE_ATTENDU),
          renderJourSupprZone(j.id),
          '<div class="spme-jour-row"><span>', j.nb_pauses > 0 ? (j.nb_pauses + ' pause(s)') : 'Aucune pause', '</span>',
          '<button class="spme-btn spme-btn-pauses-toggle" aria-expanded="', state.pausesJourId === j.id ? 'true' : 'false', '" data-jour-id="', j.id, '" aria-label="', esc('Gérer les pauses du ' + le), '">Gérer les pauses</button></div>',
          renderPausesZone(j.id),
          '<div class="spme-jour-row"><span>Aménagement — ', esc(j.amenagement_nom || 'configuration standard'), '</span>',
          '<button class="spme-btn spme-btn-amenagement-toggle" aria-expanded="', state.amenagementJourId === j.id ? 'true' : 'false', '" data-jour-id="', j.id, '" aria-label="', esc('Modifier l\'aménagement du ' + le), '">Modifier</button></div>',
          renderAmenagementZone(j.id)]) : '']);
    }).join('');

    var montantManuel = d.montant_ttc != null; // cf. fmtMontant ci-dessus
    var montant = fmtMontant(montantManuel ? d.montant_ttc : d.tarif_ttc, montantManuel ? null : d.tarif_ht_net);
    var peutAnnuler = d.statut_annulation === 'active' && d.statut_reservation !== 'annulee';

    var blocAnnulation = '';
    if (state.annulationEnvoyee) {
      blocAnnulation = h(['<div class="spme-banner spme-ok">Votre demande d\'annulation a bien été transmise',
        state.annulationEnvoyee.palier != null ? (' (remboursement indicatif : ' + esc(state.annulationEnvoyee.palier) + '%).') : '.',
        ' Notre équipe la traite.</div>']);
    } else if (peutAnnuler) {
      blocAnnulation = h(['<div class="spme-annuler-box">',
        '<div class="spme-identify-title">Demander l\'annulation</div>',
        '<label class="spme-etiquette" for="spme-motif">Motif (optionnel)</label>',
        '<textarea class="spme-motif" id="spme-motif" rows="2">', esc(state.annulationMotif), '</textarea>',
        state.annulationErreur ? h(['<div class="spme-banner spme-error">', esc(state.annulationErreur), '</div>']) : '',
        // (2.7.22, RGAA 11.12) La demande partait au premier appui : une question d'abord, comme pour un jour.
        state.annulationConfirm === 'envoi' ? '<p class="spme-text spme-attente">Envoi…</p>'
          : state.annulationConfirm === 'question'
            ? h(['<p class="spme-text">', esc(questionAnnulation(d)), '</p>',
              '<button class="spme-btn spme-btn-danger spme-btn-annuler-confirmer">Oui, demander l\'annulation</button> ',
              '<button class="spme-btn spme-btn-annuler-non">Non</button>'])
            : '<button class="spme-btn spme-btn-annuler">Demander l\'annulation</button>',
        '</div>']);
    } else if (d.statut_annulation && LABELS_ANNULATION[d.statut_annulation]) {
      blocAnnulation = h(['<div class="spme-banner spme-info">', esc(LABELS_ANNULATION[d.statut_annulation]), '</div>']);
    }

    return h(['<div class="spme-card">',
      '<div class="spme-header spme-header-detail">',
      '<button class="spme-btn spme-ghost spme-btn-retour">← Mes réservations</button>',
      renderBoutonsSession(),
      '</div>',
      '<div class="spme-title" role="heading" aria-level="2" style="margin-top:12px;">', esc(d.espace_nom || 'Réservation'), '</div>',
      '<div class="spme-sub">', esc(d.numero_devis || ('#' + d.id)), '</div>',
      state.erreur ? h(['<div class="spme-banner spme-error">', esc(state.erreur), '</div>']) : '',
      '<div class="spme-detail-line"><span>Statut</span><span>', esc(LABELS_RESERVATION[d.statut_reservation] || d.statut_reservation), '</span></div>',
      // (30/08) "Participants" : même calcul que espace-client.js::labelStatutParticipants
      // (à définir/définitifs/partiellement définitifs), une info DISTINCTE du "Statut" ci-dessus
      // (cycle de vie de la réservation) — jamais affichée ici avant ce chantier, ajoutée en tant
      // que complément (pas un remplacement), directement liée aux deux gestes ci-dessous.
      core ? h(['<div class="spme-detail-line"><span>Participants</span><span>', esc(window.SresaEspaceClientCore.labelStatutParticipants(d).texte), '</span></div>']) : '',
      '<div class="spme-detail-line"><span>Paiement</span><span>', esc(paiementLabel(d)), '</span></div>',
      montant ? h(['<div class="spme-detail-line"><span>Montant</span><span>',
        montant.ht ? h(['<span class="spme-montant-ht">', montant.ht, '</span> · ']) : '',
        montant.ttc, '</span></div>']) : '',
      renderFraisAnnulation(d),
      renderAgenda(d),
      gestesIndisponibles ? h(['<div class="spme-banner spme-info" style="margin-top:8px;">',
        "Modification de l'effectif et suppression de jour temporairement indisponibles. Contactez-nous si besoin.",
        '</div>']) : '',
      motifBannerHtml(motifEffectif),
      motifBannerHtml(motifJourSuppr),
      '<div class="spme-jours">', jours, '</div>',
      blocAnnulation,
      '</div>']);
  }

  // ===================== ÉVÉNEMENTS =====================
  function bind() {
    var envoyer = root.querySelector('.spme-btn-envoyer');
    if (envoyer) envoyer.onclick = doIdentify;
    var input = root.querySelector('.spme-email-input');
    if (input) input.onkeydown = function (e) { if (e.key === 'Enter') doIdentify(); };

    root.querySelectorAll('.spme-resa-row').forEach(function (row) {
      row.onclick = function () { ouvrirDetail(Number(row.getAttribute('data-id'))); };
      // (2.7.15, RGAA 7.3) Une réservation ne s'ouvrait qu'à la souris.
      row.onkeydown = function (e) { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); row.click(); } };
    });

    var retour = root.querySelector('.spme-btn-retour');
    if (retour) retour.onclick = function () {
      state.vue = 'liste'; state.detail = null; state.annulationEnvoyee = null; fermerQuestions();
      state.pausesJourId = null; state.pausesListe = null; state.pauseAjoutConfirm = null; state.pauseRetraitConfirm = null;
      state.amenagementJourId = null; state.amenagementApercu = null; state.amenagementMsg = null;
      render();
    };

    var deconnexion = root.querySelector('.spme-btn-deconnexion');
    if (deconnexion) deconnexion.onclick = doDeconnexion;

    var motif = root.querySelector('.spme-motif');
    if (motif) motif.onchange = function (e) { state.annulationMotif = e.target.value; };

    var btnAgenda = root.querySelector('.spme-btn-agenda');
    if (btnAgenda) btnAgenda.onclick = doToggleAgenda;

    var btnAnnuler = root.querySelector('.spme-btn-annuler');
    if (btnAnnuler) btnAnnuler.onclick = function () { fermerQuestions(); state.annulationConfirm = 'question'; render(); };
    var btnAnnulerOui = root.querySelector('.spme-btn-annuler-confirmer');
    if (btnAnnulerOui) btnAnnulerOui.onclick = doAnnuler;
    var btnAnnulerNon = root.querySelector('.spme-btn-annuler-non');
    if (btnAnnulerNon) btnAnnulerNon.onclick = function () { state.annulationConfirm = null; render(); };

    var refuse = state.effectifRefus;
    if (refuse) leverALaSaisie(champEffectif(refuse.jourId), function (t) { return lireNombre(t, 0) !== null; }, function () { state.effectifRefus = null; });
    if (state.pauseAjoutConfirm && state.pauseAjoutConfirm.refus) {
      var refusPause = state.pauseAjoutConfirm.refus;
      leverALaSaisie(root.querySelector('.spme-pause-heure'), function (t) { return !!t; }, function () { refusPause.heure = false; });
      leverALaSaisie(root.querySelector('.spme-pause-effectif'), function (t) { return lireNombre(t, 1) !== null; }, function () { refusPause.effectif = false; });
    }

    // (30/08) gestes 1 & 2 — chaque bouton porte data-jour-id, jamais de closure sur l'index de
    // boucle (root.innerHTML est régénéré à chaque render(), les boutons ne survivent jamais).
    root.querySelectorAll('.spme-btn-effectif').forEach(function (btn) {
      btn.onclick = function () { doDefinirEffectif(Number(btn.getAttribute('data-jour-id'))); };
    });
    root.querySelectorAll('.spme-btn-jour-suppr').forEach(function (btn) {
      btn.onclick = function () { doJourSupprimerDemander(Number(btn.getAttribute('data-jour-id'))); };
    });
    root.querySelectorAll('.spme-btn-jour-suppr-confirmer').forEach(function (btn) {
      btn.onclick = function () { doJourSupprimerConfirmer(Number(btn.getAttribute('data-jour-id'))); };
    });
    root.querySelectorAll('.spme-btn-jour-suppr-annuler').forEach(function (btn) {
      btn.onclick = function () { state.jourSupprConfirm = null; render(); };
    });

    // (30/08) gestes 3 & 4.
    root.querySelectorAll('.spme-btn-pauses-toggle').forEach(function (btn) {
      btn.onclick = function () { doTogglePauses(Number(btn.getAttribute('data-jour-id'))); };
    });
    root.querySelectorAll('.spme-btn-pause-ajout-demander').forEach(function (btn) {
      btn.onclick = function () { doPauseAjoutDemander(Number(btn.getAttribute('data-jour-id'))); };
    });
    root.querySelectorAll('.spme-btn-pause-ajout-confirmer').forEach(function (btn) {
      btn.onclick = function () { doPauseAjoutConfirmer(Number(btn.getAttribute('data-jour-id'))); };
    });
    root.querySelectorAll('.spme-btn-pause-ajout-annuler').forEach(function (btn) {
      btn.onclick = function () { state.pauseAjoutConfirm = null; render(); };
    });
    root.querySelectorAll('.spme-btn-pause-retrait').forEach(function (btn) {
      btn.onclick = function () { doPauseRetraitDemander(Number(btn.getAttribute('data-jour-id')), Number(btn.getAttribute('data-pause-id'))); };
    });
    root.querySelectorAll('.spme-btn-pause-retrait-confirmer').forEach(function (btn) {
      btn.onclick = function () { doPauseRetraitConfirmer(Number(btn.getAttribute('data-jour-id')), Number(btn.getAttribute('data-pause-id'))); };
    });
    root.querySelectorAll('.spme-btn-pause-retrait-annuler').forEach(function (btn) {
      btn.onclick = function () { state.pauseRetraitConfirm = null; render(); };
    });
    root.querySelectorAll('.spme-btn-amenagement-toggle').forEach(function (btn) {
      btn.onclick = function () { doToggleAmenagement(Number(btn.getAttribute('data-jour-id'))); };
    });
    root.querySelectorAll('.spme-btn-amenagement-maj').forEach(function (btn) {
      btn.onclick = function () { doAmenagementMettreAJour(Number(btn.getAttribute('data-jour-id'))); };
    });
  }

  // ===================== ACTIONS =====================
  function doIdentify() {
    var input = root.querySelector('.spme-email-input');
    var email = input ? input.value.trim() : '';
    if (!EMAIL_SERVEUR.test(email)) {
      state.erreur = email ? EMAIL_INVALIDE : EMAIL_MANQUANT;
      state.email = email;
      render();
      // (2.7.11, PLAN 1.752) Le focus revient sur le champ, après render() qui réécrit l'écran.
      var champ = root.querySelector('.spme-email-input');
      if (champ) {
        champ.focus();
        champ.addEventListener('input', function () { if (!EMAIL_SERVEUR.test(champ.value.trim())) return; champ.removeAttribute('aria-invalid'); champ.removeAttribute('aria-describedby'); });
      }
      return;
    }
    state.email = email;
    state.loading = true;
    state.erreur = null;
    state.info = null;
    render();

    api('/client/demander-lien', { method: 'POST', body: JSON.stringify({ email: email, redirect_url: RETURN_URL }) })
      .then(function () {
        state.loading = false;
        state.vue = 'envoye';
        render();
      }).catch(function (err) {
        state.loading = false;
        state.erreur = err.message;
        render();
      });
  }

  // (2.3.0) Le serveur refuse le jeton (401 : invalide, expiré, révoqué) : il est oublié partout —
  // stockage du navigateur, adresse, mémoire de la page — et l'écran redevient celui d'un visiteur
  // non connecté, avec le motif écrit. Vrai si c'était un refus du jeton.
  function jetonRefuse(err) {
    if (!err || err.status !== 401) return false;
    oublierIdentite();
    state.token = null;
    state.moi = null;
    state.reservations = [];
    state.detail = null;
    state.vue = 'erreur';
    state.erreur = 'Votre lien de connexion est invalide ou a expiré (validité : 2 heures). Redemandez-en un.';
    return true;
  }

  // (2.3.0) « Se déconnecter » : le jeton quitte ce navigateur (stockage, adresse, page). Sur un
  // poste partagé, c'est ce qui empêche le suivant de retrouver l'espace ouvert. Le lien reçu par
  // courriel, lui, reste valable jusqu'à ses 2 heures : seul le serveur pourrait l'annuler.
  function doDeconnexion() {
    oublierIdentite();
    state.token = null;
    state.moi = null;
    state.reservations = [];
    state.detail = null;
    state.erreur = null;
    state.annulationEnvoyee = null; state.annulationMotif = ''; fermerQuestions();
    state.pausesJourId = null; state.pausesListe = null; state.pauseAjoutConfirm = null; state.pauseRetraitConfirm = null;
    state.amenagementJourId = null; state.amenagementApercu = null; state.amenagementMsg = null;
    state.info = 'Vous êtes déconnecté(e).';
    state.vue = 'email';
    render();
  }

  function chargerEspace() {
    state.vue = 'chargement';
    render();
    api(withToken('/client/moi')).then(function (moi) {
      state.moi = moi;
      return api(withToken('/client/reservations'));
    }).then(function (reservations) {
      state.reservations = reservations;
      state.vue = 'liste';
      render();
    }).catch(function (err) {
      if (!jetonRefuse(err)) {
        state.vue = 'erreur';
        state.erreur = err.message || 'Erreur de chargement.';
      }
      render();
    });
  }

  function ouvrirDetail(id) {
    state.vue = 'chargement';
    state.agendaOuvert = false; state.agendaChargement = false;
    state.annulationEnvoyee = null;
    state.annulationMotif = '';
    fermerQuestions();
    state.pausesJourId = null; state.pausesListe = null; state.pauseAjoutConfirm = null; state.pauseRetraitConfirm = null;
    state.amenagementJourId = null; state.amenagementApercu = null; state.amenagementMsg = null;
    state.erreur = null;
    render();
    // return (30/08, gestes 3 & 4) — permet à doPauseAjoutConfirmer/doAmenagementMettreAJour de
    // ré-ouvrir le panneau du bon jour APRÈS le rechargement de la fiche (.then), sans changer le
    // comportement des appelants existants qui ignoraient déjà la valeur de retour.
    return api(withToken('/client/reservations/' + encodeURIComponent(id))).then(function (data) {
      state.detail = data;
      state.vue = 'detail';
      render();
    }).catch(function (err) {
      if (!jetonRefuse(err)) {
        state.vue = 'liste';
        state.erreur = err.message;
      }
      render();
    });
  }

  function doAnnuler() {
    if (!state.detail || state.annulationConfirm !== 'question') return;
    state.annulationConfirm = 'envoi';
    render();
    api(withToken('/client/reservations/' + encodeURIComponent(state.detail.id) + '/annuler'), {
      method: 'POST', body: JSON.stringify({ token: state.token, motif: state.annulationMotif || undefined }),
    }).then(function (data) {
      state.annulationConfirm = null;
      state.annulationEnvoyee = { palier: data.palier };
      render();
    }).catch(function (err) {
      state.annulationConfirm = null;
      if (!jetonRefuse(err)) state.annulationErreur = err.message;
      render();
    });
  }

  // (30/08, module partagé) — gestes 1 & 2 : chaque fonction appelle UNIQUEMENT
  // window.SresaEspaceClientCore (aucun appel api()/fetch direct ici, aucune règle de verrou
  // recopiée) puis fait son propre rendu à partir du résultat structuré { ok, ... }. Recharge la
  // fiche après succès — même comportement que espace-client.js::jourSupprimerConfirmer/
  // definirJourEffectif (afficherDetail(id) après écriture).
  function champEffectif(jourId) {
    return root.querySelector('.spme-jour-gestes .spme-effectif-input[data-jour-id="' + jourId + '"]');
  }
  function doDefinirEffectif(jourId) {
    if (!coreDisponible() || !state.detail) return;
    var input = champEffectif(jourId);
    if (!input) return;
    var valeur = lireNombre(input.value, 0);
    if (valeur === null) {
      state.effectifRefus = { jourId: jourId, texte: input.value };
      render();
      champEffectif(jourId).focus();
      return;
    }
    state.effectifRefus = null;
    var id = state.detail.id;
    window.SresaEspaceClientCore.definirJourEffectif(id, jourId, valeur, { token: state.token, apiBase: apiBaseClient() })
      .then(function (r) {
        if (r.ok) { aDire = MODIFICATION_FAITE; ouvrirDetail(id); return; }
        state.erreur = r.message;
        render();
      });
  }

  function doJourSupprimerDemander(jourId) {
    if (!coreDisponible() || !state.detail) return;
    fermerQuestions();
    state.jourSupprConfirm = { jourId: jourId, loading: true };
    render();
    window.SresaEspaceClientCore.apercuSuppressionJour(state.detail.id, jourId, { token: state.token, apiBase: apiBaseClient() })
      .then(function (r) {
        state.jourSupprConfirm = r.ok
          ? { jourId: jourId, confirmingDelete: true, libelleHtml: r.libelle }
          : { jourId: jourId, error: r.message };
        render();
      });
  }

  function doJourSupprimerConfirmer(jourId) {
    if (!coreDisponible() || !state.detail) return;
    var id = state.detail.id;
    state.jourSupprConfirm = { jourId: jourId, deleting: true };
    render();
    window.SresaEspaceClientCore.supprimerJour(id, jourId, { token: state.token, apiBase: apiBaseClient() })
      .then(function (r) {
        if (r.ok) { state.jourSupprConfirm = null; aDire = MODIFICATION_FAITE; ouvrirDetail(id); return; }
        state.jourSupprConfirm = { jourId: jourId, error: r.message };
        render();
      });
  }

  // (30/08, gestes 3 & 4) — chaque fonction appelle UNIQUEMENT window.SresaEspaceClientCore, comme
  // les gestes 1 & 2 ci-dessus : aucune règle de verrou recopiée, AUCUN montant affiché.

  function doTogglePauses(jourId) {
    if (!coreDisponible() || !state.detail) return;
    var etaitOuvert = state.pausesJourId === jourId;
    state.pausesJourId = null; state.pausesListe = null; state.pauseAjoutConfirm = null; state.pauseRetraitConfirm = null;
    state.amenagementJourId = null; state.amenagementApercu = null; state.amenagementMsg = null;
    if (etaitOuvert) { render(); return; }
    state.pausesJourId = jourId;
    render();
    var promesses = [window.SresaEspaceClientCore.listerPausesJour(state.detail.id, jourId, { token: state.token, apiBase: apiBaseClient() })];
    if (!state.formulesPause) promesses.push(window.SresaEspaceClientCore.formulesPause({ token: state.token, apiBase: apiBaseClient() }));
    Promise.all(promesses).then(function (rs) {
      var pausesR = rs[0];
      if (rs[1] && rs[1].ok) state.formulesPause = rs[1].formules;
      state.pausesListe = pausesR.ok ? pausesR.pauses : [];
      render();
    });
  }

  // Lit le formulaire et le garde le temps de l'aperçu (root.innerHTML est régénéré à chaque render()).
  // Champ en cause : son message, son focus, et false.
  function lirePause(jourId) {
    function champ(nom) { return root.querySelector('.spme-pause-' + nom + '[data-jour-id="' + jourId + '"]'); }
    var formule = champ('formule'), heure = champ('heure'), effectif = champ('effectif');
    if (!formule || !heure || !effectif) return false;
    var nombre = lireNombre(effectif.value, 1);
    state._pauseAjoutValeurs = { jourId: jourId, formuleId: Number(formule.value), heurePause: heure.value, nombrePersonnes: nombre, effectifTexte: effectif.value };
    fermerQuestions();
    if (heure.value && nombre !== null) return true;
    state.pauseAjoutConfirm = { refus: { heure: !heure.value, effectif: nombre === null } };
    render();
    champ(state._pauseAjoutValeurs.heurePause ? 'effectif' : 'heure').focus();
    return false;
  }

  function doPauseAjoutDemander(jourId) {
    if (!coreDisponible() || !state.detail || !lirePause(jourId)) return;
    window.SresaEspaceClientCore.apercuAjoutPause(state.detail.id, jourId, { token: state.token, apiBase: apiBaseClient() })
      .then(function (r) {
        state.pauseAjoutConfirm = r.ok ? { confirmingAjout: true, message: r.message } : { error: r.message };
        render();
      });
  }

  function doPauseAjoutConfirmer(jourId) {
    // (2.7.22) Relu ici : le formulaire reste modifiable pendant la question, c'est ce qu'il montre qui part.
    if (!coreDisponible() || !state.detail || !lirePause(jourId)) return;
    var v = state._pauseAjoutValeurs;
    state.pauseAjoutConfirm = { ajoutEnCours: true };
    render();
    window.SresaEspaceClientCore.ajouterPause(state.detail.id, jourId, {
      formuleId: v.formuleId, heurePause: v.heurePause, nombrePersonnes: v.nombrePersonnes,
    }, { token: state.token, apiBase: apiBaseClient() }).then(function (r) {
      if (r.ok) {
        state.pauseAjoutConfirm = null;
        var id = state.detail.id;
        aDire = MODIFICATION_FAITE; rouverture = true;
          ouvrirDetail(id).then(function () { rouverture = false; doTogglePauses(jourId); });
        return;
      }
      state.pauseAjoutConfirm = { error: r.message };
      render();
    });
  }

  function doPauseRetraitDemander(jourId, pauseId) {
    if (!coreDisponible() || !state.detail) return;
    fermerQuestions();
    state.pauseRetraitConfirm = { pauseId: pauseId };
    render();
    window.SresaEspaceClientCore.apercuRetraitPause(state.detail.id, jourId, pauseId, { token: state.token, apiBase: apiBaseClient() })
      .then(function (r) {
        state.pauseRetraitConfirm = r.ok
          ? { pauseId: pauseId, confirmingRetrait: true, message: r.message }
          : { pauseId: pauseId, error: r.message };
        render();
      });
  }

  function doPauseRetraitConfirmer(jourId, pauseId) {
    if (!coreDisponible() || !state.detail) return;
    state.pauseRetraitConfirm = { pauseId: pauseId, retraitEnCours: true };
    render();
    window.SresaEspaceClientCore.retirerPause(state.detail.id, jourId, pauseId, { token: state.token, apiBase: apiBaseClient() })
      .then(function (r) {
        if (r.ok) {
          state.pauseRetraitConfirm = null;
          var id = state.detail.id;
          aDire = MODIFICATION_FAITE; rouverture = true;
          ouvrirDetail(id).then(function () { rouverture = false; doTogglePauses(jourId); });
          return;
        }
        state.pauseRetraitConfirm = { pauseId: pauseId, error: r.message };
        render();
      });
  }

  function doToggleAmenagement(jourId) {
    if (!coreDisponible() || !state.detail) return;
    var etaitOuvert = state.amenagementJourId === jourId;
    state.pausesJourId = null; state.pausesListe = null; state.pauseAjoutConfirm = null; state.pauseRetraitConfirm = null;
    state.amenagementJourId = null; state.amenagementApercu = null; state.amenagementMsg = null;
    if (etaitOuvert) { render(); return; }
    state.amenagementJourId = jourId;
    render();
    var promesses = [window.SresaEspaceClientCore.apercuAmenagement(state.detail.id, jourId, { token: state.token, apiBase: apiBaseClient() })];
    if (!state.amenagementCatalogue) promesses.push(window.SresaEspaceClientCore.amenagementsCatalogue({ token: state.token, apiBase: apiBaseClient() }));
    Promise.all(promesses).then(function (rs) {
      var apercuR = rs[0];
      if (rs[1] && rs[1].ok) state.amenagementCatalogue = rs[1].amenagements;
      if (apercuR.ok) { state.amenagementApercu = { mail4DejaEnvoye: apercuR.mail4DejaEnvoye }; }
      else { state.amenagementMsg = apercuR.message; }
      render();
    });
  }

  function doAmenagementMettreAJour(jourId) {
    if (!coreDisponible() || !state.detail) return;
    var select = root.querySelector('.spme-amenagement-select[data-jour-id="' + jourId + '"]');
    var amenagementId = select && select.value ? Number(select.value) : null;
    window.SresaEspaceClientCore.definirAmenagement(state.detail.id, jourId, { amenagementId: amenagementId }, { token: state.token, apiBase: apiBaseClient() })
      .then(function (r) {
        if (r.ok) {
          var id = state.detail.id;
          aDire = MODIFICATION_FAITE; rouverture = true;
          ouvrirDetail(id).then(function () { rouverture = false; doToggleAmenagement(jourId); });
          return;
        }
        state.amenagementMsg = r.message;
        render();
      });
  }

  // ===================== INIT =====================
  function init() {
    // (2.3.0) Le jeton de l'adresse (lien du courriel, ancien lien) ou, à défaut, celui que le
    // navigateur garde depuis moins de 2 heures (assets/identite.js).
    var jeton = jetonArrivee();
    if (jeton) {
      state.token = jeton;
      chargerEspace();
      return;
    }
    render();
  }

  init();
})();
