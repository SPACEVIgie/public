=== S-PACE Réservation ===
Contributors: s-pace
Tags: réservation, salles, coworking
Requires at least: 5.5
Tested up to: 6.6
Requires PHP: 7.4
Stable tag: 2.7.22
License: GPLv2 or later

Tunnel de réservation en ligne pour S-PACE Business Center.

== Description ==

Ajoute le shortcode `[space_reservation]` : une salle de réunion ou un bureau peut être
réservé en ligne (recherche de disponibilité, options, devis ou paiement selon le profil
du client). Ajoute aussi `[space_mon_espace]` : l'espace client complet, sur le site
(email → lien reçu → liste des réservations → détail → demande d'annulation, modification
de l'effectif, suppression d'un jour, ajout/retrait d'une pause et modification de
l'aménagement de la salle). Ajoute enfin
`[space_disponibilite]` : sur la page d'une salle, la prochaine date libre pour une durée
choisie. Le plugin ne stocke aucune donnée sur le site — tout transite directement, depuis
le navigateur du visiteur, vers l'API S-RESA. Seule exception, dans le navigateur du client
et non sur le site : une fois son lien de connexion ouvert, le navigateur le garde 2 heures
au plus, pour que le client reste reconnu d'une page à l'autre (bouton « Se déconnecter »
dans `[space_mon_espace]` pour l'effacer avant).

== Installation ==

1. Installer et activer le plugin.
2. Réglages > S-PACE Réservation : vérifier l'URL de l'API S-RESA (par défaut
   `https://portail.s-pace.fr/sresa/api`) et renseigner la clé d'API communiquée par S-PACE.
   Elle est obligatoire : sans elle, l'API refuse la recherche de disponibilité et presque tout le
   tunnel de réservation (erreur 403). Seul `[space_mon_espace]` n'est pas concerné.
3. Placer le shortcode `[space_reservation]` sur la page de réservation du site.
4. Placer le shortcode `[space_mon_espace]` sur une page dédiée (ex. « Mon espace »), et
   ajouter cette page au menu du site. Renseigner ensuite « URL de l'espace client » dans
   les réglages du plugin avec l'URL de CETTE page (sinon le lien « Déjà client ? » du
   tunnel renvoie vers l'ancien espace client, sur un autre domaine).
5. Optionnel : placer `[space_disponibilite salle="CODE"]` sur la page d'une salle — le
   `CODE` et le shortcode prêt à copier de chaque salle réservable sont listés dans les
   réglages du plugin, section « Salles réservables ». Avec l'attribut `tunnel="URL"`
   pointant vers la page du shortcode `[space_reservation]`, le bouton « Réserver cette
   date » fonctionne.
6. Renseigner « URL de la page de réservation » dans les réglages avec l'URL de la page du
   shortcode `[space_reservation]` : le bouton « + Nouvelle réservation » de
   `[space_mon_espace]` s'affiche alors et y renvoie le client, identifié.

== Limites de la version actuelle ==

* Réservation sur plusieurs dates (non consécutives) prise en charge depuis le tunnel
  public : demande de devis dans tous les cas depuis la version 1.9.6, paiement en ligne
  par carte, sans identification nécessaire. Le crédit salle et le
  règlement sur facture fin de mois, eux, restent réservés à une réservation d'un seul jour
  — sur plusieurs dates, seuls devis et paiement en ligne sont proposés.
* Aucun mode de paiement immédiat (carte, crédit salle ou facture) n'est proposé sur une
  date de réservation qui tombe un jour férié validé — seule ou parmi d'autres dates d'une
  même demande : le centre est fermé ce jour-là, la demande passe automatiquement en devis
  pour validation par l'équipe.
* Le règlement sur facture fin de mois n'est proposé qu'aux clients ayant déjà un contrat
  actif chez S-PACE (jamais à un prospect, ni à un compte marqué inactif) : le mode de
  paiement affiché dépend du profil du client, décidé par le serveur, jamais par ce plugin.
* Prêt de matériel non proposé en ligne (nécessite une vérification côté S-PACE).
* `[space_disponibilite]` ne propose jamais un jour férié (même partiellement ouvert) : une
  réservation posée sur un férié n'est de toute façon jamais confirmée automatiquement. Ce
  shortcode ne vérifie pas non plus les occupations Outlook/S-EDL — comme le reste du
  tunnel, ce contrôle n'a lieu qu'à la confirmation, pas à la recherche.

== Changelog ==

= 2.7.22 =
* « Mes réservations », accessibilité (RGAA) : la demande d'annulation est confirmée avant l'envoi, avec la
  réservation et le remboursement prévu (11.12) ; un effectif refusé ou vide est dit à côté de son champ
  (11.10) ; étiquettes visibles pour l'ajout d'une pause et le motif (11.1) ; boutons et liens d'agenda
  nommés avec leur date (11.9).
* Ajout d'une pause : un formulaire modifié pendant la question est envoyé tel qu'il est affiché.

= 2.7.20 =
* Accessibilité du tunnel (RGAA) : remplissage automatique des coordonnées (11.13), choix de l'espace et
  du mode de paiement en groupes nommés (11.5), lien de chaque fiche avec le nom de l'espace (6.1).
* Le lien vers la fiche d'un bureau dit « Voir le bureau » au lieu de « Voir la salle ».

= 2.7.18 =
* « Aucune salle de réunion ne convient, mais ces bureaux sont libres. » : accord corrigé, à l'écran et
  dans l'annonce.

= 2.7.17 =
* Plateaux repas : livrés à 12:30, et proposés seulement si le créneau couvre cette heure (ils étaient
  aussi demandés pour l'après-midi). Sur plusieurs dates, servis et facturés aux seules dates qui la
  couvrent. L'heure est affichée aux options et au récapitulatif.

= 2.7.16 =
* Lecteurs d'écran (RGAA 9.1) : les titres d'étape du tunnel et les titres de « mon espace » sont des
  titres de niveau 2. Aspect inchangé.

= 2.7.15 =
* `[space_disponibilite]` : la date trouvée et les jours libres du calendrier sont annoncés aux lecteurs
  d'écran, et le curseur suit l'ouverture et la fermeture du calendrier.
* « Mon espace » : écrans, messages et questions sont annoncés ; le curseur n'est plus perdu après un
  geste. Une réservation s'ouvre aussi au clavier.
* « Mon espace », ajout d'une pause : la formule choisie est bien celle qui est ajoutée (la liste
  revenait à la première formule avant la confirmation).

= 2.7.14 =
* Lecteurs d'écran (RGAA 7.5) : le résultat de la recherche est annoncé avec l'étape Salle (nombre
  d'espaces, aucune disponibilité, ou autre type d'espace proposé), et redit s'il change.
* Clavier (RGAA 12.8) : à chaque changement d'étape, le curseur va au titre de l'étape. Il n'est plus
  perdu après une recherche en erreur, l'application ou le retrait d'un code promo.
* Inscription à la liste d'attente et envoi du lien de connexion : le message final est annoncé.

= 2.7.13 =
* Une adresse e-mail mal écrite est refusée dès la saisie, avec un exemple : coordonnées, lien de
  connexion, liste d'attente et « mon espace ».
* Fenêtre « Ajouter une pause » : le curseur va au premier champ et reste dans la fenêtre, Échap la
  ferme, puis il revient au bouton d'origine. Elle est annoncée comme une boîte de dialogue nommée.

= 2.7.12 =
* Tunnel : un champ refusé est signalé comme erroné et rattaché au message affiché (`aria-invalid`,
  `aria-describedby`), y compris le choix professionnel ou particulier, les dates ajoutées, le code
  promo et les conditions générales. Le message d'une pause refusée s'affiche dans sa fenêtre.
* `[space_disponibilite]` : les étiquettes sont reliées à leur champ, le clavier garde sa position et la saisie d'une heure n'est plus interrompue.
* « Mon espace » : l'étiquette de l'aménagement est reliée à sa liste ; les champs sans étiquette
  visible ont un nom lu par les lecteurs d'écran.

= 2.7.11 =
* Accessibilité (RGAA 11.10) : les champs obligatoires portent un astérisque dans leur étiquette et
  l'attribut `required`, avec la mention « * Champ obligatoire », dans la barre de réservation et à
  chaque étape du tunnel (recherche, pause, coordonnées, conditions générales).
* Clavier : changer la durée, la période, la salle ou le mode de paiement avec les flèches ne fait plus
  perdre la position dans la page. La saisie d'une heure n'est plus interrompue.
* « Code promo » est une étiquette reliée à son champ.
* Lien de connexion expiré pendant la réservation : le client est prévenu et les prix sont relus.
* Coordonnée refusée par le serveur : le client est ramené sur le champ concerné.
* Paiement reçu sur une réservation annulée ou non confirmée : l'écran n'annonce plus une réservation
  confirmée (quand le serveur le signale).
* Récapitulatif : la note d'heure de pause est détachée du trait. Étape Salle : le texte parle de
  bureaux quand la recherche porte sur des bureaux.
* `[space_disponibilite]` sans code de salle : le message d'erreur n'est montré qu'aux rédacteurs.
* Deux exemplaires du plugin ne peuvent plus être actifs ensemble : un message remplace l'erreur fatale.
* Mise à jour : seule une Release publiée est proposée, jamais une simple étiquette ; un zip téléversé
  sous un autre nom de dossier remplace la version installée au lieu d'en créer une seconde.

= 2.7.10 =
* Récapitulatif sur une seule date : le créneau est affiché avec la date (journée, matin,
  après-midi ou heures précises).

= 2.7.9 =
* Pauses sur plusieurs dates : quand l'heure choisie tombe hors du créneau d'une date (journée et
  matinée dans la même demande), la pause de cette date est placée au milieu de son créneau, et
  l'écran le dit à l'étape des options et au récapitulatif.
* Sur une seule date, l'écran prévient si l'heure d'une pause est hors du créneau réservé.
* Première étape : la phrase sur le paiement est détachée du bouton « + Ajouter une date ».

= 2.7.8 =
* Plusieurs dates : la phrase de la première étape ne dit plus que le paiement en ligne est réservé
  aux clients identifiés ; il est ouvert à tous.
* Récapitulatif sur plusieurs dates : l'année est affichée avec chaque date.
* Étape des options : le titre « Aménagement » est détaché du bouton « + Ajouter une pause ».
* Limite de 10 dates : le message donne le numéro de téléphone.

= 2.7.7 =
* Montant annoncé avant paiement : il est désormais égal au montant débité dans tous les cas.
  Sur plusieurs dates, les options (pauses, plateaux repas, aménagement) sont comptées pour chaque
  date, et un code promo en euros est déduit comme le serveur le déduit, non plus à chaque date.
* TVA des options : le taux rendu par le serveur est utilisé quand il est présent, 20 % sinon.
* Plusieurs dates : l'écran des options rappelle qu'elles valent pour chaque date, et une demande est
  limitée à 10 dates, comme sur le serveur.

= 2.7.6 =
* Tunnel, écran des coordonnées : dans le choix « Professionnel / Particulier », le bouton radio
  s'affiche à côté du texte, centré en hauteur, et non plus au-dessus. La règle tient aussi face à
  une règle de page qui viserait les libellés d'un champ.

= 2.7.5 =
* Mesure de conversion : quand le serveur confirme un paiement en ligne (écran « Paiement confirmé »),
  le tunnel pousse un événement `sresa_paiement_confirme` dans `window.dataLayer`, avec la référence
  de la réservation (`transaction_id`) et la devise (`currency: 'EUR'`). Le montant (`value`) n'est
  joint que si le serveur le rend dans sa réponse de confirmation.
* Aucune donnée personnelle n'est transmise. L'extension ne charge ni Google Tag Manager ni gtag et
  ne pose aucun cookie : sans conteneur installé sur le site, l'événement reste sans effet.
* Un seul événement par réservation : un rechargement ou un retour arrière ne le renvoie pas. Rien ne
  part sur une demande de devis, une réservation sans paiement en ligne, une attente ou une erreur.

= 2.7.4 =
* Écran des coordonnées : les ronds « Professionnel » / « Particulier » et les cases à cocher
  reprennent leur taille naturelle (ils étaient étirés sur toute la largeur de leur colonne).
* Champ SIRET : il garde une largeur qui laisse lire ses 14 chiffres ; quand la place manque, le
  bouton « Remplir depuis le SIRET » passe sous le champ. Dès que la place suffit, rien ne change.

= 2.7.3 =
* Écran final du paiement : il lit maintenant la réponse du serveur au lieu de supposer le succès.
  Trois cas sont distingués : payé, en cours de vérification, non confirmé.
* Retour d'un paiement avec redirection : les paramètres sont retirés de l'adresse de la page et la
  réservation est vérifiée à l'arrivée.
* 20 intitulés de champ sont reliés à leur champ pour les lecteurs d'écran.
* L'annonce vocale de l'étape finale est conforme à l'écran affiché.

= 2.7.2 =
* Accessibilité du tunnel `[space_reservation]`, sans changement visible à la souris :
  les intitulés Date, Type d'espace, Durée, Effectif et Email sont reliés à leur champ ; les champs
  e-mail sans intitulé visible reçoivent un nom (« Adresse e-mail ») et `autocomplete="email"`.
* Une zone d'annonce (`aria-live="polite"`) par tunnel dit aux lecteurs d'écran les changements
  d'étape et les messages d'erreur, une seule fois.
* Contour de focus visible au clavier (après une tabulation) sur les champs, boutons et liens du tunnel.
* Deux `[space_reservation]` sur une même page ne portent plus le même id (le second est suffixé).
* Les textes neufs sont réunis dans un seul objet (`SPR_A11Y`, assets/tunnel.js).
* La barre `[sresa affichage="barre"]` n'est pas modifiée : ses intitulés, ses id par instance, sa
  zone d'annonce et son contour de focus étaient déjà en place.

= 2.7.1 =
* Mention du Pass Bureau, sous réglage : une case « Afficher la mention du Pass Bureau » dans
  Réglages → S-PACE Réservation, DÉCOCHÉE par défaut. Cochée, le shortcode `[sresa_pass]` ajoute
  sous les Pass la phrase « Bientôt, payez vos réservations en crédit Pass Bureau. » (texte
  reformulable par le filtre `sresa_textes_blocs`, clé `pass_mention_credit`).
* Case décochée : le rendu de `[sresa_pass]` est identique à celui de la 2.7.0. Aucun prix, aucun
  lien, aucun bouton, aucune page n'est ajouté ni modifié.

= 2.7.0 =
* Synchronisation Vigie — deux pages d'options, « Tarifs S-PACE » et « Pass Bureau », remplies par
  le même bouton manuel, renommé « Synchroniser depuis Vigie » : aperçu des écarts avant toute
  écriture, journal, retour arrière. Rien n'est écrit sans un clic sur « Appliquer ».
* « Tarifs S-PACE » : la grille par taille (prix standard et prix non remboursable, par unité), le
  délai et le libellé du tarif non remboursable tels que Vigie les sert, les options tarifées.
* « Pass Bureau » : les Pass en vente, leurs prix mensuels HT et TTC tels que Vigie les sert —
  jamais recalculés sur le site.
* Les valeurs se lisent par `get_field('<champ>', 'option')` ; sans ACF Pro, elles se relisent aux
  onglets « Tarifs S-PACE » et « Pass Bureau » de Réglages > S-PACE Synchronisation Vigie.
* Fiches : un groupe de champs « Éditorial » (équipements, horaires), saisi à la main, à côté du
  groupe « Données S-RESA ». Il n'est pas déclaré si le site porte déjà un champ du même nom.
* Le contrôle quotidien, en lecture seule, compte aussi les valeurs des deux pages en écart.
* Clé d'API du serveur : saisie masquée (jamais réaffichée) dans Réglages > S-PACE Synchronisation
  Vigie, ou constante `SPACE_RESERVATION_SYNCHRO_API_KEY` dans `wp-config.php`. Elle ne sert qu'aux
  lectures faites par le serveur et ne part dans aucune page ni aucun script.
* `[sresa_tarifs]` — le libellé affiché « Tarif standard » devient « Tarif flexible ».

= 2.6.0 =
* `[space_mon_espace]` — détail d'une réservation annulée : une ligne « Frais d'annulation retenus »,
  sous la ligne « Montant », donne le montant retenu ; « Aucun frais » quand il est nul. Quand le
  montant n'est pas connu, la ligne n'est pas affichée.
* `[space_mon_espace]` — « Ajouter à mon agenda » n'est pas proposé tant qu'une demande d'annulation
  est en cours. Le titre de l'événement devient « Réservation de salle S-PACE — » suivi du nom de la
  salle, comme dans le courriel de confirmation.
* `[space_reservation]` — code promo : l'invite « Votre code » s'écrit en minuscules ; la saisie
  reste en majuscules.

= 2.5.1 =
* `[space_mon_espace]` — « Ajouter à mon agenda » : le lieu de l'événement (fichier .ics, Google
  Agenda, Outlook) est l'adresse de la salle, et non plus son nom. Sans adresse connue pour la
  réservation, le bouton n'est pas proposé.

= 2.5.0 =
* `[space_mon_espace]` — détail d'une réservation confirmée et à venir : nouveau bouton
  « Ajouter à mon agenda », qui propose un fichier .ics, un lien Google Agenda et un lien Outlook.
  Un événement par jour de réservation, à l'heure de Paris ; le code d'accès n'y figure jamais.
  L'écran rappelle que l'événement ne suit pas une modification ou une annulation. Pas de bouton
  sur une réservation qui n'est pas confirmée (option, devis envoyé…), annulée ou passée.
* `[space_mon_espace]` — détail d'une réservation annulée : la pastille « Définitif » et les
  commandes de modification (effectif, jour, pauses, aménagement) ne sont plus affichées.
* `[space_mon_espace]` — détail : un libellé (« Montant », « Participants ») ne touche plus sa
  valeur sur un écran étroit.

= 2.4.0 =
* `[space_reservation]` — le bandeau « Connecté » porte un bouton « Se déconnecter », comme
  « Mon espace ». La recherche en cours est conservée ; les prix affichés sont relus sans les
  remises du client.
* `[space_reservation]` — les blocs d'identification de l'étape Paiement, « Ce SIRET a déjà un
  compte » et la liste d'attente ont le même rendu que « Déjà client ? » : champ du tunnel, bouton
  « Recevoir mon lien » sur une ligne, qui passe sous le champ sur un écran étroit. La largeur
  minimale du champ e-mail se règle par la propriété `--sresa-identify-champ-min` (180 px par défaut).
* `[space_reservation]` — un champ rempli d'espaces n'est plus pris pour un champ renseigné (date,
  effectif, heures, SIRET, heure d'une pause, commentaire) ; après un refus, le curseur se place
  dans le champ à corriger.
* `[space_mon_espace]` — liste : une réservation annulée porte une seule pastille (« Annulée » ou
  « Annulée par notre équipe ») ; sur téléphone, les pastilles passent sous le titre au lieu de
  sortir de la carte, et la référence ne se coupe plus en son milieu.
* `[space_mon_espace]` — liste : les réservations annulées sont regroupées sous « Annulées », après
  « Passées ». Elles restent toutes visibles.
* `[space_mon_espace]` — détail d'une réservation annulée : un seul message au lieu de deux.
* Réglages et installation : la clé d'API est obligatoire (elle n'est plus dite facultative).

= 2.3.0 =
* `[space_reservation]` et `[space_mon_espace]` — le client qui a ouvert son lien de connexion
  reste reconnu pendant 2 heures en passant d'une page à l'autre du site : par le menu « Je
  réserve », en revenant sur la page, dans un nouvel onglet, au retour du paiement par carte. Il
  n'a plus à redemander un lien pour chaque nouvelle réservation.
* Le lien de connexion disparaît de la barre d'adresse dès l'arrivée sur la page : il ne reste
  ni dans l'historique, ni dans une adresse copiée ou mise en favori.
* `[space_reservation]` — écran de fin (« Demande envoyée », « Paiement confirmé », « Demande
  prise en compte ») : nouveau bouton « Nouvelle réservation ».
* `[space_mon_espace]` — détail d'une réservation : nouveau bouton « + Nouvelle réservation »,
  comme sur la liste.
* `[space_mon_espace]` — nouveau bouton « Se déconnecter », sur la liste et sur le détail : à
  utiliser sur un ordinateur partagé.
* `[space_mon_espace]` — détail d'une réservation : chaque jour indique son créneau (« Matin »,
  « Après-midi », « Journée », ou les heures de début et de fin pour une réservation à l'heure).
* Lien de connexion expiré : le tunnel le dit et reste utilisable sans être connecté ;
  `[space_mon_espace]` propose d'en redemander un.

= 2.2.1 =
* `[space_reservation]` — sur téléphone, au choix de l'espace, la pastille « Plus grande que votre
  besoin » ne recouvre plus le prix : elle passe sous le nom de l'espace quand la place manque.
* `[space_reservation]` — bloc « Déjà client ? » : le champ e-mail prend le style du tunnel (celui
  du champ du code promo) et le libellé du bouton « Recevoir mon lien » tient sur une ligne ; sur un
  écran étroit, le bouton passe sous le champ.

= 2.2.0 =
* Nouveau shortcode `[sresa affichage="barre"]` : une barre de réservation pour la page d'accueil,
  dont le bouton ouvre la page de réservation avec la recherche déjà remplie.
* Nouveau paramètre d'adresse `spr_type` : le type d'espace recherché.
* `[space_reservation]` — le tunnel lit le type d'espace, la date, la durée et l'effectif dans
  l'adresse de la page.
* `[space_reservation]` — sur un écran de 360 px de large, le bouton « Appliquer » du code promo ne
  dépasse plus de son cadre.

= 2.1.0 =
* Nombres à la française — les montants s'affichent désormais avec la virgule décimale et l'espace
  des milliers (« 1 250,50 € HT » au lieu de « 1250.50 € HT ») dans le tunnel `[space_reservation]`,
  dans l'espace client `[space_mon_espace]` et dans le bloc de `[space_disponibilite]`. Seul
  l'affichage change : aucun calcul, aucun montant transmis au serveur ou au paiement en ligne
  n'est modifié. Un montant illisible n'affiche plus de montant erroné : une salle passe en
  « Sur devis ».
* Nouveau shortcode `[space_valeur champ="sresa_…"]` : il rend un champ chiffré d'une fiche au
  format français (virgule décimale, espace des milliers, unité). La valeur enregistrée n'est pas
  touchée : seul ce que lit le visiteur change.
* Sur une page publique, un champ numérique « sresa_… » lu directement par le thème ou par le
  constructeur de pages sort lui aussi au format français, sans shortcode. Nouveau réglage
  « Afficher les nombres au format français », activé par défaut : le décocher rend l'affichage
  d'origine sans désactiver l'extension, et `[space_valeur]` continue de fonctionner.
* `[space_disponibilite]` — quand le visiteur a choisi une date au calendrier, le bloc s'intitule
  « Date choisie », et le lien « Voir un calendrier → » devient « Choisir une autre date → » dès
  qu'une date est affichée (même bouton, même calendrier). L'attribut `tunnel` accepte une adresse
  relative ; absent ou mal formé, il reprend l'adresse de la page de réservation des réglages.
* Nouveaux shortcodes `[space_etat_disponibilite]` (« Disponible », « Bientôt disponible », sinon
  rien) et `[space_lien_disponibles]` (lien vers la page des bureaux disponibles, dont l'adresse se
  règle dans « Voir les bureaux disponibles »).
* Fiches du site — nouvelle synchronisation des champs « Données S-RESA » avec le référentiel
  S-PACE. Elle ne part jamais seule : un bouton « Analyser » montre l'aperçu des changements,
  « Appliquer » les pose, « Annuler la dernière » les retire, et un journal en garde la trace. Une
  détection quotidienne signale les écarts, en lecture seule. Le titre, le contenu et le statut
  d'une fiche ne sont jamais modifiés.
* Réglages — nouveau lien « Nous contacter » (par défaut `/nous-contacter/`). Les adresses de la
  page de réservation et de l'espace client peuvent être saisies relatives ou absolues.
* Apparence — les couleurs, les espacements et les rayons passent par des propriétés CSS
  `--sresa-*`, que le thème peut redéfinir ; sans redéfinition, l'apparence est celle d'avant. Les
  fichiers de l'extension se chargent au rendu de ses shortcodes.

= 2.0.5 =
* [space_reservation] Le délai du tarif non remboursable n'est plus écrit dans l'extension : il
  vient du serveur. Jusqu'ici l'extension comparait à 21 jours écrits chez elle, et modifier la
  règle côté serveur laissait l'écran proposer — ou refuser — la case au mauvais jour. La valeur
  écrite dans l'extension est conservée comme repli : tant que le serveur ne sert aucun délai, le
  comportement reste exactement celui d'avant.
* [space_reservation] La remise du tarif non remboursable est désormais CHIFFRÉE AVANT le cochage.
  Jusqu'ici le pourcentage n'était connu qu'après avoir coché la case : le visiteur devait accepter
  une réservation « non annulable » pour apprendre ce qu'il obtenait en échange. Le pourcentage
  reste celui du serveur dans tous les cas, et l'écran n'annonce aucun chiffre lorsque le serveur
  n'en sert pas.
* [space_reservation] Les coordonnées d'un nouveau client deviennent obligatoires à l'écran : le
  nom du contact pour un professionnel, le nom complet pour un particulier, et le téléphone pour
  les deux. Une réservation ne part plus sans eux, le champ manquant est signalé et reçoit le
  curseur. Les numéros étrangers sont désormais acceptés — l'extension exigeait dix chiffres
  français, ce qui refusait un numéro belge ou suisse, et même un numéro français saisi avec son
  indicatif international.
* [space_reservation] Un client déjà identifié n'est pas concerné par ces champs : son parcours
  est inchangé, et ses coordonnées continuent de venir de sa fiche.
* Cette version contient aussi la 2.0.4, qui n'a pas été publiée séparément : le lien vers les
  conditions générales de prestations de services vient du serveur, qui nomme le texte en vigueur,
  avec l'adresse écrite dans l'extension conservée comme repli.

= 2.0.4 =
* [space_reservation] Le lien vers les conditions générales de prestations de services n'est plus
  écrit dans l'extension : il vient du serveur, qui nomme le texte en vigueur. Changer l'adresse
  de la page des conditions ne demande donc plus une mise à jour de l'extension. Le visiteur voit
  la même case et le même libellé qu'avant — c'est la destination du lien qui cesse d'être figée.
* Quand l'API refuse la réservation parce que les conditions n'ont pas été acceptées, le lien
  affiché avec son message pointe désormais vers le texte que le serveur nomme dans ce refus.
  Jusqu'ici cette adresse était reçue puis ignorée, et le lien restait celui écrit dans
  l'extension.
* L'adresse écrite dans l'extension est conservée comme repli : tant que le serveur ne nomme aucun
  texte (référentiel pas encore en service, illisible, ou aucune version connue), le lien reste
  exactement celui d'avant. Aucun écran n'est modifié, aucun réglage n'est ajouté.

= 2.0.3 =
* [space_reservation] Paiement par carte ouvert aux nouveaux clients — jusqu'ici, un visiteur qui
  n'était pas identifié ne voyait qu'un seul mode de règlement, « Demande de devis », même quand
  le paiement en ligne était possible pour le créneau choisi. Il voit désormais aussi « Paiement
  en ligne par carte » et peut confirmer sa réservation immédiatement, sans attendre un devis.
  C'est le serveur qui décide de la disponibilité (Stripe configuré, créneau non contesté, dans
  les horaires d'ouverture, délai suffisant), exactement comme pour un client identifié.
* Le crédit salle et la facture fin de mois restent réservés aux locataires : ils n'apparaissent
  pas pour un visiteur non identifié, qui n'y a pas droit.
* La carte est proposée, jamais pré-cochée : le parcours s'ouvre toujours sur « Demande de devis »,
  et le choix reste celui du client.
* Quand le paiement en ligne n'est pas disponible pour les dates demandées, un visiteur non
  identifié voit maintenant le motif rendu par le serveur (créneau déjà demandé par quelqu'un
  d'autre, hors horaires d'ouverture, délai trop court) au lieu de voir l'option simplement
  absente, sans explication.

= 2.0.2 =
* [space_reservation] Conditions générales de prestations de services — le récapitulatif porte
  désormais une case « J'ai lu et j'accepte les conditions générales de prestations de services »,
  avec le lien vers le texte (il s'ouvre dans un nouvel onglet : le parcours en cours et tout ce
  qui a été saisi sont conservés). Une seule case pour la réservation entière, quel que soit le
  nombre de dates, le mode de règlement (devis, crédit salle, facture fin de mois, paiement en
  ligne) et que le client soit identifié ou non.
* Tant qu'elle n'est pas cochée, le bouton d'envoi ne part pas et dit pourquoi : rien n'est créé,
  rien n'est facturé. Une fois cochée, l'acceptation voyage vers l'API S-RESA, qui l'enregistre
  avec son instant et la version du texte en vigueur. Si l'API la refuse, c'est sa phrase qui
  s'affiche et le client est ramené sur la case — jamais un refus muet.
* [space_reservation] Tarif non remboursable — la case s'intitule désormais « Tarif non annulable
  et non remboursable » (le pourcentage de remise s'y ajoute toujours, dès le cochage) et son
  texte dit la contrepartie : « En contrepartie, vous bénéficiez d'une remise sur le prix,
  affichée dès que vous cochez la case. Cette réservation ne pourra être ni annulée, ni
  remboursée, ni recréditée, ni modifiée en ligne (nous contacter reste possible, au cas par
  cas). » L'ancien texte parlait d'une réservation « annulée » là où le récapitulatif annonce
  « non annulable », et ne disait pas qu'une remise était accordée en échange.
* [space_reservation] Correctif : après un changement de dates qui désélectionne le tarif non
  remboursable, le message conseillait « cochez-le à nouveau si vous le souhaitez toujours » même
  quand la nouvelle date n'y donne plus droit — la case ayant disparu de l'écran, le conseil
  envoyait chercher ce qui n'existait plus. Dans ce cas, le message dit maintenant « Vos dates ont
  changé : le tarif non remboursable n'est pas disponible pour ces dates. » Quand la case reste
  proposée, le texte est inchangé.

= 2.0.1 =
* [space_reservation] Tarif non remboursable — l'écran disait « Non remboursable (-25 %) » et
  « Réservation non annulable » même quand le serveur avait REFUSÉ ce tarif (par exemple une
  réservation à moins de 21 jours vue depuis un autre fuseau horaire). Le prix affiché, lui, était
  bien le prix standard : la réservation était créée au tarif normal, le client n'était pas lésé,
  mais l'écran lui promettait une remise et un engagement qu'il n'avait pas. Le récapitulatif
  n'annonce désormais le tarif non remboursable que si le serveur l'a accordé ; sinon il le dit
  sobrement (« Le tarif non remboursable n'est pas disponible pour ces dates. ») et la demande
  d'envoi ne le réclame plus.
* Le pourcentage de remise affiché est désormais celui que le serveur renvoie, et non plus « 25 »
  écrit dans le plugin : changer le réglage côté équipe ne fait plus mentir l'écran. Tant que le
  pourcentage n'est pas connu (case pas encore cochée), le libellé n'annonce aucun chiffre plutôt
  qu'un chiffre périmé.
* Ces deux corrections valent aussi en multi-dates, où le plugin reconstruit lui-même le tarif
  total : le verdict du serveur et le pourcentage y sont désormais reportés.

= 2.0.0 =
* [space_reservation] Code promo — le champ manquait. L'API S-RESA accepte un code promo depuis le
  18/09 (vérification à la saisie, prix remisé, usage compté à la confirmation), mais aucun écran ne
  permettait de le saisir : un code créé par l'équipe était inutilisable en ligne. Un champ « Code
  promo » s'affiche désormais à l'étape 2 (choix de la salle), au même endroit que le tarif non
  remboursable : les deux leviers de prix ensemble, au-dessus de la liste dont ils changent les
  montants.
* Le code est vérifié dès la saisie (bouton « Appliquer ») et rien n'est consommé à ce moment-là :
  l'usage se compte à la confirmation, côté serveur. Un code valable rafraîchit aussitôt le prix de
  chaque salle affichée ; le récapitulatif rappelle le code et son sort réel avant l'envoi.
* Un code refusé est dit à l'écran, avec le motif et la marche à suivre (inconnu, pas encore
  valable, expiré, plafond d'utilisations atteint, déjà utilisé) — jamais un refus muet, et jamais
  un parcours interrompu : « continuez sans code » reste possible à tout moment. Un code valable
  mais moins avantageux qu'une remise déjà acquise (fidélité, tarif négocié, tarif non
  remboursable) est annoncé comme tel plutôt qu'affiché « appliqué » sans effet sur le prix : aucune
  remise ne se cumule, la plus avantageuse s'applique.
* Si le code cesse d'être valable entre la saisie et l'envoi (son dernier usage vient d'être pris
  par quelqu'un d'autre), la demande n'est jamais confirmée en silence à un autre prix : l'écran
  affiche le prix sans le code et propose de réserver quand même à ce prix, ou de revenir en
  arrière. Rien n'est créé tant que ce choix n'est pas fait.
* Le code saisi survit à une identification en cours de parcours (« Déjà client ? ») et à un
  changement de dates (contrairement au tarif non remboursable, dont l'éligibilité dépend, elle, des
  dates) ; il s'applique aussi à une réservation portant sur plusieurs dates. Un code réservé
  nominativement à un client n'est reconnu qu'une fois ce client identifié.
* Aucun changement côté serveur : le plugin n'ajoute aucune validation de son côté — il transmet le
  code et affiche ce que l'API en dit.

= 1.9.9 =
* [space_reservation] Le tarif non remboursable (-25 %, réservation à 21 jours calendaires
  minimum) est désormais proposé et chiffré dès le choix de la salle (étape 2), au lieu de
  n'apparaître qu'à l'étape Paiement : cochée là, chaque salle affichée se met à jour à son
  tarif remisé avant tout engagement. L'engagement réel (l'envoi de la demande) reste, lui,
  au récapitulatif, qui rappelle désormais explicitement « réservation non annulable » quand
  ce tarif est sélectionné. Un changement de dates (bouton Rechercher) décoche automatiquement
  ce choix comme avant, mais l'écran le signale maintenant explicitement au lieu de se
  contenter d'une case redevenue vide.
* Correctif : sur une réservation portant sur plusieurs dates, cocher le tarif non remboursable
  n'avait jusqu'ici aucun effet sur les prix affichés (la case demandait toujours le tarif
  standard en coulisses). Corrigé — le tarif remisé s'applique désormais aussi en multi-dates,
  sur la même règle d'éligibilité que l'envoi final (jour le plus tôt parmi les dates
  demandées).
* Correctif : un client cochant ce tarif puis s'identifiant en cours de parcours (« Déjà
  client ? ») le reperdait au retour alors que ses dates n'avaient pas changé. Ce choix
  voyage désormais avec le reste de la saisie en cours d'identification.

