<?php
/**
 * Plugin Name: S-PACE Réservation
 * Description: Tunnel de réservation en ligne S-PACE Business Center — shortcode [space_reservation]. Shortcode [space_mon_espace] : espace client complet, sur le site (email → lien → réservations), avec bouton « Nouvelle réservation » vers le tunnel. Shortcode [space_disponibilite] : prochaine date libre d'une salle. Page de réglages : liste des salles réservables avec shortcode prêt à copier. Consomme l'API S-RESA (bloc 9 de la spec).
 * Version: 2.7.22
 * Author: S-PACE Business Center
 * Text Domain: space-reservation
 * Update URI: https://github.com/SPACEVIgie/public
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * (2.7.11, PLAN 1.1050) UN SEUL exemplaire à la fois. Deux dossiers du plugin actifs ensemble
 * déclaraient deux fois les mêmes fonctions : erreur fatale, site arrêté. Un second exemplaire ne
 * charge plus rien, refuse son activation en disant pourquoi, et prévient dans l'administration.
 * 🔴 Tout le reste du fichier est dans le « else » : PHP déclare les fonctions de premier niveau AVANT
 * d'exécuter la première ligne, un simple « return » ici arriverait trop tard.
 */
if (defined('SPACE_RESERVATION_VERSION') || function_exists('space_reservation_register_settings')) :
    register_activation_hook(__FILE__, static function () {
        wp_die(
            esc_html('Une autre version du plugin « S-PACE Réservation » est déjà active. Désactivez-la d\'abord, puis activez celle-ci.'),
            esc_html('S-PACE Réservation'),
            ['back_link' => true]
        );
    });
    add_action('admin_notices', static function () {
        if (current_user_can('activate_plugins')) {
            echo '<div class="notice notice-error"><p>' . esc_html('Deux versions du plugin « S-PACE Réservation » sont actives. Une seule fonctionne : désactivez l\'autre dans la page Extensions.') . '</p></div>';
        }
    });
else :

define('SPACE_RESERVATION_VERSION', '2.7.22');
// Espace client S-RESA HISTORIQUE (portail Vigie, autre domaine) — repli UNIQUEMENT : n'est plus
// utilisé quand SPACE_RESERVATION_OPTION_ESPACE_CLIENT_URL (réglage ci-dessous) est renseigné.
// Conservé pour ne rien casser tant qu'Olivier n'a pas créé la page « Mon espace » du site.
define('SPACE_RESERVATION_ESPACE_CLIENT_URL', 'https://portail.s-pace.fr/sresa/espace-client/');
define('SPACE_RESERVATION_OPTION_API_URL', 'space_reservation_api_url');
define('SPACE_RESERVATION_DEFAULT_API_URL', 'https://portail.s-pace.fr/sresa/api');
// §17.15 — clé d'API par installation. Optionnelle pendant la transition (le serveur accepte un
// appel sans clé mais le journalise). La clé IDENTIFIE l'installation et sert d'accroche au
// rate-limit ; elle n'authentifie pas (un tunnel public l'expose forcément côté navigateur).
define('SPACE_RESERVATION_OPTION_API_KEY', 'space_reservation_api_key');
// (24/08) « Ce qui se passe sur le site reste sur le site » — le lien « Déjà client ? » du tunnel
// (étape 1) et le shortcode [space_mon_espace] doivent rester sur s-pace.fr. Deux réglages :
//   - ESPACE_CLIENT_URL : où mène « Déjà client ? Retrouvez vos réservations » (tunnel, étape 1).
//     Normalement l'URL de la page WordPress qui porte [space_mon_espace]. Vide → repli sur
//     l'espace client Vigie historique (portail.s-pace.fr), comportement identique à avant ce réglage.
//   - MAGIC_RETURN_URL : où le lien reçu par email (depuis [space_mon_espace]) doit ramener le
//     client. Vide → repli sur la page qui contient le shortcode (cas normal, rien à régler) ; à
//     renseigner seulement si cette page n'est pas la bonne URL canonique (proxy, AMP…).
define('SPACE_RESERVATION_OPTION_ESPACE_CLIENT_URL', 'space_reservation_espace_client_url');
define('SPACE_RESERVATION_OPTION_MAGIC_RETURN_URL', 'space_reservation_magic_return_url');
// (1.6.0) URL de la page qui porte [space_reservation] — sert au bouton « Nouvelle réservation »
// affiché dans [space_mon_espace]. Vide → le bouton ne s'affiche PAS (pas de destination devinée :
// une URL fausse enverrait le client sur une page 404, un bouton absent ne casse rien).
define('SPACE_RESERVATION_OPTION_RESERVATION_URL', 'space_reservation_reservation_url');
// (B1bis) Adresse de la page de contact du site — destination du lien « Nous contacter » du repli
// sans JavaScript (Sresa_Rendu::repli_sans_script). Jamais enregistrée → la valeur par défaut ;
// enregistrée vide → le texte de repli sort sans lien (jamais un lien mort).
define('SPACE_RESERVATION_OPTION_CONTACT_URL', 'space_reservation_contact_url');
define('SPACE_RESERVATION_DEFAULT_CONTACT_URL', '/nous-contacter/');
// (C1b) Adresse de la page qui liste les bureaux disponibles — destination du lien « Voir les
// bureaux disponibles » ([space_lien_disponibles]). Vide par défaut → le lien ne s'affiche pas.
define('SPACE_RESERVATION_OPTION_DISPONIBLES_URL', 'space_reservation_disponibles_url');
// (30/08, 1.8.0) Module partagé — [space_mon_espace] charge désormais AUSSI ce script externe,
// AVANT assets/mon-espace.js (dépendance wp_enqueue_script, cf. space_mon_espace_enqueue_assets
// ci-dessous). C'est le MÊME fichier que la page autonome S-RESA (portail.s-pace.fr/sresa/
// espace-client.js) : il porte window.SresaEspaceClientCore (gestes « Modifier l'effectif »/
// « Supprimer un jour » + vocabulaire traduit), pour que mon-espace.js n'ait plus à les recopier
// (cf. incident du 29/08 : un renommage de champs suivi côté serveur, jamais dans le plugin).
// Réglable comme les autres URL du plugin (même patron) au cas où le domaine du portail change.
define('SPACE_RESERVATION_OPTION_ESPACE_CLIENT_CORE_URL', 'space_reservation_espace_client_core_url');
define('SPACE_RESERVATION_DEFAULT_ESPACE_CLIENT_CORE_URL', 'https://portail.s-pace.fr/sresa/espace-client.js');

