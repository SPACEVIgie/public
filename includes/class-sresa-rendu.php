<?php
/**
 * Rendu serveur de base — la classe unique qui sait :
 *   (a) produire le bloc de montage d'un shortcode (un <div> seul, DOM historique conservé) ;
 *   (b) lire une route publique de l'API S-RESA côté serveur, avec un cache court et une valeur
 *       périmée gardée en cas d'erreur ;
 *   (c) renvoyer un repli lisible sans JavaScript (<noscript> : texte et lien « Nous contacter »).
 *
 * (b) n'est branchée sur AUCUNE route dans ce lot : rien ne l'appelle au rendu d'une page.
 */

if (!defined('ABSPATH')) {
    exit;
}

class Sresa_Rendu {

    /** Repère de fin du bloc de montage — sert à deballer(), retiré de la page quand elle passe. */
    const FIN_MONTAGE = '<!--/sresa-montage-->';
    /** Durée pendant laquelle une lecture est tenue pour fraîche (secondes). */
    const DUREE_FRAIS = 60;
    /** Durée pendant laquelle la dernière bonne lecture reste servie si l'API ne répond plus. */
    const DUREE_GARDE = 86400;
    /** Délai d'attente d'une lecture serveur (secondes) — elle retient l'affichage de la page. */
    const DELAI_LECTURE = 3;

    /** Les trois blocs de montage : identifiant et classes d'ORIGINE, lus par les scripts. */
    private static function montages() {
        return [
            'tunnel' => [
                'id' => 'space-reservation-app', 'classe' => 'spr-app',
                'attente_classe' => 'spr-loading', 'attente' => 'Chargement du calendrier de réservation…',
            ],
            'mon_espace' => [
                'id' => 'space-mon-espace-app', 'classe' => 'spme-app',
                'attente_classe' => 'spme-loading', 'attente' => 'Chargement…',
            ],
            'disponibilite' => [
                'id' => '', 'classe' => 'spd-app',
                'attente_classe' => 'spd-loading', 'attente' => 'Chargement…',
            ],
        ];
    }

    /**
     * (a) Bloc de montage. $atts : attributs nettoyés par Sresa_Parametres::attributs() (« class »
     * tableau, « id » chaîne). $donnees : attributs data-* propres au shortcode, DÉJÀ échappés par
     * l'appelant (nom => valeur), sortis dans l'ordre donné.
     *
     * Les classes « sresa- » s'AJOUTENT aux classes d'origine. L'identifiant demandé par « id » ne
     * remplace jamais un identifiant d'origine (tunnel.js et mon-espace.js montent par
     * getElementById) : sur ces deux blocs il est porté par data-sresa-id.
     */
    /** (2.7.2) Compte des points de montage du tunnel déjà rendus sur la page. */
    private static $instances_tunnel = 0;

    /**
     * (2.7.2) Deux [space_reservation] sur une même page ne portent jamais le même id : le premier
     * garde l'id historique, les suivants reçoivent un suffixe d'instance (-2, -3…). Le tunnel seul.
     */
    private static function id_instance($type, $id) {
        if ($type !== 'tunnel') {
            return $id;
        }
        self::$instances_tunnel++;
        return self::$instances_tunnel === 1 ? $id : $id . '-' . self::$instances_tunnel;
    }

