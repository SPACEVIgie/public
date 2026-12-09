<?php
/**
 * Paramètres communs du plugin — LE point unique qui lit et nettoie :
 *   - les attributs de shortcode (dont « class » et « id », acceptés sur les trois shortcodes) ;
 *   - les paramètres d'adresse du préremplissage (spr_espace, spr_type, spr_date, spr_unite,
 *     spr_creneau, spr_heure_debut, spr_heure_fin, spr_capacite) ;
 *   - les trois adresses de pages du site réglées dans Réglages → S-PACE Réservation :
 *     url_contact(), url_reserver(), url_mon_espace(). Une adresse relative (« /reserver/ ») est
 *     enregistrée telle que saisie et complétée par l'adresse du site (home_url) à la lecture ;
 *   - (C1b) une quatrième, sur le même modèle : url_bureaux_disponibles().
 *
 * Le tunnel (assets/tunnel.js) lit TOUJOURS ces paramètres d'adresse lui-même, comme avant : cette
 * classe ne les réécrit pas, ne les retire pas de l'adresse et n'en sort RIEN dans la page. Elle
 * donne au rendu serveur (lots suivants) la même lecture, nettoyée, sans la recopier ailleurs.
 */

if (!defined('ABSPATH')) {
    exit;
}

class Sresa_Parametres {

    /** Les paramètres d'adresse reconnus — la même liste que assets/tunnel.js (init). */
    const CLES_ADRESSE = [
        'spr_espace', 'spr_type', 'spr_date', 'spr_unite', 'spr_creneau',
        'spr_heure_debut', 'spr_heure_fin', 'spr_capacite',
    ];

    /**
     * Attributs d'un shortcode : ceux qu'il déclare ($defauts) + « class » et « id », nettoyés.
     * Les autres valeurs sont rendues telles que shortcode_atts les donne : leur échappement reste
     * à la charge de la sortie (esc_attr / esc_url), comme avant.
     */
    public static function attributs($atts, array $defauts, $shortcode) {
        $defauts = array_merge($defauts, ['class' => '', 'id' => '']);
        $lus = shortcode_atts($defauts, is_array($atts) ? $atts : [], $shortcode);
        $lus['class'] = self::nettoyer_classes($lus['class']);
        $lus['id'] = self::nettoyer_id($lus['id']);
        return $lus;
    }

    /** Liste de classes CSS nettoyées (tableau, sans doublon, sans classe vide). */
    public static function nettoyer_classes($valeur) {
        $classes = [];
        foreach (preg_split('/\s+/', trim((string) $valeur)) as $classe) {
            $classe = sanitize_html_class($classe);
            if ($classe !== '' && !in_array($classe, $classes, true)) {
                $classes[] = $classe;
            }
        }
        return $classes;
    }

    /** Identifiant HTML nettoyé : commence par une lettre, puis lettres, chiffres, « - » et « _ ». */
    public static function nettoyer_id($valeur) {
        $id = preg_replace('/[^A-Za-z0-9_-]/', '', trim((string) $valeur));
        if ($id === null || !preg_match('/^[A-Za-z]/', $id)) {
            return '';
        }
        return substr($id, 0, 64);
    }

    /**
     * Paramètres d'adresse du préremplissage, nettoyés. Une valeur absente ou mal formée vaut null
     * (jamais une valeur devinée). $source : tableau à lire à la place de $_GET (essais).
     */
    public static function adresse($source = null) {
        if ($source === null) {
            $source = function_exists('wp_unslash') ? wp_unslash($_GET) : $_GET; // phpcs:ignore WordPress.Security.NonceVerification
        }
        $lus = [];
        foreach (self::CLES_ADRESSE as $cle) {
            $brut = (isset($source[$cle]) && is_scalar($source[$cle])) ? trim((string) $source[$cle]) : '';
            $lus[$cle] = self::nettoyer_adresse($cle, $brut);
        }
        return $lus;
    }

