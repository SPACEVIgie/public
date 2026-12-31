(function () {
  'use strict';

  // [space_disponibilite] (1.5.0 ; 25/08 : durées filtrées par salle, bouton Réserver actif via le
  // réglage global, calendrier, HT+TTC — §4 « trois défauts ») — « quand puis-je venir dans cette
  // salle ? ». Un widget PAR OCCURRENCE (une page peut lister plusieurs salles) : chaque .spd-app se
  // comporte de façon indépendante, rien de partagé.

  var cfg = window.SpaceDispoConfig || {};
  var API_URL = (cfg.apiUrl || 'https://portail.s-pace.fr/sresa/api').replace(/\/$/, '');
  var API_KEY = cfg.apiKey || '';
  var RESERVATION_URL_GLOBALE = cfg.reservationUrl || '';

  var MOIS = ['janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'];
  var JOURS_SEM = ['L', 'M', 'M', 'J', 'V', 'S', 'D'];
  var LIBELLES_UNITE = { journee: 'Journée complète', demi_journee: 'Demi-journée', heure: 'Heures précises' };
  var TOUTES_UNITES = ['journee', 'demi_journee', 'heure'];

  // (C1d) Titre du bloc de résultat (la feuille de style l'affiche en capitales). TITRE_PROCHAINE tant
  // que la date affichée est celle que le widget a TROUVÉE ; TITRE_DATE_CHOISIE quand c'est le visiteur
  // qui l'a CHOISIE au calendrier — c'est l'origine de la date qui compte, pas sa valeur.
  // TITRE_DATE_CHOISIE est PROVISOIRE (« Disponible le » est envisagé) : c'est le SEUL endroit à changer.
  var TITRE_PROCHAINE = 'Prochaine disponibilité';
  var TITRE_DATE_CHOISIE = 'Date choisie';
  var AUCUNE_DISPO = 'Aucune disponibilité trouvée pour le moment.';

  function api(path, opts) {
    opts = opts || {};
    var headers = { 'Content-Type': 'application/json' };
    if (API_KEY) headers['X-Space-Api-Key'] = API_KEY;
    return fetch(API_URL + path, Object.assign({ headers: headers, cache: 'no-store' }, opts))
      .then(function (res) {
        return res.json().catch(function () { return {}; }).then(function (data) {
          if (!res.ok) {
            var err = new Error(data.error || 'Erreur serveur');
            err.payload = data; // §31ter — un 422 « durée non autorisée » porte unites_autorisees
            throw err;
          }
          return data;
        });
      });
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

  function pad2(n) { return n < 10 ? '0' + n : String(n); }

  function formatDateFr(iso) {
    var d = new Date(iso + 'T00:00:00');
    return d.getDate() + ' ' + MOIS[d.getMonth()] + ' ' + d.getFullYear();
  }

  // Un jour ISO ('YYYY-MM-DD') moins n jours, en arithmétique UTC pure (même méthode que
  // isoPlusJoursUTC côté serveur, routes/tunnel.js — jamais toISOString() sur une date locale,
  // CONVENTIONS.md § piège UTC+2). Sert uniquement à retrouver, via /prochaine-disponibilite, le
  // détail complet (tarif, bornes horaires) d'une date déjà annoncée LIBRE par le calendrier — sans
  // recalculer nous-mêmes une disponibilité déjà établie côté serveur (§4, « réutiliser le prédicat »).
  function isoMoinsJoursUTC(dateIso, n) {
    var p = dateIso.split('-').map(Number);
    var t = Date.UTC(p[0], p[1] - 1, p[2]) - n * 86400000;
    var d = new Date(t);
    return d.getUTCFullYear() + '-' + pad2(d.getUTCMonth() + 1) + '-' + pad2(d.getUTCDate());
  }

  function moisDecale(mois, delta) {
    var y = Number(mois.slice(0, 4));
    var m = Number(mois.slice(5, 7)) + delta;
    while (m < 1) { m += 12; y -= 1; }
    while (m > 12) { m -= 12; y += 1; }
    return y + '-' + pad2(m);
  }

  // HT « en gros » + TTC en information (§4) — hiérarchie reprise des fiches salle du site public
  // (s-pace.fr), qui affichent le prix HT en avant sur leurs propres cartes tarifaires ; à confirmer
  // avec Olivier si une autre page du site fait dominer le TTC ailleurs (non trouvée à l'audit du
  // 25/08). Le TTC reste néanmoins toujours visible — jamais masqué.
  function tarifHtml(tarif) {
    if (!tarif || tarif.erreur || tarif.tarif_ttc == null) return '';
    var ttc = montantFr(tarif.tarif_ttc, 'TTC');
    if (ttc === null) return ''; // TTC illisible : aucun tarif, jamais « NaN »
    var ht = tarif.tarif_ht_net != null ? montantFr(tarif.tarif_ht_net, 'HT') : null;
    return h(['<div class="spd-result-tarif">',
      ht ? h(['<span class="spd-tarif-ht">', esc(ht), '</span>']) : '',
      '<span class="spd-tarif-ttc">', esc(ttc), '</span>',
      '</div>']);
  }

  // (C1d) Montants du bloc au format français, À L'AFFICHAGE seulement — les règles de [space_valeur]
  // (includes/class-sresa-valeur.php, Sresa_Valeur : lire, nombre, plus_un, milliers), reprises telles
  // quelles : virgule décimale, espace insécable pour les milliers et avant l'unité, aucune décimale si
  // le montant est rond, deux sinon, arrondi au plus proche (le demi vers le haut) fait sur les CHIFFRES.
  // Format FIXE : il ne dépend pas de la langue du navigateur. Rien n'est envoyé ni enregistré ainsi.
  var INSECABLE = '\u00A0';

  // Un montant servi par l'API → [partie entière, partie décimale], ou null s'il est illisible (texte,
  // vide, virgule, signe, exposant…) : une valeur illisible n'est PAS un zéro. Un nombre est d'abord
  // écrit avec six décimales, ce qui efface le bruit de calcul (96.00000000000001 → « 96.000000 »).
  function lireMontant(valeur) {
    var brut;
    if (typeof valeur === 'number') {
      if (!isFinite(valeur) || valeur < 0 || valeur >= 1e12) return null;
      brut = valeur.toFixed(6);
    } else if (typeof valeur === 'string') {
      brut = valeur;
    } else {
      return null;
    }
    var m = /^([0-9]{1,12})(?:\.([0-9]{1,6}))?$/.exec(brut);
    if (!m) return null;
    var entier = m[1].replace(/^0+/, '');
    return [entier === '' ? '0' : entier, m[2] || ''];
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

  // « 1250 », « 5 » → « 1 250,50 » ; « 80 », « 00 » → « 80 ».
  function nombreFr(entier, fraction) {
    var n = fraction.replace(/0+$/, '') === '' ? 0 : 2;
    while (fraction.length < n + 1) fraction += '0';
    var chiffres = entier + fraction.slice(0, n);
    if (fraction.charAt(n) >= '5') chiffres = plusUn(chiffres);
    var ent = n > 0 ? chiffres.slice(0, -n) : chiffres;
    var groupes = [];
    for (var fin = ent.length; fin > 0; fin -= 3) groupes.unshift(ent.slice(Math.max(0, fin - 3), fin));
    return groupes.join(INSECABLE) + (n > 0 ? ',' + chiffres.slice(-n) : '');
  }

  // « 80 € HT », « 12,50 € HT », « 1 250,50 € TTC » — ou null si le montant est illisible.
  function montantFr(valeur, unite) {
    var lu = lireMontant(valeur);
    return lu ? nombreFr(lu[0], lu[1]) + INSECABLE + '€' + INSECABLE + unite : null;
  }

  function initWidget(root, rang) {
    // (2.7.12) Plusieurs salles peuvent être sur la même page : les ids portent le rang du bloc.
    var idc = 'spd-' + rang + '-';
    var salle = root.getAttribute('data-salle') || '';
    // §4.2 — attribut du shortcode d'abord (une page peut viser une autre destination que le
    // réglage global), repli sur « URL de la page de réservation » (réglage du plugin, posé en
    // v1.6.0) : jusqu'ici ce réglage existait mais n'était PAS lu par ce shortcode — sans l'attribut
    // `tunnel`, le bouton « Réserver » ne s'affichait donc jamais, quand bien même la page de
    // réservation était connue. Si NI l'un NI l'autre n'est renseigné, pas de destination devinée
        // (§4.2, « jamais un bouton mort ») — l'indication texte de repli reste affichée.
    var tunnelUrl = root.getAttribute('data-tunnel') || RESERVATION_URL_GLOBALE || '';

    var state = {
      unite: 'journee', demiPeriode: 'matin', heureDebut: '', heureFin: '',
      loading: true, error: null, resultat: null,
      unitesAutorisees: null, // connu dès la 1ère réponse serveur (§4.1) — tant que null, on ne sait
      // pas encore ce que la salle accepte : le sélecteur affiche provisoirement les 3 durées.
      corrige: false, // garde anti-boucle du repli 422 (cf. chercher())
      vue: 'resultat', // 'resultat' | 'calendrier'
      // (C1d) Le jour que le visiteur a choisi au calendrier pour la recherche en cours ; null quand
      // la recherche n'est pas née d'un choix (premier affichage, changement de durée ou d'horaires).
      dateChoisie: null,
      calMois: null, calMoisMin: null, calLoading: false, calError: null, calCache: {},
    };

    // §4.1 — Durées proposées : UNIQUEMENT celles que la salle accepte (espaces.unites_autorisees,
    // lu côté serveur — jamais deviné ici). Une seule durée acceptée → l'ANNONCER (pas un sélecteur
    // à un choix, §4.1 dernier paragraphe).
    function champDuree() {
      var options = state.unitesAutorisees || TOUTES_UNITES;
      if (options.length <= 1) {
        var seule = options[0] || 'journee';
        return h(['<div class="spd-field"><div class="spd-etiquette">Durée</div><div class="spd-duree-unique">',
          esc(LIBELLES_UNITE[seule] || seule), '</div></div>']);
      }
      return h(['<div class="spd-field"><label for="', idc, 'unite">Durée</label><select id="', idc, 'unite" class="spd-unite">',
        options.map(function (u) {
          return '<option value="' + u + '"' + (state.unite === u ? ' selected' : '') + '>' + esc(LIBELLES_UNITE[u] || u) + '</option>';
        }).join(''),
        '</select></div>']);
    }

    // (2.7.12) render() réécrit le bloc : le champ actif retrouve le focus, sinon le clavier repart du
    // haut de la page à chaque changement (même règle que dans le tunnel).
    // (2.7.15) Un geste qui change de vue nomme sa cible (allerA) ; un élément absent ou grisé le temps
    // d'un chargement est retrouvé au rendu suivant. Rien ne bouge tant que le visiteur n'a rien fait ici.
    var visiteurActif = false, enAttente = null;
    ['click', 'keydown', 'change'].forEach(function (t) { root.addEventListener(t, function () { visiteurActif = true; }, true); });
    function allerA(nom) { enAttente = idc + nom; }
    function render() {
      var actif = document.activeElement;
      var id = null;
      if (actif && actif.id && actif.id.indexOf(idc) === 0) id = enAttente || actif.id;
      else if (!actif || actif === document.body || root.contains(actif)) id = enAttente;
      dessiner();
      enAttente = null;
      if (id && visiteurActif) {
        var suivant = document.getElementById(id);
        if (!suivant && !state.loading && !state.calLoading) suivant = root.querySelector('.spd-cal-titre, .spd-btn-autre');
        if (suivant && !suivant.disabled) suivant.focus({ preventScroll: true });
        else enAttente = id;
      }
      annoncer();
    }

    // (2.7.15, RGAA 7.5) Résultat dit aux lecteurs d'écran, après un geste du visiteur seulement (rien au
    // chargement de la page). Vidée pendant la recherche : un résultat identique est donc redit.
    var zone = document.createElement('div');
    zone.className = 'spd-annonce';
    zone.setAttribute('aria-live', 'polite');
    zone.setAttribute('aria-atomic', 'true');
    root.parentNode.insertBefore(zone, root.nextSibling);
    var attenteAnnonce = null, dernierDit = '';
    function texteAnnonce() {
      if (state.vue === 'calendrier') {
        var jours = state.calCache[state.calMois];
        if (jours) {
          var n = jours.filter(function (j) { return j.disponible; }).length;
          return titreDuMois() + ' : ' + (n === 0 ? 'aucun jour disponible.' : n + (n === 1 ? ' jour disponible.' : ' jours disponibles.'));
        }
        return state.calLoading ? '' : (state.calError || '');
      }
      if (state.loading) return '';
      if (state.error) return state.error;
      if (state.unite === 'heure' && !(state.heureDebut && state.heureFin)) return '';
      if (state.resultat && state.resultat.date) {
        var tarif = root.querySelector('.spd-result-tarif');
        return titreResultat(state.resultat) + ' : ' + formatDateFr(state.resultat.date) + '.'
          + (tarif ? ' ' + Array.prototype.map.call(tarif.children, function (x) { return x.textContent; }).join(', ') + '.' : '');
      }
      return state.resultat ? (state.resultat.message || AUCUNE_DISPO) : '';
    }
    function annoncer() {
      if (!visiteurActif) return;
      var texte = texteAnnonce();
      if (texte === dernierDit) return;
      dernierDit = texte;
      clearTimeout(attenteAnnonce);
      if (!texte) { zone.textContent = ''; return; }
      // Le focus vient peut-être de bouger : l'annonce part juste après sa lecture.
      attenteAnnonce = setTimeout(function () { zone.textContent = texte; }, 200);
    }
    // (C1d) TITRE_DATE_CHOISIE seulement si la date AFFICHÉE est bien celle que le visiteur a choisie.
    // Si elle n'a plus de créneau, le serveur rend la date libre suivante : c'est alors une date
    // trouvée, pas choisie, et le titre reste TITRE_PROCHAINE.
    function titreResultat(r) {
      return (state.dateChoisie && r.date === state.dateChoisie) ? TITRE_DATE_CHOISIE : TITRE_PROCHAINE;
    }
    function titreDuMois() { return MOIS[Number(state.calMois.slice(5, 7)) - 1] + ' ' + state.calMois.slice(0, 4); }

    function dessiner() {
      if (state.vue === 'calendrier') {
        root.innerHTML = h(['<div class="spd-card">', renderCalendrier(), '</div>']);
        bindCalendrier();
        return;
      }

      var options = state.unitesAutorisees || TOUTES_UNITES;
      var demiField = (state.unite === 'demi_journee' && options.indexOf('demi_journee') !== -1)
        ? h(['<div class="spd-field"><label for="', idc, 'demi">Période</label><select id="', idc, 'demi" class="spd-demi">',
          '<option value="matin"', state.demiPeriode === 'matin' ? ' selected' : '', '>Matin</option>',
          '<option value="apres_midi"', state.demiPeriode === 'apres_midi' ? ' selected' : '', '>Après-midi</option>',
          '</select></div>']) : '';
      var heureFields = (state.unite === 'heure' && options.indexOf('heure') !== -1)
        ? h(['<div class="spd-grid-2">',
          '<div class="spd-field"><label for="', idc, 'debut">Heure de début</label><input type="time" id="', idc, 'debut" required class="spd-heure-debut" value="', esc(state.heureDebut), '"></div>',
          '<div class="spd-field"><label for="', idc, 'fin">Heure de fin</label><input type="time" id="', idc, 'fin" required class="spd-heure-fin" value="', esc(state.heureFin), '"></div>',
          '</div>']) : '';

      var resultHtml = '';
      if (state.loading) {
        resultHtml = '<div class="spd-loading">Recherche de la prochaine date libre…</div>';
      } else if (state.error) {
        resultHtml = h(['<div class="spd-banner spd-error">', esc(state.error), '</div>']);
      } else if (state.resultat && state.resultat.date) {
        var r = state.resultat;
        var reserverHref = tunnelUrl ? construireLienTunnel(tunnelUrl, r) : null;
        var titre = titreResultat(r);
        resultHtml = h(['<div class="spd-result">',
          '<div class="spd-result-label">', esc(titre), '</div>',
          '<div class="spd-result-date" id="', idc, 'date" tabindex="-1">', esc(formatDateFr(r.date)), '</div>',
          tarifHtml(r.tarif),
          '<div class="spd-actions">',
          reserverHref
            ? h(['<a class="spd-btn spd-primary" href="', esc(reserverHref), '">Réserver cette date</a>'])
            : '<span class="spd-hint">Réservation : voir la page de réservation du site.</span>',
          // (C1d) Une date est affichée : le lien propose d'en « choisir une autre ». Sans date trouvée
          // (branche suivante), il n'y a rien à remplacer : le lien y garde « Voir un calendrier ».
          '<button type="button" id="', idc, 'autre" class="spd-btn spd-ghost spd-btn-autre">Choisir une autre date →</button>',
          '</div></div>']);
      } else if (state.resultat) {
        resultHtml = h(['<div class="spd-banner spd-info">', esc(state.resultat.message || AUCUNE_DISPO), '</div>',
          '<div class="spd-actions"><button type="button" id="', idc, 'autre" class="spd-btn spd-ghost spd-btn-autre">Voir un calendrier →</button></div>']);
      }

      root.innerHTML = h(['<div class="spd-card">', champDuree(), demiField, heureFields, resultHtml, '</div>']);
      bind();
    }

    // (2.7.12) Le navigateur signale une heure à chaque chiffre tapé : chercher aussitôt réécrivait le
    // champ au milieu de la frappe. On attend la fin de la saisie.
    var attenteSaisie = null;
    function chercherApresSaisie() {
      clearTimeout(attenteSaisie);
      if (state.heureDebut && state.heureFin) attenteSaisie = setTimeout(function () { chercher(); }, 800);
    }

    function bind() {
      var uniteSel = root.querySelector('.spd-unite');
      if (uniteSel) uniteSel.onchange = function (e) { state.unite = e.target.value; chercher(); };
      var demiSel = root.querySelector('.spd-demi');
      if (demiSel) demiSel.onchange = function (e) { state.demiPeriode = e.target.value; chercher(); };
      var hd = root.querySelector('.spd-heure-debut');
      if (hd) hd.onchange = function (e) { state.heureDebut = e.target.value; chercherApresSaisie(); };
      var hf = root.querySelector('.spd-heure-fin');
      if (hf) hf.onchange = function (e) { state.heureFin = e.target.value; chercherApresSaisie(); };
      var autre = root.querySelector('.spd-btn-autre');
      if (autre) autre.onclick = function () { ouvrirCalendrier(); };
    }

    // Query string du tunnel préempli (§4.2, « il bascule vers le tunnel, préempli ») — lu par
    // assets/tunnel.js au chargement (spr_espace/spr_date/spr_unite/spr_creneau/spr_heure_*).
    function construireLienTunnel(base, r) {
      try {
        var url = new URL(base, window.location.href);
        url.searchParams.set('spr_espace', r.espace.code || r.espace.id);
        url.searchParams.set('spr_date', r.date);
        url.searchParams.set('spr_unite', r.unite);
        if (r.creneau) url.searchParams.set('spr_creneau', r.creneau);
        if (r.heure_debut) url.searchParams.set('spr_heure_debut', r.heure_debut);
        if (r.heure_fin) url.searchParams.set('spr_heure_fin', r.heure_fin);
        if (r.espace.capacite) url.searchParams.set('spr_capacite', r.espace.capacite);
        return url.toString();
      } catch (e) {
        return base;
      }
    }

    // apres : ne chercher qu'après ce jour (absent = à partir d'aujourd'hui). choisie (C1d) : le jour
    // que le visiteur vient de choisir au calendrier, quand c'est lui qui déclenche la recherche.
    function chercher(apres, choisie) {
      clearTimeout(attenteSaisie);
      if (!salle) {
        state.loading = false;
        state.error = 'Salle non configurée (attribut "salle" manquant sur le shortcode).';
        render();
        return;
      }
      // Défensif : ne jamais interroger une durée déjà connue comme refusée par la salle (peut
      // arriver après un premier repli 422, cf. plus bas).
      var options = state.unitesAutorisees || TOUTES_UNITES;
      if (options.indexOf(state.unite) === -1) state.unite = options[0] || 'journee';

      var estHeure = state.unite === 'heure';
      if (estHeure && (!state.heureDebut || !state.heureFin)) {
        state.loading = false;
        render();
        return;
      }
      state.loading = true;
      state.error = null;
      state.dateChoisie = choisie || null; // (C1d) toute autre recherche rend la main au widget
      render();

      var qs = '?espace=' + encodeURIComponent(salle) + '&unite=' + encodeURIComponent(state.unite);
      if (state.unite === 'demi_journee') qs += '&creneau=' + encodeURIComponent(state.demiPeriode);
      if (estHeure) qs += '&heure_debut=' + encodeURIComponent(state.heureDebut) + '&heure_fin=' + encodeURIComponent(state.heureFin);
      if (apres) qs += '&apres=' + encodeURIComponent(apres);

      api('/tunnel/prochaine-disponibilite' + qs).then(function (data) {
        state.loading = false;
        if (data.espace && data.espace.unites_autorisees) state.unitesAutorisees = data.espace.unites_autorisees;
        state.resultat = data;
        render();
      }).catch(function (err) {
        // §31ter — 422 « cette salle ne propose pas cette durée » : ne devrait plus se produire via
        // l'UI normale (le sélecteur est déjà filtré dès la 1ère réponse), mais reste possible sur le
        // tout premier appel (avant que unitesAutorisees soit connu, défaut 'journee' toujours valide
        // aujourd'hui — mais pas garanti pour une salle future). Repli SILENCIEUX sur la première
        // durée réellement acceptée plutôt que de montrer une erreur technique au visiteur.
        if (err.payload && err.payload.unites_autorisees && !state.corrige) {
          state.corrige = true;
          state.unitesAutorisees = err.payload.unites_autorisees;
          state.unite = state.unitesAutorisees[0] || 'journee';
          chercher(apres, choisie);
          return;
        }
        state.loading = false;
        state.resultat = null;
        state.error = err.message || 'Recherche indisponible pour le moment.';
        render();
      });
    }

    // §4.3 — « Voir une autre date » ouvre désormais un calendrier (choix), plus un défilement
    // jour par jour.
    function ouvrirCalendrier() {
      state.vue = 'calendrier';
      allerA('mois');
      var base = (state.resultat && state.resultat.date) ? state.resultat.date : todayIsoApprox();
      state.calMoisMin = todayIsoApprox().slice(0, 7);
      state.calMois = base.slice(0, 7);
      render();
      chargerMois(state.calMois);
    }

    // Horloge CLIENT, uniquement pour borner la navigation du calendrier (désactiver "précédent"
    // avant le mois courant) — jamais utilisée pour calculer une disponibilité : le serveur
    // (CURRENT_DATE Postgres) reste seul juge de ce qui est passé ou non (cf. /disponibilite-mois).
    function todayIsoApprox() {
      var d = new Date();
      return d.getFullYear() + '-' + pad2(d.getMonth() + 1) + '-' + pad2(d.getDate());
    }

    function chargerMois(mois) {
      if (state.calCache[mois]) { render(); return; }
      state.calLoading = true;
      state.calError = null;
      render();
      var qs = '?espace=' + encodeURIComponent(salle) + '&unite=' + encodeURIComponent(state.unite) + '&mois=' + encodeURIComponent(mois);
      if (state.unite === 'demi_journee') qs += '&creneau=' + encodeURIComponent(state.demiPeriode);
      if (state.unite === 'heure') qs += '&heure_debut=' + encodeURIComponent(state.heureDebut) + '&heure_fin=' + encodeURIComponent(state.heureFin);
      api('/tunnel/disponibilite-mois' + qs).then(function (data) {
        state.calLoading = false;
        state.calCache[mois] = data.jours;
        render();
      }).catch(function (err) {
        state.calLoading = false;
        state.calError = err.message || 'Calendrier indisponible pour le moment.';
        render();
      });
    }

    function renderCalendrier() {
      var jours = state.calCache[state.calMois];
      var corps;
      if (state.calLoading && !jours) {
        corps = '<div class="spd-loading">Chargement du calendrier…</div>';
      } else if (state.calError) {
        corps = h(['<div class="spd-banner spd-error">', esc(state.calError), '</div>']);
      } else if (jours) {
        corps = renderGrille(jours);
      } else {
        corps = '';
      }
      var precDesactive = state.calMois <= state.calMoisMin;

      return h(['<div class="spd-cal">',
        '<button type="button" class="spd-cal-retour">← Retour</button>',
        '<div class="spd-cal-sous-titre">', esc(LIBELLES_UNITE[state.unite] || state.unite), '</div>',
        '<div class="spd-cal-mois-nav">',
        '<button type="button" id="', idc, 'prec" class="spd-cal-nav spd-cal-prec"', precDesactive ? ' disabled' : '', ' aria-label="Mois précédent">‹</button>',
        '<span class="spd-cal-titre" id="', idc, 'mois" tabindex="-1">', esc(titreDuMois()), '</span>',
        '<button type="button" id="', idc, 'suiv" class="spd-cal-nav spd-cal-suiv" aria-label="Mois suivant">›</button>',
        '</div>',
        corps,
        '<div class="spd-cal-legende"><span class="spd-cal-puce spd-cal-puce-dispo"></span>disponible',
        '<span class="spd-cal-puce spd-cal-puce-indispo"></span>indisponible</div>',
        '</div>']);
    }

    function renderGrille(jours) {
      if (!jours.length) return '';
      var premier = jours[0].date;
      var y = Number(premier.slice(0, 4));
      var m = Number(premier.slice(5, 7));
      var offset = (new Date(Date.UTC(y, m - 1, 1)).getUTCDay() + 6) % 7; // 0 = lundi
      var cells = [];
      for (var i = 0; i < offset; i++) cells.push('<span class="spd-cal-cell spd-cal-vide"></span>');
      jours.forEach(function (j) {
        var num = Number(j.date.slice(8, 10));
        if (j.disponible) {
          cells.push(h(['<button type="button" class="spd-cal-cell spd-cal-dispo" data-date="', j.date, '" aria-label="', esc(formatDateFr(j.date)), '">', num, '</button>']));
        } else {
          cells.push(h(['<span class="spd-cal-cell spd-cal-indispo">', num, '</span>']));
        }
      });
      return h(['<div class="spd-cal-entetesem">', JOURS_SEM.map(function (j) { return '<span>' + j + '</span>'; }).join(''), '</div>',
        '<div class="spd-cal-grille">', cells.join(''), '</div>']);
    }

    function bindCalendrier() {
      var retour = root.querySelector('.spd-cal-retour');
      if (retour) retour.onclick = function () { state.vue = 'resultat'; allerA('autre'); render(); };
      var prec = root.querySelector('.spd-cal-prec');
      if (prec) prec.onclick = function () { if (prec.disabled) return; state.calMois = moisDecale(state.calMois, -1); render(); chargerMois(state.calMois); };
      var suiv = root.querySelector('.spd-cal-suiv');
      if (suiv) suiv.onclick = function () { state.calMois = moisDecale(state.calMois, 1); render(); chargerMois(state.calMois); };
      root.querySelectorAll('.spd-cal-dispo').forEach(function (btn) {
        btn.onclick = function () {
          var dateIso = btn.getAttribute('data-date');
          state.vue = 'resultat';
          allerA('date');
          // Ré-appelle /prochaine-disponibilite juste avant la date choisie : elle est déjà connue
          // libre (le calendrier vient de le dire), on RETROUVE son détail complet (tarif, bornes)
          // via le MÊME endpoint plutôt que d'improviser un second calcul côté widget (§4.3).
          chercher(isoMoinsJoursUTC(dateIso, 1), dateIso);
        };
      });
    }

    chercher();
  }

  document.querySelectorAll('.spd-app').forEach(initWidget);
})();
