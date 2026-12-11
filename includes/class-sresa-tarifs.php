<?php
/**
 * Pages d'options « Tarifs S-PACE » et « Pass Bureau » (2.7.0) — LA LOGIQUE PURE.
 *
 * Cette classe n'appelle AUCUNE fonction de WordPress ni d'ACF : elle reçoit les réponses de l'API
 * (des tableaux) et un « dépôt » (un objet qui sait lire, écrire et effacer UN champ d'option).
 * Elle se teste donc en ligne de commande, hors de WordPress.
 *
 * TROIS SOURCES, lues par le même bouton que les fiches (Sresa_Synchro) :
 *   « catalogue » GET /tunnel/catalogue → page « Tarifs S-PACE » : la grille par TAILLE (prix
 *                 standard et prix non remboursable, par unité), les conditions du tarif non
 *                 remboursable (délai, remise, libellé), le « dès » mensuel des bureaux ;
 *   « options »   GET /tunnel/options   → page « Tarifs S-PACE » : les options tarifées (pauses,
 *                 aménagements, restauration) ;
 *   « pass »      GET /tunnel/pass      → page « Pass Bureau » : les Pass en vente, HT et TTC.
 *
 * Règles (brief d'Olivier, PLUGIN-ACF-SYNCHRO) :
 *   - un prix est copié BRUT : aucun calcul, aucun arrondi, aucune mise en forme. Le TTC d'un Pass
 *     est celui que la route sert ; absent, le champ est VIDE — il n'est jamais recalculé ici ;
 *   - le prix non remboursable se lit dans « prix_<unité>_non_remboursable_ht ». La clé
 *     « a_partir_de » (le plus bas prix STANDARD) n'est JAMAIS lue ;
 *   - le délai du tarif non remboursable vient de la réponse, jamais d'une saisie ni d'une
 *     constante du plugin ; le libellé est composé avec lui, et n'est pas composé si l'API ne dit
 *     pas « non remboursable » et « non modifiable en ligne » ;
 *   - ce qui est lu d'un Pass est une LISTE FERMÉE de clés : un prix de fidélité, même servi par
 *     erreur, ne peut pas entrer dans un champ ;
 *   - cette classe n'écrit QUE des champs « sresa_tarifs_… » et « sresa_pass_… » (est_champ) :
 *     jamais un champ de fiche, jamais le code de jointure, jamais un champ éditorial ;
 *   - une source qui ne répond pas, ou qui ne sert rien, ne vide RIEN : ses champs sont gardés.
 */

if (!defined('ABSPATH')) {
    exit;
}

class Sresa_Tarifs {

    /** Les noms de champ admis : deux préfixes, minuscules, chiffres et soulignés. */
    const MOTIF = '/^sresa_(?:tarifs|pass)_[a-z0-9]+(?:_[a-z0-9]+)*$/D';
    const LONGUEUR_MAX = 150;
    /** Longueur maximale du nom court tiré d'un nom de taille, d'option ou de Pass. */
    const SLUG_MAX = 60;
    /** Nombre maximal de lignes d'un Pass rangées en champs. */
    const LIGNES_MAX = 12;
    /** L'unité des prix d'un Pass : les clés servies s'appellent « prix_…_mensuel_… ». */
    const UNITE_PRIX_PASS = 'mois';

    /** Les sources, dans l'ordre de lecture. */
    public static function sources() {
        return ['catalogue', 'options', 'pass'];
    }

    /** Les six prix d'une taille : clé de l'API => libellé. « a_partir_de » n'y est pas. */
    public static function cles_prix() {
        return [
            'prix_heure_ht' => 'prix standard, heure (€ HT)',
            'prix_demi_journee_ht' => 'prix standard, demi-journée (€ HT)',
            'prix_journee_ht' => 'prix standard, journée (€ HT)',
            'prix_heure_non_remboursable_ht' => 'prix non remboursable, heure (€ HT)',
            'prix_demi_journee_non_remboursable_ht' => 'prix non remboursable, demi-journée (€ HT)',
            'prix_journee_non_remboursable_ht' => 'prix non remboursable, journée (€ HT)',
        ];
    }