= 1.9.8 =
* [space_reservation] Lot D complet : le paiement en ligne par carte (Stripe) est désormais
  proposé aux clients identifiés même sur une réservation portant sur plusieurs dates (jusqu'ici
  seule la demande de devis était possible dès qu'une seconde date était ajoutée). Crédit salle
  et facture fin de mois restent réservés à une réservation d'un seul jour (confirmation/débit
  immédiat sur plusieurs jours à la fois n'a jamais été proposé). Le récapitulatif détaillait déjà
  chaque date avec son tarif et sa majoration jour férié éventuelle (lot D court, 1.9.6/1.9.7) --
  inchangé. Réservation mono-date : aucun changement de comportement.

= 1.9.7 =
* [space_reservation] Correctif regression fraiche du lot D court (1.9.6) : le snapshot
  d'identification (localStorage, TTL 2h) ne sauvegardait que la recherche mono-date -- un
  client qui ajoutait des dates supplementaires puis s'identifiait en cours de saisie (bandeau
  "Deja client ?", en haut du formulaire) les perdait au retour et repartait d'une seule date.
  Le snapshot porte desormais aussi les dates supplementaires (chacune avec sa propre duree et
  son creneau) et la disponibilite multi-dates deja chargee (evite un flash "Aucune
  disponibilite" pendant le rafraichissement). Au retour, le mode devis se reimpose comme
  attendu des que plusieurs dates sont restaurees (§8, inchange). Compatible avec un snapshot
  pose par une version anterieure a 1.9.6 (repli sur un tableau de dates supplementaires vide,
  comme avant ce chantier). Mono-date : comportement strictement inchange (verifie par un
  harnais de tests). Aucun changement cote serveur.

= 1.9.6 =
* [space_reservation] Lot D court -- devis multi-dates. Etape 1 : ajout/retrait de plusieurs
  dates (non necessairement consecutives), chacune avec sa propre duree (Journee / Demi-journee +
  Periode Matin/Apres-midi, meme vocabulaire que le lot B cote assistant staff). La recherche ne
  retient une salle que si elle est libre sur TOUTES les dates demandees (sinon : "Aucune salle
  n'est libre sur ces N dates" + une salle a laisser ses coordonnees, jamais un mur muet). Des que
  plusieurs dates sont demandees, le mode devis est IMPOSE : le paiement en ligne (et le credit
  salle / la facture fin de mois) ne sont plus proposes du tout (le serveur les refuserait de
  toute facon en 400), avec une phrase d'explication a la place. Etape 5 (recapitulatif) : une
  ligne par date au format du mail n. 4 "Tout est pret" (ex. "Lundi 21 septembre -- Apres-midi
  (14:00-18:00)") avec le prix du jour, et un total juste. Mono-date : comportement et rendu
  strictement inchanges (verifie par un harnais de tests). Aucun changement cote serveur -- il
  acceptait deja unite/creneau par jour (lots A, C/F du 31/08).

= 1.9.5 =
* [space_reservation] Correctif : la note "Les prix integrent les eventuelles remises auxquelles
  vous avez droit." (v1.9.4) s'affichait pour TOUT visiteur, y compris NON connecte, sous le
  bandeau "Deja client ?" -- contredisant l'invitation a s'identifier. Deplacee DANS
  renderIdentifyPrompt(), conditionnee comme le badge (state.identifie) : elle n'apparait plus
  qu'une fois connecte, juste sous le badge "Connecte", jamais a la place du bandeau non connecte.
  Verifie sur le bundle Autoptimize reellement servi (s-pace.fr), pas seulement le depot : les
  cinq autres points d'ergonomie de la v1.9.4 (bandeau unifie, "Aucune disponibilite" reformule,
  repli bureau/salle, horaires particuliers restyles, "Gerer mes reservations" a toutes les
  etapes) etaient deja effectivement en ligne, sans probleme de cache.

= 1.9.4 =
* [space_reservation] Six points d'ergonomie releves lors du test complet d'Olivier du 31/08 :
  bandeau "Deja client ?" (une seule formulation, au lieu de "Deja locataire S-PACE ?"/"Vous
  etes deja locataire S-PACE ?") ; note "Les prix integrent les eventuelles remises auxquelles
  vous avez droit." sous le badge a l'etape 1 ; ecran "Aucune disponibilite" reformule (deux
  issues -- une autre date, ou la liste d'attente -- "Modifier la recherche" remonte en
  premier) ; repli automatique vers l'AUTRE type d'espace (bureau ou salle de reunion)
  quand aucun espace du type demande ne convient, annonce au client ("Aucun bureau ne
  convient, mais ces salles de reunion sont libres.") ; horaires particuliers restyles (cases
  a cocher sur une ligne, sans cadre, titre non capitalise -- l'imbrication dans .spr-field
  appliquait par accident le style des champs texte aux cases) ; lien "Gerer mes reservations"
  desormais a TOUTES les etapes du tunnel des qu'un client est identifie, avec son token.

= 1.9.3 =
* [space_reservation] Identite resolue des l'arrivee sur le tunnel quand un lien de
  connexion est utilise, meme si aucune recherche n'a encore ete lancee (cas le plus
  frequent : le bandeau d'identification est au-dessus du formulaire) -- jusqu'ici le
  badge Connecte, la remise fidelite et le tarif prefere restaient invisibles tant que
  le client ne relancait pas une recherche a la main. Reprend le meme appel que l'etape
  Paiement (deja fonctionnel), sans nouveau mecanisme. L'etape Options (3) affiche
  desormais elle aussi le badge, comme les etapes 1, 2 et 4.

= 1.9.2 =
* [space_reservation] La majoration jour férié (appliquée automatiquement depuis le 16/08,
  jamais montrée jusqu'ici) apparaît désormais au récapitulatif : une ligne « Jour férié —
  <nom du férié> (<date>) » avec son montant, comme les autres lignes de prix — non cochable,
  elle découle de la date, comme la remise fidélité découle du statut du client. Le montant
  « estimé » affiché avant l'envoi de la demande l'inclut désormais aussi. Le message expliquant
  pourquoi le paiement en ligne n'est pas proposé ce jour-là porte maintenant le montant.

= 1.9.0 =
* [space_reservation] SIRET dans le tunnel : un nouveau client (absent de PCI) choisit
  explicitement professionnel/particulier ; un professionnel saisit son SIRET (obligatoire,
  14 chiffres), avec un bouton « Remplir depuis le SIRET » (jamais automatique, toujours
  corrigeable) qui interroge recherche-entreprises.api.gouv.fr — raison sociale, adresse de
  facturation, code NAF. Un établissement fermé est signalé (jamais bloquant, avec le
  téléphone) ; un SIRET introuvable ne bloque pas non plus (saisie manuelle).
* Un SIRET déjà connu de Vigie n'ouvre plus de formulaire de création : le tunnel propose de
  recevoir le lien de connexion existant (2 heures, même mécanisme qu'ailleurs) après
  vérification que l'email saisi correspond bien à ce tiers.
* Un nouveau client (professionnel ou particulier, absent de PCI) ne voit plus le paiement en
  ligne, le crédit salle ni la facture fin de mois — seule la demande de devis lui est
  proposée ; un client déjà identifié par lien magique garde tous les modes, inchangé.

= 1.8.2 =
* [space_mon_espace] « Jamais un mur » : chaque geste refusé pour cause de fenêtre (ou pour une
  cause permanente — annulation en cours, tarif non remboursable, tarif figé à la main) se termine
  désormais par une issue explicite — « Appelez-nous au 05 46 50 46 86, on trouvera une solution » —
  au lieu d'un simple renvoi vers « l'équipe ». Même texte partout (API S-RESA et les deux écrans
  client), calculé une seule fois par le module partagé (`window.SresaEspaceClientCore`).
* Le détail d'une réservation affiche désormais le MOTIF au-dessus des boutons « Modifier
  l'effectif »/« Supprimer ce jour » grisés ou absents (annulation en cours, définitif, NANR, tarif
  figé à la main) — jusqu'ici ces boutons se grisaient ou disparaissaient sans un mot pour
  l'expliquer.
* « Supprimer ce jour » tient désormais compte du tarif figé à la main (le bouton disparaissait
  déjà pour un tarif non remboursable, mais pas pour un tarif fixé manuellement — pourtant bloqué
  côté serveur depuis la version 1.8.0).

= 1.8.1 =
* [space_mon_espace] deux nouveaux gestes libre-service, jour par jour, portés par le même module
  partagé que les gestes 1.8.0 : « Ajouter/retirer une pause » et « Modifier l'aménagement de la
  salle ». Aucun paiement en ligne ni montant affiché — une pause ajoutée ou retirée fait l'objet
  d'une facturation complémentaire (ou d'un ajustement) traitée par l'équipe, jamais en ligne.
  L'aménagement n'a aucun effet sur le prix ni sur le statut de la réservation ; sa fenêtre de
  modification reste ouverte plus longtemps que celle des pauses (rien n'y est commandé chez un
  fournisseur). Toutes les règles (fenêtres, tarif figé à la main, tarif non remboursable, stock
  déjà sorti) restent arbitrées côté serveur, jamais devinées ici — comme en 1.8.0.
* Zéro ligne recopiée dans ce plugin pour ces deux gestes : ils viennent du module partagé
  (`window.SresaEspaceClientCore`) déjà chargé depuis la version 1.8.0.

= 1.8.0 =
* [space_mon_espace] deux nouveaux gestes libre-service, jour par jour, jusqu'ici réservés à
  l'espace client S-RESA historique (autre domaine) : « Modifier l'effectif » et « Supprimer un
  jour » (fenêtre, tarif figé à la main, palier de remboursement — toutes les règles restent
  arbitrées côté serveur, jamais devinées ici). Ligne « Participants » ajoutée au détail d'une
  réservation, et le paiement affiché tient désormais compte du mode de règlement (facture, crédit
  salle, gratuit) plutôt que du seul statut technique — une réservation réglée sur facture
  n'affiche plus « En attente » à tort.
* Changement structurel : `[space_mon_espace]` charge désormais un module JS partagé avec l'espace
  client S-RESA historique (même fichier, servi par S-PACE) — c'est lui qui porte ces deux gestes,
  pour que ce plugin n'ait plus à les recopier à chaque évolution (cf. la régression corrigée en
  1.7.5, causée par une telle recopie manquée). URL réglable dans Réglages > S-PACE Réservation. Si
  ce module est indisponible, `[space_mon_espace]` continue de fonctionner normalement (liste,
  détail, annulation) — seuls ces deux gestes sont alors temporairement masqués.

= 1.7.5 =
* [space_mon_espace] correctif régression du 29/08 : la liste « Mes réservations » n'affichait
  plus aucune date (numéro + statut seuls). Cause : le correctif serveur du 29/08 (période réelle
  calculée depuis les jours effectifs plutôt que le premier bloc) a retiré `date_debut`/`date_fin`
  de `GET /client/reservations` au profit de `premier_jour`/`dernier_jour`/`nb_jours` — ce fichier
  n'avait pas suivi. La liste affiche de nouveau la période ("2 septembre 2026", ou "4 journées,
  du 23 novembre au 14 décembre 2026" pour une réservation sur plusieurs jours non consécutifs),
  triée du plus proche au plus lointain ("À venir"), les réservations passées à part.

= 1.7.4 =
* [tunnel de reservation] refonte de l'ecran Options : les six lignes de pause (une par formule)
  sont remplacees par un bouton « + Ajouter une pause » ouvrant une modale (formule, descriptif,
  prix). Plusieurs pauses sont desormais possibles, chacune avec son PROPRE horaire (fini le
  10:30 impose a toutes, sans lien avec le creneau reellement reserve) - l'heure par defaut
  proposee est le milieu du creneau reserve, toujours modifiable. Chaque pause ajoutee apparait
  en ligne recapitulative modifiable et supprimable ; l'ajout/la modification/la suppression sont
  immediats, avec 6 secondes pour annuler (jamais une confirmation avant l'action).
* [tunnel de reservation] les prix HT/TTC de l'ecran Options affichent desormais le TTC en premier
  (« 8,40 EUR TTC (7,00 EUR HT) ») au lieu du HT - coherent avec l'etape Recapitulatif qui suivait
  deja cette convention depuis la 1.7.1.
* [tunnel de reservation] correctif annexe : l'estimation de prix affichee pour une pause au
  forfait (ex. capsules de cafe vendues par lot) ne comptait qu'un seul lot quel que soit le
  nombre saisi - la facturation reelle, cote serveur, etait deja correcte depuis le 28/08 ; seul
  le montant affiche AVANT paiement etait sous-estime.
* Une option tarifaire peut desormais etre marquee « ne sera pas proposee dans le tunnel » (cote
  S-PACE, ecran Parametres) : elle reste utilisable par l'equipe mais disparait du tunnel public -
  aucune option n'est concernee par defaut.

= 1.7.3 =
* [tunnel de reservation] : la proposition d'identification (« Deja locataire S-PACE ? ») est
  desormais visible des l'ecran de recherche et sur l'ecran Choix de la salle, plutot que la
  seule etape Paiement - facultative dans tous les cas, le tunnel reste utilisable sans.
* [tunnel de reservation] correctif : au retour du lien d'identification recu par email, le prix
  affiche restait celui d'AVANT l'identification (remise absente a l'ecran Salle, aux options et
  au recapitulatif) - la recherche de disponibilite n'etait jamais rejouee avec le lien desormais
  connu, seule la sauvegarde locale (anonyme) etait reaffichee. Corrige : la disponibilite est
  desormais toujours rafraichie avec le lien au retour, quelle que soit l'etape ou l'identification
  a ete demandee.
* [tunnel de reservation] : l'option de paiement « Facture fin de mois » affiche desormais le
  meme libelle que le mail de confirmation, fourni par le serveur.

= 1.7.2 =
* [tunnel de reservation] : la remise (statut fidelite, code promo ou tarif non remboursable)
  s'affiche desormais des l'ecran Choix de la salle pour un client deja identifie - jusqu'ici
  elle n'apparaissait qu'a partir du recapitulatif (etape Paiement), le prix affiche a l'ecran
  Salle changeant ensuite en cours de parcours. L'ecran Salle transmet desormais le lien
  d'identification au serveur, comme le reste du tunnel.
* [tunnel de reservation] : la recherche/salle/options en cours ne se perdait plus au retour du
  lien de connexion recu par email QUE si ce lien s'ouvrait dans le meme onglet - un client mail
  ouvre presque toujours ce lien dans un NOUVEL onglet, et repartait alors de l'etape 1. Corrige
  (la sauvegarde survit desormais au changement d'onglet) ; elle est effacee automatiquement une
  fois la reservation ou la demande de devis envoyee, ou si elle date de plus de 2 heures (duree
  du lien lui-meme).

= 1.7.1 =
* [tunnel de reservation] : tarif non remboursable (NANR) propose au client, sous forme d'une
  case a cocher optionnelle (jamais cochee par defaut) a l'etape Paiement - remise de 25%,
  proposee uniquement si la reservation demarre a 21 jours calendaires minimum. Le serveur
  reste seul decisionnaire (une case cochee a tort n'obtient jamais la remise). Rappel affiche :
  non remboursable, non modifiable en ligne en cas d'annulation ou de changement.
* [tunnel de reservation] : la remise qui s'applique (statut fidelite, code promo ou tarif non
  remboursable) est desormais annoncee au client, en note discrete pres du prix (etapes Salle,
  Recapitulatif et Paiement) - jusqu'ici invisible, une remise silencieuse ne fidelisait
  personne. Rien ne s'affiche si aucune remise ne s'applique.

= 1.7.0 =
* `[space_disponibilite]` : les durées proposées (journée / demi-journée / heures précises)
  sont désormais UNIQUEMENT celles que la salle accepte réellement (réglage S-RESA, ex.
  certaines salles n'acceptent pas la réservation à l'heure) — le widget ne proposait
  jusqu'ici aucun filtre et laissait choisir une durée que la salle refuse. Une seule durée
  acceptée → elle est annoncée, sans sélecteur à un seul choix.
* `[space_disponibilite]` : le bouton « Réserver cette date » s'affiche désormais aussi sans
  l'attribut `tunnel` sur le shortcode, en reprenant le réglage global « URL de la page de
  réservation » (posé en 1.6.0) — jusqu'ici ce réglage n'était lu que par
  `[space_mon_espace]`. Toujours aucune destination devinée si rien n'est réglé nulle part.
* `[space_disponibilite]` : « Voir une autre date » ouvre désormais un mini calendrier du
  mois (dates disponibles et indisponibles visibles, fermetures et jours fériés compris),
  plutôt que de faire défiler les dates une par une.
* `[space_disponibilite]` : le prix affiché porte désormais le HT et le TTC (jusqu'ici seul
  le TTC apparaissait).
* Correctif serveur associé (API S-RESA, hors ce plugin) : le tunnel refuse désormais
  explicitement une réservation sur une durée que la salle n'accepte pas, au lieu de
  dépendre d'un effet de bord de la grille tarifaire.

= 1.6.0 =
* Réglages : nouvelle section « Salles réservables » — nom, code et shortcode
  `[space_disponibilite salle="CODE"]` prêt à copier pour chaque salle, lus EN DIRECT sur
  l'API S-RESA (jamais saisis à la main : une salle réservable aujourd'hui peut ne plus
  l'être demain). Si l'API ne répond pas, l'écran le dit explicitement (« Liste
  indisponible, vérifiez la connexion ») — jamais une liste vide silencieuse.
* `[space_mon_espace]` : nouveau bouton « + Nouvelle réservation » sur l'écran « Mes
  réservations », vers la page qui porte `[space_reservation]` (nouveau réglage « URL de la
  page de réservation »). Le client y arrive identifié — le même lien de connexion (valable
  2 heures) est repassé au tunnel, qui le reconnaît sans lui redemander son email. Réglage
  vide → le bouton ne s'affiche pas (pas de destination devinée).

= 1.5.0 =
* « Ce qui se passe sur le site reste sur le site. » `[space_mon_espace]` devient l'espace
  client COMPLET, sur le site du client : formulaire email, lien reçu qui ramène sur CETTE
  page (au lieu de l'espace client historique, sur un autre domaine), liste des
  réservations, détail (dates, statut, paiement, montant TTC), demande d'annulation. Même
  mécanisme d'identification que le tunnel (lien magique par email, aucune donnée stockée
  par le plugin), mêmes routes API que l'ancien espace client — rien de dupliqué.
* Le lien « Déjà client ? Retrouvez vos réservations » de l'étape 1 du tunnel pointe
  désormais vers la page qui porte `[space_mon_espace]` (nouveau réglage « URL de l'espace
  client »), au lieu de l'espace client historique.
* Nouveau réglage « URL de retour du lien magique » : où le lien reçu par email ramène le
  client. Vide par défaut (repli sur la page qui contient le shortcode — cas normal).
* Nouveau shortcode `[space_disponibilite salle="CODE" tunnel="URL"]` : sur la page d'une
  salle, le visiteur choisit une durée (journée / demi-journée / heures précises — les
  mêmes que le tunnel), la prochaine date libre s'affiche avec son tarif, avec la
  possibilité d'en voir une autre. Le bouton « Réserver cette date » bascule vers le tunnel
  préempli (salle, date, durée). Une salle retirée de la réservation en ligne est refusée
  par le serveur, quel que soit ce que dit le shortcode ; l'absence de disponibilité se dit
  explicitement (jamais un formulaire vide).
* Réglages : tableau des shortcodes disponibles, avec ce que fait chacun.
* Tunnel : lit désormais un préremplissage optionnel dans l'URL (salle, date, durée) posé
  par `[space_disponibilite]` — sans effet sur une utilisation normale du tunnel.

= 1.4.0 =
* Nouveau shortcode `[space_mon_espace]` : carte d'accès à l'espace client (« Mon espace »),
  destinée à une page dédiée du site — visible sans intention de réserver. Même mécanisme
  d'identification que le tunnel (email → lien de connexion valable 2 heures, aucun mot de
  passe) : un simple lien vers l'espace client S-RESA existant, aucune logique dupliquée.
* Tunnel : lien « Déjà client ? Retrouvez vos réservations » ajouté dès l'étape 1 (Recherche)
  — jusqu'ici l'identification n'était proposée qu'à l'étape 4 (Paiement).

= 1.3.1 =
* Correctif — le montant affiché au récapitulatif et à l'étape de paiement par carte ne portait que
  la salle : les options choisies (pauses, restauration, aménagement) n'étaient jamais ajoutées à
  l'écran, alors que le serveur les facture bien (Stripe débite déjà salle + options). Le client
  voyait donc un total plus bas que ce qui était réellement débité sur sa carte. Corrigé : le total
  affiché inclut désormais les options, avec le détail des deux lignes (Salle / Options) au
  récapitulatif dès qu'une option est sélectionnée.

= 1.3.0 =
* Règles horaires servies par le serveur (aucune valeur en dur dans le plugin) : le pas des créneaux
  « heures précises » suit le réglage S-RESA (par défaut 15 minutes) ; modifier ce réglage se propage
  sans redéployer le plugin.
* Le POURQUOI du paiement, dès le choix : lorsque le paiement en ligne n'est pas proposé (créneau
  hors horaires d'accueil, départ à moins du délai minimum, créneau déjà retenu, réservation
  multi-jours), le motif décidé par le serveur est affiché immédiatement à l'étape du choix — plus de
  découverte en fin de parcours. Créneau hors horaires : le message d'accès autonome et le supplément
  estimé sont indiqués ; départ trop proche : message avec le numéro de téléphone. Hors-horaires ET
  délai court se combinent en une seule phrase cohérente.
