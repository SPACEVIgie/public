<?php
/**
 * Tarifs et Pass sur les pages du site — L'AFFICHAGE des valeurs synchronisées depuis Vigie.
 *
 * Shortcodes rendus côté serveur, sans script ni feuille de style :
 *   [sresa_option champ="sresa_tarifs_…" format="brut|prix"]   UNE valeur, seule ;
 *
 * Ils LISENT, au rendu de la page, les options « options_sresa_tarifs_… » et « options_sresa_pass_… »
 * que le geste « Appliquer » de la synchronisation a écrites (Sresa_Tarifs). Ils n'écrivent rien,
 * n'appellent ni l'API ni ACF (le réglage « ACF Shortcode » peut rester éteint), ne calculent aucun
 * prix : un TTC absent n'est pas déduit du HT. Une valeur vide ou absente est OMISE — pas de ligne
 * vide, pas de balise vide ; s'il ne reste rien, le shortcode rend la CHAÎNE VIDE.
 *
 * LISTE BLANCHE : seuls les champs que Sresa_Tarifs a le droit d'écrire sont lisibles
 * (Sresa_Tarifs::est_champ — « sresa_tarifs_… » et « sresa_pass_… »). Aucune autre option du site.
 *
 * Les tailles et les Pass se parcourent par les listes « sresa_tarifs_tailles » et
 * « sresa_pass_liste » : un élément ajouté, retiré ou renommé dans Vigie change le rendu à la
 * synchronisation suivante, sans toucher à la page. Un attribut qui NOMME un élément (taille,
 * nom, ordre) suit le nom court tiré du nom de Vigie : après un renommage, ce nom n'existe plus.
 *
 * Attributs « class » et « id » : ceux du bloc HTML, nettoyés par Sresa_Parametres.
 */

if (!defined('ABSPATH')) {
    exit;
}

class Sresa_Blocs {

    public static function brancher() {
        add_shortcode('sresa_option', [__CLASS__, 'shortcode_option']);
    }

    /** LA liste blanche : les seuls champs lisibles sont ceux que la synchronisation peut écrire. */
    public static function lisible($champ) {
        return Sresa_Tarifs::est_champ($champ);
    }

    /** La valeur enregistrée d'un champ lisible, blancs de bord retirés ; '' pour tout le reste. */
    public static function lire($champ) {
        if (!self::lisible($champ)) {
            return '';
        }
        $depot = new Sresa_Tarifs_Depot_WP();
        $valeur = $depot->lire($champ);
        return $valeur === null ? '' : trim($valeur);
    }

    /**
     * Un nombre enregistré (« 180 », « 78.75 », « 180.00 ») écrit à la française : [texte, partie
     * entière]. Virgule décimale, deux décimales seulement si le nombre n'est pas entier, espace
     * insécable pour les milliers. null si la valeur n'est pas un nombre : rien n'est deviné.
     */
    private static function nombre($brut) {
        $lu = Sresa_Valeur::lire($brut);
        return $lu === null ? null : Sresa_Valeur::nombre($lu[0], $lu[1], 'auto');
    }

    /** Le format « prix » : « 78,75 », « 180 », « 1 250 » — sans symbole ; '' si ce n'est pas un nombre. */
    public static function prix($brut) {
        $nombre = self::nombre($brut);
        return $nombre === null ? '' : $nombre[0];
    }

    /** L'ouverture d'un bloc : l'« id » s'il y en a un, les classes du bloc puis celles de l'attribut « class ». */
    private static function ouverture($balise, array $classes, array $atts) {
        foreach ($atts['class'] as $classe) {
            if (!in_array($classe, $classes, true)) {
                $classes[] = $classe;
            }
        }
        return '<' . $balise . ($atts['id'] !== '' ? ' id="' . esc_attr($atts['id']) . '"' : '')
            . ' class="' . esc_attr(implode(' ', $classes)) . '">';
    }

    // ---------- [sresa_option] ----------

    /**
     * [sresa_option champ="sresa_tarifs_…" format="brut|prix" class="…" id="…"] — un <span> seul,
     * ou la CHAÎNE VIDE : champ hors liste blanche, valeur vide ou absente, ou (format « prix »)
     * valeur qui n'est pas un nombre. Tout autre format que « prix » vaut « brut ».
     */
    public static function shortcode_option($atts = []) {
        $atts = Sresa_Parametres::attributs($atts, ['champ' => '', 'format' => 'brut'], 'sresa_option');
        $valeur = self::lire($atts['champ']);
        $format = (is_string($atts['format']) && strtolower(trim($atts['format'])) === 'prix') ? 'prix' : 'brut';
        if ($format === 'prix') {
            $valeur = self::prix($valeur);
        }
        if ($valeur === '') {
            return '';
        }
        return self::ouverture('span', ['sresa-option', 'sresa-option--' . $format], $atts) . esc_html($valeur) . '</span>';
    }
}