/**
 * Mises à jour automatiques depuis les Releases du dépôt public GitHub SPACEVIgie/public.
 */
require_once __DIR__ . '/includes/github-updater.php';
if (is_admin()) {
    new SPR_GitHub_Updater(__FILE__, 'SPACEVIgie/public', SPACE_RESERVATION_VERSION);
}

/**
 * Socle de rendu : paramètres communs (attributs de shortcode, paramètres d'adresse) et rendu
 * serveur de base (bloc de montage, lecture d'une route publique avec cache, repli sans script).
 */
require_once __DIR__ . '/includes/class-sresa-parametres.php';
require_once __DIR__ . '/includes/class-sresa-rendu.php';

/**
 * (C1a) Synchronisation Vigie → fiches : logique pure, branchement WordPress / ACF, administration.
 * Aucune écriture automatique : un bouton manuel (Réglages → S-PACE Synchronisation Vigie) ; la
 * tâche quotidienne ne fait que COMPTER les fiches en écart. La clé d'API reste côté serveur.
 */
require_once __DIR__ . '/includes/class-sresa-synchro.php';
require_once __DIR__ . '/includes/class-sresa-synchro-wp.php';
require_once __DIR__ . '/includes/class-sresa-synchro-admin.php';
// (2.7.0) Pages d'options « Tarifs S-PACE » et « Pass Bureau », groupe « Éditorial » des fiches, clé
// d'API propre au serveur : logique pure, puis branchement WordPress / ACF. Même bouton manuel.
require_once __DIR__ . '/includes/class-sresa-tarifs.php';
require_once __DIR__ . '/includes/class-sresa-tarifs-wp.php';
Sresa_Synchro_WP::brancher();
Sresa_Tarifs_WP::brancher();
if (is_admin()) {
    Sresa_Synchro_Admin::brancher();
}
register_deactivation_hook(__FILE__, ['Sresa_Synchro_WP', 'deplanifier']);

/**
 * (C1b) État de disponibilité sur les fiches : [space_etat_disponibilite] et [space_lien_disponibles].
 * Rendu serveur, sans script : ils lisent le champ « sresa_disponibilite » que la synchronisation
 * ci-dessus a écrit sur la fiche. Aucun appel à l'API au rendu d'une page.
 */
require_once __DIR__ . '/includes/class-sresa-disponibilite.php';
Sresa_Disponibilite::brancher();

/**
 * (C1b-bis) Valeurs de fiche au format français : [space_valeur champ="sresa_…"]. Rendu serveur,
 * sans script ni feuille de style : il lit un champ « sresa_… » de la fiche (liste fermée) et le
 * met en forme à l'affichage — la valeur enregistrée, elle, garde son point décimal.
 */
require_once __DIR__ . '/includes/class-sresa-valeur.php';
Sresa_Valeur::brancher();

/**
 * (C1e) Nombres des fiches au format français SANS shortcode : sur une page publique, la lecture
 * d'un champ numérique « sresa_… » (liste fermée de Sresa_Valeur) rend « 12,50 » au lieu de
 * « 12.5 » — les modules du site n'ont rien à changer. La valeur enregistrée garde son point ;
 * l'administration, la synchronisation, REST, les tâches planifiées et WP-CLI la lisent telle quelle.
 */
require_once __DIR__ . '/includes/class-sresa-affichage.php';
Sresa_Affichage::brancher();

/**
 * (C3) Shortcode unique [sresa affichage="…"] — premier affichage : la barre de réservation de la
 * page d'accueil, [sresa affichage="barre"]. Elle ouvre la page Réserver avec le type, la date, la
 * durée et l'effectif dans l'adresse ; le tunnel les lit et lance la recherche. Aucun prix.
 */
require_once __DIR__ . '/includes/class-sresa-shortcode.php';
Sresa_Shortcode::brancher();

/**
 * Tarifs et Pass sur les pages du site : [sresa_option], [sresa_tarifs] et [sresa_pass]. Rendu serveur, sans script ni feuille de style : lecture
 * des options « sresa_tarifs_… » et « sresa_pass_… » que la synchronisation ci-dessus a écrites
 * (liste blanche). Aucun appel à l'API ni à ACF au rendu d'une page, aucune écriture.
 */
require_once __DIR__ . '/includes/class-sresa-blocs.php';
Sresa_Blocs::brancher();

// Un <div> de montage ne reste pas dans le <p> ou le <span> où l'éditeur a posé le shortcode :
// après le rendu des shortcodes (the_content, priorité 11) et sur les modèles du Theme Builder.
add_filter('the_content', ['Sresa_Rendu', 'deballer'], 12);
add_filter('et_builder_render_layout', ['Sresa_Rendu', 'deballer'], 999);

/**
 * Réglages : URL de base de l'API S-RESA (le plugin ne stocke aucune donnée client — tout transite
 * directement vers l'API S-RESA côté navigateur), plus les deux URL du parcours espace client
 * (§ « ce qui se passe sur le site reste sur le site », ajout 1.5.0).
 *
 * (B1bis) Les trois adresses de PAGES du site (Nous contacter, Réserver, Mon espace) acceptent une
 * adresse complète (http ou https) ou relative au site (« /reserver/ »). Leur lecture passe par
 * Sresa_Parametres::url_contact(), url_reserver() et url_mon_espace() — nulle part ailleurs.
 * Une adresse relative est ENREGISTRÉE telle que saisie ; c'est la lecture qui la complète par
 * l'adresse du site (home_url), jamais l'enregistrement.
 * (C1b) Une quatrième adresse suit exactement ce modèle : « Voir les bureaux disponibles »
 * (Sresa_Parametres::url_bureaux_disponibles()), vide par défaut.
 */
function space_reservation_sanitize_url_page($valeur, $option, $libelle, $defaut = '') {
    $url = Sresa_Parametres::nettoyer_url_page($valeur);
    if ($url !== null) {
        return $url;
    }
    // Saisie qui n'est pas une adresse acceptable : rien n'est deviné, la valeur précédente reste.
    if (function_exists('add_settings_error')) {
        add_settings_error($option, $option . '_invalide', esc_html(
            $libelle . ' : adresse non reconnue, la valeur précédente est conservée. '
            . 'Saisissez une adresse complète (https://…) ou relative au site (/page/).'
        ));
    }
    $precedente = Sresa_Parametres::nettoyer_url_page(get_option($option, $defaut));
    return $precedente === null ? '' : $precedente;
}

