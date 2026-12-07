<?php
/**
 * Synchronisation Vigie → fiches (lot C1a) — LA LOGIQUE PURE.
 *
 * Cette classe n'appelle AUCUNE fonction de WordPress ni d'ACF : elle reçoit des tableaux (les
 * fiches lues, le catalogue lu) et un « dépôt » (un objet qui sait lire, écrire et effacer UN champ
 * d'UNE fiche). Elle se teste donc en ligne de commande, hors de WordPress.
 *
 * Règles (décisions d'Olivier du 06/12/2026) :
 *   - la synchronisation n'écrit QUE dans ses propres champs (correspondance() ci-dessous) : jamais
 *     le titre, le contenu, un champ éditorial, un statut, ni le code de jointure ;
 *   - une valeur est copiée BRUTE (aucune mise en forme, aucun calcul — surtout pas sur un prix) ;
 *   - une valeur absente de l'API (null) donne un champ VIDE, jamais 0 ;
 *   - (C1b) un champ à liste fermée (la disponibilité) ne reçoit qu'une valeur de sa liste, sinon VIDE ;
 *   - une fiche sans code, au code inconnu ou au code ambigu n'est jamais écrite : elle est signalée ;
 *   - un code enregistré n'est jamais vidé ni refusé parce que l'API ne répond pas.
 */

if (!defined('ABSPATH')) {
    exit;
}

class Sresa_Synchro {

    /** Le champ de jointure : il existe déjà sur les fiches, la synchronisation ne l'écrit JAMAIS. */
    const CHAMP_CODE = 'fe_sresa_code';
    /** Nombre d'applications gardées au journal (les plus récentes). */
    const JOURNAL_MAX = 20;

    /**
     * LA table de correspondance — le SEUL endroit à modifier pour ajouter ou retirer un champ.
     * champ de la fiche => [source, clé de l'API, libellé affiché].
     *   source « espace »     : une clé de l'espace dans GET /tunnel/catalogue (espaces[]) ;
     *   source « conditions » : une clé de « tarif_non_remboursable », en tête de la même réponse
     *                           (la même valeur pour toutes les fiches, recopiée sur chacune).
     * Les noms de clés sont ceux de api/sresa/lib/catalogue.js (CLES_ESPACE, CLES_TARIF_NON_REMBOURSABLE).
     *
     * (C1b) Un 4e élément, facultatif : la liste FERMÉE des valeurs admises. Pour un tel champ, toute
     * valeur servie hors de la liste (null compris) est rangée VIDE, et une valeur non nulle hors de
     * la liste est SIGNALÉE « valeur inconnue » par l'analyse — jamais devinée, jamais rapprochée.
     * « disponibilite » est un état que Vigie calcule : il est recopié, jamais calculé ni déduit ici.
     */
    public static function correspondance() {
        return [
            'sresa_nom' => ['espace', 'nom', 'Nom dans Vigie'],
            'sresa_type' => ['espace', 'type', 'Type (bureau ou salle)'],
            'sresa_capacite' => ['espace', 'capacite', 'Capacité (personnes)'],
            'sresa_surface_m2' => ['espace', 'surface_m2', 'Surface (m²)'],
            'sresa_taille' => ['espace', 'taille', 'Taille (catégorie)'],
            'sresa_reservable' => ['espace', 'reservable', 'Réservable en ligne (1 = oui, 0 = non)'],
            'sresa_prix_heure_ht' => ['espace', 'prix_heure_ht', 'Prix standard, heure (€ HT)'],
            'sresa_prix_demi_journee_ht' => ['espace', 'prix_demi_journee_ht', 'Prix standard, demi-journée (€ HT)'],
            'sresa_prix_journee_ht' => ['espace', 'prix_journee_ht', 'Prix standard, journée (€ HT)'],
            'sresa_prix_heure_non_remboursable_ht' => ['espace', 'prix_heure_non_remboursable_ht', 'Prix non remboursable, heure (€ HT)'],
            'sresa_prix_demi_journee_non_remboursable_ht' => ['espace', 'prix_demi_journee_non_remboursable_ht', 'Prix non remboursable, demi-journée (€ HT)'],
            'sresa_prix_journee_non_remboursable_ht' => ['espace', 'prix_journee_non_remboursable_ht', 'Prix non remboursable, journée (€ HT)'],
            'sresa_prix_mensuel_reference_ht' => ['espace', 'prix_mensuel_reference_ht', 'Prix mensuel de référence (€ HT)'],
            'sresa_nr_remise_pct' => ['conditions', 'remise_pct', 'Tarif non remboursable : remise (%)'],
            'sresa_nr_delai_min_jours' => ['conditions', 'delai_min_jours', 'Tarif non remboursable : délai minimum (jours)'],
            'sresa_disponibilite' => ['espace', 'disponibilite', 'Disponibilité (libre, bientot, ou vide)', ['libre', 'bientot']],
        ];
    }

