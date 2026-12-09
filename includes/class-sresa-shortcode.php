<?php
/**
 * (C3) Shortcode UNIQUE [sresa affichage="…"] — premier affichage : la barre de réservation de la
 * page d'accueil, [sresa affichage="barre"].
 *
 * Paramètres : « affichage » (obligatoire), « type », « espace », « cta », « duree », « cible »,
 * plus « class » et « id » comme sur les autres shortcodes.
 *   - type   : le type d'espace présélectionné, « bureau » ou « salle » (« salle_reunion » accepté).
 *              Absent ou inconnu → salle de réunion (le défaut du tunnel).
 *   - duree  : la durée présélectionnée, « journee », « demi_journee » ou « heure » — les trois unités
 *              du tunnel, aucune autre. Absente ou inconnue → journée (le défaut du tunnel).
 *   - cta    : le texte du bouton. Absent ou vide → « Voir les disponibilités ».
 *   - cible  : l'adresse de la page Réserver (celle qui porte [space_reservation]). Absente ou mal
 *              formée → le réglage « URL de la page de réservation ». Ni l'un ni l'autre → la barre
 *              ne sort pas (aucune destination devinée) ; un rédacteur connecté voit pourquoi.
 *   - espace : lu et nettoyé, SANS EFFET sur la barre — la barre n'a pas de code d'espace, c'est son
 *              type qui compte. Il servira aux affichages suivants.
 *
 * La barre ne porte AUCUN prix et n'appelle pas l'API au rendu de la page : ce fichier pose un bloc
 * de montage et un lien de repli ; le formulaire est construit par assets/barre.js, qui ouvre la
 * page Réserver avec spr_type, spr_date, spr_unite (et spr_creneau ou spr_heure_debut /
 * spr_heure_fin) et spr_capacite dans l'adresse — le tunnel les lit et lance la recherche.
 */

if (!defined('ABSPATH')) {
    exit;
}

class Sresa_Shortcode {

    const CTA_DEFAUT = 'Voir les disponibilités';
    const CTA_LONGUEUR_MAX = 60;

    public static function brancher() {
        add_shortcode('sresa', [__CLASS__, 'shortcode']);
    }

    /** Les affichages connus. Un seul dans ce lot. */
    public static function affichages() {
        return ['barre'];
    }

    public static function shortcode($atts = []) {
        $atts = Sresa_Parametres::attributs($atts, [
            'affichage' => '', 'type' => '', 'espace' => '', 'cta' => '', 'duree' => '', 'cible' => '',
        ], 'sresa');
        $affichage = is_scalar($atts['affichage']) ? strtolower(trim((string) $atts['affichage'])) : '';
        if ($affichage === 'barre') {
            return self::barre($atts);
        }
        if ($affichage === '') {
            return self::avis_redacteur('[sresa] : l\'attribut « affichage » est obligatoire (ex. [sresa affichage="barre"]).');
        }
        return self::avis_redacteur('[sresa] : affichage inconnu. Affichage disponible : « barre ».');
    }

    /** Type d'espace d'un attribut : « bureau » ou « salle_reunion » ; inconnu ou absent → le défaut du tunnel. */
    public static function nettoyer_type($valeur) {
        $v = is_scalar($valeur) ? str_replace('-', '_', strtolower(trim((string) $valeur))) : '';
        if ($v === 'bureau') {
            return 'bureau';
        }
        return 'salle_reunion';
    }

    /** Durée d'un attribut : l'une des trois unités du tunnel ; inconnue ou absente → journée. */
    public static function nettoyer_duree($valeur) {
        $v = is_scalar($valeur) ? str_replace('-', '_', strtolower(trim((string) $valeur))) : '';
        return in_array($v, ['journee', 'demi_journee', 'heure'], true) ? $v : 'journee';
    }

    /** Texte du bouton : du texte seul, une ligne, 60 caractères au plus ; vide → le texte par défaut. */
    public static function nettoyer_cta($valeur) {
        $v = is_scalar($valeur) ? (string) $valeur : '';
        $v = preg_replace('/<[^>]*>/', '', $v);
        $v = $v === null ? '' : trim(preg_replace('/[\s\x00-\x1F\x7F]+/', ' ', $v));
        if ($v === '') {
            return self::CTA_DEFAUT;
        }
        // Coupe par CARACTÈRES sans dépendre de l'extension mbstring (une coupe par octets pourrait
        // trancher une lettre accentuée). Texte qui n'est pas de l'UTF-8 valide → le texte par défaut.
        if (!preg_match('/^.{0,' . self::CTA_LONGUEUR_MAX . '}/us', $v, $m)) {
            return self::CTA_DEFAUT;
        }
        return $m[0];
    }

    /** Script, style et configuration de la barre : au rendu seulement, une fois par page. */
    private static function mettre_en_file() {
        static $fait = false;
        if ($fait) {
            return;
        }
        $fait = true;
        $principal = dirname(__DIR__) . '/s-pace-reservation.php';
        wp_enqueue_style('sresa-barre', plugins_url('assets/barre.css', $principal), [], SPACE_RESERVATION_VERSION);
        wp_enqueue_script('sresa-barre', plugins_url('assets/barre.js', $principal), [], SPACE_RESERVATION_VERSION, true);
        wp_localize_script('sresa-barre', 'SresaBarreConfig', space_reservation_config_commune());
    }

    private static function barre(array $atts) {
        $cible = Sresa_Parametres::url_reserver($atts['cible']);
        if ($cible === '') {
            return self::avis_redacteur('[sresa affichage="barre"] : aucune page Réserver n\'est connue. Renseignez l\'attribut « cible » ou le réglage « URL de la page de réservation ».');
        }
        self::mettre_en_file();
        $cta = self::nettoyer_cta($atts['cta']);
        $classes = ['sresa-barre', 'sresa-montage', 'sresa-montage--barre'];
        foreach ($atts['class'] as $classe) {
            if (!in_array($classe, $classes, true)) {
                $classes[] = $classe;
            }
        }
        $html = '<div';
        if ($atts['id'] !== '') {
            $html .= ' id="' . esc_attr($atts['id']) . '"';
        }
        $html .= ' class="' . esc_attr(implode(' ', $classes)) . '"'
            . ' data-type="' . esc_attr(self::nettoyer_type($atts['type'])) . '"'
            . ' data-duree="' . esc_attr(self::nettoyer_duree($atts['duree'])) . '"'
            . ' data-cta="' . esc_attr($cta) . '"'
            . ' data-cible="' . esc_url($cible) . '">'
            // Tant que le script n'a pas tourné (ou s'il ne tourne jamais) : un lien qui marche, vers
            // la page Réserver — jamais un « Chargement… » sans fin.
            . '<a class="sresa-barre__repli" href="' . esc_url($cible) . '">' . esc_html($cta) . '</a>'
            . Sresa_Rendu::repli_sans_script()
            . '</div>' . Sresa_Rendu::FIN_MONTAGE;
        return $html;
    }

    /**
     * Un shortcode mal posé ne montre rien au visiteur ; la personne qui peut modifier la page voit
     * pourquoi. Aucun script ni style n'est chargé.
     */
    private static function avis_redacteur($message) {
        if (function_exists('current_user_can') && current_user_can('edit_posts')) {
            return '<div class="sresa-erreur-config">' . esc_html($message) . '</div>';
        }
        return '';
    }
}