    public static function bloc_montage($type, array $atts = [], array $donnees = []) {
        $montages = self::montages();
        if (!isset($montages[$type])) {
            return '';
        }
        $m = $montages[$type];
        $classes = [$m['classe'], 'sresa-montage', 'sresa-montage--' . str_replace('_', '-', $type)];
        if (!empty($atts['class']) && is_array($atts['class'])) {
            foreach ($atts['class'] as $classe) {
                if (!in_array($classe, $classes, true)) {
                    $classes[] = $classe;
                }
            }
        }
        $id_demande = isset($atts['id']) ? (string) $atts['id'] : '';
        $html = '<div';
        if ($m['id'] !== '') {
            $html .= ' id="' . esc_attr(self::id_instance($type, $m['id'])) . '"';
        } elseif ($id_demande !== '') {
            $html .= ' id="' . esc_attr($id_demande) . '"';
        }
        $html .= ' class="' . esc_attr(implode(' ', $classes)) . '"';
        foreach ($donnees as $nom => $valeur) {
            $html .= ' data-' . sanitize_key($nom) . '="' . $valeur . '"';
        }
        if ($m['id'] !== '' && $id_demande !== '') {
            $html .= ' data-sresa-id="' . esc_attr($id_demande) . '"';
        }
        $html .= '>'
            . '<div class="' . esc_attr($m['attente_classe']) . '">' . esc_html($m['attente']) . '</div>'
            . self::repli_sans_script()
            . '</div>' . self::FIN_MONTAGE;
        return $html;
    }

    /**
     * (c) Repli sans JavaScript. Un <span> (pas un <p>) : le bloc reste valide même si l'éditeur a
     * laissé le shortcode dans un paragraphe. L'adresse de contact vient du réglage « Lien
     * Nous contacter » (Sresa_Parametres::url_contact(), toujours filtrable par
     * « sresa_url_contact ») ; vide → le texte sort sans lien (jamais un lien mort).
     */
    public static function repli_sans_script() {
        $url = Sresa_Parametres::url_contact();
        $html = '<noscript><span class="sresa-repli">'
            . esc_html('La réservation en ligne a besoin de JavaScript. Activez-le dans votre navigateur ou écrivez-nous.');
        if ($url !== '') {
            $html .= ' <a class="sresa-repli-lien" href="' . esc_url($url) . '">' . esc_html('Nous contacter') . '</a>';
        }
        return $html . '</span></noscript>';
    }

    /**
     * Retire le <p> et les <span> que l'éditeur a posés AUTOUR d'un bloc de montage (un <div> dans
     * un <p> est du HTML invalide, que le navigateur corrige lui-même). Ne touche à un paragraphe
     * que s'il ne contient RIEN d'autre que le bloc. Retire aussi le repère de fin.
     */
    public static function deballer($html) {
        if (!is_string($html) || strpos($html, self::FIN_MONTAGE) === false) {
            return $html;
        }
        $fin = preg_quote(self::FIN_MONTAGE, '~');
        // (?:(?!$fin).)* : jamais au-delà du repère de fin du PREMIER bloc rencontré.
        $bloc = '(<div\b[^>]*\bsresa-montage\b[^>]*>(?:(?!' . $fin . ').)*' . $fin . ')';
        $sorti = $html;
        for ($tour = 0; $tour < 5; $tour++) {
            $avant = $sorti;
            $sorti = preg_replace('~<span\b[^>]*>\s*' . $bloc . '\s*</span>~s', '$1', $sorti);
            if ($sorti === null) {
                return $html;
            }
            if ($sorti === $avant) {
                break;
            }
        }
        $sorti = preg_replace('~<p\b[^>]*>\s*' . $bloc . '\s*</p>~s', '$1', $sorti);
        if ($sorti === null) {
            return $html;
        }
        return str_replace(self::FIN_MONTAGE, '', $sorti);
    }