    /** (C1b) La liste fermée des valeurs admises d'un champ ; null si le champ reçoit toute valeur brute. */
    public static function valeurs_admises($champ) {
        $table = self::correspondance();
        return (is_string($champ) && isset($table[$champ][3]) && is_array($table[$champ][3])) ? $table[$champ][3] : null;
    }

    /** (C1b) La valeur à RANGER : pour un champ à liste fermée, ce qui n'est pas dans la liste devient ''. */
    public static function admise($champ, $brut) {
        $liste = self::valeurs_admises($champ);
        if ($liste === null) {
            return $brut;
        }
        return in_array($brut, $liste, true) ? $brut : '';
    }

    /** Une valeur de l'API telle qu'on peut la MONTRER dans un signalement (60 caractères au plus). */
    private static function lisible($valeur) {
        if (!is_scalar($valeur)) {
            return '(liste ou objet)';
        }
        $texte = self::brut($valeur);
        if (function_exists('mb_strlen') && function_exists('mb_substr') && mb_strlen($texte, 'UTF-8') > 60) {
            return mb_substr($texte, 0, 60, 'UTF-8') . '…';
        }
        return $texte;
    }

    /**
     * (C1b) Les valeurs INCONNUES qu'un espace porte : pour chaque champ à liste fermée, une valeur
     * servie, non nulle, qui n'est pas dans la liste. Rend [champ => valeur telle que servie].
     */
    public static function valeurs_inconnues(array $espace, array $conditions) {
        $inconnues = [];
        foreach (self::correspondance() as $champ => $regle) {
            if (!isset($regle[3]) || !is_array($regle[3])) {
                continue;
            }
            $source = $regle[0] === 'conditions' ? $conditions : $espace;
            $valeur = array_key_exists($regle[1], $source) ? $source[$regle[1]] : null;
            if ($valeur === null || in_array($valeur, $regle[3], true)) {
                continue;
            }
            $inconnues[$champ] = self::lisible($valeur);
        }
        return $inconnues;
    }

    /** Les noms des champs synchronisés. */
    public static function champs() {
        return array_keys(self::correspondance());
    }

    /** Vrai si $nom est un champ que la synchronisation a le droit d'écrire. */
    public static function est_champ_synchronise($nom) {
        return is_string($nom) && array_key_exists($nom, self::correspondance());
    }

    /**
     * Valeur BRUTE d'une clé de l'API, telle qu'elle est rangée dans un champ (texte) :
     * null → '' ; vrai/faux → '1'/'0' ; nombre → son écriture (point décimal, sans arrondi) ;
     * texte → tel quel ; autre chose (liste, objet) → ''.
     */
    public static function brut($valeur) {
        if ($valeur === null) {
            return '';
        }
        if (is_bool($valeur)) {
            return $valeur ? '1' : '0';
        }
        if (is_int($valeur) || is_float($valeur)) {
            // json_encode : écriture indépendante de la langue du serveur (jamais « 15,44 »).
            $ecrit = json_encode($valeur);
            return is_string($ecrit) ? $ecrit : '';
        }
        if (is_string($valeur)) {
            return $valeur;
        }
        return '';
    }

