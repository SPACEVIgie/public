<?php
/**
 * État de disponibilité sur les fiches (lot C1b) — L'AFFICHAGE.
 *
 * Deux shortcodes, rendus côté serveur, sans script :
 *   [space_etat_disponibilite]   l'état de la fiche : « Disponible », « Bientôt disponible », ou RIEN ;
 *   [space_lien_disponibles]     le lien « Voir les bureaux disponibles » vers la page réglée.
 *
 * Ils LISENT le champ « sresa_disponibilite » de la fiche (métadonnée écrite par la synchronisation
 * Vigie → fiches, Sresa_Synchro). Ils n'appellent pas l'API, ne calculent rien, ne déduisent rien :
 * la valeur est celle que Vigie a servie à la dernière synchronisation appliquée.
 *
 * Ni date, ni prix, ni bouton, ni « Nous contacter » : c'est le travail du modèle de la fiche.
 * Attribut « id » : ICI c'est l'identifiant de la FICHE à lire (un nombre), pas un identifiant HTML
 * comme sur les trois shortcodes de montage. Sans lui : la fiche en cours d'affichage.
 */

if (!defined('ABSPATH')) {
    exit;
}

class Sresa_Disponibilite {

    /** Le champ lu : celui que la table de correspondance de Sresa_Synchro remplit. */
    const CHAMP = 'sresa_disponibilite';
    /** La valeur « libre » — la seule qui masque le lien quand="non-libre". */
    const LIBRE = 'libre';

    public static function brancher() {
        add_shortcode('space_etat_disponibilite', [__CLASS__, 'shortcode_etat']);
        add_shortcode('space_lien_disponibles', [__CLASS__, 'shortcode_lien']);
    }

    /**
     * Les trois textes affichés. Le filtre « sresa_textes_disponibilite » permet au site de les
     * reformuler ; un texte absent, vide ou qui n'est pas une chaîne garde sa valeur d'origine.
     * Aucune clé ne peut être ajoutée : seuls « libre » et « bientot » ont un libellé d'état.
     */
    public static function textes() {
        $origine = [
            'libre' => 'Disponible',
            'bientot' => 'Bientôt disponible',
            'lien' => 'Voir les bureaux disponibles',
        ];
        $filtres = apply_filters('sresa_textes_disponibilite', $origine);
        $textes = $origine;
        if (is_array($filtres)) {
            foreach ($origine as $cle => $texte) {
                if (isset($filtres[$cle]) && is_string($filtres[$cle]) && trim($filtres[$cle]) !== '') {
                    $textes[$cle] = $filtres[$cle];
                }
            }
        }
        return $textes;
    }

    /** Le libellé d'une valeur du champ : « libre » ou « bientot » exactement ; tout le reste → ''. */
    public static function libelle($valeur) {
        if ($valeur !== 'libre' && $valeur !== 'bientot') {
            return '';
        }
        $textes = self::textes();
        return $textes[$valeur];
    }

    /**
     * L'état, en HTML : un <span> seul, ou la CHAÎNE VIDE (aucune balise) quand il n'y a rien à dire
     * — valeur vide, absente, inconnue, mal écrite. $classes : classes déjà nettoyées, ajoutées.
     */
    public static function rendu_etat($valeur, array $classes = []) {
        $libelle = self::libelle($valeur);
        if ($libelle === '') {
            return '';
        }
        $toutes = array_merge(['sresa-etat', 'sresa-etat--' . $valeur], $classes);
        return '<span class="' . esc_attr(implode(' ', $toutes)) . '">' . esc_html($libelle) . '</span>';
    }

    /**
     * Le lien « Voir les bureaux disponibles ». $url : l'adresse déjà lue par Sresa_Parametres
     * ('' = réglage vide → RIEN). $quand : « toujours », ou tout le reste = « non-libre » (le lien
     * ne sort que si la disponibilité de la fiche n'est pas « libre » — vide et inconnue comprises).
     */
    public static function rendu_lien($valeur, $url, $quand = 'non-libre', array $classes = []) {
        if (!is_string($url) || $url === '') {
            return '';
        }
        $toujours = is_string($quand) && strtolower(trim($quand)) === 'toujours';
        if (!$toujours && $valeur === self::LIBRE) {
            return '';
        }
        $href = esc_url($url);
        if ($href === '') {
            return '';
        }
        $textes = self::textes();
        $toutes = array_merge(['sresa-lien-disponibles'], $classes);
        return '<a class="' . esc_attr(implode(' ', $toutes)) . '" href="' . $href . '">' . esc_html($textes['lien']) . '</a>';
    }

    /**
     * La fiche à lire. Attribut « id » vide → la fiche en cours d'affichage ; un nombre entier
     * positif → cette fiche ; autre chose → 0 (aucune fiche : rien n'est deviné).
     */
    public static function id_fiche($attribut) {
        $brut = is_scalar($attribut) ? trim((string) $attribut) : '';
        if ($brut !== '') {
            return preg_match('/^[1-9][0-9]{0,9}$/', $brut) ? (int) $brut : 0;
        }
        $id = function_exists('get_the_ID') ? (int) get_the_ID() : 0;
        if ($id < 1 && function_exists('get_queried_object_id')) {
            $id = (int) get_queried_object_id();
        }
        return $id > 0 ? $id : 0;
    }

    /** La valeur enregistrée sur la fiche, telle quelle ; '' si absente, ou si ce n'est pas un texte. */
    public static function valeur_fiche($id) {
        $id = (int) $id;
        if ($id < 1) {
            return '';
        }
        $valeur = get_post_meta($id, self::CHAMP, true);
        return is_string($valeur) ? $valeur : '';
    }

    /** La feuille de style, mise en file au premier rendu NON VIDE seulement, une fois par page. */
    private static function charger_style() {
        static $fait = false;
        if ($fait) {
            return;
        }
        $fait = true;
        wp_enqueue_style(
            'sresa-etat',
            plugins_url('assets/etat.css', dirname(__DIR__) . '/s-pace-reservation.php'),
            [],
            SPACE_RESERVATION_VERSION
        );
    }

    private static function attributs($atts, array $defauts, $shortcode) {
        $lus = shortcode_atts(array_merge($defauts, ['id' => '', 'class' => '']), is_array($atts) ? $atts : [], $shortcode);
        $lus['class'] = Sresa_Parametres::nettoyer_classes($lus['class']);
        return $lus;
    }

    /** [space_etat_disponibilite id="123" class="…"] */
    public static function shortcode_etat($atts = []) {
        $atts = self::attributs($atts, [], 'space_etat_disponibilite');
        $html = self::rendu_etat(self::valeur_fiche(self::id_fiche($atts['id'])), $atts['class']);
        if ($html !== '') {
            self::charger_style();
        }
        return $html;
    }

    /** [space_lien_disponibles quand="non-libre|toujours" id="123" class="…"] */
    public static function shortcode_lien($atts = []) {
        $atts = self::attributs($atts, ['quand' => 'non-libre'], 'space_lien_disponibles');
        $html = self::rendu_lien(
            self::valeur_fiche(self::id_fiche($atts['id'])),
            Sresa_Parametres::url_bureaux_disponibles(),
            $atts['quand'],
            $atts['class']
        );
        if ($html !== '') {
            self::charger_style();
        }
        return $html;
    }
}
