<?php
/**
 * Synchronisation Vigie → fiches (lot C1a) — LE BRANCHEMENT sur WordPress et ACF.
 *
 * Tout ce qui décide vit dans Sresa_Synchro (logique pure). Ici : lire le catalogue CÔTÉ SERVEUR
 * (la clé d'API ne sort jamais dans une page ni dans un script de l'administration), lire les
 * fiches, écrire UN champ d'UNE fiche, ranger le journal, la détection quotidienne, le groupe de
 * champs « Données S-RESA » et la liste de choix du code.
 *
 * Les champs sont de simples métadonnées de la fiche (post meta) : la synchronisation fonctionne
 * avec ACF gratuit, et même sans ACF (ACF ne sert qu'à les MONTRER dans l'éditeur).
 */

if (!defined('ABSPATH')) {
    exit;
}

/** Le dépôt réel : UN champ d'UNE fiche, en métadonnée. Rien d'autre de la fiche n'est touché. */
class Sresa_Synchro_Depot_WP {

    /** Valeur enregistrée, ou null si le champ n'a jamais été enregistré sur cette fiche. */
    public function lire($id, $champ) {
        if (!metadata_exists('post', $id, $champ)) {
            return null;
        }
        $valeur = Sresa_Affichage::brut($id, $champ);
        return is_scalar($valeur) ? (string) $valeur : '';
    }

    /** Écrit la valeur, et la référence « _champ » qu'ACF attend à côté de chaque champ. */
    public function ecrire($id, $champ, $valeur) {
        update_post_meta($id, $champ, wp_slash($valeur));
        update_post_meta($id, '_' . $champ, Sresa_Synchro_WP::cle_acf($champ));
    }

    public function effacer($id, $champ) {
        delete_post_meta($id, $champ);
        delete_post_meta($id, '_' . $champ);
    }
}

class Sresa_Synchro_WP {

    const ROUTE = '/tunnel/catalogue';
    const OPTION_TYPES = 'space_reservation_synchro_types';
    const OPTION_JOURNAL = 'space_reservation_synchro_journal';
    const OPTION_DETECTION = 'space_reservation_synchro_detection';
    const OPTION_DERNIERE = 'space_reservation_synchro_derniere';
    const CRON = 'sresa_synchro_detection';
    /** Garde-fou : nombre maximal de fiches lues par une analyse. */
    const FICHES_MAX = 500;

    public static function brancher() {
        add_action('init', [__CLASS__, 'planifier']);
        add_action(self::CRON, [__CLASS__, 'detection_quotidienne']);
        add_action('acf/init', [__CLASS__, 'declarer_groupe']);
        add_filter('acf/prepare_field/name=' . Sresa_Synchro::CHAMP_CODE, [__CLASS__, 'acf_code_en_liste']);
        add_filter('acf/validate_value/name=' . Sresa_Synchro::CHAMP_CODE, [__CLASS__, 'acf_valider_code'], 10, 4);
        add_filter('acf/update_value/name=' . Sresa_Synchro::CHAMP_CODE, [__CLASS__, 'acf_garder_code'], 10, 3);
        foreach (Sresa_Synchro::champs() as $champ) {
            add_filter('acf/update_value/name=' . $champ, [__CLASS__, 'acf_lecture_seule'], 10, 3);
        }
    }

    /** Clé ACF d'un champ synchronisé (stable : elle part avec le plugin). */
    public static function cle_acf($champ) {
        return 'field_' . $champ;
    }

    /**
     * Le catalogue, lu côté serveur par Sresa_Rendu::lire_route (cache d'une minute, dernière
     * bonne lecture gardée 24 h). Rend ['etat' => 'frais' | 'perime' | 'indisponible',
     * 'catalogue' => tableau vérifié | null].
     */
    public static function catalogue() {
        $lu = Sresa_Rendu::lire_route(self::ROUTE);
        $catalogue = Sresa_Synchro::lire_catalogue($lu['donnees']);
        return ['etat' => $catalogue === null ? 'indisponible' : $lu['etat'], 'catalogue' => $catalogue];
    }

    /** Les types de contenu réglés (liste nettoyée) ; vide = non réglé. */
    public static function types_regles() {
        return self::nettoyer_types(get_option(self::OPTION_TYPES, ''));
    }

    public static function nettoyer_types($valeur) {
        $types = [];
        foreach (preg_split('/[\s,;]+/', is_scalar($valeur) ? (string) $valeur : '') as $type) {
            $type = sanitize_key($type);
            if ($type !== '' && !in_array($type, $types, true)) {
                $types[] = $type;
            }
        }
        return $types;
    }

    /** Enregistrement du réglage : une liste « type, type » nettoyée. */
    public static function sanitize_types($valeur) {
        return implode(', ', self::nettoyer_types($valeur));
    }

