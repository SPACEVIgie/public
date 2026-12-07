<?php
/**
 * Nombres des fiches au format français (lot C1e) — L'AFFICHAGE PUBLIC, sans shortcode.
 *
 * Les modules du site (contenu dynamique « champ personnalisé ») lisent les champs « sresa_… » de
 * la fiche tels qu'ils sont enregistrés : « 12.5 », avec un point. Ce fichier pose un filtre de
 * LECTURE qui rend, sur une page publique seulement, le même nombre écrit à la française :
 * « 12,50 », « 1 250,50 » (espace insécable), « 20 ». Sans unité : le « € HT » reste écrit dans les
 * modules. La valeur ENREGISTRÉE n'est jamais touchée — ce fichier n'écrit rien, nulle part.
 *
 * Le format est celui de [space_valeur], fait par Sresa_Valeur (appelée, pas recopiée), sur la
 * même liste FERMÉE de champs numériques (Sresa_Valeur::champs()). Tout le reste — autre champ,
 * valeur vide, absente ou illisible — est rendu tel quel.
 *
 * Deux entrées, une seule règle :
 *   - « get_post_metadata » : la lecture simple d'une métadonnée, get_post_meta($id, $cle, true) ;
 *   - « acf/format_value/name=… » : la valeur rendue par get_field() d'ACF, qui lit la métadonnée
 *     en lecture MULTIPLE (laissée telle quelle ici) puis la met en forme par ce filtre-là.
 *
 * Une seule garde : contexte_public(). Les lectures du plugin lui-même passent par brut().
 */

if (!defined('ABSPATH')) {
    exit;
}

class Sresa_Affichage {

    /** Le réglage « Afficher les nombres au format français » : « 1 » ou « 0 » ; jamais enregistré → activé. */
    const OPTION = 'space_reservation_format_francais';

    /** Plus grand que zéro pendant une lecture brute : le filtre laisse alors tout passer. */
    private static $brutes = 0;

    public static function brancher() {
        add_filter('get_post_metadata', [__CLASS__, 'filtrer_meta'], 10, 4);
        foreach (array_keys(Sresa_Valeur::champs()) as $champ) {
            add_filter('acf/format_value/name=' . $champ, [__CLASS__, 'filtrer_acf'], 20, 3);
        }
    }

    /** Le réglage : activé tant qu'il n'a pas été enregistré décoché. */
    public static function actif() {
        $valeur = get_option(self::OPTION, '1');
        return !($valeur === '0' || $valeur === 0 || $valeur === false || $valeur === '');
    }

    /** Enregistrement du réglage : « 1 » (coché) ou « 0 » — rien d'autre. */
    public static function nettoyer_reglage($valeur) {
        return ($valeur === '1' || $valeur === 1 || $valeur === true || $valeur === 'on') ? '1' : '0';
    }

    /**
     * Les faits du contexte, relevés à chaque lecture (rien n'est mémorisé). AUCUN ne dépend du
     * visiteur : ni connexion, ni rôle, ni cookie — une page mise en cache est la même pour tous.
     */
    public static function faits() {
        return [
            // Écrans de l'administration, réglages et rapprochement du plugin, admin-ajax.php, admin-post.php.
            'admin' => (bool) is_admin(),
            'ajax' => function_exists('wp_doing_ajax') ? (bool) wp_doing_ajax() : (defined('DOING_AJAX') && DOING_AJAX),
            // Tâche planifiée (la détection quotidienne de la synchronisation).
            'cron' => function_exists('wp_doing_cron') ? (bool) wp_doing_cron() : (defined('DOING_CRON') && DOING_CRON),
            'rest' => defined('REST_REQUEST') && REST_REQUEST,
            'cli' => defined('WP_CLI') && WP_CLI,
            'xmlrpc' => defined('XMLRPC_REQUEST') && XMLRPC_REQUEST,
            // Le Visual Builder de Divi s'ouvre sur l'adresse publique de la page (« ?et_fb=1 »).
            'constructeur' => isset($_GET['et_fb']), // phpcs:ignore WordPress.Security.NonceVerification
            // WordPress a choisi le modèle de la page : son rendu a commencé. REST, WP-CLI, XML-RPC,
            // les tâches planifiées et l'administration n'y arrivent jamais.
            'rendu' => did_action('template_redirect') > 0,
        ];
    }

    /** La décision, pure : le rendu d'une page a commencé ET aucun contexte exclu. Dans le doute, non. */
    public static function est_public(array $faits) {
        foreach (['admin', 'ajax', 'cron', 'rest', 'cli', 'xmlrpc', 'constructeur'] as $exclu) {
            if (!isset($faits[$exclu]) || $faits[$exclu] !== false) {
                return false;
            }
        }
        return isset($faits['rendu']) && $faits['rendu'] === true;
    }

    /** LA garde : vrai seulement pendant le rendu d'une page publique. */
    public static function contexte_public() {
        return self::est_public(self::faits());
    }

    /**
     * La valeur ENREGISTRÉE d'un champ, quel que soit le contexte : la lecture des shortcodes et
     * de la synchronisation, qui ne doivent jamais recevoir une valeur déjà mise en forme.
     */
    public static function brut($id, $champ) {
        self::$brutes++;
        try {
            return get_post_meta($id, $champ, true);
        } finally {
            self::$brutes--;
        }
    }

    /**
     * Le nombre au format français, sans unité ; null quand il n'y a rien à changer : champ hors
     * liste, valeur qui n'est pas l'écriture de la synchronisation (vide, texte, virgule, signe,
     * blanc, exposant — donc aussi une valeur DÉJÀ mise en forme), ou nombre qui s'écrit pareil.
     */
    public static function texte($champ, $brut) {
        $texte = Sresa_Valeur::texte($champ, $brut, 'auto', '');
        return ($texte === '' || $texte === $brut) ? null : $texte;
    }

    /** Vrai si ce champ, dans ce contexte, doit être mis en forme. */
    private static function a_mettre_en_forme($champ) {
        return is_string($champ) && Sresa_Valeur::genre($champ) !== '' && self::actif() && self::contexte_public();
    }

    /**
     * Filtre « get_post_metadata ». null = WordPress lit comme d'habitude. Ne répond que pour la
     * lecture SIMPLE d'un champ de la liste : une lecture multiple, sans clé, ou à laquelle un
     * autre filtre a déjà répondu, est laissée telle quelle.
     */
    public static function filtrer_meta($valeur, $id = 0, $cle = '', $seule = false) {
        if (self::$brutes > 0 || $valeur !== null || !$seule || !self::a_mettre_en_forme($cle)) {
            return $valeur;
        }
        $texte = self::texte($cle, self::brut($id, $cle));
        // Un tableau d'UN élément : WordPress en rend le premier pour une lecture simple.
        return $texte === null ? $valeur : [$texte];
    }

    /** Filtre « acf/format_value/name=… » : la valeur d'un champ de FICHE rendue par get_field(). */
    public static function filtrer_acf($valeur, $post_id = 0, $field = null) {
        $champ = (is_array($field) && isset($field['name'])) ? $field['name'] : '';
        if (!is_string($valeur) || !is_numeric($post_id) || !self::a_mettre_en_forme($champ)) {
            return $valeur;
        }
        $texte = self::texte($champ, $valeur);
        return $texte === null ? $valeur : $texte;
    }
}