    /** LA liste fermée de ce qui est lu d'un Pass : clé de l'API => [libellé, genre]. */
    public static function cles_pass() {
        return [
            'nom' => ['nom', 'texte'],
            'descriptif' => ['descriptif', 'texte'],
            'prix_ht_mensuel_libre' => ['prix mensuel sans engagement (€ HT)', 'nombre'],
            'prix_ttc_mensuel_libre' => ['prix mensuel sans engagement (€ TTC)', 'nombre'],
            'prix_ht_mensuel_engage' => ['prix mensuel avec engagement (€ HT)', 'nombre'],
            'prix_ttc_mensuel_engage' => ['prix mensuel avec engagement (€ TTC)', 'nombre'],
            'engagement_mois' => ['durée de l\'engagement (mois)', 'nombre'],
            'demarrage' => ['démarrage', 'texte'],
        ];
    }

    /** LA liste fermée de ce qui est lu d'une ligne de Pass. */
    public static function cles_ligne() {
        return [
            'unite' => ['unité', 'texte'],
            'duree_heures' => ['durée (heures)', 'nombre'],
            'quantite_mensuelle' => ['quantité par mois', 'nombre'],
            'illimite' => ['illimité (1 = oui, 0 = non)', 'booleen'],
            'plafond_par_jour' => ['plafond par jour', 'nombre'],
        ];
    }

    /** Vrai si $nom est un champ que cette classe a le droit d'écrire. */
    public static function est_champ($nom) {
        return is_string($nom) && strlen($nom) <= self::LONGUEUR_MAX && preg_match(self::MOTIF, $nom) === 1
            && $nom !== Sresa_Synchro::CHAMP_CODE && !Sresa_Synchro::est_champ_synchronise($nom);
    }

    /** La source d'un champ : 'catalogue', 'options', 'pass' ; '' pour tout autre nom. */
    public static function source_de($champ) {
        if (!self::est_champ($champ)) {
            return '';
        }
        if (strpos($champ, 'sresa_pass_') === 0) {
            return 'pass';
        }
        return strpos($champ, 'sresa_tarifs_option_') === 0 ? 'options' : 'catalogue';
    }

    /** La page d'options d'un champ : 'tarifs' ou 'pass' ; '' pour tout autre nom. */
    public static function page_de($champ) {
        $source = self::source_de($champ);
        if ($source === '') {
            return '';
        }
        return $source === 'pass' ? 'pass' : 'tarifs';
    }

    /**
     * Le nom court d'un nom affiché : minuscules, sans accent, soulignés. « Jusqu'à 12 personnes »
     * → « jusqu_a_12_personnes ». Sert à NOMMER un champ, jamais à comparer ni à écrire une valeur.
     */
    public static function slug($texte) {
        if (!is_string($texte)) {
            return '';
        }
        $t = strtr($texte, [
            'à' => 'a', 'â' => 'a', 'ä' => 'a', 'á' => 'a', 'ã' => 'a', 'å' => 'a', 'À' => 'a', 'Â' => 'a', 'Ä' => 'a', 'Á' => 'a',
            'ç' => 'c', 'Ç' => 'c',
            'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e', 'É' => 'e', 'È' => 'e', 'Ê' => 'e', 'Ë' => 'e',
            'î' => 'i', 'ï' => 'i', 'í' => 'i', 'ì' => 'i', 'Î' => 'i', 'Ï' => 'i',
            'ô' => 'o', 'ö' => 'o', 'ó' => 'o', 'ò' => 'o', 'õ' => 'o', 'Ô' => 'o', 'Ö' => 'o',
            'ù' => 'u', 'û' => 'u', 'ü' => 'u', 'ú' => 'u', 'Ù' => 'u', 'Û' => 'u', 'Ü' => 'u',
            'ÿ' => 'y', 'ñ' => 'n', 'Ñ' => 'n', 'œ' => 'oe', 'Œ' => 'oe', 'æ' => 'ae', 'Æ' => 'ae',
        ]);
        $t = preg_replace('/[^a-z0-9]+/', '_', strtolower($t));
        return is_string($t) ? trim($t, '_') : '';
    }

    /** Un nom affiché utilisable : une chaîne non vide, blancs de bord retirés ; '' sinon. */
    private static function nom_de($valeur) {
        return is_string($valeur) ? trim($valeur) : '';
    }

