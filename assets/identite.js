(function (fenetre) {
  'use strict';

  // (2.3.0) L'identité du client, GARDÉE d'une page à l'autre — module partagé par assets/tunnel.js
  // ([space_reservation]) et assets/mon-espace.js ([space_mon_espace]), chargé AVANT eux (dépendance
  // wp_enqueue_script posée par s-pace-reservation.php).
  //
  // Avant : le jeton du lien reçu par courriel ne vivait que dans l'adresse de la page
  // (?space_token=…). Toute arrivée par une adresse sans ce paramètre (menu du site, écran de fin du
  // tunnel, retour du paiement, favori) redonnait un visiteur anonyme, jeton encore valide ou non.
  //
  // Maintenant : à l'arrivée avec un jeton dans l'adresse, il est rangé dans le stockage du
  // navigateur avec son heure d'expiration, puis retiré de l'adresse. Aux chargements suivants, il
  // est repris du stockage. Les deux pages sont sur la même origine : elles lisent le même stockage.
  //
  // Ce que ce module NE fait PAS, et c'est voulu :
  //   - il n'allonge rien : le serveur seul décide si un jeton vaut encore (2 heures). L'expiration
  //     notée ici ne sert qu'à OUBLIER le jeton, au plus tard 2 heures après l'avoir vu la première
  //     fois — jamais à le croire valide ;
  //   - il n'écrit le jeton ni dans la console, ni dans une couche de données, ni vers un tiers ;
  //   - il ne remet le jeton dans une adresse (lien()) que s'il n'a PAS pu le ranger (stockage
  //     indisponible : navigation privée, réglage du navigateur) ou si la page visée est sur une
  //     autre origine — c'est alors le comportement d'avant, à l'identique.
  var CLE = 'spr_identite';
  var PARAMETRE = 'space_token';
  var DUREE_MS = 2 * 60 * 60 * 1000;

  // env : { location, history, stockage: function () → Storage (peut lever), maintenant: function () → ms }
  function creer(env) {
    var memoire = null; // le jeton connu de CETTE page
    var range = false;  // vrai quand ce jeton est dans le stockage (l'adresse n'a plus à le porter)

    function stockage() {
      try { return env.stockage() || null; } catch (e) { return null; }
    }

    function effacerStocke() {
      var s = stockage();
      if (!s) return;
      try { s.removeItem(CLE); } catch (e) { /* stockage indisponible : rien à effacer */ }
    }

    // Le jeton rangé, ou null. Tout ce qui est illisible, expiré, ou daté de plus de 2 heures dans
    // l'avenir (horloge changée, valeur retouchée) est EFFACÉ, pas seulement ignoré.
    function lireStocke() {
      var s = stockage();
      if (!s) return null;
      var brut;
      try { brut = s.getItem(CLE); } catch (e) { return null; }
      if (!brut) return null;
      var v = null;
      try { v = JSON.parse(brut); } catch (e) { v = null; }
      var lisible = !!v && typeof v.jeton === 'string' && v.jeton !== ''
        && typeof v.expire === 'number' && isFinite(v.expire);
      var t = env.maintenant();
      if (!lisible || v.expire <= t || v.expire > t + DUREE_MS) { effacerStocke(); return null; }
      return v;
    }

    // Range le jeton. Vrai seulement s'il est RELU tel quel : un stockage qui accepte l'écriture
    // sans la garder ne compte pas. Le même jeton revu (lien rouvert) garde sa première échéance :
    // rouvrir le lien ne prolonge rien.
    function ranger(jeton) {
      var s = stockage();
      if (!s) return false;
      var deja = lireStocke();
      var expire = (deja && deja.jeton === jeton) ? deja.expire : env.maintenant() + DUREE_MS;
      try {
        s.setItem(CLE, JSON.stringify({ jeton: jeton, expire: expire }));
        var relu = JSON.parse(s.getItem(CLE));
        return !!relu && relu.jeton === jeton;
      } catch (e) {
        return false;
      }
    }

    function decoder(texte) {
      try { return decodeURIComponent(String(texte).replace(/\+/g, ' ')); } catch (e) { return null; }
    }

    function morceaux() {
      var recherche = String(env.location.search || '').replace(/^\?/, '');
      return recherche === '' ? [] : recherche.split('&');
    }

    function estLeParametre(morceau) {
      return decoder(morceau.split('=')[0]) === PARAMETRE;
    }

    function jetonAdresse() {
      var m = morceaux();
      for (var i = 0; i < m.length; i++) {
        if (estLeParametre(m[i])) {
          var egal = m[i].indexOf('=');
          var valeur = egal >= 0 ? decoder(m[i].slice(egal + 1)) : '';
          return valeur || null;
        }
      }
      return null;
    }

    // Retire le jeton de l'adresse affichée, sans recharger la page ; les autres paramètres et
    // l'ancre restent tels qu'ils étaient écrits.
    function nettoyerAdresse() {
      var m = morceaux();
      var gardes = m.filter(function (x) { return !estLeParametre(x); });
      if (gardes.length === m.length) return false;
      try {
        env.history.replaceState(env.history.state, '',
          env.location.pathname + (gardes.length ? '?' + gardes.join('&') : '') + (env.location.hash || ''));
        return true;
      } catch (e) {
        return false;
      }
    }

    // À appeler au chargement de la page. Rend le jeton à utiliser, ou null (visiteur anonyme).
    // Le jeton de l'adresse (lien du courriel, ancien lien) passe devant celui du stockage.
    function arrivee() {
      var j = jetonAdresse();
      if (j) {
        memoire = j;
        range = ranger(j);
        // Rangé : il sort de l'adresse. PAS rangé : il y reste, sinon un rechargement le perdrait.
        if (range) nettoyerAdresse();
        return j;
      }
      var v = lireStocke();
      memoire = v ? v.jeton : null;
      range = !!v;
      return memoire;
    }

    // Le jeton à utiliser MAINTENANT : relit le stockage, donc voit l'expiration et une
    // déconnexion faite dans un autre onglet.
    function jeton() {
      if (!range) return memoire;
      var v = lireStocke();
      if (!v) { memoire = null; range = false; return null; }
      memoire = v.jeton;
      return memoire;
    }

    // Déconnexion : plus rien dans le stockage, plus rien dans l'adresse, plus rien en mémoire.
    function oublier() {
      effacerStocke();
      nettoyerAdresse();
      memoire = null;
      range = false;
    }

    // Réponse de l'API : 401 = jeton refusé (invalide, expiré, révoqué) → on l'oublie. Vrai si refus.
    function refuse(statut) {
      if (statut !== 401) return false;
      oublier();
      return true;
    }

    function memeOrigine(url) {
      var m = /^([a-z][a-z0-9+.\-]*:)?\/\/([^\/?#]*)/i.exec(String(url));
      if (!m) return /^[\/?#]/.test(String(url)) || !/^[a-z][a-z0-9+.\-]*:/i.test(String(url));
      var protocole = (m[1] || env.location.protocol || '').toLowerCase();
      return protocole === String(env.location.protocol || '').toLowerCase()
        && m[2].toLowerCase() === String(env.location.host || '').toLowerCase();
    }

    // L'adresse d'une page qui doit retrouver le client identifié. Jeton rangé ET même origine :
    // l'adresse est rendue TELLE QUELLE (la page visée lira le stockage). Sinon — stockage
    // indisponible, ou autre origine — le jeton y est ajouté, comme avant la 2.3.0.
    function lien(url) {
      if (!url || !memoire) return url;
      if (range && memeOrigine(url)) return url;
      return url + (String(url).indexOf('?') >= 0 ? '&' : '?') + PARAMETRE + '=' + encodeURIComponent(memoire);
    }

    return {
      arrivee: arrivee, jeton: jeton, oublier: oublier, refuse: refuse, lien: lien,
      range: function () { return range; },
    };
  }

  var identite = creer({
    location: fenetre.location,
    history: fenetre.history,
    stockage: function () { return fenetre.localStorage; },
    maintenant: function () { return Date.now(); },
  });
  identite.creer = creer;
  fenetre.SpaceIdentite = identite;
})(window);
