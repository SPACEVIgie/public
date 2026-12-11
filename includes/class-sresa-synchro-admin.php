<?php
/**
 * Synchronisation Vigie → fiches (lot C1a) — L'ADMINISTRATION.
 *
 * Réglages → « S-PACE Synchronisation Vigie » : Analyser (aucune écriture) → aperçu → Appliquer,
 * Annuler la dernière synchronisation, journal, page de rapprochement, bandeau de détection.
 * Chaque geste exige la capacité manage_options ET son nonce, vérifiés côté serveur (executer()).
 * La clé d'API n'est jamais écrite dans une page de cette administration.
 */

if (!defined('ABSPATH')) {
    exit;
}

class Sresa_Synchro_Admin {

    const PAGE = 'space-reservation-synchro';
    const CAPACITE = 'manage_options';
    /** Durée de vie d'un aperçu : au-delà, « Appliquer » demande une nouvelle analyse (secondes). */
    const APERCU_DUREE = 900;

    public static function brancher() {
        add_action('admin_menu', [__CLASS__, 'menu']);
        add_action('admin_init', [__CLASS__, 'reglages']);
        add_action('admin_post_sresa_synchro', [__CLASS__, 'action']);
        add_action('admin_notices', [__CLASS__, 'bandeau']);
    }

    public static function menu() {
        add_options_page(
            'S-PACE Synchronisation Vigie',
            'S-PACE Synchronisation Vigie',
            self::CAPACITE,
            self::PAGE,
            [__CLASS__, 'page']
        );
    }

    public static function reglages() {
        register_setting('space_reservation_synchro', Sresa_Synchro_WP::OPTION_TYPES, [
            'type' => 'string',
            'sanitize_callback' => ['Sresa_Synchro_WP', 'sanitize_types'],
            'default' => '',
        ]);
        // (2.7.0) La clé d'API propre au serveur : saisie masquée, jamais réaffichée.
        register_setting('space_reservation_synchro', Sresa_Tarifs_WP::OPTION_CLE, [
            'type' => 'string',
            'sanitize_callback' => ['Sresa_Tarifs_WP', 'sanitize_cle'],
            'default' => '',
        ]);
    }

    private static function cle_apercu() {
        return 'sresa_synchro_apercu_' . (int) get_current_user_id();
    }

    private static function cle_message() {
        return 'sresa_synchro_message_' . (int) get_current_user_id();
    }

    private static function nom_utilisateur() {
        $u = wp_get_current_user();
        return (is_object($u) && isset($u->user_login)) ? (string) $u->user_login : '';
    }

    /**
     * LE point d'entrée de chaque geste. Vérifie, DANS CET ORDRE : la capacité, le geste, le nonce.
     * Rend ['refus' => 'droits' | 'geste' | 'nonce'] sans rien faire, ou le résultat du geste :
     * ['ok' => bool, 'message' => phrase].
     */
    public static function executer($geste, array $requete) {
        if (!current_user_can(self::CAPACITE)) {
            return ['refus' => 'droits'];
        }
        if (!in_array($geste, ['analyser', 'appliquer', 'annuler'], true)) {
            return ['refus' => 'geste'];
        }
        $nonce = (isset($requete['_wpnonce']) && is_string($requete['_wpnonce'])) ? $requete['_wpnonce'] : '';
        if (!wp_verify_nonce($nonce, 'sresa_synchro_' . $geste)) {
            return ['refus' => 'nonce'];
        }
        if ($geste === 'analyser') {
            return self::analyser();
        }
        if ($geste === 'appliquer') {
            return self::appliquer(isset($requete['jeton']) && is_string($requete['jeton']) ? $requete['jeton'] : '');
        }
        return self::annuler();
    }