    /**
     * Le catalogue reçu de l'API, vérifié et rangé par code. Rend null si la réponse n'a pas la
     * forme attendue (jamais confondu avec « aucun espace ») :
     *   ['espaces' => [code => espace], 'doubles' => [codes portés par plusieurs espaces],
     *    'conditions' => tableau de tarif_non_remboursable]
     */
    public static function lire_catalogue($donnees) {
        if (!is_array($donnees) || !isset($donnees['espaces']) || !is_array($donnees['espaces']) || !$donnees['espaces']) {
            return null;
        }
        $espaces = [];
        $doubles = [];
        foreach ($donnees['espaces'] as $espace) {
            if (!is_array($espace) || !isset($espace['code']) || !is_string($espace['code'])) {
                continue;
            }
            $code = trim($espace['code']);
            if ($code === '') {
                continue;
            }
            if (isset($espaces[$code])) {
                $doubles[$code] = true;
                continue;
            }
            $espaces[$code] = $espace;
        }
        if (!$espaces) {
            return null;
        }
        $conditions = (isset($donnees['tarif_non_remboursable']) && is_array($donnees['tarif_non_remboursable']))
            ? $donnees['tarif_non_remboursable'] : [];
        return ['espaces' => $espaces, 'doubles' => array_keys($doubles), 'conditions' => $conditions];
    }

    /** Le code d'une fiche, nettoyé de ses blancs. */
    private static function code_de($fiche) {
        return (isset($fiche['code']) && is_scalar($fiche['code'])) ? trim((string) $fiche['code']) : '';
    }

    /** L'état du code d'une fiche face au catalogue : 'ok', 'vide', 'inconnu' ou 'double'. */
    public static function etat_code($code, array $catalogue) {
        if ($code === '') {
            return 'vide';
        }
        if (in_array($code, $catalogue['doubles'], true)) {
            return 'double';
        }
        return isset($catalogue['espaces'][$code]) ? 'ok' : 'inconnu';
    }

    /** Ce que les champs d'une fiche doivent contenir pour cet espace : [champ => valeur brute]. */
    public static function attendu(array $espace, array $conditions) {
        $attendu = [];
        foreach (self::correspondance() as $champ => $regle) {
            $source = $regle[0] === 'conditions' ? $conditions : $espace;
            $attendu[$champ] = self::admise($champ, self::brut(array_key_exists($regle[1], $source) ? $source[$regle[1]] : null));
        }
        return $attendu;
    }

    /**
     * ANALYSE — compare les fiches au catalogue. N'écrit rien.
     * $fiches : liste de ['id', 'titre', 'code', 'champs' => [champ => valeur enregistrée | null]].
     * Rend ['ecarts' => [id => ['id', 'titre', 'code', 'champs' => [champ => ['avant', 'apres']]]],
     *       'fiches_lues' => n, 'fiches_rapprochees' => n,
     *       'valeurs_inconnues' => [code => ['code', 'nom', 'champs' => [champ => valeur servie]]]].
     * Un champ jamais enregistré (null) et un champ vide sont la même chose.
     * (C1b) « valeurs_inconnues » ne porte que les espaces rapprochés à une fiche au moins ; une
     * valeur inconnue est signalée même si elle ne produit aucun écart (champ déjà vide).
     */
    public static function analyser(array $fiches, array $catalogue) {
        $ecarts = [];
        $inconnues = [];
        $rapprochees = 0;
        foreach ($fiches as $fiche) {
            $code = self::code_de($fiche);
            if (self::etat_code($code, $catalogue) !== 'ok') {
                continue;
            }
            $rapprochees++;
            if (!array_key_exists($code, $inconnues)) {
                $inconnues[$code] = self::valeurs_inconnues($catalogue['espaces'][$code], $catalogue['conditions']);
            }
            $attendu = self::attendu($catalogue['espaces'][$code], $catalogue['conditions']);
            $changements = [];
            foreach ($attendu as $champ => $apres) {
                $avant = (isset($fiche['champs'][$champ]) && is_scalar($fiche['champs'][$champ])) ? (string) $fiche['champs'][$champ] : null;
                if (($avant === null ? '' : $avant) !== $apres) {
                    $changements[$champ] = ['avant' => $avant, 'apres' => $apres];
                }
            }
            if ($changements) {
                $id = (int) $fiche['id'];
                $ecarts[$id] = [
                    'id' => $id,
                    'titre' => isset($fiche['titre']) ? (string) $fiche['titre'] : '',
                    'code' => $code,
                    'champs' => $changements,
                ];
            }
        }
        $signalees = [];
        foreach ($inconnues as $code => $champs) {
            if ($champs) {
                $nom = isset($catalogue['espaces'][$code]['nom']) && is_scalar($catalogue['espaces'][$code]['nom']) ? (string) $catalogue['espaces'][$code]['nom'] : '';
                $signalees[$code] = ['code' => (string) $code, 'nom' => $nom, 'champs' => $champs];
            }
        }
        return ['ecarts' => $ecarts, 'fiches_lues' => count($fiches), 'fiches_rapprochees' => $rapprochees, 'valeurs_inconnues' => $signalees];
    }