function space_reservation_sanitize_contact_url($valeur) {
    return space_reservation_sanitize_url_page($valeur, SPACE_RESERVATION_OPTION_CONTACT_URL, 'Lien « Nous contacter »', SPACE_RESERVATION_DEFAULT_CONTACT_URL);
}

function space_reservation_sanitize_reservation_url($valeur) {
    return space_reservation_sanitize_url_page($valeur, SPACE_RESERVATION_OPTION_RESERVATION_URL, 'URL de la page de réservation');
}

function space_reservation_sanitize_espace_client_url($valeur) {
    return space_reservation_sanitize_url_page($valeur, SPACE_RESERVATION_OPTION_ESPACE_CLIENT_URL, "URL de l'espace client");
}

function space_reservation_sanitize_disponibles_url($valeur) {
    return space_reservation_sanitize_url_page($valeur, SPACE_RESERVATION_OPTION_DISPONIBLES_URL, 'Lien « Voir les bureaux disponibles »');
}

function space_reservation_register_settings() {
    register_setting('space_reservation', SPACE_RESERVATION_OPTION_API_URL, [
        'type' => 'string',
        'sanitize_callback' => 'esc_url_raw',
        'default' => SPACE_RESERVATION_DEFAULT_API_URL,
    ]);
    register_setting('space_reservation', SPACE_RESERVATION_OPTION_API_KEY, [
        'type' => 'string',
        'sanitize_callback' => 'sanitize_text_field',
        'default' => '',
    ]);
    register_setting('space_reservation', SPACE_RESERVATION_OPTION_ESPACE_CLIENT_URL, [
        'type' => 'string',
        'sanitize_callback' => 'space_reservation_sanitize_espace_client_url',
        'default' => '',
    ]);
    register_setting('space_reservation', SPACE_RESERVATION_OPTION_MAGIC_RETURN_URL, [
        'type' => 'string',
        'sanitize_callback' => 'esc_url_raw',
        'default' => '',
    ]);
    register_setting('space_reservation', SPACE_RESERVATION_OPTION_RESERVATION_URL, [
        'type' => 'string',
        'sanitize_callback' => 'space_reservation_sanitize_reservation_url',
        'default' => '',
    ]);
    register_setting('space_reservation', SPACE_RESERVATION_OPTION_CONTACT_URL, [
        'type' => 'string',
        'sanitize_callback' => 'space_reservation_sanitize_contact_url',
        'default' => SPACE_RESERVATION_DEFAULT_CONTACT_URL,
    ]);
    register_setting('space_reservation', SPACE_RESERVATION_OPTION_DISPONIBLES_URL, [
        'type' => 'string',
        'sanitize_callback' => 'space_reservation_sanitize_disponibles_url',
        'default' => '',
    ]);
    register_setting('space_reservation', SPACE_RESERVATION_OPTION_ESPACE_CLIENT_CORE_URL, [
        'type' => 'string',
        'sanitize_callback' => 'esc_url_raw',
        'default' => SPACE_RESERVATION_DEFAULT_ESPACE_CLIENT_CORE_URL,
    ]);
    // (C1e) « Afficher les nombres au format français » : « 1 » ou « 0 », activé par défaut.
    register_setting('space_reservation', Sresa_Affichage::OPTION, [
        'type' => 'string',
        'sanitize_callback' => ['Sresa_Affichage', 'nettoyer_reglage'],
        'default' => '1',
    ]);
    // (2.7.1) « Afficher la mention du Pass Bureau » : « 1 » ou « 0 », DÉSACTIVÉ par défaut.
    register_setting('space_reservation', Sresa_Blocs::OPTION_MENTION_PASS, [
        'type' => 'string',
        'sanitize_callback' => ['Sresa_Blocs', 'nettoyer_reglage_mention'],
        'default' => '0',
    ]);
}
add_action('admin_init', 'space_reservation_register_settings');

/**
 * (1.6.0) Liste des espaces RÉSERVABLES, lue EN DIRECT sur l'API S-RESA (GET /tunnel/espaces —
 * jamais une liste saisie en dur ici : « les bureaux restent réservables, mais ça change dans le
 * temps », décision Olivier). Sert la section « Salles » de la page de réglages, pour qu'Olivier
 * n'ait pas besoin d'aller chercher un code d'espace ailleurs pour écrire un shortcode
 * [space_disponibilite]. Retourne soit la liste (array), soit WP_Error/null si l'API n'a pas
 * répondu correctement — DISTINGUÉ explicitement d'une liste vide, jamais confondu avec elle.
 */
function space_reservation_recuperer_espaces_reservables() {
    $api_url = untrailingslashit(get_option(SPACE_RESERVATION_OPTION_API_URL, SPACE_RESERVATION_DEFAULT_API_URL));
    $api_key = (string) get_option(SPACE_RESERVATION_OPTION_API_KEY, '');
    $headers = [];
    if ($api_key !== '') {
        $headers['X-Space-Api-Key'] = $api_key;
    }
    $response = wp_remote_get($api_url . '/tunnel/espaces', [
        'timeout' => 6,
        'headers' => $headers,
    ]);
    if (is_wp_error($response)) {
        return null;
    }
    if (wp_remote_retrieve_response_code($response) !== 200) {
        return null;
    }
    $data = json_decode(wp_remote_retrieve_body($response), true);
    if (!is_array($data) || !isset($data['espaces']) || !is_array($data['espaces'])) {
        return null;
    }
    return $data['espaces'];
}

function space_reservation_add_settings_page() {
    add_options_page(
        'S-PACE Réservation',
        'S-PACE Réservation',
        'manage_options',
        'space-reservation',
        'space_reservation_render_settings_page'
    );
}
add_action('admin_menu', 'space_reservation_add_settings_page');