    /**
     * Les identifiants des fiches. Types réglés → TOUS les contenus de ces types (une fiche sans
     * code est alors vue). Non réglé → les contenus publics qui portent le champ de jointure.
     */
    private static function ids_fiches() {
        $types = self::types_regles();
        $requete = [
            'post_status' => ['publish', 'draft', 'pending', 'private', 'future'],
            'numberposts' => self::FICHES_MAX,
            'fields' => 'ids',
            'orderby' => 'title',
            'order' => 'ASC',
            'suppress_filters' => true,
        ];
        if ($types) {
            $requete['post_type'] = $types;
        } else {
            $publics = array_values(array_diff(get_post_types(['public' => true]), ['attachment']));
            if (!$publics) {
                return [];
            }
            $requete['post_type'] = $publics;
            $requete['meta_key'] = Sresa_Synchro::CHAMP_CODE;
        }
        $ids = get_posts($requete);
        return is_array($ids) ? array_map('intval', $ids) : [];
    }

    /** Les fiches, dans la forme que lit Sresa_Synchro. */
    public static function fiches() {
        $depot = new Sresa_Synchro_Depot_WP();
        $fiches = [];
        foreach (self::ids_fiches() as $id) {
            $code = get_post_meta($id, Sresa_Synchro::CHAMP_CODE, true);
            $champs = [];
            foreach (Sresa_Synchro::champs() as $champ) {
                $champs[$champ] = $depot->lire($id, $champ);
            }
            $fiches[] = [
                'id' => $id,
                'titre' => (string) get_post_field('post_title', $id, 'raw'),
                'type' => (string) get_post_type($id),
                'code' => is_scalar($code) ? (string) $code : '',
                'champs' => $champs,
            ];
        }
        return $fiches;
    }

    /** Les types de contenu où montrer le groupe de champs : réglés, sinon ceux des fiches connues. */
    public static function types_des_fiches() {
        $types = self::types_regles();
        if ($types) {
            return $types;
        }
        $garde = get_transient('sresa_synchro_types_vus');
        if (is_array($garde)) {
            return $garde;
        }
        $vus = [];
        foreach (self::ids_fiches() as $id) {
            $type = (string) get_post_type($id);
            if ($type !== '' && !in_array($type, $vus, true)) {
                $vus[] = $type;
            }
        }
        set_transient('sresa_synchro_types_vus', $vus, 3600);
        return $vus;
    }

    public static function journal() {
        $journal = get_option(self::OPTION_JOURNAL, []);
        return is_array($journal) ? array_values($journal) : [];
    }

    /** Le journal vit dans UNE option, jamais chargée automatiquement (autoload = non). */
    public static function ranger_journal(array $journal) {
        update_option(self::OPTION_JOURNAL, array_values($journal), false);
    }

    public static function detection() {
        $d = get_option(self::OPTION_DETECTION, null);
        return is_array($d) ? $d : null;
    }

    /** Refait le compte des fiches en écart (lecture seule des fiches ; écrit UNE option du plugin). */
    public static function rafraichir_detection($catalogue) {
        $precedent = self::detection();
        $resultat = Sresa_Synchro::detecter(is_array($catalogue) ? self::fiches() : [], $catalogue, time(), $precedent);
        // (2.7.0) Les deux pages d'options : un compte de valeurs en écart, en lecture seule. Aucune
        // source comparable → le dernier compte connu est gardé.
        $resultat['options'] = self::compte_options($precedent);
        update_option(self::OPTION_DETECTION, $resultat, false);
        return $resultat;
    }

    /** (2.7.0) Le nombre de valeurs en écart sur les pages d'options ; le précédent si rien n'est comparable. */
    public static function compte_options($precedent) {
        return self::garder_compte(Sresa_Tarifs_WP::compter_ecarts(), $precedent);
    }

    /** Un compte neuf s'il existe (un nombre), sinon celui du contrôle précédent, sinon null. */
    public static function garder_compte($compte, $precedent) {
        if ($compte !== null) {
            return (int) $compte;
        }
        return (is_array($precedent) && isset($precedent['options']) && is_int($precedent['options'])) ? $precedent['options'] : null;
    }

    /** Tâche quotidienne : compte, n'écrit JAMAIS dans une fiche. Une lecture périmée ne compte pas. */
    public static function detection_quotidienne() {
        $lu = self::catalogue();
        self::rafraichir_detection($lu['etat'] === 'frais' ? $lu['catalogue'] : null);
    }

    public static function planifier() {
        if (!wp_next_scheduled(self::CRON)) {
            wp_schedule_event(time() + 300, 'daily', self::CRON);
        }
    }

    /** À la désactivation du plugin : la tâche quotidienne est retirée. */
    public static function deplanifier() {
        wp_clear_scheduled_hook(self::CRON);
    }