    /** Un NOMBRE servi, copié brut ; tout ce qui n'est pas un nombre (ou son écriture à point) est VIDE. */
    public static function nombre_brut($valeur) {
        if (is_int($valeur) || is_float($valeur)) {
            return Sresa_Synchro::brut($valeur);
        }
        if (is_string($valeur) && preg_match('/^[0-9]{1,12}(?:\.[0-9]{1,6})?$/D', $valeur) === 1) {
            return $valeur;
        }
        return '';
    }

    /** La valeur à ranger d'une clé, selon son genre : 'texte', 'nombre' ou 'booleen'. */
    private static function valeur_de(array $source, $cle, $genre) {
        $v = array_key_exists($cle, $source) ? $source[$cle] : null;
        if ($genre === 'nombre') {
            return self::nombre_brut($v);
        }
        if ($genre === 'booleen') {
            return is_bool($v) ? Sresa_Synchro::brut($v) : '';
        }
        return is_string($v) ? $v : '';
    }

    /** Range un champ attendu. Un nom refusé par est_champ, ou déjà posé, n'entre pas : il est signalé. */
    private static function poser(array &$champs, array &$signalements, $nom, $valeur, $libelle) {
        if (!self::est_champ($nom) || isset($champs[$nom])) {
            $signalements[] = 'Un champ n\'a pas pu être nommé (« ' . $libelle . ' ») : il n\'est pas synchronisé.';
            return;
        }
        $champs[$nom] = ['valeur' => (string) $valeur, 'libelle' => (string) $libelle];
    }

    private static function resultat($etat, array $champs = [], array $signalements = []) {
        return ['etat' => $etat, 'champs' => $champs, 'signalements' => $signalements];
    }

    /**
     * Le libellé du tarif non remboursable, composé avec le délai SERVI. '' si le délai n'est pas
     * un nombre entier de jours (au moins 1), ou si l'API ne dit pas à la fois « non remboursable »
     * et « non modifiable en ligne » : le plugin n'affirme rien que Vigie ne dit pas.
     */
    public static function libelle_nanr($conditions) {
        if (!is_array($conditions) || !isset($conditions['delai_min_jours']) || !is_int($conditions['delai_min_jours'])
            || $conditions['delai_min_jours'] < 1) {
            return '';
        }
        if (!array_key_exists('remboursable', $conditions) || $conditions['remboursable'] !== false
            || !array_key_exists('modifiable_en_ligne', $conditions) || $conditions['modifiable_en_ligne'] !== false) {
            return '';
        }
        $delai = $conditions['delai_min_jours'];
        return 'au moins ' . $delai . ($delai < 2 ? ' jour' : ' jours')
            . ' à l\'avance, non annulable, non remboursable, non modifiable en ligne';
    }

    /**
     * Regroupe des éléments nommés par nom court. Rend [slug => élément] pour les noms utilisables
     * et UNIQUES ; deux noms qui donnent le même nom court sont tous deux écartés et signalés.
     */
    private static function par_slug(array $elements, $cle_nom, $quoi, array &$signalements) {
        $vus = [];
        foreach ($elements as $element) {
            if (!is_array($element)) {
                continue;
            }
            $nom = self::nom_de(isset($element[$cle_nom]) ? $element[$cle_nom] : null);
            if ($nom === '') {
                continue;
            }
            $slug = self::slug($nom);
            if ($slug === '' || strlen($slug) > self::SLUG_MAX) {
                $signalements[] = ucfirst($quoi) . ' « ' . $nom . ' » : ce nom ne peut pas nommer un champ, il n\'est pas synchronisé.';
                continue;
            }
            $vus[$slug][] = $element;
        }
        $uniques = [];
        foreach ($vus as $slug => $liste) {
            if (count($liste) > 1) {
                $signalements[] = ucfirst($quoi) . ' « ' . self::nom_de($liste[0][$cle_nom]) . ' » : ' . count($liste)
                    . ' éléments de Vigie portent ce nom, aucun n\'est synchronisé.';
                continue;
            }
            $uniques[(string) $slug] = $liste[0];
        }
        ksort($uniques, SORT_STRING);
        return $uniques;
    }