    /**
     * (b) Lecture serveur d'une route PUBLIQUE de l'API (GET). Rend toujours un tableau :
     *   ['etat' => 'frais' | 'perime' | 'indisponible', 'donnees' => tableau | null]
     *   - frais        : lu à l'instant, ou en cache depuis moins de DUREE_FRAIS ;
     *   - perime       : l'API n'a pas répondu, la dernière bonne lecture est servie ;
     *   - indisponible : l'API n'a pas répondu et rien n'est gardé (jamais confondu avec « vide »).
     * Après un échec, aucune nouvelle tentative avant DUREE_FRAIS : une API en panne ne retient
     * pas chaque affichage de page. La source est remplaçable par le filtre « sresa_rendu_source »
     * (essais) ; l'heure par « sresa_rendu_maintenant ».
     */
    public static function lire_route($chemin, array $parametres = []) {
        $chemin = (string) $chemin;
        if (!preg_match('~^/[A-Za-z0-9/_-]+$~', $chemin) || strpos($chemin, '//') !== false) {
            return ['etat' => 'indisponible', 'donnees' => null];
        }
        $url = untrailingslashit(get_option(SPACE_RESERVATION_OPTION_API_URL, SPACE_RESERVATION_DEFAULT_API_URL)) . $chemin;
        if ($parametres) {
            ksort($parametres);
            $url .= '?' . http_build_query($parametres);
        }
        $cle = 'sresa_r_' . md5($url);
        $maintenant = (int) apply_filters('sresa_rendu_maintenant', time());
        $entree = get_transient($cle);
        if (!is_array($entree)) {
            $entree = ['lu_le' => 0, 'echec_le' => 0, 'donnees' => null];
        }
        $gardee = is_array($entree['donnees']);
        if ($gardee && ($maintenant - (int) $entree['lu_le']) < self::DUREE_FRAIS) {
            return ['etat' => 'frais', 'donnees' => $entree['donnees']];
        }
        if ((int) $entree['echec_le'] > 0 && ($maintenant - (int) $entree['echec_le']) < self::DUREE_FRAIS) {
            return ['etat' => $gardee ? 'perime' : 'indisponible', 'donnees' => $entree['donnees']];
        }

        $donnees = self::interroger($url);
        if (is_array($donnees)) {
            set_transient($cle, ['lu_le' => $maintenant, 'echec_le' => 0, 'donnees' => $donnees], self::DUREE_GARDE);
            return ['etat' => 'frais', 'donnees' => $donnees];
        }
        $entree['echec_le'] = $maintenant;
        // Une valeur gardée vit jusqu'à DUREE_GARDE après sa lecture ; un échec sans valeur n'est
        // retenu que le temps de ne pas réessayer.
        $reste = $gardee ? max(self::DUREE_FRAIS, self::DUREE_GARDE - ($maintenant - (int) $entree['lu_le'])) : self::DUREE_FRAIS;
        set_transient($cle, $entree, $reste);
        return ['etat' => $gardee ? 'perime' : 'indisponible', 'donnees' => $entree['donnees']];
    }

    /** Un appel GET ; rend le tableau décodé, ou null (erreur réseau, code ≠ 200, JSON illisible). */
    /**
     * (2.7.0) La clé d'API des lectures faites PAR LE SERVEUR : la clé propre au serveur
     * (constante de wp-config.php, sinon réglage masqué — Sresa_Tarifs_WP::cle_serveur) ; à défaut,
     * la clé du tunnel. La clé propre au serveur n'est lue QU'ICI : elle ne part dans aucun script.
     */
    public static function cle_serveur() {
        $propre = class_exists('Sresa_Tarifs_WP') ? Sresa_Tarifs_WP::cle_serveur() : '';
        return $propre !== '' ? $propre : (string) get_option(SPACE_RESERVATION_OPTION_API_KEY, '');
    }

    private static function interroger($url) {
        $entetes = [];
        $cle_api = self::cle_serveur();
        if ($cle_api !== '') {
            $entetes['X-Space-Api-Key'] = $cle_api;
        }
        // Fausse source (essais) : un tableau ['code' => int, 'corps' => string], ou autre chose
        // que null pour simuler une panne. null → appel réel.
        $reponse = apply_filters('sresa_rendu_source', null, $url, $entetes);
        if ($reponse === null) {
            $http = wp_remote_get($url, ['timeout' => self::DELAI_LECTURE, 'headers' => $entetes]);
            if (is_wp_error($http)) {
                return null;
            }
            $reponse = ['code' => wp_remote_retrieve_response_code($http), 'corps' => wp_remote_retrieve_body($http)];
        }
        if (!is_array($reponse) || !isset($reponse['code'], $reponse['corps']) || (int) $reponse['code'] !== 200) {
            return null;
        }
        $donnees = json_decode((string) $reponse['corps'], true);
        return is_array($donnees) ? $donnees : null;
    }
}