    /** ANALYSER : lit l'API et les fiches, calcule les écarts, garde l'aperçu. N'écrit dans AUCUNE fiche. */
    private static function analyser() {
        $lu = Sresa_Synchro_WP::catalogue();
        if ($lu['etat'] !== 'frais') {
            delete_transient(self::cle_apercu());
            return ['ok' => false, 'message' => 'Vigie n\'a pas répondu : aucune analyse n\'est possible pour l\'instant. Rien n\'a été modifié. Réessayez dans quelques minutes.'];
        }
        $fiches = Sresa_Synchro_WP::fiches();
        $analyse = Sresa_Synchro::analyser($fiches, $lu['catalogue']);
        // (2.7.0) Les deux pages d'options, comparées par la même analyse — toujours sans écrire.
        $options = Sresa_Tarifs_WP::analyser();
        set_transient(self::cle_apercu(), [
            'le' => time(),
            'jeton' => wp_generate_password(20, false),
            'analyse' => $analyse,
            'options' => $options,
            'catalogue' => $lu['catalogue'],
        ], self::APERCU_DUREE);
        $detection = Sresa_Synchro::detecter($fiches, $lu['catalogue'], time(), Sresa_Synchro_WP::detection());
        $detection['options'] = Sresa_Synchro_WP::garder_compte(Sresa_Tarifs::compter($options), Sresa_Synchro_WP::detection());
        update_option(Sresa_Synchro_WP::OPTION_DETECTION, $detection, false);
        $n = count($analyse['ecarts']);
        $m = count($options['ecarts']);
        $inconnues = count($analyse['valeurs_inconnues']);
        return ['ok' => true, 'message' => (($n === 0 && $m === 0)
            ? 'Analyse terminée : les fiches rapprochées et les pages « Tarifs S-PACE » et « Pass Bureau » correspondent à Vigie. Il n\'y a rien à appliquer.'
            : 'Analyse terminée : ' . $n . ' fiche(s) et ' . $m . ' valeur(s) des pages de tarifs à mettre à jour. Rien n\'est encore écrit : relisez l\'aperçu, puis cliquez sur « Appliquer ».')
            . ($inconnues > 0 ? ' Attention : ' . $inconnues . ' espace(s) portent une valeur inconnue, détaillée dans l\'aperçu.' : '')
            . ($options['signalements'] ? ' ' . count($options['signalements']) . ' signalement(s) sur les pages de tarifs, détaillés dans l\'aperçu.' : '')];
    }

    /** APPLIQUER : écrit exactement l'aperçu affiché (reconnu par son jeton), puis le journalise. */
    private static function appliquer($jeton) {
        $apercu = get_transient(self::cle_apercu());
        if (!is_array($apercu) || !isset($apercu['jeton'], $apercu['analyse'], $apercu['le'])
            || $jeton === '' || !hash_equals((string) $apercu['jeton'], $jeton)
            || (time() - (int) $apercu['le']) > self::APERCU_DUREE) {
            return ['ok' => false, 'message' => 'L\'aperçu n\'est plus valable : rien n\'a été écrit. Relancez « Analyser ».'];
        }
        $entree = Sresa_Synchro::appliquer($apercu['analyse'], new Sresa_Synchro_Depot_WP(), self::nom_utilisateur(), time());
        // (2.7.0) Les pages d'options : les écarts de CE même aperçu, par la porte d'écriture de Sresa_Tarifs.
        $entree['options'] = Sresa_Tarifs_WP::appliquer(isset($apercu['options']) && is_array($apercu['options']) ? $apercu['options'] : []);
        delete_transient(self::cle_apercu());
        if (!$entree['fiches'] && !$entree['options']['champs']) {
            return ['ok' => true, 'message' => 'Il n\'y avait rien à écrire.'];
        }
        Sresa_Synchro_WP::ranger_journal(Sresa_Synchro::journal_ajouter(Sresa_Synchro_WP::journal(), $entree));
        update_option(Sresa_Synchro_WP::OPTION_DERNIERE, (int) $entree['le'], false);
        Sresa_Synchro_WP::rafraichir_detection(isset($apercu['catalogue']) && is_array($apercu['catalogue']) ? $apercu['catalogue'] : null);
        return ['ok' => true, 'message' => 'Synchronisation appliquée : ' . count($entree['fiches']) . ' fiche(s), '
            . Sresa_Synchro::compter_champs($entree) . ' champ(s) de fiche et ' . count($entree['options']['champs'])
            . ' valeur(s) des pages de tarifs écrits. Elle est au journal ci-dessous et peut être annulée.'];
    }

    /** ANNULER la dernière synchronisation : chaque champ écrit retrouve sa valeur d'avant. */
    private static function annuler() {
        $journal = Sresa_Synchro_WP::journal();
        $resultat = Sresa_Synchro::annuler_derniere($journal, new Sresa_Synchro_Depot_WP(), self::nom_utilisateur(), time());
        if ($resultat['fait']) {
            // (2.7.0) La même entrée, et elle seule : ses valeurs des pages d'options retrouvent leur état d'avant.
            $derniere = $journal[count($journal) - 1];
            $options = Sresa_Tarifs_WP::annuler(isset($derniere['options']) ? $derniere['options'] : []);
            $resultat['restaures'] += $options['restaures'];
            foreach ($options['conflits'] as $champ) {
                $resultat['conflits'][] = [0, $champ];
            }
        }
        if (!$resultat['fait']) {
            $motifs = [
                'journal_vide' => 'Le journal est vide : il n\'y a rien à annuler.',
                'deja_annulee' => 'La dernière synchronisation a déjà été annulée. Seule la dernière peut l\'être.',
                'entree_illisible' => 'La dernière entrée du journal est illisible : rien n\'a été modifié.',
            ];
            return ['ok' => false, 'message' => isset($motifs[$resultat['motif']]) ? $motifs[$resultat['motif']] : 'Rien n\'a été modifié.'];
        }
        Sresa_Synchro_WP::ranger_journal($resultat['journal']);
        delete_transient(self::cle_apercu());
        $lu = Sresa_Synchro_WP::catalogue();
        Sresa_Synchro_WP::rafraichir_detection($lu['etat'] === 'frais' ? $lu['catalogue'] : null);
        $message = 'Dernière synchronisation annulée : ' . $resultat['restaures'] . ' champ(s) ont retrouvé leur valeur d\'avant.';
        if ($resultat['conflits']) {
            $message .= ' ' . count($resultat['conflits']) . ' champ(s) avaient changé depuis et n\'ont pas été touchés.';
        }
        return ['ok' => true, 'message' => $message];
    }