    /**
     * LA porte d'écriture : tout ce que la synchronisation écrit ou efface passe ici.
     * Un champ qui n'est pas dans correspondance() est REFUSÉ. $valeur null → le champ est effacé.
     */
    private static function ecrire_garde($depot, $id, $champ, $valeur) {
        if (!self::est_champ_synchronise($champ)) {
            return false;
        }
        if ($valeur === null) {
            $depot->effacer((int) $id, $champ);
        } else {
            $depot->ecrire((int) $id, $champ, (string) $valeur);
        }
        return true;
    }

    /**
     * APPLICATION — écrit les écarts d'une analyse, champ par champ, par la porte d'écriture.
     * La valeur « avant » est RELUE au moment d'écrire (c'est elle que le retour arrière rendra).
     * Rend l'entrée de journal : ['le', 'par', 'fiches' => [id => ['titre', 'code',
     * 'champs' => [champ => ['avant', 'apres']]]], 'refus' => [[id, champ]], 'annulee_le', 'annulee_par'].
     */
    public static function appliquer(array $analyse, $depot, $par, $le) {
        $entree = ['le' => (int) $le, 'par' => (string) $par, 'fiches' => [], 'refus' => [], 'annulee_le' => 0, 'annulee_par' => ''];
        $ecarts = (isset($analyse['ecarts']) && is_array($analyse['ecarts'])) ? $analyse['ecarts'] : [];
        foreach ($ecarts as $ecart) {
            if (!is_array($ecart) || !isset($ecart['id'], $ecart['champs']) || !is_array($ecart['champs'])) {
                continue;
            }
            $id = (int) $ecart['id'];
            $faits = [];
            foreach ($ecart['champs'] as $champ => $changement) {
                if (!is_array($changement) || !array_key_exists('apres', $changement) || !is_scalar($changement['apres'])) {
                    continue;
                }
                // (C1b) Champ à liste fermée : même une analyse trafiquée n'y écrit qu'une valeur admise, ou vide.
                $apres = self::admise($champ, (string) $changement['apres']);
                $avant = self::est_champ_synchronise($champ) ? $depot->lire($id, $champ) : null;
                if (!self::ecrire_garde($depot, $id, $champ, $apres)) {
                    $entree['refus'][] = [$id, (string) $champ];
                    continue;
                }
                $faits[$champ] = ['avant' => $avant === null ? null : (string) $avant, 'apres' => $apres];
            }
            if ($faits) {
                $entree['fiches'][$id] = [
                    'titre' => isset($ecart['titre']) ? (string) $ecart['titre'] : '',
                    'code' => isset($ecart['code']) ? (string) $ecart['code'] : '',
                    'champs' => $faits,
                ];
            }
        }
        return $entree;
    }

    /** Nombre de champs écrits par une entrée de journal. */
    public static function compter_champs(array $entree) {
        $n = 0;
        if (isset($entree['fiches']) && is_array($entree['fiches'])) {
            foreach ($entree['fiches'] as $fiche) {
                $n += isset($fiche['champs']) && is_array($fiche['champs']) ? count($fiche['champs']) : 0;
            }
        }
        return $n;
    }

    /** Ajoute une entrée au journal et ne garde que les $max plus récentes. */
    public static function journal_ajouter(array $journal, array $entree, $max = self::JOURNAL_MAX) {
        $journal[] = $entree;
        $max = max(1, (int) $max);
        return count($journal) > $max ? array_slice($journal, -$max) : array_values($journal);
    }