    /**
     * SOURCE « catalogue » : ce que la page « Tarifs S-PACE » doit contenir, d'après la réponse de
     * GET /tunnel/catalogue. La grille d'une taille est lue sur les espaces de cette taille : pour
     * une unité, le prix qu'ils portent TOUS ; s'ils n'en portent pas le même, le champ est VIDE et
     * l'écart est signalé (aucun prix n'est choisi, aucun n'est calculé).
     */
    public static function attendu_catalogue($donnees) {
        $catalogue = Sresa_Synchro::lire_catalogue($donnees);
        if ($catalogue === null) {
            return self::resultat('illisible');
        }
        $champs = [];
        $sig = [];
        $conditions = $catalogue['conditions'];
        self::poser($champs, $sig, 'sresa_tarifs_nr_delai_min_jours',
            self::valeur_de($conditions, 'delai_min_jours', 'nombre'), 'Tarif non remboursable : délai minimum (jours)');
        self::poser($champs, $sig, 'sresa_tarifs_nr_remise_pct',
            self::valeur_de($conditions, 'remise_pct', 'nombre'), 'Tarif non remboursable : remise (%)');
        $libelle = self::libelle_nanr($conditions);
        if ($libelle === '') {
            $sig[] = 'Vigie ne sert pas les conditions complètes du tarif non remboursable : son libellé est laissé vide.';
        }
        self::poser($champs, $sig, 'sresa_tarifs_nr_libelle', $libelle, 'Tarif non remboursable : libellé');
        self::poser($champs, $sig, 'sresa_tarifs_prix_mensuel_des_ht',
            self::valeur_de($donnees, 'prix_mensuel_des_ht', 'nombre'), 'Bureaux : prix mensuel « dès » (€ HT)');

        $groupes = [];
        foreach ($catalogue['espaces'] as $espace) {
            $nom = self::nom_de(isset($espace['taille']) ? $espace['taille'] : null);
            if ($nom === '') {
                continue;
            }
            $slug = self::slug($nom);
            if ($slug === '' || strlen($slug) > self::SLUG_MAX) {
                $groupes['']['noms'][$nom] = true;
                continue;
            }
            $groupes[$slug]['noms'][$nom] = true;
            foreach (self::cles_prix() as $cle => $inutile) {
                if (!isset($groupes[$slug]['prix'][$cle])) {
                    $groupes[$slug]['prix'][$cle] = [];
                }
                $valeur = array_key_exists($cle, $espace) ? $espace[$cle] : null;
                if (is_int($valeur) || is_float($valeur)) {
                    $groupes[$slug]['prix'][$cle]['v' . Sresa_Synchro::brut($valeur)] = true;
                }
            }
        }
        if (isset($groupes[''])) {
            foreach (array_keys($groupes['']['noms']) as $nom) {
                $sig[] = 'Taille « ' . $nom . ' » : ce nom ne peut pas nommer un champ, elle n\'est pas synchronisée.';
            }
            unset($groupes['']);
        }
        ksort($groupes, SORT_STRING);
        $tailles = [];
        foreach ($groupes as $slug => $groupe) {
            $noms = array_keys($groupe['noms']);
            if (count($noms) > 1) {
                $sig[] = 'Tailles « ' . implode(' » et « ', $noms) . ' » : leurs noms se confondent, aucune n\'est synchronisée.';
                continue;
            }
            $slug = (string) $slug;
            $tailles[] = $slug;
            $base = 'sresa_tarifs_taille_' . $slug . '_';
            self::poser($champs, $sig, $base . 'nom', (string) $noms[0], 'Taille « ' . $noms[0] . ' » : nom');
            foreach (self::cles_prix() as $cle => $libelle) {
                $valeurs = array_keys($groupe['prix'][$cle]);
                $prix = '';
                if (count($valeurs) === 1) {
                    $prix = substr((string) $valeurs[0], 1);
                } elseif (count($valeurs) > 1) {
                    $sig[] = 'Taille « ' . $noms[0] . ' », ' . $libelle . ' : ses espaces ne portent pas le même prix dans Vigie, le champ est laissé vide.';
                }
                self::poser($champs, $sig, $base . $cle, $prix, 'Taille « ' . $noms[0] . ' » : ' . $libelle);
            }
        }
        self::poser($champs, $sig, 'sresa_tarifs_tailles', implode(', ', $tailles), 'Tailles synchronisées (noms courts des champs)');
        return self::resultat('ok', $champs, $sig);
    }