    /** Réception d'un formulaire (admin-post.php) : exécute le geste, puis revient à la page. */
    public static function action() {
        $requete = wp_unslash($_POST); // phpcs:ignore WordPress.Security.NonceVerification -- vérifié dans executer()
        $geste = (isset($requete['geste']) && is_string($requete['geste'])) ? sanitize_key($requete['geste']) : '';
        $resultat = self::executer($geste, is_array($requete) ? $requete : []);
        if (isset($resultat['refus'])) {
            wp_die(esc_html('Action refusée : vous n\'avez pas le droit de la faire, ou la page a expiré. Rechargez la page et recommencez.'), '', ['response' => 403]);
        }
        set_transient(self::cle_message(), $resultat, 120);
        wp_safe_redirect(self::adresse());
        exit;
    }

    private static function adresse($onglet = '') {
        $args = ['page' => self::PAGE];
        if ($onglet !== '') {
            $args['onglet'] = $onglet;
        }
        return add_query_arg($args, admin_url('options-general.php'));
    }

    private static function date($instant) {
        $instant = (int) $instant;
        if ($instant <= 0) {
            return 'jamais';
        }
        return function_exists('wp_date') ? (string) wp_date('d/m/Y à H:i', $instant) : (string) date_i18n('d/m/Y à H:i', $instant);
    }

    /** Une valeur de champ dans un tableau : un champ vide se lit « (vide) ». Toujours échappée. */
    private static function valeur($v) {
        return ($v === null || $v === '') ? '<em>(vide)</em>' : '<code>' . esc_html((string) $v) . '</code>';
    }

    private static function lien_fiche($id, $titre) {
        $url = get_edit_post_link((int) $id, 'raw');
        $texte = $titre !== '' ? $titre : '(sans titre)';
        return $url ? '<a href="' . esc_url($url) . '">' . esc_html($texte) . '</a>' : esc_html($texte);
    }

    private static function bouton($geste, $libelle, $classe = 'button', array $caches = [], $confirmer = '') {
        $html = '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" style="display:inline-block;margin:0 8px 8px 0;"'
            . ($confirmer !== '' ? ' onsubmit="return window.confirm(this.getAttribute(\'data-confirmer\'));" data-confirmer="' . esc_attr($confirmer) . '"' : '') . '>'
            . '<input type="hidden" name="action" value="sresa_synchro">'
            . '<input type="hidden" name="geste" value="' . esc_attr($geste) . '">'
            . wp_nonce_field('sresa_synchro_' . $geste, '_wpnonce', true, false);
        foreach ($caches as $nom => $valeur) {
            $html .= '<input type="hidden" name="' . esc_attr($nom) . '" value="' . esc_attr($valeur) . '">';
        }
        return $html . '<button type="submit" class="' . esc_attr($classe) . '">' . esc_html($libelle) . '</button></form>';
    }

    /** Bandeau de détection, pour les administrateurs seulement. Ne montre jamais la clé. */
    public static function bandeau() {
        if (!current_user_can(self::CAPACITE)) {
            return;
        }
        $d = Sresa_Synchro_WP::detection();
        $n = (is_array($d) && !empty($d['nombre'])) ? (int) $d['nombre'] : 0;
        $m = (is_array($d) && !empty($d['options'])) ? (int) $d['options'] : 0;
        if ($n < 1 && $m < 1) {
            return;
        }
        $phrases = [];
        if ($n >= 1) {
            $phrases[] = $n . ($n > 1 ? ' fiches ne correspondent plus à Vigie' : ' fiche ne correspond plus à Vigie');
        }
        if ($m >= 1) {
            $phrases[] = $m . ($m > 1 ? ' valeurs des pages « Tarifs S-PACE » et « Pass Bureau » ne correspondent plus à Vigie'
                : ' valeur des pages « Tarifs S-PACE » et « Pass Bureau » ne correspond plus à Vigie');
        }
        echo '<div class="notice notice-warning"><p>'
            . esc_html(implode(' ; ', $phrases)
                . ' (contrôle du ' . self::date(isset($d['le']) ? $d['le'] : 0) . '). Dernière synchronisation : '
                . self::date(get_option(Sresa_Synchro_WP::OPTION_DERNIERE, 0)) . '. ')
            . '<a href="' . esc_url(self::adresse()) . '">' . esc_html('Voir et synchroniser') . '</a></p></div>';
    }