    /**
     * RETOUR ARRIÈRE de la DERNIÈRE application, et d'elle seule : chaque champ qu'elle a écrit
     * retrouve sa valeur d'avant (un champ qui n'existait pas est effacé). Un champ qui ne porte
     * plus la valeur écrite par cette application n'est PAS touché : il est rendu dans « conflits ».
     * Rend ['fait' => bool, 'motif' => string, 'journal' => journal mis à jour,
     *       'restaures' => n, 'conflits' => [[id, champ]]].
     */
    public static function annuler_derniere(array $journal, $depot, $par, $le) {
        $rien = ['fait' => false, 'motif' => '', 'journal' => $journal, 'restaures' => 0, 'conflits' => []];
        if (!$journal) {
            $rien['motif'] = 'journal_vide';
            return $rien;
        }
        $journal = array_values($journal);
        $rang = count($journal) - 1;
        $entree = $journal[$rang];
        if (!is_array($entree) || !isset($entree['fiches']) || !is_array($entree['fiches'])) {
            $rien['motif'] = 'entree_illisible';
            return $rien;
        }
        if (!empty($entree['annulee_le'])) {
            $rien['motif'] = 'deja_annulee';
            return $rien;
        }
        $restaures = 0;
        $conflits = [];
        foreach ($entree['fiches'] as $id => $fiche) {
            if (!isset($fiche['champs']) || !is_array($fiche['champs'])) {
                continue;
            }
            foreach ($fiche['champs'] as $champ => $changement) {
                if (!self::est_champ_synchronise($champ)) {
                    $conflits[] = [(int) $id, (string) $champ];
                    continue;
                }
                $actuel = $depot->lire((int) $id, $champ);
                if (($actuel === null ? '' : (string) $actuel) !== (string) $changement['apres']) {
                    $conflits[] = [(int) $id, (string) $champ];
                    continue;
                }
                if (self::ecrire_garde($depot, (int) $id, $champ, $changement['avant'])) {
                    $restaures++;
                }
            }
        }
        $journal[$rang]['annulee_le'] = (int) $le;
        $journal[$rang]['annulee_par'] = (string) $par;
        return ['fait' => true, 'motif' => '', 'journal' => $journal, 'restaures' => $restaures, 'conflits' => $conflits];
    }

    /**
     * DÉTECTION (lecture seule) : combien de fiches ne correspondent plus au catalogue.
     * $catalogue null (API injoignable) → le dernier compte connu est gardé, l'état le dit.
     * Rend ['le' => instant du dernier compte réussi, 'nombre' => n | null, 'etat' => 'ok' | 'indisponible',
     *       'essai_le' => instant de cet essai].
     */
    public static function detecter(array $fiches, $catalogue, $le, $precedent = null) {
        if (!is_array($catalogue)) {
            $garde = is_array($precedent) ? $precedent : ['le' => 0, 'nombre' => null];
            return [
                'le' => isset($garde['le']) ? (int) $garde['le'] : 0,
                'nombre' => isset($garde['nombre']) ? $garde['nombre'] : null,
                'etat' => 'indisponible',
                'essai_le' => (int) $le,
            ];
        }
        $analyse = self::analyser($fiches, $catalogue);
        return ['le' => (int) $le, 'nombre' => count($analyse['ecarts']), 'etat' => 'ok', 'essai_le' => (int) $le];
    }

    /** Un titre réduit à ce qui se compare : minuscules, blancs repliés. Sert à SIGNALER, jamais à écrire. */
    public static function titre_compare($titre) {
        $t = trim(preg_replace('/\s+/u', ' ', html_entity_decode((string) $titre, ENT_QUOTES, 'UTF-8')));
        return function_exists('mb_strtolower') ? mb_strtolower($t, 'UTF-8') : strtolower($t);
    }