    /**
     * SOURCE « options » : les options tarifées, d'après GET /tunnel/options. Pauses et
     * aménagements portent un nom : un jeu de champs chacun. La restauration n'en porte pas : elle
     * n'est rangée que si Vigie en sert UNE seule ligne. Le prêt de matériel n'est pas proposé en
     * ligne : il n'est pas lu.
     */
    public static function attendu_options($donnees) {
        if (!is_array($donnees) || !isset($donnees['pauses'], $donnees['amenagements'])
            || !is_array($donnees['pauses']) || !is_array($donnees['amenagements'])) {
            return self::resultat('illisible');
        }
        $champs = [];
        $sig = [];
        $genres = [
            'pause' => ['pauses', 'descriptif', 'Pause', 'la pause'],
            'amenagement' => ['amenagements', 'description', 'Aménagement', 'l\'aménagement'],
        ];
        foreach ($genres as $genre => $regle) {
            foreach (self::par_slug($donnees[$regle[0]], 'nom', $regle[3], $sig) as $slug => $element) {
                $nom = self::nom_de($element['nom']);
                $base = 'sresa_tarifs_option_' . $genre . '_' . $slug . '_';
                $titre = $regle[2] . ' « ' . $nom . ' » : ';
                self::poser($champs, $sig, $base . 'nom', $nom, $titre . 'nom');
                self::poser($champs, $sig, $base . 'descriptif', self::valeur_de($element, $regle[1], 'texte'), $titre . 'descriptif');
                self::poser($champs, $sig, $base . 'prix_ht', self::valeur_de($element, 'prix_ht', 'nombre'), $titre . 'prix (€ HT)');
                self::poser($champs, $sig, $base . 'unite_facturation', self::valeur_de($element, 'unite_facturation', 'texte'), $titre . 'unité de facturation');
            }
        }
        $restauration = (isset($donnees['restauration']) && is_array($donnees['restauration'])) ? array_values(array_filter($donnees['restauration'], 'is_array')) : [];
        if (count($restauration) === 1) {
            self::poser($champs, $sig, 'sresa_tarifs_option_restauration_prix_ht', self::valeur_de($restauration[0], 'prix_ht', 'nombre'), 'Restauration : prix (€ HT)');
            self::poser($champs, $sig, 'sresa_tarifs_option_restauration_unite_facturation', self::valeur_de($restauration[0], 'unite_facturation', 'texte'), 'Restauration : unité de facturation');
        } elseif (count($restauration) > 1) {
            $sig[] = 'Restauration : Vigie en sert ' . count($restauration) . ' tarifs sans nom, aucun n\'est synchronisé.';
        }
        return self::resultat('ok', $champs, $sig);
    }

    /**
     * SOURCE « pass » : la page « Pass Bureau », d'après GET /tunnel/pass. Les prix HT et TTC sont
     * ceux que la route sert, recopiés ; un TTC absent reste VIDE. Une réponse sans Pass (ou
     * l'ancien contrat, « publie » à faux) ne vide rien : la page est gardée telle quelle.
     */
    public static function attendu_pass($donnees) {
        if (!is_array($donnees) || !isset($donnees['pass']) || !is_array($donnees['pass'])) {
            return self::resultat('illisible');
        }
        if ((array_key_exists('publie', $donnees) && $donnees['publie'] !== true) || !$donnees['pass']) {
            return self::resultat('vide', [], ['Vigie ne sert aucun Pass : la page « Pass Bureau » est gardée telle quelle.']);
        }
        $champs = [];
        $sig = [];
        self::poser($champs, $sig, 'sresa_pass_tva_pct', self::valeur_de($donnees, 'tva_pct', 'nombre'), 'Taux de TVA des prix TTC (%)');
        $liste = [];
        foreach (self::par_slug($donnees['pass'], 'nom', 'le Pass', $sig) as $slug => $pass) {
            $nom = self::nom_de($pass['nom']);
            $liste[] = $slug;
            $base = 'sresa_pass_' . $slug . '_';
            $titre = 'Pass « ' . $nom . ' » : ';
            foreach (self::cles_pass() as $cle => $regle) {
                self::poser($champs, $sig, $base . $cle, $cle === 'nom' ? $nom : self::valeur_de($pass, $cle, $regle[1]), $titre . $regle[0]);
            }
            self::poser($champs, $sig, $base . 'unite_prix', self::UNITE_PRIX_PASS, $titre . 'unité des prix');
            $lignes = (isset($pass['lignes']) && is_array($pass['lignes'])) ? array_values(array_filter($pass['lignes'], 'is_array')) : [];
            if (count($lignes) > self::LIGNES_MAX) {
                $sig[] = 'Pass « ' . $nom . ' » : seules ses ' . self::LIGNES_MAX . ' premières lignes sont synchronisées.';
                $lignes = array_slice($lignes, 0, self::LIGNES_MAX);
            }
            self::poser($champs, $sig, $base . 'lignes', (string) count($lignes), $titre . 'nombre de lignes');
            foreach ($lignes as $rang => $ligne) {
                foreach (self::cles_ligne() as $cle => $regle) {
                    self::poser($champs, $sig, $base . 'ligne_' . ($rang + 1) . '_' . $cle, self::valeur_de($ligne, $cle, $regle[1]),
                        $titre . 'ligne ' . ($rang + 1) . ', ' . $regle[0]);
                }
            }
        }
        self::poser($champs, $sig, 'sresa_pass_liste', implode(', ', $liste), 'Pass synchronisés (noms courts des champs)');
        return self::resultat('ok', $champs, $sig);
    }