    public static function page() {
        if (!current_user_can(self::CAPACITE)) {
            return;
        }
        $onglet = (isset($_GET['onglet']) && in_array($_GET['onglet'], ['rapprochement', 'tarifs', 'pass'], true)) ? $_GET['onglet'] : 'synchro'; // phpcs:ignore WordPress.Security.NonceVerification
        echo '<div class="wrap"><h1>' . esc_html('S-PACE Synchronisation Vigie') . '</h1>';
        echo '<h2 class="nav-tab-wrapper">'
            . '<a class="nav-tab' . ($onglet === 'synchro' ? ' nav-tab-active' : '') . '" href="' . esc_url(self::adresse()) . '">' . esc_html('Synchronisation') . '</a>'
            . '<a class="nav-tab' . ($onglet === 'rapprochement' ? ' nav-tab-active' : '') . '" href="' . esc_url(self::adresse('rapprochement')) . '">' . esc_html('Rapprochement') . '</a>'
            . '<a class="nav-tab' . ($onglet === 'tarifs' ? ' nav-tab-active' : '') . '" href="' . esc_url(self::adresse('tarifs')) . '">' . esc_html('Tarifs S-PACE') . '</a>'
            . '<a class="nav-tab' . ($onglet === 'pass' ? ' nav-tab-active' : '') . '" href="' . esc_url(self::adresse('pass')) . '">' . esc_html('Pass Bureau') . '</a>'
            . '</h2>';
        $message = get_transient(self::cle_message());
        if (is_array($message) && isset($message['message'])) {
            delete_transient(self::cle_message());
            echo '<div class="notice ' . (!empty($message['ok']) ? 'notice-success' : 'notice-error') . ' inline"><p>' . esc_html((string) $message['message']) . '</p></div>';
        }
        if ($onglet === 'rapprochement') {
            self::page_rapprochement();
        } elseif ($onglet === 'tarifs' || $onglet === 'pass') {
            self::page_valeurs($onglet);
        } else {
            self::page_synchro();
        }
        echo '</div>';
    }