    /**
     * RAPPROCHEMENT (lecture seule) :
     *   'fiches_sans_espace'  => [['id', 'titre', 'code', 'motif' => 'vide' | 'inconnu' | 'double']]
     *   'espaces_sans_fiche'  => [['code', 'nom', 'type', 'reservable']]
     *   'titres_differents'   => [['id', 'titre', 'code', 'nom']]   (signalés, jamais écrasés)
     *   'codes_partages'      => [code => [id, id…]]  (plusieurs fiches pour un code : permis)
     */
    public static function rapprocher(array $fiches, array $catalogue) {
        $sans_espace = [];
        $titres = [];
        $par_code = [];
        foreach ($fiches as $fiche) {
            $code = self::code_de($fiche);
            $etat = self::etat_code($code, $catalogue);
            $id = (int) $fiche['id'];
            $titre = isset($fiche['titre']) ? (string) $fiche['titre'] : '';
            if ($etat !== 'ok') {
                $sans_espace[] = ['id' => $id, 'titre' => $titre, 'code' => $code, 'motif' => $etat];
                continue;
            }
            $par_code[$code][] = $id;
            $nom = isset($catalogue['espaces'][$code]['nom']) ? (string) $catalogue['espaces'][$code]['nom'] : '';
            if (self::titre_compare($titre) !== self::titre_compare($nom)) {
                $titres[] = ['id' => $id, 'titre' => $titre, 'code' => $code, 'nom' => $nom];
            }
        }
        $sans_fiche = [];
        foreach ($catalogue['espaces'] as $code => $espace) {
            if (!isset($par_code[$code])) {
                $sans_fiche[] = [
                    'code' => (string) $code,
                    'nom' => isset($espace['nom']) ? (string) $espace['nom'] : '',
                    'type' => isset($espace['type']) ? (string) $espace['type'] : '',
                    'reservable' => !empty($espace['reservable']),
                ];
            }
        }
        $partages = [];
        foreach ($par_code as $code => $ids) {
            if (count($ids) > 1) {
                $partages[$code] = $ids;
            }
        }
        return [
            'fiches_sans_espace' => $sans_espace,
            'espaces_sans_fiche' => $sans_fiche,
            'titres_differents' => $titres,
            'codes_partages' => $partages,
        ];
    }

    /**
     * LISTE DE CHOIX du code : [code => « CODE — NOM (type) »]. $catalogue null = API injoignable.
     * Le code déjà enregistré est TOUJOURS dans la liste, connu ou non, API joignable ou non.
     */
    public static function choix_codes($catalogue, $enregistre) {
        $choix = [];
        if (is_array($catalogue)) {
            foreach ($catalogue['espaces'] as $code => $espace) {
                $nom = isset($espace['nom']) ? (string) $espace['nom'] : '';
                $type = isset($espace['type']) ? (string) $espace['type'] : '';
                $choix[(string) $code] = $code . ' — ' . $nom . ($type !== '' ? ' (' . $type . ')' : '');
            }
        }
        $enregistre = trim((string) $enregistre);
        if ($enregistre !== '' && !isset($choix[$enregistre])) {
            $choix[$enregistre] = $enregistre . (is_array($catalogue)
                ? ' — code inconnu de Vigie (conservé)'
                : ' — Vigie injoignable (code conservé)');
        }
        return $choix;
    }

    /**
     * Un code saisi est-il acceptable ? Rend true, ou la phrase du refus.
     * Le code déjà enregistré est toujours accepté. API injoignable : rien d'autre ne l'est.
     */
    public static function valider_code($nouveau, $catalogue, $enregistre) {
        $nouveau = trim((string) $nouveau);
        $enregistre = trim((string) $enregistre);
        if ($nouveau === $enregistre) {
            return true;
        }
        if (!is_array($catalogue)) {
            return 'Vigie est injoignable : le code enregistré est conservé. Réessayez dans quelques minutes.';
        }
        if ($nouveau === '' || isset($catalogue['espaces'][$nouveau])) {
            return true;
        }
        return 'Ce code n\'existe pas dans Vigie : choisissez un espace de la liste.';
    }

    /** Le code à ENREGISTRER : le nouveau s'il est acceptable, sinon celui qui était enregistré. */
    public static function code_a_enregistrer($nouveau, $catalogue, $enregistre) {
        return self::valider_code($nouveau, $catalogue, $enregistre) === true ? trim((string) $nouveau) : trim((string) $enregistre);
    }
}
