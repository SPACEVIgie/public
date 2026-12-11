<?php
/**
 * Pages d'options « Tarifs S-PACE » et « Pass Bureau » (2.7.0) — LE BRANCHEMENT sur WordPress et ACF.
 *
 * Tout ce qui décide vit dans Sresa_Tarifs (logique pure). Ici : lire les trois routes CÔTÉ
 * SERVEUR (Sresa_Rendu::lire_route), ranger UN champ d'option, tenir le registre des champs,
 * déclarer les deux pages d'options et leurs groupes de champs, le groupe « Éditorial » des
 * fiches, et la clé d'API propre au serveur.
 *
 * RANGEMENT : chaque champ est une option WordPress « options_<champ> », avec sa référence
 * « _options_<champ> » — la convention d'ACF pour une page d'options : get_field('<champ>',
 * 'option') le lit. La synchronisation fonctionne sans ACF Pro (elle n'écrit que des options) ;
 * ACF Pro ne sert qu'à MONTRER les deux pages dans le menu. Sans lui, les valeurs se lisent aux
 * onglets « Tarifs S-PACE » et « Pass Bureau » de Réglages → S-PACE Synchronisation Vigie.
 *
 * LA CLÉ D'API DU SERVEUR : la constante SPACE_RESERVATION_SYNCHRO_API_KEY (wp-config.php), sinon
 * le réglage masqué de l'onglet Synchronisation. Elle n'est lue que par Sresa_Rendu::cle_serveur(),
 * pour les lectures faites par le serveur : elle ne part dans aucun script ni aucune page.
 */

if (!defined('ABSPATH')) {
    exit;
}

/** Le dépôt réel : UN champ, rangé comme ACF range un champ de page d'options. */
class Sresa_Tarifs_Depot_WP {

    /** Valeur enregistrée, ou null si le champ n'a jamais été enregistré. */
    public function lire($champ) {
        $valeur = get_option('options_' . $champ, null);
        if ($valeur === null || $valeur === false) {
            return null;
        }
        return is_scalar($valeur) ? (string) $valeur : '';
    }

    /** Écrit la valeur (chargée avec la page : une lecture publique ne coûte aucune requête). */
    public function ecrire($champ, $valeur) {
        update_option('options_' . $champ, (string) $valeur, true);
        update_option('_options_' . $champ, Sresa_Tarifs_WP::cle_acf($champ), true);
    }

    public function effacer($champ) {
        delete_option('options_' . $champ);
        delete_option('_options_' . $champ);
    }
}

class Sresa_Tarifs_WP {

    const ROUTE_CATALOGUE = '/tunnel/catalogue';
    const ROUTE_OPTIONS = '/tunnel/options';
    const ROUTE_PASS = '/tunnel/pass';
    /** Le registre des champs synchronisés : [champ => libellé]. Jamais chargé automatiquement. */
    const OPTION_REGISTRE = 'space_reservation_synchro_registre';
    /** La clé d'API du serveur (réglage masqué) et la constante qui passe avant lui. */
    const OPTION_CLE = 'space_reservation_synchro_api_key';
    const CONSTANTE_CLE = 'SPACE_RESERVATION_SYNCHRO_API_KEY';
    const CASE_EFFACER = 'space_reservation_synchro_api_key_effacer';
    /** Les identifiants des deux pages d'options (menu d'ACF Pro). */
    const PAGE_TARIFS = 'sresa-tarifs';
    const PAGE_PASS = 'sresa-pass';

    public static function brancher() {
        add_action('acf/init', [__CLASS__, 'declarer']);
        foreach (array_keys(self::registre()) as $champ) {
            add_filter('acf/update_value/name=' . $champ, [__CLASS__, 'acf_lecture_seule'], 10, 3);
        }
    }

    /** Clé ACF d'un champ synchronisé (stable : elle part avec le plugin). */
    public static function cle_acf($champ) {
        return 'field_' . $champ;
    }

    /** Les titres des deux pages. */
    public static function pages() {
        return ['tarifs' => ['Tarifs S-PACE', self::PAGE_TARIFS], 'pass' => ['Pass Bureau', self::PAGE_PASS]];
    }

    public static function registre() {
        $registre = get_option(self::OPTION_REGISTRE, []);
        $propre = [];
        if (is_array($registre)) {
            foreach ($registre as $champ => $libelle) {
                if (Sresa_Tarifs::est_champ($champ)) {
                    $propre[$champ] = is_string($libelle) ? $libelle : (string) $champ;
                }
            }
        }
        return $propre;
    }

    public static function ranger_registre(array $registre) {
        update_option(self::OPTION_REGISTRE, $registre, false);
    }

