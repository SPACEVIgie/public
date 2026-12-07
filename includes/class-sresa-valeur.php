<?php
/**
 * Valeurs de fiche au format français (lot C1b-bis) — L'AFFICHAGE.
 *
 * Un shortcode, rendu côté serveur, sans script ni feuille de style :
 *   [space_valeur champ="sresa_prix_journee_ht"]   → « 12,50 € HT »
 *
 * Il LIT un champ « sresa_… » de la fiche (métadonnée écrite par la synchronisation Vigie → fiches,
 * Sresa_Synchro) et le met en forme À L'AFFICHAGE : virgule décimale, espace insécable pour les
 * milliers, unité. La valeur ENREGISTRÉE n'est jamais touchée : elle garde son point décimal, celui
 * que la synchronisation compare, journalise et annule.
 *
 * Le format est FIXE : il ne dépend ni de la langue du site ni de celle du serveur. Le nombre est
 * traité comme une suite de chiffres, du début à la fin — aucun nombre à virgule flottante, donc
 * aucun arrondi qui changerait d'une version de PHP à l'autre.
 *
 * Liste FERMÉE de champs : le shortcode ne lit aucune autre métadonnée, quelle qu'elle soit.
 * Attribut « id » : la FICHE à lire (un nombre), comme sur [space_etat_disponibilite].
 */

if (!defined('ABSPATH')) {
    exit;
}

class Sresa_Valeur {

    /** L'espace insécable (U+00A0, en UTF-8) : séparateur des milliers, et entre le nombre et l'unité. */
    const INSECABLE = "\xC2\xA0";

    public static function brancher() {
        add_shortcode('space_valeur', [__CLASS__, 'shortcode']);
    }

    /**
     * La liste fermée : champ → genre. Le genre donne l'unité par défaut et la classe CSS.
     * Les champs de texte (nom, type, taille), « reservable » et « disponibilite » n'y sont PAS.
     */
    public static function champs() {
        return [
            'sresa_prix_heure_ht' => 'prix',
            'sresa_prix_demi_journee_ht' => 'prix',
            'sresa_prix_journee_ht' => 'prix',
            'sresa_prix_heure_non_remboursable_ht' => 'prix',
            'sresa_prix_demi_journee_non_remboursable_ht' => 'prix',
            'sresa_prix_journee_non_remboursable_ht' => 'prix',
            'sresa_prix_mensuel_reference_ht' => 'prix',
            'sresa_surface_m2' => 'surface',
            'sresa_capacite' => 'capacite',
            'sresa_nr_remise_pct' => 'remise',
            'sresa_nr_delai_min_jours' => 'delai',
        ];
    }

    /** Le genre d'un champ de la liste ; '' pour tout autre nom (aucun rapprochement de casse ni de blancs). */
    public static function genre($champ) {
        $champs = self::champs();
        return (is_string($champ) && isset($champs[$champ])) ? $champs[$champ] : '';
    }

    /**
     * Lecture d'une valeur enregistrée : des chiffres, puis au plus un point et des chiffres —
     * l'écriture de la synchronisation (« 20 », « 12.5 », « 20.00 »). Rend [partie entière, partie
     * décimale], ou null pour tout le reste : vide, texte, virgule, signe, blanc, exposant, liste.
     * Rien n'est rapproché ni deviné : une valeur illisible n'est PAS un zéro.
     */
    public static function lire($brut) {
        if (!is_string($brut) || !preg_match('/^([0-9]{1,12})(?:\.([0-9]{1,6}))?$/D', $brut, $m)) {
            return null;
        }
        $entier = ltrim($m[1], '0');
        return [$entier === '' ? '0' : $entier, isset($m[2]) ? $m[2] : ''];
    }

    /** L'attribut « decimales » : « 0 » ou « 2 » pour forcer ; tout le reste vaut « auto ». */
    public static function lire_decimales($attribut) {
        $brut = is_scalar($attribut) ? trim((string) $attribut) : '';
        if ($brut === '0') {
            return 0;
        }
        if ($brut === '2') {
            return 2;
        }
        return 'auto';
    }

    /**
     * Le nombre mis en forme : [texte, partie entière arrondie]. $decimales : 0, 2 ou « auto »
     * (aucune décimale si la valeur est ronde, deux sinon). Arrondi au plus proche, le demi vers
     * le haut (12.5 → 13 ; 1.005 → 1,01), fait sur les chiffres eux-mêmes.
     */
    public static function nombre($entier, $fraction, $decimales = 'auto') {
        $n = $decimales === 'auto' ? (rtrim($fraction, '0') === '' ? 0 : 2) : (int) $decimales;
        $fraction = str_pad($fraction, $n + 1, '0');
        $chiffres = $entier . substr($fraction, 0, $n);
        if ($fraction[$n] >= '5') {
            $chiffres = self::plus_un($chiffres);
        }
        $entier = $n > 0 ? substr($chiffres, 0, -$n) : $chiffres;
        $texte = self::milliers($entier);
        if ($n > 0) {
            $texte .= ',' . substr($chiffres, -$n);
        }
        return [$texte, $entier];
    }