    private static function page_synchro() {
        $d = Sresa_Synchro_WP::detection();
        echo '<p>' . esc_html('Les données factuelles des fiches (nom, type, capacité, surface, taille, prix, disponibilité) viennent de Vigie. Rien n\'est écrit sans votre clic : « Synchroniser depuis Vigie » compare et montre l\'aperçu des écarts, « Appliquer » écrit ce que l\'aperçu montre. Les pages « Tarifs S-PACE » et « Pass Bureau » suivent le même bouton.') . '</p>';
        echo '<p><strong>' . esc_html('Dernière synchronisation : ') . '</strong>' . esc_html(self::date(get_option(Sresa_Synchro_WP::OPTION_DERNIERE, 0)))
            . ' &nbsp;·&nbsp; <strong>' . esc_html('Dernier contrôle automatique : ') . '</strong>';
        if (is_array($d) && !empty($d['le'])) {
            echo esc_html(self::date($d['le']) . ' — ' . (int) $d['nombre'] . ' fiche(s) en écart'
                . (isset($d['options']) && is_int($d['options']) ? ', ' . $d['options'] . ' valeur(s) des pages de tarifs en écart' : ''));
            if (isset($d['etat']) && $d['etat'] === 'indisponible') {
                echo esc_html(' (le dernier essai, le ' . self::date(isset($d['essai_le']) ? $d['essai_le'] : 0) . ', n\'a pas joint Vigie)');
            }
        } else {
            echo esc_html('pas encore fait');
        }
        echo '</p>';
        echo self::bouton('analyser', 'Synchroniser depuis Vigie', 'button button-primary'); // phpcs:ignore WordPress.Security.EscapeOutput -- construit échappé

        $apercu = get_transient(self::cle_apercu());
        if (is_array($apercu) && isset($apercu['analyse']['ecarts'], $apercu['jeton'])) {
            $analyse = $apercu['analyse'];
            echo '<h2>' . esc_html('Aperçu — analyse du ' . self::date($apercu['le'])) . '</h2>';
            echo '<p>' . esc_html($analyse['fiches_lues'] . ' fiche(s) lue(s), ' . $analyse['fiches_rapprochees'] . ' rapprochée(s) à un espace de Vigie, '
                . count($analyse['ecarts']) . ' à mettre à jour. Les fiches sans espace sont à l\'onglet « Rapprochement ».') . '</p>';
            $libelles = Sresa_Synchro::correspondance();
            // (C1b) Valeur inconnue : une valeur servie par Vigie hors de la liste fermée de son champ.
            // Un aperçu calculé avant ce lot n'a pas cette clé : rien n'est alors affiché.
            if (!empty($analyse['valeurs_inconnues']) && is_array($analyse['valeurs_inconnues'])) {
                echo '<div class="notice notice-warning inline"><p><strong>' . esc_html('Valeur inconnue') . '</strong> — '
                    . esc_html('Vigie sert une valeur que cette extension ne connaît pas. Elle n\'est ni devinée ni recopiée : le champ est tenu pour vide. Signalez-la à S-PACE.') . '</p><ul style="list-style:disc;margin-left:20px;">';
                foreach ($analyse['valeurs_inconnues'] as $inconnue) {
                    if (!is_array($inconnue) || !isset($inconnue['code'], $inconnue['champs']) || !is_array($inconnue['champs'])) {
                        continue;
                    }
                    foreach ($inconnue['champs'] as $champ => $v) {
                        echo '<li><code>' . esc_html((string) $inconnue['code']) . '</code> ' . esc_html(isset($inconnue['nom']) ? (string) $inconnue['nom'] : '') . ' — '
                            . esc_html(isset($libelles[$champ]) ? $libelles[$champ][2] : (string) $champ) . ' : ' . esc_html('valeur inconnue') . ' ' . self::valeur(is_scalar($v) ? (string) $v : '') . '</li>'; // phpcs:ignore WordPress.Security.EscapeOutput
                    }
                }
                echo '</ul></div>';
            }
            if ($analyse['ecarts']) {
                echo '<table class="widefat striped" style="max-width:1100px;"><thead><tr><th>' . esc_html('Fiche') . '</th><th>' . esc_html('Code')
                    . '</th><th>' . esc_html('Champ') . '</th><th>' . esc_html('Valeur actuelle') . '</th><th>' . esc_html('Nouvelle valeur') . '</th></tr></thead><tbody>';
                foreach ($analyse['ecarts'] as $ecart) {
                    foreach ($ecart['champs'] as $champ => $c) {
                        echo '<tr><td>' . self::lien_fiche($ecart['id'], $ecart['titre']) . '</td><td><code>' . esc_html($ecart['code']) . '</code></td><td>'
                            . esc_html(isset($libelles[$champ]) ? $libelles[$champ][2] : $champ) . '</td><td>' . self::valeur($c['avant']) . '</td><td>' . self::valeur($c['apres']) . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput
                    }
                }
                echo '</tbody></table><p></p>';
            }
            // (2.7.0) Les pages d'options : signalements, puis écarts. Un aperçu d'avant ce lot n'a pas cette clé.
            $options = (isset($apercu['options']) && is_array($apercu['options']) && isset($apercu['options']['ecarts']) && is_array($apercu['options']['ecarts']))
                ? $apercu['options'] : ['ecarts' => [], 'signalements' => [], 'etats' => []];
            echo '<h3>' . esc_html('Pages « Tarifs S-PACE » et « Pass Bureau » — ' . count($options['ecarts']) . ' valeur(s) à mettre à jour') . '</h3>';
            $sources = ['catalogue' => 'les tarifs par taille', 'options' => 'les options tarifées', 'pass' => 'les Pass'];
            $muettes = [];
            foreach ($sources as $source => $nom) {
                if (isset($options['etats'][$source]) && in_array($options['etats'][$source], ['indisponible', 'illisible'], true)) {
                    $muettes[] = $nom;
                }
            }
            if ($muettes) {
                echo '<div class="notice notice-warning inline"><p>' . esc_html('Vigie n\'a pas répondu pour ' . implode(', ', $muettes) . ' : ces valeurs ne sont ni comparées ni modifiées.') . '</p></div>';
            }
            if (!empty($options['signalements']) && is_array($options['signalements'])) {
                echo '<div class="notice notice-warning inline"><ul style="list-style:disc;margin-left:20px;">';
                foreach ($options['signalements'] as $phrase) {
                    echo '<li>' . esc_html(is_scalar($phrase) ? (string) $phrase : '') . '</li>';
                }
                echo '</ul></div>';
            }
            if ($options['ecarts']) {
                $titres = Sresa_Tarifs_WP::pages();
                echo '<table class="widefat striped" style="max-width:1100px;"><thead><tr><th>' . esc_html('Page') . '</th><th>' . esc_html('Valeur')
                    . '</th><th>' . esc_html('Champ') . '</th><th>' . esc_html('Valeur actuelle') . '</th><th>' . esc_html('Nouvelle valeur') . '</th></tr></thead><tbody>';
                foreach ($options['ecarts'] as $champ => $c) {
                    if (!is_array($c)) {
                        continue;
                    }
                    $page = (isset($c['page']) && isset($titres[$c['page']])) ? $titres[$c['page']][0] : '';
                    echo '<tr><td>' . esc_html($page) . '</td><td>' . esc_html(isset($c['libelle']) ? (string) $c['libelle'] : '') . '</td><td><code>' . esc_html((string) $champ) . '</code></td><td>'
                        . self::valeur(isset($c['avant']) ? $c['avant'] : null) . '</td><td>' . self::valeur(isset($c['apres']) ? $c['apres'] : null) . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput
                }
                echo '</tbody></table><p></p>';
            }
            if ($analyse['ecarts'] || $options['ecarts']) {
                echo self::bouton('appliquer', 'Appliquer ces ' . (count($analyse['ecarts']) + count($options['ecarts'])) . ' mise(s) à jour', 'button button-primary', ['jeton' => (string) $apercu['jeton']], // phpcs:ignore WordPress.Security.EscapeOutput
                    'Écrire ces valeurs dans les fiches et les pages de tarifs ? Vous pourrez annuler cette synchronisation ensuite.');
            }
        }

        $journal = Sresa_Synchro_WP::journal();
        echo '<h2>' . esc_html('Journal (les ' . Sresa_Synchro::JOURNAL_MAX . ' dernières synchronisations)') . '</h2>';
        if (!$journal) {
            echo '<p><em>' . esc_html('Aucune synchronisation n\'a encore été appliquée.') . '</em></p>';
        } else {
            $dernier = count($journal) - 1;
            if (empty($journal[$dernier]['annulee_le'])) {
                echo self::bouton('annuler', 'Annuler la dernière synchronisation', 'button', [], // phpcs:ignore WordPress.Security.EscapeOutput
                    'Remettre les valeurs d\'avant la dernière synchronisation ?');
            }
            $libelles = Sresa_Synchro::correspondance();
            for ($i = $dernier; $i >= 0; $i--) {
                $e = $journal[$i];
                $titre = self::date(isset($e['le']) ? $e['le'] : 0) . ' — par ' . (isset($e['par']) ? $e['par'] : '') . ' — '
                    . count($e['fiches']) . ' fiche(s), ' . Sresa_Synchro::compter_champs($e) . ' champ(s)';
                $valeurs = (isset($e['options']['champs']) && is_array($e['options']['champs'])) ? $e['options']['champs'] : [];
                if ($valeurs) {
                    $titre .= ', ' . count($valeurs) . ' valeur(s) des pages de tarifs';
                }
                if (!empty($e['annulee_le'])) {
                    $titre .= ' — ANNULÉE le ' . self::date($e['annulee_le']) . ' par ' . (isset($e['annulee_par']) ? $e['annulee_par'] : '');
                }
                echo '<details style="max-width:1100px;margin:6px 0;"><summary>' . esc_html($titre) . '</summary>';
                echo '<table class="widefat striped"><thead><tr><th>' . esc_html('Fiche') . '</th><th>' . esc_html('Code') . '</th><th>' . esc_html('Champ')
                    . '</th><th>' . esc_html('Avant') . '</th><th>' . esc_html('Après') . '</th></tr></thead><tbody>';
                foreach ($e['fiches'] as $id => $fiche) {
                    foreach ($fiche['champs'] as $champ => $c) {
                        echo '<tr><td>' . self::lien_fiche($id, isset($fiche['titre']) ? $fiche['titre'] : '') . '</td><td><code>' . esc_html(isset($fiche['code']) ? $fiche['code'] : '') . '</code></td><td>'
                            . esc_html(isset($libelles[$champ]) ? $libelles[$champ][2] : $champ) . '</td><td>' . self::valeur($c['avant']) . '</td><td>' . self::valeur($c['apres']) . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput
                    }
                }
                foreach ($valeurs as $champ => $c) {
                    if (!is_array($c)) {
                        continue;
                    }
                    echo '<tr><td>' . esc_html(Sresa_Tarifs::page_de($champ) === 'pass' ? 'Pass Bureau' : 'Tarifs S-PACE') . '</td><td><code>' . esc_html((string) $champ) . '</code></td><td>'
                        . esc_html(isset($c['libelle']) ? (string) $c['libelle'] : '') . '</td><td>' . self::valeur(isset($c['avant']) ? $c['avant'] : null) . '</td><td>' . self::valeur(isset($c['apres']) ? $c['apres'] : null) . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput
                }
                echo '</tbody></table></details>';
            }
        }

        echo '<h2>' . esc_html('Réglage') . '</h2><form method="post" action="options.php">';
        settings_fields('space_reservation_synchro');
        echo '<table class="form-table"><tr><th scope="row"><label for="sresa_synchro_types">' . esc_html('Types de contenu des fiches') . '</label></th><td>'
            . '<input type="text" class="regular-text" id="sresa_synchro_types" name="' . esc_attr(Sresa_Synchro_WP::OPTION_TYPES) . '" value="'
            . esc_attr((string) get_option(Sresa_Synchro_WP::OPTION_TYPES, '')) . '" placeholder="project">'
            . '<p class="description">' . esc_html('Identifiants des types de contenu qui portent les fiches, séparés par une virgule. Vide : toutes les pages et contenus publics qui portent le champ « ' . Sresa_Synchro::CHAMP_CODE . ' ». Renseigné : toutes les fiches de ces types sont lues, même sans code (elles apparaissent alors au rapprochement).') . '</p>'
            . '</td></tr>';
        // (2.7.0) La clé d'API du serveur : champ de mot de passe TOUJOURS VIDE — la clé enregistrée n'est jamais réécrite dans la page.
        echo '<tr><th scope="row"><label for="sresa_synchro_cle">' . esc_html('Clé d\'API du serveur') . '</label></th><td>';
        if (Sresa_Tarifs_WP::cle_par_constante()) {
            echo '<p>' . esc_html('Définie dans wp-config.php (constante ' . Sresa_Tarifs_WP::CONSTANTE_CLE . ') : elle ne se saisit pas ici.') . '</p>';
        } else {
            $posee = Sresa_Tarifs_WP::cle_serveur() !== '';
            echo '<input type="password" class="regular-text" id="sresa_synchro_cle" name="' . esc_attr(Sresa_Tarifs_WP::OPTION_CLE) . '" value="" autocomplete="new-password">'
                . '<p class="description">' . esc_html($posee
                    ? 'Une clé est enregistrée. Elle n\'est jamais réaffichée. Laissez vide pour la garder ; saisissez-en une autre pour la remplacer.'
                    : 'Aucune clé propre au serveur n\'est enregistrée : la synchronisation utilise la clé du tunnel.') . '</p>'
                . '<label><input type="checkbox" name="' . esc_attr(Sresa_Tarifs_WP::CASE_EFFACER) . '" value="1"> ' . esc_html('Effacer la clé enregistrée') . '</label>'
                . '<p class="description">' . esc_html('Cette clé sert aux seules lectures faites par le serveur (synchronisation et contrôle quotidien). Elle ne part dans aucune page ni aucun script. Elle peut aussi être posée dans wp-config.php : define(\'' . Sresa_Tarifs_WP::CONSTANTE_CLE . '\', \'…\');') . '</p>';
        }
        echo '</td></tr></table>';
        submit_button('Enregistrer le réglage');
        echo '</form>';
    }