    /**
     * Les trois réponses de l'API, lues côté serveur. Une lecture qui n'est pas FRAÎCHE vaut null :
     * on ne compare et on n'écrit jamais d'après une valeur périmée.
     */
    public static function reponses() {
        $lues = [];
        foreach (['catalogue' => self::ROUTE_CATALOGUE, 'options' => self::ROUTE_OPTIONS, 'pass' => self::ROUTE_PASS] as $source => $route) {
            $lu = Sresa_Rendu::lire_route($route);
            $lues[$source] = ($lu['etat'] === 'frais' && is_array($lu['donnees'])) ? $lu['donnees'] : null;
        }
        return $lues;
    }

    /** ANALYSE des deux pages (lecture seule). */
    public static function analyser() {
        $r = self::reponses();
        return Sresa_Tarifs::analyser(Sresa_Tarifs::attendus($r['catalogue'], $r['options'], $r['pass']), self::registre(), new Sresa_Tarifs_Depot_WP());
    }

    /** APPLICATION d'une analyse gardée en aperçu ; met le registre à jour. Rend les faits. */
    public static function appliquer($analyse) {
        $depot = new Sresa_Tarifs_Depot_WP();
        $faits = Sresa_Tarifs::appliquer(is_array($analyse) ? $analyse : [], $depot);
        if ($faits['champs']) {
            self::ranger_registre(Sresa_Tarifs::registre_apres(self::registre(), $faits, $depot));
        }
        return $faits;
    }

    /** RETOUR ARRIÈRE des champs d'une entrée de journal ; met le registre à jour. */
    public static function annuler($faits) {
        $depot = new Sresa_Tarifs_Depot_WP();
        $resultat = Sresa_Tarifs::annuler($faits, $depot);
        if ($resultat['restaures'] > 0) {
            self::ranger_registre(Sresa_Tarifs::registre_apres(self::registre(), $faits, $depot));
        }
        return $resultat;
    }

    /** DÉTECTION : nombre de valeurs en écart sur les deux pages, ou null. N'écrit dans aucun champ. */
    public static function compter_ecarts() {
        return Sresa_Tarifs::compter(self::analyser());
    }

    /** Les valeurs enregistrées d'une page ('tarifs' ou 'pass') : [champ => ['libelle', 'valeur']]. */
    public static function valeurs($page) {
        $depot = new Sresa_Tarifs_Depot_WP();
        $valeurs = [];
        foreach (self::registre() as $champ => $libelle) {
            if (Sresa_Tarifs::page_de($champ) === $page) {
                $valeurs[$champ] = ['libelle' => $libelle, 'valeur' => $depot->lire($champ)];
            }
        }
        return $valeurs;
    }

    // ---------- La clé d'API du serveur ----------

    /** Vrai si la clé vient de la constante de wp-config.php (le réglage est alors ignoré). */
    public static function cle_par_constante() {
        return defined(self::CONSTANTE_CLE) && is_string(constant(self::CONSTANTE_CLE)) && trim(constant(self::CONSTANTE_CLE)) !== '';
    }

    /** La clé propre au serveur, ou '' : la constante, sinon le réglage masqué. */
    public static function cle_serveur() {
        if (self::cle_par_constante()) {
            return trim(constant(self::CONSTANTE_CLE));
        }
        $cle = get_option(self::OPTION_CLE, '');
        return is_string($cle) ? trim($cle) : '';
    }

    /**
     * Enregistrement du réglage masqué. Le champ est toujours affiché VIDE : une saisie vide GARDE
     * la clé enregistrée ; elle n'est effacée que si la case « Effacer » est cochée.
     */
    public static function sanitize_cle($valeur) {
        $ancienne = get_option(self::OPTION_CLE, '');
        $ancienne = is_string($ancienne) ? $ancienne : '';
        if (!empty($_POST[self::CASE_EFFACER])) { // phpcs:ignore WordPress.Security.NonceVerification -- options.php a vérifié le nonce
            return '';
        }
        $nouvelle = is_string($valeur) ? trim(sanitize_text_field($valeur)) : '';
        return $nouvelle === '' ? $ancienne : $nouvelle;
    }

    // ---------- ACF ----------

    /** Les champs du groupe « Éditorial » des fiches : saisis à la main, jamais synchronisés. */
    public static function champs_editoriaux() {
        $champs = [
            'fe_equipements' => ['Équipements', 'Saisi à la main. La synchronisation Vigie ne l\'écrit jamais.'],
            'fe_horaires' => ['Horaires', 'Saisi à la main. La synchronisation Vigie ne l\'écrit jamais.'],
        ];
        $filtres = apply_filters('sresa_synchro_champs_editoriaux', $champs);
        return is_array($filtres) ? $filtres : $champs;
    }