    /** Ajoute 1 à une suite de chiffres (retenue comprise : « 999 » → « 1000 »). */
    private static function plus_un($chiffres) {
        for ($i = strlen($chiffres) - 1; $i >= 0; $i--) {
            if ($chiffres[$i] !== '9') {
                $chiffres[$i] = (string) ((int) $chiffres[$i] + 1);
                return $chiffres;
            }
            $chiffres[$i] = '0';
        }
        return '1' . $chiffres;
    }

    /** Groupes de trois chiffres séparés par une espace insécable : « 1250 » → « 1 250 ». */
    private static function milliers($entier) {
        $groupes = array_reverse(array_map('strrev', str_split(strrev($entier), 3)));
        return implode(self::INSECABLE, $groupes);
    }

    /**
     * L'unité par défaut d'un genre. Délai : « jour » en dessous de 2, « jours » à partir de 2
     * (l'usage français : 0 jour, 1 jour, 2 jours). Capacité : aucune.
     */
    public static function suffixe_defaut($genre, $entier) {
        switch ($genre) {
            case 'prix':
                return '€' . self::INSECABLE . 'HT';
            case 'surface':
                return 'm²';
            case 'remise':
                return '%';
            case 'delai':
                return ($entier === '0' || $entier === '1') ? 'jour' : 'jours';
        }
        return '';
    }

    /**
     * Le texte à afficher, NON échappé : « 1 250,50 € HT », ou '' quand il n'y a rien à dire —
     * champ hors liste, valeur vide, absente ou illisible. $suffixe : null = l'unité par défaut du
     * champ ; une chaîne = cette unité à la place ; '' (ou des blancs) = aucune unité.
     */
    public static function texte($champ, $brut, $decimales = 'auto', $suffixe = null) {
        $genre = self::genre($champ);
        if ($genre === '') {
            return '';
        }
        $lu = self::lire($brut);
        if ($lu === null) {
            return '';
        }
        list($texte, $entier) = self::nombre($lu[0], $lu[1], self::lire_decimales($decimales));
        $unite = is_string($suffixe) ? trim($suffixe) : self::suffixe_defaut($genre, $entier);
        return $unite === '' ? $texte : $texte . self::INSECABLE . $unite;
    }

    /**
     * La valeur, en HTML : un <span> seul, ou la CHAÎNE VIDE (aucune balise). Le filtre
     * « sresa_texte_valeur » reçoit le texte final (puis le champ, la valeur enregistrée et le
     * numéro de la fiche) et peut le reformuler ; ce qu'il rend est échappé comme le reste. S'il
     * rend autre chose qu'une chaîne, le texte d'origine est gardé ; s'il rend '', rien ne
     * s'affiche. Il n'est PAS appelé quand il n'y a rien à afficher : il ne peut pas fabriquer une
     * valeur pour un champ vide.
     */
    public static function rendu($champ, $brut, $decimales = 'auto', $suffixe = null, array $classes = [], $id = 0) {
        $texte = self::texte($champ, $brut, $decimales, $suffixe);
        if ($texte === '') {
            return '';
        }
        $filtre = apply_filters('sresa_texte_valeur', $texte, $champ, $brut, (int) $id);
        if (is_string($filtre)) {
            $texte = $filtre;
        }
        if (trim($texte) === '') {
            return '';
        }
        $toutes = array_merge(['sresa-valeur', 'sresa-valeur--' . self::genre($champ)], $classes);
        return '<span class="' . esc_attr(implode(' ', $toutes)) . '">' . esc_html($texte) . '</span>';
    }

    /** [space_valeur champ="sresa_…" id="123" decimales="auto|0|2" suffixe="…" class="…"] */
    public static function shortcode($atts = []) {
        $lus = shortcode_atts(
            ['champ' => '', 'id' => '', 'decimales' => 'auto', 'suffixe' => null, 'class' => ''],
            is_array($atts) ? $atts : [],
            'space_valeur'
        );
        $champ = is_string($lus['champ']) ? $lus['champ'] : '';
        if (self::genre($champ) === '') {
            return '';
        }
        $id = Sresa_Disponibilite::id_fiche($lus['id']);
        if ($id < 1) {
            return '';
        }
        return self::rendu(
            $champ,
            Sresa_Affichage::brut($id, $champ),
            $lus['decimales'],
            $lus['suffixe'],
            Sresa_Parametres::nettoyer_classes($lus['class']),
            $id
        );
    }
}