    /** (2.7.0) Onglets « Tarifs S-PACE » et « Pass Bureau » : les valeurs enregistrées, en lecture seule. */
    private static function page_valeurs($page) {
        $titres = Sresa_Tarifs_WP::pages();
        echo '<p>' . esc_html('Cette page ne modifie rien. Elle montre les valeurs de « ' . $titres[$page][0] . ' » telles que la dernière synchronisation les a écrites. Dernière synchronisation : '
            . self::date(get_option(Sresa_Synchro_WP::OPTION_DERNIERE, 0)) . '.') . '</p>';
        $valeurs = Sresa_Tarifs_WP::valeurs($page);
        if (!$valeurs) {
            echo '<p><em>' . esc_html('Aucune valeur n\'a encore été synchronisée. Onglet « Synchronisation » : « Synchroniser depuis Vigie », puis « Appliquer ».') . '</em></p>';
            return;
        }
        echo '<table class="widefat striped" style="max-width:1100px;"><thead><tr><th>' . esc_html('Valeur') . '</th><th>' . esc_html('Champ (à lire avec get_field(…, \'option\'))')
            . '</th><th>' . esc_html('Valeur enregistrée') . '</th></tr></thead><tbody>';
        foreach ($valeurs as $champ => $v) {
            echo '<tr><td>' . esc_html($v['libelle']) . '</td><td><code>' . esc_html($champ) . '</code></td><td>' . self::valeur($v['valeur']) . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput
        }
        echo '</tbody></table>';
    }