    /**
     * Le groupe « Données S-RESA », déclaré par le code : il part avec le plugin. Champs de type
     * texte en lecture seule — ACF gratuit suffit (ni page d'options, ni répéteur, ni contenu flexible).
     */
    public static function declarer_groupe() {
        if (!function_exists('acf_add_local_field_group')) {
            return;
        }
        $types = self::types_des_fiches();
        if (!$types) {
            return;
        }
        $champs = [[
            'key' => 'field_sresa_synchro_avis',
            'label' => 'D\'où viennent ces données',
            'name' => '',
            'type' => 'message',
            'message' => 'Ces champs sont remplis par « Réglages → S-PACE Synchronisation Vigie ». Ils ne se modifient pas ici : corrigez la donnée dans Vigie, puis synchronisez.',
            'new_lines' => '',
            'esc_html' => 1,
        ]];
        foreach (Sresa_Synchro::correspondance() as $champ => $regle) {
            $champs[] = [
                'key' => self::cle_acf($champ),
                'label' => $regle[2],
                'name' => $champ,
                'type' => 'text',
                'readonly' => 1,
                'required' => 0,
                'wrapper' => ['width' => '33'],
            ];
        }
        $lieux = [];
        foreach ($types as $type) {
            $lieux[] = [['param' => 'post_type', 'operator' => '==', 'value' => $type]];
        }
        acf_add_local_field_group([
            'key' => 'group_sresa_donnees',
            'title' => 'Données S-RESA (synchronisées depuis Vigie)',
            'fields' => $champs,
            'location' => $lieux,
            'menu_order' => 90,
            'position' => 'normal',
            'style' => 'default',
            'active' => true,
        ]);
    }

    /** Un champ synchronisé ne se modifie pas dans l'éditeur : la valeur enregistrée est gardée. */
    public static function acf_lecture_seule($valeur, $post_id, $field) {
        $champ = (is_array($field) && isset($field['name'])) ? (string) $field['name'] : '';
        if (!Sresa_Synchro::est_champ_synchronise($champ) || !is_numeric($post_id)) {
            return $valeur;
        }
        $garde = Sresa_Affichage::brut((int) $post_id, $champ);
        return is_scalar($garde) ? (string) $garde : '';
    }

    /** Dans l'éditeur, le champ du code s'AFFICHE en liste de choix (l'enregistrement reste un texte). */
    public static function acf_code_en_liste($field) {
        if (!is_array($field)) {
            return $field;
        }
        $enregistre = (isset($field['value']) && is_scalar($field['value'])) ? trim((string) $field['value']) : '';
        $lu = self::catalogue();
        $field['type'] = 'select';
        $field['choices'] = Sresa_Synchro::choix_codes($lu['catalogue'], $enregistre);
        $field['value'] = $enregistre;
        $field['multiple'] = 0;
        $field['allow_null'] = 1;
        $field['ui'] = 0;
        $field['ajax'] = 0;
        $field['placeholder'] = '';
        $field['return_format'] = 'value';
        if ($lu['catalogue'] === null) {
            $field['instructions'] = trim((isset($field['instructions']) ? (string) $field['instructions'] : '')
                . ' Vigie est injoignable : la liste est réduite au code enregistré, qui est conservé.');
        }
        return $field;
    }

    /** Message à l'enregistrement si le code choisi n'est pas acceptable. Dans le doute : rien n'est refusé. */
    public static function acf_valider_code($valide, $valeur, $field, $nom) {
        if ($valide !== true) {
            return $valide;
        }
        $post_id = function_exists('acf_get_form_data') ? acf_get_form_data('post_id') : 0;
        if (!is_numeric($post_id) || (int) $post_id < 1) {
            return $valide;
        }
        $enregistre = get_post_meta((int) $post_id, Sresa_Synchro::CHAMP_CODE, true);
        $lu = self::catalogue();
        $avis = Sresa_Synchro::valider_code(is_scalar($valeur) ? (string) $valeur : '', $lu['catalogue'], is_scalar($enregistre) ? (string) $enregistre : '');
        return $avis === true ? $valide : $avis;
    }

    /** À l'enregistrement : un code refusé (ou une API injoignable) laisse le code enregistré en place. */
    public static function acf_garder_code($valeur, $post_id, $field) {
        if (!is_numeric($post_id)) {
            return $valeur;
        }
        $enregistre = get_post_meta((int) $post_id, Sresa_Synchro::CHAMP_CODE, true);
        $lu = self::catalogue();
        return Sresa_Synchro::code_a_enregistrer(is_scalar($valeur) ? (string) $valeur : '', $lu['catalogue'], is_scalar($enregistre) ? (string) $enregistre : '');
    }
}
