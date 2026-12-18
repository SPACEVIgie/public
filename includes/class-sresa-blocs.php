<?php
/**
 * Tarifs et Pass sur les pages du site — L'AFFICHAGE des valeurs synchronisées depuis Vigie.
 *
 * Shortcodes rendus côté serveur, sans script ni feuille de style :
 *   [sresa_option champ="sresa_tarifs_…" format="brut|prix"]   UNE valeur, seule ;
 *   [sresa_tarifs taille="…" ordre="…"]                         la grille par taille, puis les options ;
 *   [sresa_pass nom="…" ordre="…"]                              les Pass en vente.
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

    /**
     * (2.7.1) La mention du Pass Bureau, sous réglage — DÉSACTIVÉE par défaut.
     * LE TEXTE D'ORIGINE EST ICI, et nulle part ailleurs : le changer = changer cette constante.
     * Il passe par le filtre « sresa_textes_blocs » (clé « pass_mention_credit ») comme les autres.
     * Aucune promesse de date ni de prix.
     */
    const MENTION_PASS = 'Bientôt, payez vos réservations en crédit Pass Bureau.';

    /** Le réglage « Afficher la mention du Pass Bureau » : « 1 » ou « 0 », « 0 » par défaut. */
    const OPTION_MENTION_PASS = 'space_reservation_mention_pass';

    /** La mention ne s'affiche que si le réglage vaut « 1 » — absent ou autre valeur : rien. */
    public static function mention_pass_active() {
        $valeur = get_option(self::OPTION_MENTION_PASS, '0');
        return $valeur === '1' || $valeur === 1 || $valeur === true;
    }

    /** Enregistrement du réglage : « 1 » (coché) ou « 0 » — rien d'autre. */
    public static function nettoyer_reglage_mention($valeur) {
        return ($valeur === '1' || $valeur === 1 || $valeur === true || $valeur === 'on') ? '1' : '0';
    }

    public static function brancher() {
        add_shortcode('sresa_option', [__CLASS__, 'shortcode_option']);
        add_shortcode('sresa_tarifs', [__CLASS__, 'shortcode_tarifs']);
        add_shortcode('sresa_pass', [__CLASS__, 'shortcode_pass']);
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

    /**
     * Les textes fixes des blocs. Le filtre « sresa_textes_blocs » permet au site de les
     * reformuler ; un texte absent, vide ou qui n'est pas une chaîne garde sa valeur d'origine.
     */
    public static function textes() {
        $origine = [
            'tarifs_heure' => 'Heure',
            'tarifs_demi_journee' => 'Demi-journée',
            'tarifs_journee' => 'Journée',
            'tarifs_standard' => 'Tarif flexible',
            'tarifs_non_remboursable' => 'Tarif non remboursable',
            'tarifs_devise' => '€ HT',
            'tarifs_delai_avant' => 'Tarif non remboursable : réservation au moins',
            'tarifs_delai_apres' => 'à l\'avance',
            'tarifs_jour' => 'jour',
            'tarifs_jours' => 'jours',
            'tarifs_titre_pause' => 'Pauses',
            'tarifs_titre_amenagement' => 'Aménagements',
            'tarifs_unite_par_personne' => 'par personne',
            'tarifs_unite_forfait' => 'forfait',
            'pass_engagement' => 'Engagement',
            'pass_mois' => 'mois',
            'pass_engage' => 'Avec engagement',
            'pass_libre' => 'Sans engagement',
            'pass_devise_ht' => '€ HT',
            'pass_devise_ttc' => '€ TTC',
            'pass_par_mois' => 'par mois',
            'pass_illimite' => 'en illimité',
            'pass_unite_heure' => 'heure',
            'pass_unite_heure_pluriel' => 'heures',
            'pass_unite_demi_journee' => 'demi-journée',
            'pass_unite_demi_journee_pluriel' => 'demi-journées',
            'pass_unite_journee' => 'journée',
            'pass_unite_journee_pluriel' => 'journées',
            'pass_mention_credit' => self::MENTION_PASS,
        ];
        $filtres = apply_filters('sresa_textes_blocs', $origine);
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

    // ---------- Listes de parcours (tailles, Pass) ----------

    /** Les noms courts d'une liste de parcours (« a, b, c »), sans doublon, par ordre alphabétique. */
    public static function liste($champ) {
        $noms = [];
        foreach (explode(',', self::lire($champ)) as $nom) {
            $nom = trim($nom);
            if (preg_match('/^[a-z0-9]+(?:_[a-z0-9]+)*$/D', $nom) === 1 && !in_array($nom, $noms, true)) {
                $noms[] = $nom;
            }
        }
        sort($noms, SORT_STRING);
        return $noms;
    }

    /**
     * Les noms à rendre, dans l'ordre. $seul renseigné : ce nom-là s'il est dans la liste, sinon
     * RIEN. Sinon $ordre (noms séparés par des virgules) passe en tête ; un nom de la liste que
     * $ordre ne cite pas suit, par ordre alphabétique ; un nom que la liste ne porte pas est ignoré.
     * Un nom s'écrit en nom court (« jusqu_a_12_personnes ») ou tel qu'affiché dans Vigie.
     */
    public static function choisir(array $noms, $seul, $ordre) {
        $seul = is_scalar($seul) ? trim((string) $seul) : '';
        if ($seul !== '') {
            $nom = Sresa_Tarifs::slug($seul);
            return in_array($nom, $noms, true) ? [$nom] : [];
        }
        $premiers = [];
        foreach (explode(',', is_scalar($ordre) ? (string) $ordre : '') as $nom) {
            $nom = Sresa_Tarifs::slug($nom);
            if (in_array($nom, $noms, true) && !in_array($nom, $premiers, true)) {
                $premiers[] = $nom;
            }
        }
        return array_merge($premiers, array_values(array_diff($noms, $premiers)));
    }

    /** Un montant et sa devise, dans le bloc $bloc ; '' si la valeur n'est pas un nombre. */
    private static function montant($bloc, $brut, $devise) {
        $prix = self::prix($brut);
        if ($prix === '') {
            return '';
        }
        return '<span class="' . $bloc . '__montant">' . esc_html($prix) . '</span> <span class="' . $bloc . '__devise">' . esc_html($devise) . '</span>';
    }

    /** Le libellé d'une unité servie par Vigie (« journee ») ; une unité sans libellé sort telle quelle. */
    private static function unite(array $textes, $prefixe, $valeur, $pluriel = false) {
        $cle = $prefixe . $valeur . ($pluriel ? '_pluriel' : '');
        return isset($textes[$cle]) ? $textes[$cle] : $valeur;
    }

    // ---------- [sresa_tarifs] ----------

    /** Le bloc d'UNE taille : son nom, une ligne par unité qui porte un prix, le délai du tarif non remboursable. */
    private static function bloc_taille($slug, array $t) {
        $base = 'sresa_tarifs_taille_' . $slug . '_';
        $nom = self::lire($base . 'nom');
        $lignes = '';
        $non_remboursable = false;
        foreach (['heure', 'demi_journee', 'journee'] as $unite) {
            $prix = '';
            foreach (['standard' => '_ht', 'non_remboursable' => '_non_remboursable_ht'] as $genre => $fin) {
                $montant = self::montant('sresa-tarifs', self::lire($base . 'prix_' . $unite . $fin), $t['tarifs_devise']);
                if ($montant === '') {
                    continue;
                }
                $non_remboursable = $non_remboursable || $genre === 'non_remboursable';
                $prix .= ' <span class="sresa-tarifs__prix sresa-tarifs__prix--' . str_replace('_', '-', $genre) . '">'
                    . '<span class="sresa-tarifs__libelle">' . esc_html($t['tarifs_' . $genre]) . '</span> ' . $montant . '</span>';
            }
            if ($prix === '') {
                continue;
            }
            $lignes .= '<li class="sresa-tarifs__ligne sresa-tarifs__ligne--' . str_replace('_', '-', $unite) . '">'
                . '<span class="sresa-tarifs__unite">' . esc_html($t['tarifs_' . $unite]) . '</span>' . $prix . '</li>';
        }
        if ($nom === '' && $lignes === '') {
            return '';
        }
        $html = '<section class="' . esc_attr('sresa-tarifs__taille sresa-tarifs__taille--' . $slug) . '">';
        if ($nom !== '') {
            $html .= '<h3 class="sresa-tarifs__nom">' . esc_html($nom) . '</h3>';
        }
        if ($lignes !== '') {
            $html .= '<ul class="sresa-tarifs__grille">' . $lignes . '</ul>';
        }
        // Le délai est celui que Vigie a servi : un nombre entier de jours, au moins 1 ; sinon rien.
        $delai = self::lire('sresa_tarifs_nr_delai_min_jours');
        if ($non_remboursable && preg_match('/^[1-9][0-9]{0,3}$/D', $delai) === 1) {
            $html .= '<p class="sresa-tarifs__delai">' . esc_html($t['tarifs_delai_avant']) . ' <span class="sresa-tarifs__delai-jours">'
                . esc_html($delai . ' ' . ($delai === '1' ? $t['tarifs_jour'] : $t['tarifs_jours'])) . '</span> ' . esc_html($t['tarifs_delai_apres']) . '</p>';
        }
        return $html . '</section>';
    }

    /**
     * Les options tarifées d'un genre (« pause » ou « amenagement »), énumérées par le REGISTRE des
     * champs synchronisés : une option = un champ « …_nom » enregistré. La restauration et le prêt
     * de matériel ne portent pas de nom : ils ne sont pas rendus ici.
     */
    private static function bloc_options($genre, array $t) {
        $slugs = [];
        foreach (array_keys(Sresa_Tarifs_WP::registre()) as $champ) {
            if (preg_match('/^sresa_tarifs_option_' . $genre . '_([a-z0-9_]+)_nom$/D', (string) $champ, $m) === 1) {
                $slugs[] = $m[1];
            }
        }
        sort($slugs, SORT_STRING);
        $options = '';
        foreach ($slugs as $slug) {
            $base = 'sresa_tarifs_option_' . $genre . '_' . $slug . '_';
            $nom = self::lire($base . 'nom');
            if ($nom === '') {
                continue;
            }
            $options .= '<li class="' . esc_attr('sresa-tarifs__option sresa-tarifs__option--' . $slug) . '">'
                . '<span class="sresa-tarifs__option-nom">' . esc_html($nom) . '</span>';
            $descriptif = self::lire($base . 'descriptif');
            if ($descriptif !== '') {
                $options .= ' <span class="sresa-tarifs__option-descriptif">' . esc_html($descriptif) . '</span>';
            }
            $montant = self::montant('sresa-tarifs', self::lire($base . 'prix_ht'), $t['tarifs_devise']);
            if ($montant !== '') {
                $options .= ' <span class="sresa-tarifs__prix sresa-tarifs__prix--option">' . $montant . '</span>';
                $unite = self::lire($base . 'unite_facturation');
                if ($unite !== '') {
                    $options .= ' <span class="sresa-tarifs__option-unite">' . esc_html(self::unite($t, 'tarifs_unite_', $unite)) . '</span>';
                }
            }
            $options .= '</li>';
        }
        if ($options === '') {
            return '';
        }
        return '<section class="sresa-tarifs__options sresa-tarifs__options--' . $genre . '">'
            . '<h3 class="sresa-tarifs__titre">' . esc_html($t['tarifs_titre_' . $genre]) . '</h3>'
            . '<ul class="sresa-tarifs__liste">' . $options . '</ul></section>';
    }

    /**
     * [sresa_tarifs taille="…" ordre="…" class="…" id="…"] — un bloc par taille de la liste
     * « sresa_tarifs_tailles », puis les pauses et les aménagements. taille="…" : cette taille
     * seule, sans les options. Rien à rendre → la CHAÎNE VIDE.
     */
    public static function shortcode_tarifs($atts = []) {
        $atts = Sresa_Parametres::attributs($atts, ['taille' => '', 'ordre' => ''], 'sresa_tarifs');
        $textes = self::textes();
        $html = '';
        foreach (self::choisir(self::liste('sresa_tarifs_tailles'), $atts['taille'], $atts['ordre']) as $slug) {
            $html .= self::bloc_taille($slug, $textes);
        }
        if (!is_scalar($atts['taille']) || trim((string) $atts['taille']) === '') {
            $html .= self::bloc_options('pause', $textes) . self::bloc_options('amenagement', $textes);
        }
        if ($html === '') {
            return '';
        }
        return self::ouverture('div', ['sresa-tarifs'], $atts) . $html . '</div>';
    }

    // ---------- [sresa_pass] ----------

    /** Les lignes d'un Pass : « 5 journées par mois », « journées en illimité ». Une ligne sans quantité ni illimité est omise. */
    private static function lignes_pass($base, array $t) {
        $nombre = self::lire($base . 'lignes');
        $nombre = preg_match('/^[0-9]{1,2}$/D', $nombre) === 1 ? min((int) $nombre, Sresa_Tarifs::LIGNES_MAX) : 0;
        $lignes = '';
        for ($rang = 1; $rang <= $nombre; $rang++) {
            $ligne = $base . 'ligne_' . $rang . '_';
            $unite = self::lire($ligne . 'unite');
            if (self::lire($ligne . 'illimite') === '1') {
                $lignes .= '<li class="sresa-pass__ligne sresa-pass__ligne--illimite">'
                    . ($unite !== '' ? '<span class="sresa-pass__unite">' . esc_html(self::unite($t, 'pass_unite_', $unite, true)) . '</span> ' : '')
                    . '<span class="sresa-pass__illimite">' . esc_html($t['pass_illimite']) . '</span></li>';
                continue;
            }
            $quantite = self::nombre(self::lire($ligne . 'quantite_mensuelle'));
            if ($quantite === null) {
                continue;
            }
            $pluriel = !in_array($quantite[1], ['0', '1'], true);
            $lignes .= '<li class="sresa-pass__ligne"><span class="sresa-pass__quantite">' . esc_html($quantite[0]) . '</span>'
                . ($unite !== '' ? ' <span class="sresa-pass__unite">' . esc_html(self::unite($t, 'pass_unite_', $unite, $pluriel)) . '</span>' : '')
                . ' <span class="sresa-pass__periode">' . esc_html($t['pass_par_mois']) . '</span></li>';
        }
        return $lignes === '' ? '' : '<ul class="sresa-pass__lignes">' . $lignes . '</ul>';
    }

    /** Le bloc d'UN Pass. Le TTC est celui qui est enregistré : absent, il n'est pas calculé ; sans HT, il n'est pas rendu. */
    private static function bloc_pass($slug, array $t) {
        $base = 'sresa_pass_' . $slug . '_';
        $html = '';
        $nom = self::lire($base . 'nom');
        if ($nom !== '') {
            $html .= '<h3 class="sresa-pass__nom">' . esc_html($nom) . '</h3>';
        }
        $descriptif = self::lire($base . 'descriptif');
        if ($descriptif !== '') {
            $html .= '<p class="sresa-pass__descriptif">' . esc_html($descriptif) . '</p>';
        }
        $html .= self::lignes_pass($base, $t);
        $engagement = self::lire($base . 'engagement_mois');
        if (preg_match('/^[1-9][0-9]{0,2}$/D', $engagement) === 1) {
            $html .= '<p class="sresa-pass__engagement"><span class="sresa-pass__libelle">' . esc_html($t['pass_engagement']) . '</span> '
                . '<span class="sresa-pass__duree">' . esc_html($engagement . ' ' . $t['pass_mois']) . '</span></p>';
        }
        $par_mois = self::lire($base . 'unite_prix') === 'mois';
        $prix = '';
        foreach (['engage', 'libre'] as $genre) {
            $ht = self::montant('sresa-pass', self::lire($base . 'prix_ht_mensuel_' . $genre), $t['pass_devise_ht']);
            if ($ht === '') {
                continue;
            }
            $ttc = self::montant('sresa-pass', self::lire($base . 'prix_ttc_mensuel_' . $genre), $t['pass_devise_ttc']);
            $prix .= '<li class="sresa-pass__prix sresa-pass__prix--' . $genre . '">'
                . '<span class="sresa-pass__libelle">' . esc_html($t['pass_' . $genre]) . '</span> ' . $ht
                . ($par_mois ? ' <span class="sresa-pass__periode">' . esc_html($t['pass_par_mois']) . '</span>' : '')
                . ($ttc !== '' ? ' <span class="sresa-pass__ttc">' . $ttc . '</span>' : '') . '</li>';
        }
        if ($prix !== '') {
            $html .= '<ul class="sresa-pass__tarifs">' . $prix . '</ul>';
        }
        if ($html === '') {
            return '';
        }
        return '<section class="' . esc_attr('sresa-pass__offre sresa-pass__offre--' . $slug) . '">' . $html . '</section>';
    }

    /**
     * [sresa_pass nom="…" ordre="…" class="…" id="…"] — un bloc par Pass de la liste
     * « sresa_pass_liste ». nom="…" : ce Pass seul. Rien à rendre → la CHAÎNE VIDE.
     * (2.7.1) Réglage « mention du Pass Bureau » actif : UN paragraphe de mention ferme le bloc,
     * après le dernier Pass. Réglage inactif, ou aucun Pass à rendre : rendu inchangé.
     */
    public static function shortcode_pass($atts = []) {
        $atts = Sresa_Parametres::attributs($atts, ['nom' => '', 'ordre' => ''], 'sresa_pass');
        $textes = self::textes();
        $html = '';
        foreach (self::choisir(self::liste('sresa_pass_liste'), $atts['nom'], $atts['ordre']) as $slug) {
            $html .= self::bloc_pass($slug, $textes);
        }
        if ($html === '') {
            return '';
        }
        if (self::mention_pass_active()) {
            $html .= '<p class="sresa-pass__mention">' . esc_html($textes['pass_mention_credit']) . '</p>';
        }
        return self::ouverture('div', ['sresa-pass'], $atts) . $html . '</div>';
    }
}