    /** Les trois attendus, d'après les trois réponses (null = la source n'a pas répondu). */
    public static function attendus($catalogue, $options, $pass) {
        return [
            'catalogue' => $catalogue === null ? self::resultat('indisponible') : self::attendu_catalogue($catalogue),
            'options' => $options === null ? self::resultat('indisponible') : self::attendu_options($options),
            'pass' => $pass === null ? self::resultat('indisponible') : self::attendu_pass($pass),
        ];
    }

    /**
     * ANALYSE — compare les champs enregistrés aux attendus. N'écrit rien (le dépôt n'est que LU).
     * $registre : [champ => libellé] des champs déjà synchronisés — un champ du registre que sa
     * source ne sert plus est proposé VIDE. Une source qui n'est pas « ok » n'est pas comparée.
     * Rend ['ecarts' => [champ => ['avant', 'apres', 'libelle', 'page']], 'signalements' => [phrases],
     *       'etats' => [source => 'ok' | 'vide' | 'illisible' | 'indisponible']].
     */
    public static function analyser(array $attendus, array $registre, $depot) {
        $ecarts = [];
        $signalements = [];
        $etats = [];
        foreach (self::sources() as $source) {
            $attendu = (isset($attendus[$source]) && is_array($attendus[$source]) && isset($attendus[$source]['etat'], $attendus[$source]['champs']))
                ? $attendus[$source] : self::resultat('indisponible');
            $etats[$source] = (string) $attendu['etat'];
            if (isset($attendu['signalements']) && is_array($attendu['signalements'])) {
                foreach ($attendu['signalements'] as $phrase) {
                    $signalements[] = (string) $phrase;
                }
            }
            if ($attendu['etat'] !== 'ok' || !is_array($attendu['champs'])) {
                continue;
            }
            $libelles = [];
            foreach ($attendu['champs'] as $champ => $regle) {
                $libelles[(string) $champ] = isset($regle['libelle']) ? (string) $regle['libelle'] : (string) $champ;
            }
            foreach ($registre as $champ => $libelle) {
                if (!isset($libelles[(string) $champ])) {
                    $libelles[(string) $champ] = is_string($libelle) ? $libelle : (string) $champ;
                }
            }
            foreach ($libelles as $champ => $libelle) {
                if (self::source_de($champ) !== $source) {
                    continue;
                }
                $apres = isset($attendu['champs'][$champ]['valeur']) ? (string) $attendu['champs'][$champ]['valeur'] : '';
                $lu = $depot->lire($champ);
                $avant = ($lu === null || !is_scalar($lu)) ? null : (string) $lu;
                if (($avant === null ? '' : $avant) !== $apres) {
                    $ecarts[$champ] = ['avant' => $avant, 'apres' => $apres, 'libelle' => $libelle, 'page' => self::page_de($champ)];
                }
            }
        }
        ksort($ecarts, SORT_STRING);
        return ['ecarts' => $ecarts, 'signalements' => $signalements, 'etats' => $etats];
    }

