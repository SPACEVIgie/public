/* S-PACE Réservation — barre de réservation, shortcode [sresa affichage="barre"].
 *
 * Trois champs — « Je réserve » (bureau ou salle de réunion), « Effectif », « Quand » (la date, puis
 * le créneau tel que le tunnel le propose : journée complète, demi-journée, heures précises) — et
 * un bouton qui ouvre la page Réserver avec spr_type, spr_date, spr_unite (et spr_creneau, ou
 * spr_heure_debut et spr_heure_fin) et spr_capacite dans l'adresse. Le tunnel (assets/tunnel.js)
 * lit ces paramètres et lance la recherche. La barre ne cherche pas elle-même et n'affiche aucun prix.
 *
 * Deux lectures de l'API, AU PREMIER GESTE du visiteur sur la barre seulement (jamais au
 * chargement de la page d'accueil) : /tunnel/catalogue (quelles durées chaque type d'espace
 * propose, y a-t-il un espace réservable de ce type) et /tunnel/creneaux (le pas des heures
 * précises, les horaires). Chacune a un délai : sans réponse, la barre le dit et reste utilisable
 * avec les trois durées du tunnel.
 */
(function () {
  'use strict';

  var cfg = window.SresaBarreConfig || {};
  var API_URL = String(cfg.apiUrl || '').replace(/\/+$/, '');
  var API_KEY = cfg.apiKey || '';
  var DELAI_MS = 8000;
  var PAS_REPLI_MINUTES = 15; // le même repli que le tunnel quand /tunnel/creneaux n'a pas répondu

  // Les mêmes valeurs et les mêmes libellés que l'étape 1 du tunnel.
  var UNITES = [
    { valeur: 'journee', libelle: 'Journée complète' },
    { valeur: 'demi_journee', libelle: 'Demi-journée' },
    { valeur: 'heure', libelle: 'Heures précises' }
  ];
  var TYPES = [
    { valeur: 'bureau', libelle: 'Un bureau', nom: 'un bureau', aucun: 'Aucun bureau' },
    { valeur: 'salle_reunion', libelle: 'Une salle de réunion', nom: 'une salle de réunion', aucun: 'Aucune salle de réunion' }
  ];
  var TEXTES = {
    chargement: 'Chargement des créneaux proposés…',
    erreurReseau: 'Les créneaux proposés n\'ont pas pu être vérifiés (connexion ou service indisponible). Vous pouvez tout de même lancer la recherche.',
    aucunEspace: ' n\'est réservable en ligne pour le moment. Essayez l\'autre type d\'espace.',
    date: 'Choisissez une date.',
    effectif: 'Indiquez le nombre de personnes.',
    heures: 'Indiquez une heure de début et une heure de fin.',
    cible: 'La page Réserver n\'a pas pu être ouverte.',
    obligatoire: '* Champ obligatoire'
  };
  var compteur = 0;

  function esc(str) {
    if (str == null) return '';
    return String(str).replace(/[&<>"']/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
    });
  }

  function parValeur(liste, valeur) {
    for (var i = 0; i < liste.length; i++) { if (liste[i].valeur === valeur) return liste[i]; }
    return null;
  }

  // Les attributs posés par le shortcode — relus ici avec les mêmes replis (une page en cache peut
  // porter n'importe quoi) : type inconnu → salle de réunion, durée inconnue → journée.
  function lireOptions(donnees) {
    donnees = donnees || {};
    var type = donnees.type === 'salle' ? 'salle_reunion' : donnees.type;
    return {
      type: parValeur(TYPES, type) ? type : 'salle_reunion',
      duree: parValeur(UNITES, donnees.duree) ? donnees.duree : 'journee',
      cta: (donnees.cta && String(donnees.cta).trim()) ? String(donnees.cta).trim() : 'Voir les disponibilités',
      cible: donnees.cible ? String(donnees.cible) : ''
    };
  }

  function reservablesDuType(catalogue, type) {
    if (!catalogue || !Array.isArray(catalogue.espaces)) return null;
    return catalogue.espaces.filter(function (e) {
      return e && e.reservable === true && e.type_reservation === type;
    });
  }

  // Les durées qu'au moins un espace réservable de ce type propose, dans l'ordre du tunnel.
  // null : catalogue inconnu. [] : aucun espace réservable de ce type (ou aucune durée servie).
  function unitesProposees(catalogue, type) {
    var espaces = reservablesDuType(catalogue, type);
    if (espaces === null) return null;
    var vues = {};
    espaces.forEach(function (e) {
      (Array.isArray(e.unites_proposees) ? e.unites_proposees : []).forEach(function (u) { vues[u] = true; });
    });
    return UNITES.map(function (u) { return u.valeur; }).filter(function (u) { return vues[u] === true; });
  }

  // Les durées à offrir : celles du catalogue quand il en donne, sinon les trois du tunnel.
  function unitesOffertes(catalogue, type) {
    var proposees = unitesProposees(catalogue, type);
    return (proposees && proposees.length) ? proposees : UNITES.map(function (u) { return u.valeur; });
  }

  function pasMinutes(regles) {
    var p = regles && regles.regles && Number(regles.regles.pas_minutes);
    return p && p > 0 ? p : PAS_REPLI_MINUTES;
  }

  // Horaires de la journée ou de la demi-journée, tels que /tunnel/creneaux les sert. '' si inconnus.
  function horaires(regles, etat) {
    if (!regles) return '';
    var d = '', f = '';
    if (etat.unite === 'journee') { d = regles.journee_debut; f = regles.journee_fin; }
    else if (etat.unite === 'demi_journee' && etat.demiPeriode === 'apresmidi') { d = regles.apresmidi_debut; f = regles.apresmidi_fin; }
    else if (etat.unite === 'demi_journee') { d = regles.matin_debut; f = regles.matin_fin; }
    return (d && f) ? ('Horaires : ' + d + ' – ' + f) : '';
  }

  function dateValide(v) {
    var m = /^(\d{4})-(\d{2})-(\d{2})$/.exec(String(v || ''));
    if (!m) return false;
    var d = new Date(Date.UTC(Number(m[1]), Number(m[2]) - 1, Number(m[3])));
    return d.getUTCFullYear() === Number(m[1]) && d.getUTCMonth() === Number(m[2]) - 1 && d.getUTCDate() === Number(m[3]);
  }
  function heureValide(v) { return /^([01]\d|2[0-3]):[0-5]\d$/.test(String(v || '')); }
  function effectifValide(v) { return /^\d{1,4}$/.test(String(v == null ? '' : v).trim()) && Number(v) >= 1; }

  // Un message par champ en défaut ; objet vide = la barre peut ouvrir la page Réserver.
  function valider(etat) {
    var erreurs = {};
    if (!dateValide(etat.date)) erreurs.date = TEXTES.date;
    if (!effectifValide(etat.effectif)) erreurs.effectif = TEXTES.effectif;
    if (etat.unite === 'heure' && (!heureValide(etat.heureDebut) || !heureValide(etat.heureFin))) erreurs.heures = TEXTES.heures;
    return erreurs;
  }

  // L'adresse de la page Réserver, avec les paramètres que le tunnel lit. Les paramètres déjà
  // présents dans l'adresse de la page sont gardés.
  function construireUrl(cible, etat, base) {
    var url = new URL(cible, base);
    var p = url.searchParams;
    ['spr_espace', 'spr_type', 'spr_date', 'spr_unite', 'spr_creneau', 'spr_heure_debut', 'spr_heure_fin', 'spr_capacite']
      .forEach(function (nom) { p.delete(nom); });
    p.set('spr_type', etat.type);
    p.set('spr_date', etat.date);
    p.set('spr_unite', etat.unite);
    if (etat.unite === 'demi_journee') p.set('spr_creneau', etat.demiPeriode === 'apresmidi' ? 'apres_midi' : 'matin');
    if (etat.unite === 'heure') { p.set('spr_heure_debut', etat.heureDebut); p.set('spr_heure_fin', etat.heureFin); }
    p.set('spr_capacite', String(Number(etat.effectif)));
    return url.toString();
  }

  // Une lecture de l'API, bornée dans le temps : une réponse, ou un refus — jamais une attente sans fin.
  function lire(chemin) {
    return new Promise(function (resolve, reject) {
      if (!API_URL) { reject(new Error('adresse de l\'API absente')); return; }
      var fini = false;
      var ctrl = (typeof AbortController === 'function') ? new AbortController() : null;
      var minuteur = setTimeout(function () {
        if (fini) return;
        fini = true;
        if (ctrl) { try { ctrl.abort(); } catch (e) { /* rien */ } }
        reject(new Error('délai dépassé'));
      }, DELAI_MS);
      var headers = {};
      if (API_KEY) headers['X-Space-Api-Key'] = API_KEY;
      var opts = { headers: headers, cache: 'no-store' };
      if (ctrl) opts.signal = ctrl.signal;
      fetch(API_URL + chemin, opts).then(function (res) {
        if (!res.ok) throw new Error('refus ' + res.status);
        return res.json();
      }).then(function (donnees) {
        if (fini) return;
        fini = true; clearTimeout(minuteur); resolve(donnees);
      }).catch(function (err) {
        if (fini) return;
        fini = true; clearTimeout(minuteur); reject(err);
      });
    });
  }

  // ---------- rendu ----------
  function options(liste, choisie) {
    return liste.map(function (o) {
      return '<option value="' + esc(o.valeur) + '"' + (o.valeur === choisie ? ' selected' : '') + '>' + esc(o.libelle) + '</option>';
    }).join('');
  }

  function htmlUnites(inst) {
    var offertes = unitesOffertes(inst.catalogue, inst.etat.type);
    return options(UNITES.filter(function (u) { return offertes.indexOf(u.valeur) >= 0; }), inst.etat.unite);
  }

  // Le complément du créneau : la période d'une demi-journée, ou les deux heures — comme le tunnel.
  function htmlCreneau(inst) {
    var e = inst.etat, id = inst.id;
    if (e.unite === 'demi_journee') {
      return '<div class="sresa-barre__champ"><label class="sresa-barre__label" for="' + id + '-demi">Période</label>'
        + '<select class="sresa-barre__controle" id="' + id + '-demi" data-sresa-champ="demi">'
        + options([{ valeur: 'matin', libelle: 'Matin' }, { valeur: 'apresmidi', libelle: 'Après-midi' }], e.demiPeriode)
        + '</select></div>';
    }
    if (e.unite === 'heure') {
      var pas = ' step="' + (pasMinutes(inst.regles) * 60) + '"';
      var decrit = ' aria-describedby="' + id + '-erreur-heures"';
      return '<div class="sresa-barre__champ"><label class="sresa-barre__label" for="' + id + '-heure-debut">Heure de début *</label>'
        + '<input type="time" class="sresa-barre__controle" id="' + id + '-heure-debut" data-sresa-champ="heure-debut" required' + pas + decrit + ' value="' + esc(e.heureDebut) + '"></div>'
        + '<div class="sresa-barre__champ"><label class="sresa-barre__label" for="' + id + '-heure-fin">Heure de fin *</label>'
        + '<input type="time" class="sresa-barre__controle" id="' + id + '-heure-fin" data-sresa-champ="heure-fin" required' + pas + decrit + ' value="' + esc(e.heureFin) + '"></div>';
    }
    return '';
  }

  function texteAide(inst) {
    if (inst.etat.unite === 'heure') return 'Créneaux par tranches de ' + pasMinutes(inst.regles) + ' minutes.';
    return horaires(inst.regles, inst.etat);
  }

  // Le texte d'état de la barre. Chaque état a le sien ; « prêt » n'en a pas besoin.
  function texteStatut(inst) {
    if (inst.statut === 'chargement') return TEXTES.chargement;
    if (inst.statut === 'erreur') return TEXTES.erreurReseau;
    if (inst.statut === 'pret') {
      var espaces = reservablesDuType(inst.catalogue, inst.etat.type);
      if (espaces !== null && espaces.length === 0) return parValeur(TYPES, inst.etat.type).aucun + TEXTES.aucunEspace;
    }
    return inst.note || '';
  }

  function htmlBarre(inst) {
    var e = inst.etat, id = inst.id;
    return '<form class="sresa-barre__form" novalidate aria-label="Réserver un espace">'
      + '<div class="sresa-barre__champ sresa-barre__champ--principal"><label class="sresa-barre__label" for="' + id + '-type">Je réserve</label>'
      + '<select class="sresa-barre__controle" id="' + id + '-type" data-sresa-champ="type">' + options(TYPES, e.type) + '</select></div>'
      + '<div class="sresa-barre__champ sresa-barre__champ--principal"><label class="sresa-barre__label" for="' + id + '-effectif">Effectif *</label>'
      + '<input type="number" min="1" step="1" inputmode="numeric" class="sresa-barre__controle" id="' + id + '-effectif" data-sresa-champ="effectif" required'
      + ' placeholder="Nombre de personnes" aria-describedby="' + id + '-erreur-effectif" value="' + esc(e.effectif) + '">'
      + '<span class="sresa-barre__erreur" id="' + id + '-erreur-effectif" data-sresa-erreur="effectif" role="alert"></span></div>'
      + '<fieldset class="sresa-barre__quand"><legend class="sresa-barre__legende">Quand</legend>'
      + '<div class="sresa-barre__champ"><label class="sresa-barre__label" for="' + id + '-date">Date *</label>'
      + '<input type="date" class="sresa-barre__controle" id="' + id + '-date" data-sresa-champ="date" required aria-describedby="' + id + '-erreur-date" value="' + esc(e.date) + '">'
      + '<span class="sresa-barre__erreur" id="' + id + '-erreur-date" data-sresa-erreur="date" role="alert"></span></div>'
      + '<div class="sresa-barre__champ"><label class="sresa-barre__label" for="' + id + '-unite">Durée</label>'
      + '<select class="sresa-barre__controle" id="' + id + '-unite" data-sresa-champ="unite">' + htmlUnites(inst) + '</select></div>'
      + '<div class="sresa-barre__creneau" data-sresa-zone="creneau">' + htmlCreneau(inst) + '</div>'
      + '<span class="sresa-barre__erreur" id="' + id + '-erreur-heures" data-sresa-erreur="heures" role="alert"></span>'
      // (2.7.11) La mention est HORS de la zone « aide », que majAide() réécrit : elle reste affichée.
      + '<p class="sresa-barre__aide"><span class="sresa-barre__obligatoire">' + esc(TEXTES.obligatoire) + '</span> '
      + '<span class="sresa-barre__aide-texte" data-sresa-zone="aide">' + esc(texteAide(inst)) + '</span></p>'
      + '</fieldset>'
      + '<div class="sresa-barre__action"><button type="submit" class="sresa-barre__bouton">' + esc(inst.cta) + '</button></div>'
      + '<p class="sresa-barre__statut" data-sresa-zone="statut" role="status" aria-live="polite">' + esc(texteStatut(inst)) + '</p>'
      + '</form>';
  }

  // ---------- vie d'une barre ----------
  function champ(inst, nom) { return inst.el.querySelector('[data-sresa-champ="' + nom + '"]'); }
  function zone(inst, nom) { return inst.el.querySelector('[data-sresa-zone="' + nom + '"]'); }

  function majStatut(inst) {
    var z = zone(inst, 'statut');
    if (!z) return;
    z.textContent = texteStatut(inst);
    z.className = 'sresa-barre__statut' + (inst.statut === 'erreur' ? ' sresa-barre__statut--erreur' : '');
  }

  function majAide(inst) {
    var z = zone(inst, 'aide');
    if (z) z.textContent = texteAide(inst);
  }

  function majErreurs(inst) {
    ['date', 'effectif', 'heures'].forEach(function (nom) {
      var z = inst.el.querySelector('[data-sresa-erreur="' + nom + '"]');
      if (z) z.textContent = inst.erreurs[nom] || '';
    });
    [['date', 'date'], ['effectif', 'effectif'], ['heure-debut', 'heures'], ['heure-fin', 'heures']].forEach(function (c) {
      var el = champ(inst, c[0]);
      if (!el) return;
      if (inst.erreurs[c[1]]) el.setAttribute('aria-invalid', 'true'); else el.removeAttribute('aria-invalid');
    });
  }

  // Un champ que l'on corrige perd son message d'erreur tout de suite, sans attendre le prochain envoi.
  function effacerErreur(inst, nom) {
    if (!inst.erreurs[nom]) return;
    delete inst.erreurs[nom];
    majErreurs(inst);
  }

  function brancherCreneau(inst) {
    var demi = champ(inst, 'demi'), hd = champ(inst, 'heure-debut'), hf = champ(inst, 'heure-fin');
    if (demi) demi.onchange = function (ev) { inst.etat.demiPeriode = ev.target.value === 'apresmidi' ? 'apresmidi' : 'matin'; majAide(inst); };
    if (hd) hd.onchange = function (ev) { inst.etat.heureDebut = ev.target.value; effacerErreur(inst, 'heures'); };
    if (hf) hf.onchange = function (ev) { inst.etat.heureFin = ev.target.value; effacerErreur(inst, 'heures'); };
  }

  function majCreneau(inst) {
    var z = zone(inst, 'creneau');
    if (z) { z.innerHTML = htmlCreneau(inst); brancherCreneau(inst); }
    majAide(inst);
  }

  // Une durée que le type choisi ne propose pas est remplacée par la première proposée — et dite.
  function ajusterUnite(inst) {
    var offertes = unitesOffertes(inst.catalogue, inst.etat.type);
    if (offertes.indexOf(inst.etat.unite) >= 0) { inst.note = ''; return false; }
    var avant = parValeur(UNITES, inst.etat.unite), apres = parValeur(UNITES, offertes[0]);
    inst.etat.unite = offertes[0];
    inst.note = '« ' + (avant ? avant.libelle : '') + ' » n\'est pas proposé pour ' + parValeur(TYPES, inst.etat.type).nom
      + ' : la durée est remise sur « ' + apres.libelle + ' ».';
    return true;
  }

  function majUnites(inst) {
    ajusterUnite(inst);
    var el = champ(inst, 'unite');
    if (el) { el.innerHTML = htmlUnites(inst); el.value = inst.etat.unite; }
    majCreneau(inst);
    majStatut(inst);
  }

  // Les deux lectures, une seule fois, au premier geste sur la barre.
  function charger(inst) {
    if (inst.statut !== 'repos') return Promise.resolve();
    inst.statut = 'chargement';
    majStatut(inst);
    var creneaux = lire('/tunnel/creneaux').then(function (d) { inst.regles = d || null; }).catch(function () { inst.regles = null; });
    var catalogue = lire('/tunnel/catalogue').then(function (d) {
      if (!d || !Array.isArray(d.espaces)) throw new Error('catalogue illisible');
      inst.catalogue = d;
      inst.statut = 'pret';
    }).catch(function () {
      inst.catalogue = null;
      inst.statut = 'erreur';
    });
    return Promise.all([creneaux, catalogue]).then(function () { majUnites(inst); });
  }

  function relire(inst) {
    var e = inst.etat;
    var lu = function (nom, defaut) { var el = champ(inst, nom); return (el && el.value != null) ? String(el.value) : defaut; };
    e.date = lu('date', e.date);
    e.effectif = lu('effectif', e.effectif);
    if (e.unite === 'heure') { e.heureDebut = lu('heure-debut', e.heureDebut); e.heureFin = lu('heure-fin', e.heureFin); }
  }

  function soumettre(inst) {
    relire(inst);
    inst.erreurs = valider(inst.etat);
    majErreurs(inst);
    var premier = inst.erreurs.effectif ? 'effectif' : (inst.erreurs.date ? 'date' : (inst.erreurs.heures ? 'heure-debut' : null));
    if (premier) {
      var el = champ(inst, premier);
      if (el && el.focus) el.focus();
      return null;
    }
    var url;
    try { url = construireUrl(inst.cible, inst.etat, window.location.href); }
    catch (err) { inst.note = TEXTES.cible; majStatut(inst); return null; }
    window.location.assign(url);
    return url;
  }

  function monter(el) {
    var o = lireOptions(el.dataset);
    if (!o.cible) return null; // sans page Réserver, le lien de repli reste en place
    var inst = {
      el: el, id: 'sresa-barre-' + (++compteur), cta: o.cta, cible: o.cible,
      etat: { type: o.type, unite: o.duree, demiPeriode: 'matin', heureDebut: '', heureFin: '', date: '', effectif: '' },
      catalogue: null, regles: null, statut: 'repos', note: '', erreurs: {}
    };
    el.innerHTML = htmlBarre(inst);
    var type = champ(inst, 'type'), unite = champ(inst, 'unite'), date = champ(inst, 'date'), effectif = champ(inst, 'effectif');
    if (type) type.onchange = function (ev) { inst.etat.type = parValeur(TYPES, ev.target.value) ? ev.target.value : inst.etat.type; majUnites(inst); };
    if (unite) unite.onchange = function (ev) { inst.etat.unite = parValeur(UNITES, ev.target.value) ? ev.target.value : inst.etat.unite; inst.note = ''; majCreneau(inst); majStatut(inst); };
    if (date) date.onchange = function (ev) { inst.etat.date = ev.target.value; effacerErreur(inst, 'date'); };
    if (effectif) effectif.oninput = function (ev) { inst.etat.effectif = ev.target.value; effacerErreur(inst, 'effectif'); };
    brancherCreneau(inst);
    var form = el.querySelector('form');
    if (form) form.onsubmit = function (ev) { if (ev && ev.preventDefault) ev.preventDefault(); soumettre(inst); return false; };
    var premierGeste = function () { charger(inst); };
    el.addEventListener('focusin', premierGeste);
    el.addEventListener('pointerdown', premierGeste);
    return inst;
  }

  function init() {
    var blocs = document.querySelectorAll('.sresa-barre');
    for (var i = 0; i < blocs.length; i++) {
      if (blocs[i].getAttribute('data-sresa-monte') === '1') continue;
      blocs[i].setAttribute('data-sresa-monte', '1');
      monter(blocs[i]);
    }
  }

  init();
})();