* Formulaire de paiement par carte prérempli : nom, email et téléphone déjà saisis à l'étape
  précédente sont repris dans le module Stripe, pour éviter une double saisie.

= 1.2.0 =
* Tarif affiché PAR SALLE : chaque espace proposé montre son propre prix, qui se recalcule à la
  sélection. Le surclassement (salle plus grande que le besoin) est signalé avec son tarif. Le prix
  affiché est le prix facturé (facturation ancrée côté serveur sur la taille réelle de la salle).
* Paiement en ligne par carte (Stripe) : proposé dès l'étape de choix lorsque le serveur l'autorise
  (réservation d'un seul jour, encaissement configuré). Parcours de paiement sécurisé intégré au
  tunnel. La disponibilité du paiement en ligne est décidée par le serveur, jamais figée dans le plugin.
* Message de prise en compte : si un conflit d'agenda est détecté à la confirmation, la demande est
  prise en compte et validée par l'équipe (plus jamais de refus sec en fin de parcours).
* Clé d'API par installation (réglage dédié) : identifie l'installation et protège l'API contre les
  usages abusifs. Facultative pendant la transition.

= 1.1.0 =
* Recherche et réservation : le créneau (matin / après-midi / journée / heures précises) est
  désormais transmis au backend. Les horaires de la journée et de la demi-journée ne sont plus
  codés en dur dans le tunnel : la grille horaire S-RESA (paramétrée côté serveur) fait foi.
* Nouveaux horaires alignés sur la grille S-RESA (journée 08:30–18:00, matin 08:30–12:30,
  après-midi 14:00–18:00) — récupérés du serveur (endpoint public /tunnel/creneaux) et affichés.
* Ajout du lien « Voir la salle » (nouvel onglet) sur chaque espace proposé, lorsqu'une fiche
  est renseignée.

= 1.0.1 =
* Transmission du créneau matin/après-midi lors de la réservation d'une demi-journée.

= 1.0.0 =
* Version initiale : tunnel de réservation + mises à jour automatiques depuis GitHub.