    /**
     * LA porte d'écriture : tout ce que cette classe écrit ou efface passe ici. Un nom que
     * est_champ refuse n'est PAS écrit. Une valeur vide (ou null) EFFACE le champ.
     */
    private static function ecrire_garde($depot, $champ, $valeur) {
        if (!self::est_champ($champ)) {
            return false;
        }
        if ($valeur === null || $valeur === '') {
            $depot->effacer($champ);
        } else {
            $depot->ecrire($champ, (string) $valeur);
        }
        return true;
    }

    /**
     * APPLICATION — écrit les écarts d'une analyse par la porte d'écriture. La valeur « avant » est
     * RELUE au moment d'écrire (c'est elle que le retour arrière rendra).
     * Rend ['champs' => [champ => ['avant', 'apres', 'libelle']], 'refus' => [champ]].
     */
    public static function appliquer(array $analyse, $depot) {
        $faits = ['champs' => [], 'refus' => []];
        $ecarts = (isset($analyse['ecarts']) && is_array($analyse['ecarts'])) ? $analyse['ecarts'] : [];
        foreach ($ecarts as $champ => $changement) {
            if (!is_array($changement) || !array_key_exists('apres', $changement) || !is_string($changement['apres'])) {
                continue;
            }
            $lu = $depot->lire($champ);
            $avant = ($lu === null || !is_scalar($lu)) ? null : (string) $lu;
            if (!self::ecrire_garde($depot, $champ, $changement['apres'])) {
                $faits['refus'][] = (string) $champ;
                continue;
            }
            $faits['champs'][$champ] = [
                'avant' => $avant,
                'apres' => $changement['apres'],
                'libelle' => isset($changement['libelle']) ? (string) $changement['libelle'] : (string) $champ,
            ];
        }
        return $faits;
    }

    /**
     * RETOUR ARRIÈRE des champs d'UNE application : chacun retrouve sa valeur d'avant (un champ
     * qui n'existait pas est effacé). Un champ qui ne porte plus la valeur écrite n'est PAS touché.
     * Rend ['restaures' => n, 'conflits' => [champ]].
     */
    public static function annuler($faits, $depot) {
        $restaures = 0;
        $conflits = [];
        $champs = (is_array($faits) && isset($faits['champs']) && is_array($faits['champs'])) ? $faits['champs'] : [];
        foreach ($champs as $champ => $changement) {
            if (!self::est_champ($champ) || !is_array($changement) || !array_key_exists('avant', $changement) || !array_key_exists('apres', $changement)) {
                $conflits[] = (string) $champ;
                continue;
            }
            $actuel = $depot->lire($champ);
            if (($actuel === null ? '' : (string) $actuel) !== (string) $changement['apres']) {
                $conflits[] = (string) $champ;
                continue;
            }
            if (self::ecrire_garde($depot, $champ, $changement['avant'])) {
                $restaures++;
            }
        }
        return ['restaures' => $restaures, 'conflits' => $conflits];
    }

    /**
     * Le registre [champ => libellé] après une application ou un retour arrière : un champ qui
     * porte une valeur y est, un champ effacé n'y est plus.
     */
    public static function registre_apres(array $registre, $faits, $depot) {
        $champs = (is_array($faits) && isset($faits['champs']) && is_array($faits['champs'])) ? $faits['champs'] : [];
        foreach ($champs as $champ => $changement) {
            if (!self::est_champ($champ)) {
                continue;
            }
            if ($depot->lire($champ) === null) {
                unset($registre[$champ]);
            } else {
                $registre[$champ] = (is_array($changement) && isset($changement['libelle'])) ? (string) $changement['libelle'] : (string) $champ;
            }
        }
        ksort($registre, SORT_STRING);
        return $registre;
    }

    /**
     * DÉTECTION (lecture seule) : le nombre de valeurs en écart sur les deux pages, ou null si
     * aucune source n'a pu être comparée (le compte précédent est alors gardé par l'appelant).
     */
    public static function compter(array $analyse) {
        $compare = false;
        if (isset($analyse['etats']) && is_array($analyse['etats'])) {
            foreach ($analyse['etats'] as $etat) {
                $compare = $compare || $etat === 'ok';
            }
        }
        return $compare ? count($analyse['ecarts']) : null;
    }
}