// Liste des shortcodes du plugin, à UN seul endroit (§ demande Olivier, page de réglages) — un
// shortcode ajouté demain n'a qu'une ligne à ajouter ici pour apparaître dans le tableau.
function space_reservation_liste_shortcodes() {
    return [
        [
            'shortcode' => '[space_reservation]',
            'role' => "Le tunnel de réservation complet (recherche, salle, options, paiement ou devis). À placer sur la page « Réserver » du site.",
        ],
        [
            'shortcode' => '[space_mon_espace]',
            'role' => "L'espace client complet, sur le site : email → lien reçu → liste des réservations → détail → demande d'annulation, modification de l'effectif et suppression d'un jour, avec un bouton « Nouvelle réservation » (si l'URL de la page de réservation est renseignée ci-dessous). À placer sur une page dédiée (ex. « Mon espace »).",
        ],
        [
            'shortcode' => '[space_disponibilite salle="CODE" tunnel="https://…/reserver/"]',
            'role' => "Sur la page d'une salle : le visiteur choisit une durée parmi celles que la salle accepte, la prochaine date libre s'affiche en HT et TTC, avec un calendrier (« Voir un calendrier ») et un bouton « Réserver » vers le tunnel préempli — l'attribut tunnel est facultatif si « URL de la page de réservation » est renseignée ci-dessous.",
        ],
        [
            'shortcode' => '[space_etat_disponibilite]',
            'role' => "Sur la fiche d'un espace : affiche « Disponible » ou « Bientôt disponible » d'après la dernière synchronisation Vigie appliquée, et rien du tout dans les autres cas. Ni date, ni prix, ni bouton. L'attribut id (facultatif) désigne une autre fiche par son numéro.",
        ],
        [
            'shortcode' => '[space_lien_disponibles quand="non-libre"]',
            'role' => "Le lien « Voir les bureaux disponibles », vers l'adresse réglée ci-dessous. quand=\"non-libre\" (par défaut) : seulement si l'espace de la fiche n'est pas disponible ; quand=\"toujours\" : dans tous les cas. Rien ne s'affiche tant que l'adresse n'est pas renseignée.",
        ],
        [
            'shortcode' => '[sresa affichage="barre"]',
            'role' => "La barre de réservation, pour la page d'accueil : « Je réserve » (un bureau ou une salle de réunion), « Effectif », « Quand » (la date, puis la durée comme dans le tunnel), et un bouton qui ouvre la page de réservation déjà remplie, recherche lancée. Aucun prix. Attributs facultatifs : type=\"bureau\" ou \"salle\" (présélection), duree=\"journee\", \"demi_journee\" ou \"heure\" (présélection), cta=\"…\" (texte du bouton), cible=\"/reserver/\" (la page de réservation ; par défaut, l'adresse réglée ci-dessus — sans l'une ni l'autre, la barre ne s'affiche pas).",
        ],
        [
            'shortcode' => '[space_valeur champ="sresa_prix_journee_ht"]',
            'role' => "Sur la fiche d'un espace : un prix, la surface, la capacité, la remise ou le délai du tarif non remboursable, écrit à la française avec son unité (« 12,50 € HT », « 1 250 € HT », « 18,50 m² », « 21 jours »). Rien ne s'affiche si le champ est vide. Attributs facultatifs : decimales=\"0\" ou \"2\" pour forcer ; suffixe=\"\" pour retirer l'unité ; id pour désigner une autre fiche par son numéro.",
        ],
        [
            'shortcode' => '[sresa_option champ="sresa_tarifs_nr_delai_min_jours"]',
            'role' => "Une valeur des pages « Tarifs S-PACE » et « Pass Bureau » (synchronisées depuis Vigie), seule, là où le shortcode est posé. format=\"prix\" l'écrit à la française, sans symbole (« 78,75 », « 180 »). Seuls les champs « sresa_tarifs_… » et « sresa_pass_… » se lisent — leur nom exact figure dans Réglages → S-PACE Synchronisation Vigie. Rien ne s'affiche si le champ est vide. Fonctionne sans le réglage « ACF Shortcode ».",
        ],
        [
            'shortcode' => '[sresa_tarifs]',
            'role' => "La grille des tarifs : un bloc par taille (prix standard et prix non remboursable à l'heure, à la demi-journée et à la journée, en HT, avec le délai du tarif non remboursable), puis les pauses et les aménagements. Une taille ajoutée, retirée ou renommée dans Vigie suit à la synchronisation suivante. Attributs facultatifs : taille=\"bureau\" (cette taille seule, sans les options) ; ordre=\"…\" (noms courts séparés par des virgules ; sans lui, ordre alphabétique). Une valeur vide n'est pas affichée. Aucune mise en forme : classes « sresa-tarifs… ».",
        ],
        [
            'shortcode' => '[sresa_pass]',
            'role' => "Les Pass en vente : un bloc par Pass (nom, descriptif, lignes, durée d'engagement, prix mensuel HT avec et sans engagement, et leur TTC s'il est enregistré — il n'est jamais calculé). Un Pass ajouté, retiré ou renommé dans Vigie suit à la synchronisation suivante. Attributs facultatifs : nom=\"…\" (ce Pass seul) ; ordre=\"…\" (noms courts séparés par des virgules ; sans lui, ordre alphabétique). Aucune mise en forme : classes « sresa-pass… ».",
        ],
    ];
}