    private static function nettoyer_adresse($cle, $brut) {
        if ($brut === '') {
            return null;
        }
        switch ($cle) {
            case 'spr_espace':
                return preg_match('/^[A-Za-z0-9_-]{1,20}$/', $brut) ? $brut : null;
            case 'spr_type':
                // (C3) Les deux types du tunnel ; « salle » (le nom public du catalogue) vaut
                // « salle_reunion ». Toute autre valeur : null, comme dans assets/tunnel.js.
                if ($brut === 'salle') {
                    return 'salle_reunion';
                }
                return in_array($brut, ['bureau', 'salle_reunion'], true) ? $brut : null;
            case 'spr_date':
                if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $brut, $m)) {
                    return null;
                }
                return checkdate((int) $m[2], (int) $m[3], (int) $m[1]) ? $brut : null;
            case 'spr_unite':
                // Les unités sont celles que le serveur accepte : la forme est contrôlée, la liste
                // n'est pas recopiée ici (elle changerait sans ce fichier).
                return preg_match('/^[a-z_]{1,20}$/', $brut) ? $brut : null;
            case 'spr_creneau':
                return in_array($brut, ['matin', 'apres_midi'], true) ? $brut : null;
            case 'spr_heure_debut':
            case 'spr_heure_fin':
                return preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $brut) ? $brut : null;
            case 'spr_capacite':
                if (!preg_match('/^\d{1,4}$/', $brut) || (int) $brut < 1) {
                    return null;
                }
                return (int) $brut;
        }
        return null;
    }

    /**
     * Adresse d'une PAGE du site, telle que saisie aux réglages ou dans un attribut : complète
     * (http ou https) ou relative au site (commence par une seule « / »). Rend l'adresse nettoyée,
     * '' si rien n'est saisi, null si la saisie n'est pas une adresse acceptable (autre protocole,
     * « //hôte », texte sans barre initiale, espace ou barre inverse) — jamais une adresse devinée.
     */
    public static function nettoyer_url_page($valeur) {
        if ($valeur === null || $valeur === false) {
            return '';
        }
        if (!is_scalar($valeur)) {
            return null;
        }
        $brut = trim((string) $valeur);
        if ($brut === '') {
            return '';
        }
        if (preg_match('/[\s\\\\<>"\'`]|[\x00-\x1F\x7F]/', $brut)) {
            return null;
        }
        if (preg_match('~^https?://[^/]~i', $brut)) {
            $url = esc_url_raw($brut, ['http', 'https']);
            return ($url !== '' && preg_match('~^https?://~i', $url)) ? $url : null;
        }
        if ($brut[0] === '/' && substr($brut, 0, 2) !== '//') {
            $url = esc_url_raw($brut);
            return ($url !== '' && $url[0] === '/' && substr($url, 0, 2) !== '//') ? $url : null;
        }
        return null;
    }

    /** Une adresse de page lue dans une option ; '' si absente, vide ou mal formée. */
    private static function option_url_page($option, $defaut = '') {
        $url = self::nettoyer_url_page(get_option($option, $defaut));
        return $url === null ? '' : $url;
    }

    /**
     * Sortie d'une adresse NETTOYÉE : relative (commence par « / ») → complétée par l'adresse du
     * site (home_url — un site installé dans un sous-dossier garde donc ses liens chez lui) ;
     * complète (http ou https) → telle quelle ; vide ou refusée → ''.
     */
    private static function sortie_url_page($url) {
        if ($url === null || $url === '') {
            return '';
        }
        return $url[0] === '/' ? home_url($url) : $url;
    }

    /**
     * Adresse de la page de contact (lien « Nous contacter »). Réglage jamais enregistré → la
     * valeur par défaut ; enregistré vide → '' (pas de lien). Le filtre « sresa_url_contact »
     * garde le dernier mot : il reçoit l'adresse telle qu'enregistrée, ce qu'il rend est nettoyé
     * de la même façon, puis une adresse relative est complétée par l'adresse du site.
     */
    public static function url_contact() {
        $url = self::option_url_page(SPACE_RESERVATION_OPTION_CONTACT_URL, SPACE_RESERVATION_DEFAULT_CONTACT_URL);
        $url = self::nettoyer_url_page(apply_filters('sresa_url_contact', $url));
        return self::sortie_url_page($url);
    }

    /**
     * Adresse de la page Réserver (celle qui porte [space_reservation]). $attribut : l'attribut
     * « tunnel » d'un shortcode, prioritaire s'il est renseigné et bien formé ; sinon le réglage
     * « URL de la page de réservation » ; sinon '' (pas de bouton — aucune destination devinée).
     * Relative → complétée par l'adresse du site, attribut comme réglage.
     */
    public static function url_reserver($attribut = '') {
        $url = self::nettoyer_url_page($attribut);
        if ($url !== null && $url !== '') {
            return self::sortie_url_page($url);
        }
        return self::sortie_url_page(self::option_url_page(SPACE_RESERVATION_OPTION_RESERVATION_URL));
    }

    /**
     * Adresse de la page Mon espace (celle qui porte [space_mon_espace]) : le réglage « URL de
     * l'espace client » ; '' s'il n'est pas renseigné (relative → complétée par l'adresse du
     * site). Le repli du tunnel sur l'espace client historique reste à la charge de son appelant
     * (space_reservation_enqueue_assets).
     */
    public static function url_mon_espace() {
        return self::sortie_url_page(self::option_url_page(SPACE_RESERVATION_OPTION_ESPACE_CLIENT_URL));
    }

    /**
     * (C1b) Adresse de la page « Voir les bureaux disponibles » : le réglage du même nom ; '' s'il
     * n'est pas renseigné (pas de lien — aucune destination devinée). Relative → complétée par
     * l'adresse du site à la lecture, comme les trois autres.
     */
    public static function url_bureaux_disponibles() {
        return self::sortie_url_page(self::option_url_page(SPACE_RESERVATION_OPTION_DISPONIBLES_URL));
    }
}