    /** Vrai si le site porte déjà, hors du plugin, un champ ACF de ce nom : le plugin ne le double pas. */
    private static function champ_deja_au_site($nom, $cle) {
        if (!function_exists('acf_get_field')) {
            return false;
        }
        $existant = acf_get_field($nom);
        return is_array($existant) && isset($existant['key']) && $existant['key'] !== $cle;
    }

    public static function declarer() {
        if (function_exists('acf_add_options_page')) {
            foreach (self::pages() as $page) {
                acf_add_options_page([
                    'page_title' => $page[0],
                    'menu_title' => $page[0],
                    'menu_slug' => $page[1],
                    'capability' => Sresa_Synchro_Admin::CAPACITE,
                    'post_id' => 'options',
                    'redirect' => false,
                    'autoload' => true,
                ]);
            }
        }
        if (!function_exists('acf_add_local_field_group')) {
            return;
        }
        $registre = self::registre();
        foreach (self::pages() as $page => $regle) {
            $champs = [[
                'key' => 'field_sresa_' . $page . '_avis',
                'label' => 'D\'où viennent ces données',
                'name' => '',
                'type' => 'message',
                'message' => 'Ces champs sont remplis par le bouton « Synchroniser depuis Vigie » (Réglages → S-PACE Synchronisation Vigie). Ils ne se modifient pas ici : corrigez la donnée dans Vigie, puis synchronisez.',
                'new_lines' => '',
                'esc_html' => 1,
            ]];
            foreach ($registre as $champ => $libelle) {
                if (Sresa_Tarifs::page_de($champ) !== $page) {
                    continue;
                }
                $long = (bool) preg_match('/_(?:descriptif|libelle)$/', $champ);
                $champs[] = [
                    'key' => self::cle_acf($champ),
                    'label' => $libelle,
                    'name' => $champ,
                    'type' => $long ? 'textarea' : 'text',
                    'readonly' => 1,
                    'required' => 0,
                    'wrapper' => ['width' => $long ? '100' : '33'],
                ];
            }
            acf_add_local_field_group([
                'key' => 'group_sresa_' . $page,
                'title' => 'Données S-RESA (synchronisées depuis Vigie)',
                'fields' => $champs,
                'location' => [[['param' => 'options_page', 'operator' => '==', 'value' => $regle[1]]]],
                'menu_order' => 10,
                'active' => true,
            ]);
        }

        // Le groupe « Éditorial » des fiches : les mêmes types de contenu que « Données S-RESA ».
        $types = Sresa_Synchro_WP::types_des_fiches();
        $editoriaux = [];
        foreach (self::champs_editoriaux() as $nom => $regle) {
            $cle = 'field_sresa_editorial_' . $nom;
            if (!is_string($nom) || $nom === '' || Sresa_Synchro::est_champ_synchronise($nom) || Sresa_Tarifs::est_champ($nom)
                || $nom === Sresa_Synchro::CHAMP_CODE || self::champ_deja_au_site($nom, $cle)) {
                continue;
            }
            $editoriaux[] = [
                'key' => $cle,
                'label' => (is_array($regle) && isset($regle[0])) ? (string) $regle[0] : $nom,
                'name' => $nom,
                'type' => 'textarea',
                'rows' => 4,
                'instructions' => (is_array($regle) && isset($regle[1])) ? (string) $regle[1] : '',
                'required' => 0,
            ];
        }
        if ($types && $editoriaux) {
            $lieux = [];
            foreach ($types as $type) {
                $lieux[] = [['param' => 'post_type', 'operator' => '==', 'value' => $type]];
            }
            acf_add_local_field_group([
                'key' => 'group_sresa_editorial',
                'title' => 'Éditorial (saisi à la main)',
                'fields' => $editoriaux,
                'location' => $lieux,
                'menu_order' => 80,
                'position' => 'normal',
                'style' => 'default',
                'active' => true,
            ]);
        }
    }

    /** Un champ synchronisé ne se modifie pas sur sa page d'options : la valeur enregistrée est gardée. */
    public static function acf_lecture_seule($valeur, $post_id, $field) {
        $champ = (is_array($field) && isset($field['name'])) ? (string) $field['name'] : '';
        if (!Sresa_Tarifs::est_champ($champ) || !in_array($post_id, ['options', 'option'], true)) {
            return $valeur;
        }
        $depot = new Sresa_Tarifs_Depot_WP();
        $garde = $depot->lire($champ);
        return $garde === null ? '' : $garde;
    }
}