function space_reservation_render_settings_page() {
    if (!current_user_can('manage_options')) {
        return;
    }
    ?>
    <div class="wrap">
        <h1>S-PACE Réservation</h1>
        <form method="post" action="options.php">
            <?php settings_fields('space_reservation'); ?>
            <table class="form-table">
                <tr>
                    <th scope="row"><label for="space_reservation_api_url">URL de l'API S-RESA</label></th>
                    <td>
                        <input type="url" id="space_reservation_api_url" name="<?php echo esc_attr(SPACE_RESERVATION_OPTION_API_URL); ?>"
                               value="<?php echo esc_attr(get_option(SPACE_RESERVATION_OPTION_API_URL, SPACE_RESERVATION_DEFAULT_API_URL)); ?>"
                               class="regular-text" placeholder="https://portail.s-pace.fr/sresa/api">
                        <p class="description">Base de l'API S-RESA (sans slash final). Tous les shortcodes de ce plugin l'utilisent pour leurs requêtes.</p>
                    </td>
                </tr>
                <tr>
                    <th scope="row"><label for="space_reservation_api_key">Clé d'API</label></th>
                    <td>
                        <input type="text" id="space_reservation_api_key" name="<?php echo esc_attr(SPACE_RESERVATION_OPTION_API_KEY); ?>"
                               value="<?php echo esc_attr(get_option(SPACE_RESERVATION_OPTION_API_KEY, '')); ?>"
                               class="regular-text" autocomplete="off" placeholder="fournie par S-PACE">
                        <p class="description">Clé d'API fournie par S-PACE, propre à cette installation. Obligatoire : l'API la demande
                        pour la recherche de disponibilité et presque tout le tunnel de réservation. Laissée vide, ces demandes
                        sont refusées (erreur 403) et la réservation en ligne ne fonctionne pas ; seul « Mon espace » n'est pas
                        concerné. Elle identifie l'installation et protège l'API contre les usages abusifs.</p>
                    </td>
                </tr>
                <tr>
                    <th scope="row"><label for="space_reservation_espace_client_url">URL de l'espace client (page « Mon espace »)</label></th>
                    <td>
                        <input type="text" id="space_reservation_espace_client_url" name="<?php echo esc_attr(SPACE_RESERVATION_OPTION_ESPACE_CLIENT_URL); ?>"
                               value="<?php echo esc_attr(get_option(SPACE_RESERVATION_OPTION_ESPACE_CLIENT_URL, '')); ?>"
                               class="regular-text" placeholder="https://s-pace.fr/mon-espace/">
                        <p class="description">L'URL de la page qui porte le shortcode <code>[space_mon_espace]</code> — c'est là que mène
                        le lien « Déjà client ? Retrouvez vos réservations » affiché à l'étape 1 du tunnel <code>[space_reservation]</code>.
                        <strong>Si ce champ est vide, ce lien renvoie vers l'espace client S-RESA historique, sur un autre domaine
                        (<code><?php echo esc_html(SPACE_RESERVATION_ESPACE_CLIENT_URL); ?></code>)</strong> — le client quitte alors le site,
                        comportement identique à avant ce réglage. Renseignez-le dès que la page « Mon espace » existe.
                        Adresse complète (<code>https://…</code>) ou relative au site (<code>/mon-espace/</code>).</p>
                    </td>
                </tr>
                <tr>
                    <th scope="row"><label for="space_reservation_magic_return_url">URL de retour du lien magique</label></th>
                    <td>
                        <input type="url" id="space_reservation_magic_return_url" name="<?php echo esc_attr(SPACE_RESERVATION_OPTION_MAGIC_RETURN_URL); ?>"
                               value="<?php echo esc_attr(get_option(SPACE_RESERVATION_OPTION_MAGIC_RETURN_URL, '')); ?>"
                               class="regular-text" placeholder="https://s-pace.fr/mon-espace/">
                        <p class="description">Où le lien reçu par email (envoyé par <code>[space_mon_espace]</code>) ramène le client
                        après qu'il a cliqué. <strong>Si ce champ est vide, le lien ramène vers la page qui contient le shortcode
                        (cas normal — il n'y a en général rien à régler ici).</strong> Ne renseigner que pour un cas particulier
                        où cette page n'est pas la bonne URL (par ex. le shortcode est servi via une page miroir).</p>
                    </td>
                </tr>
                <tr>
                    <th scope="row"><label for="space_reservation_reservation_url">URL de la page de réservation</label></th>
                    <td>
                        <input type="text" id="space_reservation_reservation_url" name="<?php echo esc_attr(SPACE_RESERVATION_OPTION_RESERVATION_URL); ?>"
                               value="<?php echo esc_attr(get_option(SPACE_RESERVATION_OPTION_RESERVATION_URL, '')); ?>"
                               class="regular-text" placeholder="https://s-pace.fr/reserver/">
                        <p class="description">L'URL de la page qui porte le shortcode <code>[space_reservation]</code> — c'est là que mène
                        le bouton « Nouvelle réservation » affiché dans <code>[space_mon_espace]</code>, le client y arrive
                        toujours identifié (pas besoin de redonner son email). <strong>Si ce champ est vide, le bouton ne
                        s'affiche pas</strong> (plutôt qu'une destination devinée, potentiellement fausse). Renseignez-le dès
                        que la page « Réserver » du site existe.
                        Adresse complète (<code>https://…</code>) ou relative au site (<code>/reserver/</code>).</p>
                    </td>
                </tr>
                <tr>
                    <th scope="row"><label for="space_reservation_contact_url">Lien « Nous contacter »</label></th>
                    <td>
                        <input type="text" id="space_reservation_contact_url" name="<?php echo esc_attr(SPACE_RESERVATION_OPTION_CONTACT_URL); ?>"
                               value="<?php echo esc_attr(get_option(SPACE_RESERVATION_OPTION_CONTACT_URL, SPACE_RESERVATION_DEFAULT_CONTACT_URL)); ?>"
                               class="regular-text" placeholder="<?php echo esc_attr(SPACE_RESERVATION_DEFAULT_CONTACT_URL); ?>">
                        <p class="description">L'adresse de la page de contact du site — c'est là que mène le lien
                        « Nous contacter » affiché à la place d'un module de réservation quand le navigateur du visiteur
                        n'exécute pas JavaScript. Adresse complète (<code>https://…</code>) ou relative au site
                        (<code><?php echo esc_html(SPACE_RESERVATION_DEFAULT_CONTACT_URL); ?></code>).
                        <strong>Si ce champ est vide, le texte s'affiche sans lien.</strong></p>
                    </td>
                </tr>
                <tr>
                    <th scope="row"><label for="space_reservation_disponibles_url">Lien « Voir les bureaux disponibles »</label></th>
                    <td>
                        <input type="text" id="space_reservation_disponibles_url" name="<?php echo esc_attr(SPACE_RESERVATION_OPTION_DISPONIBLES_URL); ?>"
                               value="<?php echo esc_attr(get_option(SPACE_RESERVATION_OPTION_DISPONIBLES_URL, '')); ?>"
                               class="regular-text" placeholder="/bureaux-disponibles/">
                        <p class="description">L'adresse de la page qui liste les bureaux disponibles — c'est là que mène le lien
                        « Voir les bureaux disponibles » rendu par <code>[space_lien_disponibles]</code>.
                        Adresse complète (<code>https://…</code>) ou relative au site (<code>/bureaux-disponibles/</code>).
                        <strong>Si ce champ est vide, le lien ne s'affiche pas.</strong></p>
                    </td>
                </tr>
                <tr>
                    <th scope="row"><label for="space_reservation_espace_client_core_url">URL du module partagé « espace client »</label></th>
                    <td>
                        <input type="url" id="space_reservation_espace_client_core_url" name="<?php echo esc_attr(SPACE_RESERVATION_OPTION_ESPACE_CLIENT_CORE_URL); ?>"
                               value="<?php echo esc_attr(get_option(SPACE_RESERVATION_OPTION_ESPACE_CLIENT_CORE_URL, SPACE_RESERVATION_DEFAULT_ESPACE_CLIENT_CORE_URL)); ?>"
                               class="regular-text" placeholder="<?php echo esc_attr(SPACE_RESERVATION_DEFAULT_ESPACE_CLIENT_CORE_URL); ?>">
                        <p class="description">Script chargé <strong>avant</strong> <code>[space_mon_espace]</code> — il porte les gestes
                        « Modifier l'effectif »/« Supprimer un jour » et le vocabulaire des statuts, partagés avec l'espace client
                        S-RESA historique (même fichier). Ne rien changer sauf indication de S-PACE. Si ce script est indisponible,
                        <code>[space_mon_espace]</code> continue de fonctionner (liste, détail, annulation) — seuls ces deux gestes
                        sont alors masqués.</p>
                    </td>
                </tr>
                <tr>
                    <th scope="row">Nombres des fiches</th>
                    <td>
                        <input type="hidden" name="<?php echo esc_attr(Sresa_Affichage::OPTION); ?>" value="0">
                        <label for="space_reservation_format_francais"><input type="checkbox" id="space_reservation_format_francais" name="<?php echo esc_attr(Sresa_Affichage::OPTION); ?>" value="1"<?php echo Sresa_Affichage::actif() ? ' checked' : ''; ?>>
                        Afficher les nombres au format français</label>
                        <p class="description">Sur les pages publiques, les prix, la surface, la capacité, la remise et le délai des fiches s'affichent avec une virgule et une espace pour les milliers (« 12,50 », « 1 250 ») ; décochez pour revenir au point, la valeur enregistrée ne change dans aucun cas.</p>
                    </td>
                </tr>
                <tr>
                    <th scope="row">Mention du Pass Bureau</th>
                    <td>
                        <input type="hidden" name="<?php echo esc_attr(Sresa_Blocs::OPTION_MENTION_PASS); ?>" value="0">
                        <label for="space_reservation_mention_pass"><input type="checkbox" id="space_reservation_mention_pass" name="<?php echo esc_attr(Sresa_Blocs::OPTION_MENTION_PASS); ?>" value="1"<?php echo Sresa_Blocs::mention_pass_active() ? ' checked' : ''; ?>>
                        Afficher la mention du Pass Bureau</label>
                        <p class="description">Décoché par défaut. Coché, le shortcode <code>[sresa_pass]</code> ajoute sous les Pass la phrase « <?php echo esc_html(Sresa_Blocs::textes()['pass_mention_credit']); ?> ». Aucun prix, aucun lien, aucun bouton ne change.</p>
                    </td>
                </tr>
            </table>
            <?php submit_button(); ?>
        </form>

        <h2>Shortcodes disponibles</h2>
        <table class="widefat striped" style="max-width:900px;">
            <thead><tr><th style="width:320px;">Shortcode</th><th>Ce qu'il fait</th></tr></thead>
            <tbody>
                <?php foreach (space_reservation_liste_shortcodes() as $sc) : ?>
                <tr>
                    <td><code><?php echo esc_html($sc['shortcode']); ?></code></td>
                    <td><?php echo esc_html($sc['role']); ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>

        <h2>Salles réservables</h2>
        <p>Liste lue en direct sur l'API S-RESA (jamais saisie ici à la main) — seules les salles
        <strong>réservables</strong> apparaissent : le serveur refuserait de toute façon une salle qui
        ne l'est pas, en proposer une serait trompeur. Un bureau peut entrer ou sortir de cette liste
        au fil du temps (décision d'exploitation), sans mise à jour du plugin.</p>
        <?php $espaces = space_reservation_recuperer_espaces_reservables(); ?>
        <?php if ($espaces === null) : ?>
            <div class="notice notice-error inline"><p>Liste indisponible, vérifiez la connexion.</p></div>
        <?php elseif (empty($espaces)) : ?>
            <p><em>Aucune salle réservable actuellement.</em></p>
        <?php else : ?>
            <table class="widefat striped" style="max-width:900px;">
                <thead><tr><th>Nom</th><th style="width:100px;">Code</th><th>Shortcode</th></tr></thead>
                <tbody>
                    <?php foreach ($espaces as $e) :
                        $code = isset($e['code']) ? (string) $e['code'] : '';
                        $nom = isset($e['nom']) ? (string) $e['nom'] : '';
                        $shortcode = '[space_disponibilite salle="' . $code . '"]';
                    ?>
                    <tr>
                        <td><?php echo esc_html($nom); ?></td>
                        <td><code><?php echo esc_html($code); ?></code></td>
                        <td>
                            <code class="spr-shortcode-copie"><?php echo esc_html($shortcode); ?></code>
                            <button type="button" class="button button-small spr-btn-copier" data-shortcode="<?php echo esc_attr($shortcode); ?>">Copier</button>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            <script>
            (function () {
                document.querySelectorAll('.spr-btn-copier').forEach(function (btn) {
                    btn.addEventListener('click', function () {
                        var texte = btn.getAttribute('data-shortcode');
                        var termine = function () { var t = btn.textContent; btn.textContent = 'Copié !'; setTimeout(function () { btn.textContent = t; }, 1500); };
                        if (navigator.clipboard && navigator.clipboard.writeText) {
                            navigator.clipboard.writeText(texte).then(termine);
                        }
                    });
                });
            })();
            </script>
        <?php endif; ?>
    </div>
    <?php
}

/**
 * Config commune transmise aux 3 scripts (apiUrl/apiKey) — évite de répéter la même lecture
 * d'options trois fois. pageUrl = URL de la page courante (nettoyée de sa query string), utilisée
 * comme redirection par défaut par le tunnel ET par l'espace client.
 */
function space_reservation_config_commune() {
    return [
        'apiUrl' => untrailingslashit(get_option(SPACE_RESERVATION_OPTION_API_URL, SPACE_RESERVATION_DEFAULT_API_URL)),
        'apiKey' => (string) get_option(SPACE_RESERVATION_OPTION_API_KEY, ''),
        'pageUrl' => untrailingslashit(explode('?', (is_ssl() ? 'https://' : 'http://') . $_SERVER['HTTP_HOST'] . $_SERVER['REQUEST_URI'])[0]),
    ];
}

/**
 * (2.3.0) assets/identite.js — l'identité du client gardée d'une page à l'autre (jeton du lien reçu
 * par courriel, rangé dans le navigateur 2 heures au plus). UN seul fichier, mis en file en
 * DÉPENDANCE du tunnel et de l'espace client : WordPress le charge avant eux, une seule fois par
 * page même si les deux shortcodes y sont. Aucune configuration : il ne lit que l'adresse de la page.
 */
function space_reservation_enqueue_identite() {
    wp_enqueue_script(
        'space-identite',
        plugins_url('assets/identite.js', __FILE__),
        [],
        SPACE_RESERVATION_VERSION,
        true
    );
}

/**
 * Chargement à l'exécution du shortcode : script, style et configuration ne sont mis en file
 * qu'au RENDU d'un shortcode (appel depuis space_reservation_shortcode), une seule fois par page,
 * que le shortcode soit dans le contenu ou dans un modèle du Theme Builder. Une page sans
 * shortcode ne charge rien. Rendu après l'en-tête : WordPress imprime alors le style et le script
 * en pied de page. Même patron pour les deux autres shortcodes ci-dessous.
 */
function space_reservation_enqueue_assets() {
    static $fait = false;
    if ($fait) {
        return;
    }
    $fait = true;

    wp_enqueue_style(
        'space-reservation',
        plugins_url('assets/tunnel.css', __FILE__),
        [],
        SPACE_RESERVATION_VERSION
    );
    space_reservation_enqueue_identite();
    wp_enqueue_script(
        'space-reservation',
        plugins_url('assets/tunnel.js', __FILE__),
        ['space-identite'],
        SPACE_RESERVATION_VERSION,
        true
    );
    $cfg = space_reservation_config_commune();
    // (1.5.0) espaceClientUrl : où mène « Déjà client ? » — cf. réglage ci-dessus. Vide → tunnel.js
    // retombe sur SPACE_RESERVATION_ESPACE_CLIENT_URL (espace client historique).
    $espaceClientUrl = Sresa_Parametres::url_mon_espace();
    $cfg['espaceClientUrl'] = $espaceClientUrl !== '' ? $espaceClientUrl : SPACE_RESERVATION_ESPACE_CLIENT_URL;
    wp_localize_script('space-reservation', 'SpaceReservationConfig', $cfg);
}

/**
 * Shortcode [space_reservation] — un simple point d'ancrage, toute la logique vit dans
 * assets/tunnel.js (aucun rendu PHP du contenu du tunnel, pour rester indépendant du thème).
 */
function space_reservation_shortcode($atts = []) {
    space_reservation_enqueue_assets();
    return Sresa_Rendu::bloc_montage('tunnel', Sresa_Parametres::attributs($atts, [], 'space_reservation'));
}
add_shortcode('space_reservation', 'space_reservation_shortcode');

/**
 * Shortcode [space_mon_espace] (1.5.0 — réécrit) — l'espace client COMPLET, sur le site : formulaire
 * email → lien reçu (ramène ICI, cf. réglage MAGIC_RETURN_URL) → liste des réservations → détail →
 * demande d'annulation. Toute la logique vit dans assets/mon-espace.js, qui appelle directement
 * l'API S-RESA (routes/espaceClient.js : demander-lien, moi, reservations, reservations/:id,
 * reservations/:id/annuler) — les MÊMES routes que l'ancien espace client Vigie, aucune dupliquée.
 *
 * (30/08, 1.8.0) Deux gestes libre-service par jour de réservation, jusqu'ici réservés à l'espace
 * client S-RESA historique : « Modifier l'effectif » et « Supprimer un jour » (fenêtre/tarif/palier
 * arbitrés côté serveur, jamais devinés ici). Consommés via le module partagé chargé en dépendance
 * (cf. space_mon_espace_enqueue_assets ci-dessous) — AUCUNE logique de verrou recopiée.
 *
 * (avant 1.5.0, historique) la version 1.4.0 n'affichait qu'une carte pointant vers l'espace client
 * S-RESA (portail.s-pace.fr, autre domaine) : le client quittait le site pour retrouver ses résas.
 * Le cookie space_client de cet espace est host-only et ne traverse pas jusqu'ici — impossible d'y
 * « téléporter » son contenu. Le mécanisme retenu est celui, déjà cross-domaine, du tunnel : lien
 * magique par email (POST /client/demander-lien, redirect_url = cette page), token lu en ?space_token=
 * (même paramètre que le tunnel), résolu par resoudreCompte() côté serveur (middleware/clientAuth.js).
 */
function space_mon_espace_enqueue_assets() {
    static $fait = false;
    if ($fait) {
        return;
    }
    $fait = true;
    wp_enqueue_style(
        'space-mon-espace',
        plugins_url('assets/mon-espace.css', __FILE__),
        [],
        SPACE_RESERVATION_VERSION
    );
    // (30/08, 1.8.0) Module partagé : chargé en DÉPENDANCE de space-mon-espace — WordPress
    // garantit l'ORDRE (ce script avant mon-espace.js), pas le succès du fetch réseau externe (le
    // portail peut être indisponible) : mon-espace.js teste window.SresaEspaceClientCore à
    // l'usage, jamais une seule fois au chargement (dégradation propre, cf. commentaire en tête de
    // assets/mon-espace.js). Pas de wp_localize_script ici : ce script ne prend aucune config, il
    // est identique quel que soit l'appelant (page autonome ou plugin).
    $espaceClientCoreUrl = trim((string) get_option(SPACE_RESERVATION_OPTION_ESPACE_CLIENT_CORE_URL, ''));
    if ($espaceClientCoreUrl === '') {
        $espaceClientCoreUrl = SPACE_RESERVATION_DEFAULT_ESPACE_CLIENT_CORE_URL;
    }
    space_reservation_enqueue_identite();
    wp_enqueue_script(
        'space-espace-client-core',
        $espaceClientCoreUrl,
        [],
        SPACE_RESERVATION_VERSION,
        true
    );
    wp_enqueue_script(
        'space-mon-espace',
        plugins_url('assets/mon-espace.js', __FILE__),
        ['space-espace-client-core', 'space-identite'],
        SPACE_RESERVATION_VERSION,
        true
    );
    $cfg = space_reservation_config_commune();
    // (1.5.0) magicReturnUrl : redirect_url envoyé à /client/demander-lien. Vide côté réglage →
    // mon-espace.js retombe sur cfg.pageUrl (la page courante, cas normal).
    $magicReturnUrl = trim((string) get_option(SPACE_RESERVATION_OPTION_MAGIC_RETURN_URL, ''));
    $cfg['magicReturnUrl'] = $magicReturnUrl !== '' ? $magicReturnUrl : '';
    // (1.6.0) reservationUrl : destination du bouton « Nouvelle réservation ». Vide → mon-espace.js
    // n'affiche pas le bouton (cf. réglage ci-dessus, pas de destination devinée).
    $reservationUrl = Sresa_Parametres::url_reserver();
    $cfg['reservationUrl'] = $reservationUrl !== '' ? $reservationUrl : '';
    wp_localize_script('space-mon-espace', 'SpaceMonEspaceConfig', $cfg);
}

function space_mon_espace_shortcode($atts = []) {
    space_mon_espace_enqueue_assets();
    return Sresa_Rendu::bloc_montage('mon_espace', Sresa_Parametres::attributs($atts, [], 'space_mon_espace'));
}
add_shortcode('space_mon_espace', 'space_mon_espace_shortcode');

/**
 * Shortcode [space_disponibilite salle="CODE" tunnel="https://…"] (1.5.0) — sur la page d'une
 * salle : le visiteur choisit une durée (mêmes 3 unités que le tunnel — journée / demi-journée /
 * heures précises, aucune inventée), la prochaine date libre s'affiche (GET
 * /tunnel/prochaine-disponibilite, cf. sresa-api), avec la possibilité d'en voir une autre. Le
 * bouton « Réserver cette date » bascule vers le tunnel, préempli (query string spr_*, lus par
 * assets/tunnel.js). `salle` = code de l'espace (ex. « PE03 », visible dans Réglages S-RESA côté
 * équipe) — pas le nom affiché, qui peut changer. `tunnel` = URL de la page qui porte
 * [space_reservation] ; SANS cet attribut, repli sur le réglage global « URL de la page de
 * réservation » (SPACE_RESERVATION_OPTION_RESERVATION_URL, posé en v1.6.0 pour [space_mon_espace] —
 * jusqu'ici ce shortcode-ci ne le lisait pas du tout : le bouton « Réserver » restait invisible sur
 * toute page n'ayant PAS l'attribut `tunnel`, alors même que la destination était déjà connue).
 * Seule l'ABSENCE des deux (attribut ET réglage) laisse le bouton non affiché (le shortcode ne
 * DEVINE toujours pas une destination — jamais un bouton mort, §4.2).
 *
 * (25/08, §4.1) Les durées proposées (journée / demi-journée / heures précises) sont désormais
 * celles que LA SALLE accepte réellement (espaces.unites_autorisees, GET
 * /tunnel/prochaine-disponibilite) — le widget ne les devine plus toutes les 3 par défaut.
 * (25/08, §4.3) « Voir une autre date » ouvre un mini calendrier (GET /tunnel/disponibilite-mois,
 * un appel par mois affiché) plutôt que de faire défiler jour par jour.
 */
function space_disponibilite_enqueue_assets() {
    static $fait = false;
    if ($fait) {
        return;
    }
    $fait = true;
    wp_enqueue_style(
        'space-disponibilite',
        plugins_url('assets/disponibilite.css', __FILE__),
        [],
        SPACE_RESERVATION_VERSION
    );
    wp_enqueue_script(
        'space-disponibilite',
        plugins_url('assets/disponibilite.js', __FILE__),
        [],
        SPACE_RESERVATION_VERSION,
        true
    );
    $cfg = space_reservation_config_commune();
    // (25/08) reservationUrl : repli du bouton « Réserver » quand le shortcode ne porte pas
    // l'attribut `tunnel` — même réglage, même repli « vide → pas de bouton » que
    // space_mon_espace_enqueue_assets() ci-dessus (aucune destination devinée).
    $reservationUrl = Sresa_Parametres::url_reserver();
    $cfg['reservationUrl'] = $reservationUrl !== '' ? $reservationUrl : '';
    wp_localize_script('space-disponibilite', 'SpaceDispoConfig', $cfg);
}

function space_disponibilite_shortcode($atts) {
    $atts = Sresa_Parametres::attributs($atts, ['salle' => '', 'tunnel' => ''], 'space_disponibilite');
    // Le style sert aussi le message d'erreur ci-dessous : chargé dans les deux cas, comme avant.
    space_disponibilite_enqueue_assets();
    if (trim($atts['salle']) === '') {
        // Erreur visible SEULEMENT à l'édition (pas de salle = shortcode mal posé) — jamais un
        // widget silencieusement vide en production sans que personne ne comprenne pourquoi.
        // PAS de classe .spd-app ici : ce bloc ne doit jamais être ramassé par disponibilite.js
        // (qui initialise CHAQUE .spd-app — il n'y a ici ni salle ni requête à faire).
        // (2.7.11) Message pour qui rédige la page : un visiteur ne le voit plus.
        if (!current_user_can('edit_posts')) {
            return '';
        }
        return '<div class="spd-erreur-config">[space_disponibilite] : l\'attribut <code>salle</code> est obligatoire (ex. <code>[space_disponibilite salle="PE03"]</code>).</div>';
    }
    // class (pas id) : le shortcode peut apparaître plusieurs fois sur une même page (plusieurs
    // salles) — assets/disponibilite.js initialise CHAQUE occurrence indépendamment.
    return Sresa_Rendu::bloc_montage('disponibilite', $atts, [
        'salle' => esc_attr($atts['salle']),
        // (C1a) L'attribut « tunnel » passe par Sresa_Parametres::url_reserver() : relatif → complété
        // par l'adresse du site ; absent ou mal formé → le réglage « URL de la page de réservation » ;
        // ni l'un ni l'autre → vide (pas de bouton, comme avant).
        'tunnel' => esc_url(Sresa_Parametres::url_reserver($atts['tunnel'])),
    ]);
}
add_shortcode('space_disponibilite', 'space_disponibilite_shortcode');

endif;