    private static function page_rapprochement() {
        $lu = Sresa_Synchro_WP::catalogue();
        if ($lu['catalogue'] === null) {
            echo '<div class="notice notice-error inline"><p>' . esc_html('Vigie n\'a pas répondu : le rapprochement ne peut pas être affiché. Rien n\'est modifié. Réessayez dans quelques minutes.') . '</p></div>';
            return;
        }
        if ($lu['etat'] !== 'frais') {
            echo '<div class="notice notice-warning inline"><p>' . esc_html('Vigie n\'a pas répondu à l\'instant : cette page montre la dernière liste connue.') . '</p></div>';
        }
        $r = Sresa_Synchro::rapprocher(Sresa_Synchro_WP::fiches(), $lu['catalogue']);
        echo '<p>' . esc_html('Cette page ne modifie rien. Elle montre ce qui ne se rejoint pas entre les fiches du site et les espaces de Vigie.') . '</p>';

        $motifs = ['vide' => 'pas de code', 'inconnu' => 'code inconnu de Vigie', 'double' => 'code porté par plusieurs espaces dans Vigie'];
        echo '<h2>' . esc_html('Fiches sans espace (' . count($r['fiches_sans_espace']) . ')') . '</h2>';
        if ($r['fiches_sans_espace']) {
            echo '<table class="widefat striped" style="max-width:900px;"><thead><tr><th>' . esc_html('Fiche') . '</th><th>' . esc_html('Code enregistré') . '</th><th>' . esc_html('Pourquoi') . '</th></tr></thead><tbody>';
            foreach ($r['fiches_sans_espace'] as $f) {
                echo '<tr><td>' . self::lien_fiche($f['id'], $f['titre']) . '</td><td>' . self::valeur($f['code']) . '</td><td>' . esc_html($motifs[$f['motif']]) . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput
            }
            echo '</tbody></table>';
        } else {
            echo '<p><em>' . esc_html('Aucune.') . '</em></p>';
        }

        echo '<h2>' . esc_html('Espaces de Vigie sans fiche (' . count($r['espaces_sans_fiche']) . ')') . '</h2>';
        if ($r['espaces_sans_fiche']) {
            echo '<table class="widefat striped" style="max-width:900px;"><thead><tr><th>' . esc_html('Code') . '</th><th>' . esc_html('Nom') . '</th><th>' . esc_html('Type') . '</th><th>' . esc_html('Réservable en ligne') . '</th></tr></thead><tbody>';
            foreach ($r['espaces_sans_fiche'] as $e) {
                echo '<tr><td><code>' . esc_html($e['code']) . '</code></td><td>' . esc_html($e['nom']) . '</td><td>' . esc_html($e['type']) . '</td><td>' . esc_html($e['reservable'] ? 'oui' : 'non') . '</td></tr>';
            }
            echo '</tbody></table>';
        } else {
            echo '<p><em>' . esc_html('Aucun.') . '</em></p>';
        }

        echo '<h2>' . esc_html('Titres différents (' . count($r['titres_differents']) . ')') . '</h2>';
        echo '<p>' . esc_html('Signalés seulement : le titre d\'une fiche n\'est jamais modifié par la synchronisation. La casse n\'est pas comparée.') . '</p>';
        if ($r['titres_differents']) {
            echo '<table class="widefat striped" style="max-width:900px;"><thead><tr><th>' . esc_html('Fiche (titre du site)') . '</th><th>' . esc_html('Code') . '</th><th>' . esc_html('Nom dans Vigie') . '</th></tr></thead><tbody>';
            foreach ($r['titres_differents'] as $t) {
                echo '<tr><td>' . self::lien_fiche($t['id'], $t['titre']) . '</td><td><code>' . esc_html($t['code']) . '</code></td><td>' . esc_html($t['nom']) . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput
            }
            echo '</tbody></table>';
        } else {
            echo '<p><em>' . esc_html('Aucun.') . '</em></p>';
        }

        if ($r['codes_partages']) {
            echo '<h2>' . esc_html('Codes portés par plusieurs fiches (' . count($r['codes_partages']) . ')') . '</h2><p>'
                . esc_html('Ce n\'est pas une erreur : une fiche « salle » et une fiche « bureau » du même lieu peuvent porter le même code.') . '</p><ul>';
            foreach ($r['codes_partages'] as $code => $ids) {
                echo '<li><code>' . esc_html((string) $code) . '</code> : ' . esc_html(count($ids) . ' fiches (nos ' . implode(', ', array_map('intval', $ids)) . ')') . '</li>';
            }
            echo '</ul>';
        }
    }
}
