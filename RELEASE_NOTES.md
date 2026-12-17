# [ReedCRM] [23.6.0] - Téléphonie Keyyo et appels manqués à rappeler - Listes d'appel depuis chaque fiche - Devis, contacts et tiers dans l'App

Description : ReedCRM compte vos appels Keyyo **par ligne et par service** sur un nouveau tableau de bord **Téléphonie**, et met en tête les **appels manqués à rappeler**, avec le nom de l'appelant dès qu'il est connu. Chaque appel manqué rejoint une liste d'appel, et un tiers, un projet, un devis ou une facture se mettent sur une liste d'appel depuis leur fiche. L'App gagne les listes des devis, des contacts et des tiers, les newsletters mesurent leurs **ouvertures et leurs clics**, et les événements, la Todo, le Pipeline et les tickets ont chacun leurs nouveautés.

**Cette version demande Saturne 23.18.0 ou supérieur.**

## 🎬 La nouveauté en vidéo

<a href="https://github.com/Eoxia/reedcrm/releases/download/23.6.0/reedcrm-23.6.0.mp4"><img src="https://raw.githubusercontent.com/nicolas-eoxia/easycrm/refs/heads/assets/release-23.6.0/video_poster_23.6.0.jpeg" alt="ReedCRM 23.6.0 en vidéo (47 s) : téléphonie Keyyo, appels manqués à rappeler, listes d'appel et App"></a>

*Cliquez sur l'image pour voir la vidéo (47 s).*

## Nouvelles fonctionnalités et innovations

### Téléphonie Keyyo

* Nouvelle entrée **Pilotage > Téléphonie** du menu, avec son droit « Consulter les statistiques de téléphonie » : appels reçus, décrochés et manqués, sonnerie avant décroché, attente avant abandon, appels passés et aboutis, durée des conversations, évolution sur la période, heures chargées, jours de la semaine et taux de décroché sur 12 mois. Les chiffres se lisent **par ligne ou par service, jamais par personne**. Un appel qui fait sonner plusieurs lignes compte pour un seul, crédité au service qui l'a décroché.
* **Appels manqués à rappeler**, en haut de la page : une ligne par numéro, avec la ligne appelée, le nombre de tentatives et le dernier appel. L'appelant est nommé quand il est connu : par un tiers ou un contact, par le téléphone d'une **opportunité** (avec un lien vers elle), ou par un **autre Dolibarr** équipé de ReedCRM (réglage dans Notifications d'appel, rien n'est copié ici). Un numéro d'une des tranches réservées aux plateformes de démarchage porte l'étiquette **Démarchage probable**.
* **Créer le contact** d'un appelant inconnu, ou **l'ajouter à un contact** existant : sur un appel manqué dont le numéro n'est rattaché à rien, « Créer le contact » ouvre la création de contact de Dolibarr avec le numéro déjà saisi (en portable pour un 06 ou un 07) ; « Ajouter à un contact » cherche le contact par son nom et range le numéro dans son premier téléphone libre (perso, portable, puis pro), sans jamais en remplacer un, avec un événement sur la fiche du contact. Les appels déjà reçus de ce numéro lui sont rattachés, puis on revient à la page. Les liens sont sur la page Téléphonie, sur la fiche de la liste d'appel et dans l'App, jamais pour un numéro masqué ou de démarchage.
* La colonne Événements de chaque appel donne les relances du tiers, ou crée la tâche de rappel d'un numéro inconnu. Un **événement terminé** qui répond à l'appel le sort de la liste ; dans le formulaire d'événement (fiche et App), les appels manqués du tiers se cochent pour s'y rattacher.
* **Chaque appel manqué s'ajoute à une liste d'appel**, une ligne par appelant, même inconnu : elle passe « Appelé » dès qu'il est rappelé ou qu'un événement terminé répond à son appel, et quitte la liste 7 jours après. La liste « Appels manqués » est créée au premier appel manqué ; une autre, ou aucune, se choisit dans les réglages.
* **Appels pris sur un mobile** : un appel que le standard fait sonner sur un téléphone hors Keyyo arrivait comme manqué. Une fois ReedCRM connecté au relevé d'appels Keyyo (en lecture seule, Configuration > Notifications d'appel), il devient décroché, avec sa durée, sur la ligne « Téléphone hors Keyyo », sans numéro ni nom. De même, un appel qu'une ligne **renvoie vers un portable** quand elle ne le prend pas compte comme pris ailleurs et quitte la liste d'appel. Un avertissement s'affiche si le relevé n'est plus lu depuis deux heures.
* La page **Configuration > Notifications d'appel** est réorganisée : réception des appels Keyyo (adresse à coller dans le Manager Keyyo, jeton de sécurité), fenêtre d'appel, puis **lignes téléphoniques** (service, numéro de groupe, ligne comptée ou non). La fenêtre d'appel reconnaît un tiers par son propre numéro et les numéros tapés avec des espaces, et un onglet laissé en arrière-plan ne prend plus l'appel de celui qu'on utilise.

<img src="https://raw.githubusercontent.com/nicolas-eoxia/easycrm/refs/heads/assets/release-23.6.0/telephonie.png" alt="Tableau de bord Téléphonie, mois en cours : tuiles Appels entrants (124 reçus, 80 % décrochés, 25 manqués, sonnerie avant décroché 15 s, attente avant abandon 33 s), Rappels (7 numéros à rappeler, 63 % des manqués traités sous 3 jours, délai de rappel médian 18 h 41, 1 manqué en numéro masqué), Appels sortants (68 passés, 81 % aboutis, 5,2 par jour ouvré) et Conversations (17 h 31 au total) ; filtres Période et Ligne ou service ; liste Appels manqués à rappeler : numéros inconnus avec « Créer le contact », un 09 48 étiqueté Démarchage probable, Sophie Lemaire reconnue par l'opportunité PJ2612-6420, Paysages du Vercors et Boulangerie des Tilleuls avec leur contact ; pour chacun la ligne appelée, les tentatives, le dernier appel, l'attente et les événements">

<img src="https://raw.githubusercontent.com/nicolas-eoxia/easycrm/refs/heads/assets/release-23.6.0/telephonie-graphiques.png" alt="Graphiques Appels par ligne (Conseil HSE, Technique, Commercial, Standard, Communication, Téléphone hors Keyyo) et Appels par service (Accueil, Commercial, Communication, Conseil HSE, Technique) : décrochés, manqués et appels sortants, avec leur export CSV">

### Listes d'appel depuis chaque fiche

* Dans le bandeau d'un tiers, d'un projet, d'un devis ou d'une facture, le sélecteur dit **dans quelles listes d'appel** se trouve la fiche (« Dans 2 listes d'appels »), l'**ajoute** à une autre ou l'**en retire** en un clic, et ouvre la liste.
* **Un tiers se met sur une liste d'appel depuis sa fiche**, et la fiche projet a son sélecteur de listes d'appel dans sa ligne d'actions. Le bouton « Je viens de raccrocher » de Pocket est réduit à ses pictos.
* La liste des listes d'appel donne le **nombre de lignes** et la **dernière personne appelée** de chacune.
* Dans le Pipeline, le bouton qui crée une liste d'appel depuis une colonne prend un téléphone marqué d'un plus.

<img src="https://raw.githubusercontent.com/nicolas-eoxia/easycrm/refs/heads/assets/release-23.6.0/appels-manques-liste.png" alt="Liste d'appel « Appels manqués » : une ligne par appelant, origine « Appel manqué » avec sa date ; « Créer le contact » pour les numéros inconnus, le 09 48 masqué étiqueté Démarchage probable, l'opportunité PJ2612-6420 « Plan de prévention chantier » de Sophie Lemaire avec son statut, sa probabilité, son montant et son étape, les tiers Paysages du Vercors et Boulangerie des Tilleuls avec leur contact et leur téléphone">

<img src="https://raw.githubusercontent.com/nicolas-eoxia/easycrm/refs/heads/assets/release-23.6.0/listes-appel-fiche.png" width="50%" alt="Bandeau de la fiche du tiers Boulangerie des Tilleuls : sélecteur « Dans 2 listes d'appels » ouvert, groupe « Le tiers est dans » (Camille Martin, Relances des propositions…) avec les boutons pour ouvrir la liste ou en retirer le tiers, groupe « Ajouter à » (Chloé Bernard, Léa Garnier, Appels manqués)">

### Devis, contacts et tiers dans l'App

* Trois nouvelles listes dans l'App : **devis** (brouillons, ouverts, signés, non signés, facturés ; montant, validité, date de signature, lignes, PDF), **contacts** et **tiers** (clients, prospects, fournisseurs ; devis en cours, impayés, facturé sur 12 mois, dernier échange, prochaine action ou action en retard), avec recherche et pages.
* La **barre du bas** de l'App porte toutes les icônes et défile, sans bouton Menu.
* L'ajout rapide d'opportunité de l'App a ses **champs visibles et obligatoires** au choix (Configuration > App), commercial compris, et son rappel « Me rappeler plus tard » prend un type. La création rapide d'un contact demande sa **fonction**, sur l'ordinateur comme dans l'App.

<img src="https://raw.githubusercontent.com/nicolas-eoxia/easycrm/refs/heads/assets/release-23.6.0/app-devis.png" width="30%" alt="App, liste des devis cherchés par « PJ2612-64 » : 6 devis pour 20 030 € HT, filtres Tous, Brouillons, Ouverts, Signés, Non signés et Facturés ; carte du brouillon d'Imprimerie Ardent « Accompagnement RPS » à 6 500 € HT avec ses lignes, l'étape Proposition à 40 % de son opportunité, les boutons appeler, copier et écrire"> <img src="https://raw.githubusercontent.com/nicolas-eoxia/easycrm/refs/heads/assets/release-23.6.0/app-tiers.png" width="30%" alt="App, liste des tiers : 7 prospects ; carte de Boulangerie des Tilleuls avec son adresse, 1 800 € d'opportunités dont 1 en cours, le contact Julie Caradec, le commercial Camille Martin, le code client et les boutons appeler, copier et écrire ; carte de Cabinet Orvalis Conseil">

### Événements, Todo et relances

* **Mentions** dans le titre et la description d'un événement : « @ » propose les collègues et les contacts du tiers et du projet, « / » le type de l'événement. Une personne mentionnée devient participante de l'événement ; les collègues assignés s'affichent dans les fils d'activité.
* **Nouvelle tâche depuis la Todo**, avec le formulaire d'événement rapide, rattachée ou non à un objet.
* Le rappel prend une **durée** (son heure de fin), aussi à la clôture d'un événement, et l'utilisateur vient en premier.
* **Relances dans le calendrier** (avec DoliCal et DoliSIRH) : chaque nuit, les relances de devis et de factures sont posées dans le calendrier DoliCal de leur responsable, au prochain moment libre de ses horaires de travail ; un maximum par jour et la durée d'une relance se règlent dans la configuration.
* **Clôture rapide** depuis la pastille des derniers événements d'une fiche (V au survol), avec les mêmes cases en haut et en bas de la fenêtre et la progression sur la jauge des projets.

<img src="https://raw.githubusercontent.com/nicolas-eoxia/easycrm/refs/heads/assets/release-23.6.0/mentions.png" width="60%" alt="Formulaire d'événement de la fiche pro d'un projet : « Rappeler @ » tapé dans la description ouvre la liste des collègues, avec leur fonction, puis des contacts (Julie Caradec, Boulangerie des Tilleuls)">

### Pipeline et projets

* Critères du Pipeline à **plusieurs valeurs** : plusieurs commerciaux, montrés par leur visage, et plusieurs **tags**, dessinés en arbre avec leur couleur et trouvés avec leurs parents.
* Action de masse **Catégoriser en opportunité** sur la liste des projets : les projets choisis deviennent des opportunités, à la première étape s'ils n'en ont pas.
* Les mails envoyés depuis un projet proposent son e-mail en destinataire.
* L'ajout rapide propose les **tiers déjà dans Dolibarr** pendant la saisie du nom : l'opportunité et le contact s'y rattachent au lieu d'en créer un autre.

### Newsletters : ouvertures et clics

* **Ouvertures et clics mesurés** : chaque e-mail envoyé porte une image de mesure, et ses liens passent par ReedCRM, qui compte le clic puis renvoie à l'adresse d'origine ; les liens ne portent que l'envoi et une clé, jamais l'adresse du destinataire. Réglage « Mesurer les ouvertures et les clics » dans la configuration des newsletters, activé par défaut. Les e-mails de test et les envois antérieurs ne sont pas mesurés.
* Nouvel onglet **Statistiques** de la newsletter : e-mails envoyés, taux d'ouverture, de clic et de désinscription (chaque tuile filtre la liste), ouvertures et clics jour par jour, liens cliqués, et les destinataires (ont ouvert, n'ont pas ouvert, ont cliqué, désinscrits). Le taux d'ouverture reste approximatif, certaines messageries préchargent ou bloquent les images : le taux de clic est le chiffre fiable.
* Le bloc « Résultats des éditions » de la fiche donne le taux d'ouverture et le taux de clic ; l'historique des envois et l'onglet Newsletters du contact disent quand le mail a été ouvert et cliqué.

<img src="https://raw.githubusercontent.com/nicolas-eoxia/easycrm/refs/heads/assets/release-23.6.0/newsletter-stats.png" alt="Onglet Statistiques de la newsletter NL2612-0001 « Newsletter de janvier 2027 », envoyée : 48 e-mails envoyés le 08/12/2026, taux d'ouverture 66,7 % (32 personnes sur 48), taux de clic 12,5 % (6 personnes), taux de désinscription 2,1 % (1 personne) ; graphique des ouvertures et des clics par jour du 08/12 au 21/12/2026, jours à venir grisés ; liens cliqués en exemple.fr avec leur nombre de clics, de personnes et la date du dernier clic">

### Tickets et pilotage

* Sur un ticket (liste Argent, vue tech, bandeau de la fiche) : la **facture échue depuis le plus longtemps**, son retard, et l'**encours** du client, le même chiffre que sur sa fiche ; l'infobulle détaille chaque facture échue.
* Tableau de bord commercial : les **devis encaissés** ferment l'entonnoir. Tableau de bord Direction : graphique des **devis ouverts par statut commercial**.
* Newsletters : sources **Factures** et **Factures modèles** dans l'onglet Destinataires, et la colonne Source dit de quelle facture vient l'adresse.
* Charte graphique de ReedCRM sur toutes ses pages, l'App et les pages de son menu.

## Améliorations & corrections

### Interventions planifiées dans DoliCal

* Le planning des interventions sur les lignes de devis **quitte ReedCRM pour DoliCal** : les dates d'intervention se posent dans l'agenda de DoliCal. Les rendez-vous du suivi client et de l'audit DU sont repris de leurs événements par la mise à jour ; sans DoliCal, leur planification n'est plus proposée.

### Téléphonie

* Sur une période sans aucun appel, la page Téléphonie le dit (« Aucun appel sur cette période ») au lieu de n'afficher que des tuiles à zéro.
* Un appel décroché n'est plus compté décroché pour chaque service dont une ligne a sonné.
* La moyenne des appels passés par jour ouvré ne compte que les jours enregistrés.
* Les graphiques d'une ligne ou d'un service dont le nom porte un accent s'affichent.
* Le test de l'autre Dolibarr distingue une clé refusée d'un droit manquant, et refuse une adresse web collée à la place de la clé.
* Pas d'événement d'appel quand la fenêtre d'appel est désactivée, ni pour un numéro masqué ou court sans contact.
* Le bouton des filtres s'aligne sur les listes, ici comme sur les autres tableaux de bord.

### Relances et Todo

* Les relances créées par la tâche planifiée sont datées du jour en journée entière, et celles sans date sont rattrapées ; le délai avant une nouvelle relance compte depuis la fermeture de la précédente.
* Une relance automatique passe à Terminé quand son devis ou sa facture est modifié, et les colonnes de relance de la Todo prennent toutes les relances ouvertes, datées ou non.
* Les relances à traiter du tableau de bord sont comptées sur leur code, hors actions du jour et en retard.
* Le widget de relance s'ouvre sans panneau au survol quand l'appelant le demande (fiche opportunité, liste d'appels) ; sur téléphone, le panneau des relances passe en cartes et le nom du contact s'affiche en entier dans l'App.
* La photo des utilisateurs de la Todo est celle de Dolibarr, Gravatar compris.

### Projets et opportunités

* Le premier commercial est bien celui du projet sur la fiche et dans les chiffres de vente ; changer celui affiché garde les autres.
* Les numéros de téléphone s'affichent par paires sur le Pipeline, la fiche projet et les autres écrans, aussi après une saisie sur place.
* La fiche projet se recharge par son identifiant après une modification en AJAX : plus de page « Accès refusé » alors que la modification était enregistrée.
* Le suivi des tâches est coché à la première tâche, plus à la création du projet.
* La probabilité de l'ajout rapide vient du dictionnaire des statuts d'opportunité ; chaque ligne importée devient une opportunité, avec ou sans note.
* Frise du cycle de vie : sous 1 500 px, une ligne de points avec l'étape en cours écrite dessous, et une infobulle au style de ReedCRM.

### Listes d'appel

* Les projets en brouillon se choisissent à l'ajout d'un contact à une liste d'appel ; le libellé « Dans N listes d'appels » et ses pictos s'alignent sur le texte.

### Newsletters

* Une newsletter envoyée aux projets « X jours après la création » envoie un mail par projet : un client qui avait un ancien projet ne recevait jamais celui de son nouveau projet. Les envois déjà faits sont repris par la mise à jour, sans second envoi.

### Divers

* L'étape de l'opportunité s'affiche en français dans la liste des devis de l'App.
* Note rapide : quand un module refuse la modification de l'objet (facture déjà transmise…), la ligne n'est plus écrite et le panneau donne le motif du refus.
* La mention « Pas encore transféré en comptabilité » se place sous le badge de statut de la facture.
* Un devis créé depuis un modèle reprend le libellé du modèle.
* L'onglet Pocket d'un autre objet garde l'aspect de sa fiche.
* Plus d'erreur fatale quand un autre module construit un gestionnaire de hooks sans base de données.
* Configuration : l'onglet App de Saturne, en double de celui de ReedCRM, est retiré ; titre de la section des événements rapides corrigé.

### Installation et mise à jour

* Cette version demande **Saturne 23.18.0** ou supérieur. Le planning des interventions et les relances dans le calendrier demandent **DoliCal** (et DoliSIRH pour les horaires de travail).
* Rien à désactiver ni à réactiver : l'accueil de ReedCRM réinitialise seul le module à sa première ouverture (menus, droits, tâches planifiées). Le droit « Consulter les statistiques de téléphonie » est à donner aux utilisateurs concernés.

## Testez les nouveautés maintenant

**Allez tester les listes d'appel depuis une fiche sur la démo : [https://demodoli.digirisk.com/](https://demodoli.digirisk.com/)**

## Comparaison des versions [23.5.0](https://github.com/Eoxia/reedcrm/compare/23.5.0...23.6.0) et 23.6.0

* [#1596] [Telephony] fix: give the contact of the event the shape the agenda expects [`b124c207`](https://github.com/Eoxia/reedcrm/commit/b124c207)
* [#1596] [Telephony] feat: add the number of an unknown caller to an existing contact [`e57b2578`](https://github.com/Eoxia/reedcrm/commit/e57b2578)
* [#1597] [Newsletter] feat: statistics tab with the opens and the clicks [`4d9d6087`](https://github.com/Eoxia/reedcrm/commit/4d9d6087)
* [#1597] [Newsletter] feat: measure the opens and the clicks of the sent mails [`5c0599a4`](https://github.com/Eoxia/reedcrm/commit/5c0599a4)
* [#1594] [Notes] fix: roll back the quick note when a trigger refuses it and show its reason [`421ee6da`](https://github.com/Eoxia/reedcrm/commit/421ee6da)
* [#1587] [Telephony] fix: leave the call as it is when its count cannot be read [`ddbf9c58`](https://github.com/Eoxia/reedcrm/commit/ddbf9c58)
* [#1592] [PWA] fix: étape de l'opportunité traduite dans la liste des devis [`e2ef5bb9`](https://github.com/Eoxia/reedcrm/commit/e2ef5bb9)
* [#1588] [Assets] chore: rebuild reedcrm.min.js [`9c6759ea`](https://github.com/Eoxia/reedcrm/commit/9c6759ea)
* [#1586] [Telephony] feat: create the contact of an unknown caller from the missed call [`51909cd5`](https://github.com/Eoxia/reedcrm/commit/51909cd5)
* [#1587] [Telephony] feat: count a missed call a line forwards to a mobile as answered elsewhere [`ca5628c6`](https://github.com/Eoxia/reedcrm/commit/ca5628c6)
* [#1588] [Telephony] feat: say when the period has no call [`18fdbc4e`](https://github.com/Eoxia/reedcrm/commit/18fdbc4e)
* [#1584] [Assets] chore: rebuild reedcrm.min.css [`22e81442`](https://github.com/Eoxia/reedcrm/commit/22e81442)
* [#1584] [Lifecycle] rework: infobulle des étapes de la frise au style de ReedCRM [`f8388ca2`](https://github.com/Eoxia/reedcrm/commit/f8388ca2)
* [#1582] [Telephony] fix: draw the graphs of a line or a service with an accent in its name [`99801faa`](https://github.com/Eoxia/reedcrm/commit/99801faa)
* [#1579] [Telephony] feat: count the calls answered on a phone outside Keyyo [`9133334b`](https://github.com/Eoxia/reedcrm/commit/9133334b)
* [#1574] [Assets] chore: rebuild reedcrm.min.css [`c8d9a066`](https://github.com/Eoxia/reedcrm/commit/c8d9a066)
* [#1574] [SCSS] fix: box to tick of the reminder on the edge of the fields [`39780345`](https://github.com/Eoxia/reedcrm/commit/39780345)
* [#1574] [Assets] chore: rebuild reedcrm.min.css [`1011f656`](https://github.com/Eoxia/reedcrm/commit/1011f656)
* [#1574] [QuickClose] rework: boxes to tick in line with the fields, in the grey of the pictos [`51ea8d48`](https://github.com/Eoxia/reedcrm/commit/51ea8d48)
* [#1578] [Assets] chore: rebuild reedcrm.min.js and reedcrm.min.css [`294554c8`](https://github.com/Eoxia/reedcrm/commit/294554c8)
* [#1578] [Pocket] rework: bouton « Je viens de raccrocher » réduit aux pictos et au mot Pocket [`78eeaecc`](https://github.com/Eoxia/reedcrm/commit/78eeaecc)
* [#1578] [CallList] feat: sélecteur des listes d'appel dans la ligne d'actions de la fiche projet [`e1bca875`](https://github.com/Eoxia/reedcrm/commit/e1bca875)
* [#1574] [Assets] chore: rebuild reedcrm.min.css and reedcrm.min.js [`aeb05d4d`](https://github.com/Eoxia/reedcrm/commit/aeb05d4d)
* [#1574] [QuickClose] rework: same look above and below in the quick close modal, progress on the gauge of the projects [`90f0964b`](https://github.com/Eoxia/reedcrm/commit/90f0964b)
* [#1574] [SCSS] rework: take the bar of the probability gauge out as a mixin of its own [`2ddda0dc`](https://github.com/Eoxia/reedcrm/commit/2ddda0dc)
* [#1575] [Assets] chore: rebuild reedcrm.min.js and reedcrm.min.css [`486069f5`](https://github.com/Eoxia/reedcrm/commit/486069f5)
* [#1575] [CallList] feat: put a third party on a call list from its card [`0ed31240`](https://github.com/Eoxia/reedcrm/commit/0ed31240)
* [#1572] [Todo] feat: put the relaunches into the DoliCal calendar, in the working hours of DoliSIRH [`a95235db`](https://github.com/Eoxia/reedcrm/commit/a95235db)
* [#1570] [Telephony] feat: tell the probable sales calls among the missed calls [`d1ce5b82`](https://github.com/Eoxia/reedcrm/commit/d1ce5b82)
* [#1568] [Assets] chore: rebuild reedcrm.min.css [`83314b1e`](https://github.com/Eoxia/reedcrm/commit/83314b1e)
* [#1568] [PWA] feat: listes des devis, des contacts et des tiers dans l'App [`514e10c8`](https://github.com/Eoxia/reedcrm/commit/514e10c8)
* [#1566] [Telephony] fix: tell a refused key from a missing right [`98d40c7d`](https://github.com/Eoxia/reedcrm/commit/98d40c7d)
* [#1561] [Ticket] feat: show the overdue invoices and the outstanding amount of the customer [`2e4676df`](https://github.com/Eoxia/reedcrm/commit/2e4676df)
* [#1559] [Telephony] feat: missed calls added to a call list [`ee40b1cb`](https://github.com/Eoxia/reedcrm/commit/ee40b1cb)
* [#1562] [Assets] chore: rebuild reedcrm.min.js and reedcrm.min.css [`00326efb`](https://github.com/Eoxia/reedcrm/commit/00326efb)
* [#1562] [PWA] feat: barre du bas de l'App avec toutes les icônes et défilement, sans le bouton Menu [`8aeb7529`](https://github.com/Eoxia/reedcrm/commit/8aeb7529)
* [#1558] [IHM] fix: l'onglet Pocket d'un autre objet garde l'aspect de sa fiche [`09945cb5`](https://github.com/Eoxia/reedcrm/commit/09945cb5)
* [#1556] [CI] add: contrôle du jeton CSRF dans l'intégration continue [`28ed6c39`](https://github.com/Eoxia/reedcrm/commit/28ed6c39)
* [#1554] [Telephony] feat: name the missed callers known by another Dolibarr [`6cbdaa7f`](https://github.com/Eoxia/reedcrm/commit/6cbdaa7f)
* [#1551] [Telephony] feat: name the missed callers known by an opportunity only [`de54d3de`](https://github.com/Eoxia/reedcrm/commit/de54d3de)
* [#1548] [Docs] docs: règle du jeton CSRF dans AGENTS.md [`5ffe1fec`](https://github.com/Eoxia/reedcrm/commit/5ffe1fec)
* [#1549] [Telephony] fix: refresh button of the filters in front of the lists [`149b5324`](https://github.com/Eoxia/reedcrm/commit/149b5324)
* [#1546] [Telephony] fix: credit an answered call to the service that took it [`531c1e50`](https://github.com/Eoxia/reedcrm/commit/531c1e50)
* [#1544] [Newsletter] feat: facture ou modèle d'origine dans la colonne Source des destinataires [`5dcf26d6`](https://github.com/Eoxia/reedcrm/commit/5dcf26d6)
* [#1542] [Assets] chore: rebuild reedcrm.min.js [`885b2e0b`](https://github.com/Eoxia/reedcrm/commit/885b2e0b)
* [#1542] [Newsletter] feat: sources Factures et Factures modèles dans l'onglet Destinataires [`355d0996`](https://github.com/Eoxia/reedcrm/commit/355d0996)
* [#1540] [Telephony] fix: working day average only counts the days recorded [`339dce1e`](https://github.com/Eoxia/reedcrm/commit/339dce1e)
* [#1538] [Telephony] fix: docblock refused by PHPStan [`04fcc783`](https://github.com/Eoxia/reedcrm/commit/04fcc783)
* [#1538] [Telephony] feat: rework the call notifications [`e4c56f21`](https://github.com/Eoxia/reedcrm/commit/e4c56f21)
* [#1536] [Telephony] fix: contact de l'événement, valeur par défaut inutile (PHPStan) [`9e9ba907`](https://github.com/Eoxia/reedcrm/commit/9e9ba907)
* [#1536] [Telephony] feat: appels manqués à rappeler en haut de page, rattachés à leurs événements [`874204f7`](https://github.com/Eoxia/reedcrm/commit/874204f7)
* [#1534] [Keyyo] fix: pas d'événement d'appel quand la fenêtre est désactivée, numéro masqué ou court sans contact [`6fabaf60`](https://github.com/Eoxia/reedcrm/commit/6fabaf60)
* [#1532] [Project] fix: suivi des tâches coché à la première tâche, plus à la création du projet [`54410060`](https://github.com/Eoxia/reedcrm/commit/54410060)
* [#1530] [CallList] fix: projets en brouillon sélectionnables dans l'ajout d'un contact à une liste d'appel [`4232dbb6`](https://github.com/Eoxia/reedcrm/commit/4232dbb6)
* [#1528] [Assets] chore: rebuild reedcrm.min.js and reedcrm.min.css [`b3b061bd`](https://github.com/Eoxia/reedcrm/commit/b3b061bd)
* [#1528] [QuickClose] feat: clôture rapide depuis la pastille des derniers événements d'une fiche, V au survol [`c2521bbf`](https://github.com/Eoxia/reedcrm/commit/c2521bbf)
* [#1526] [Assets] chore: rebuild reedcrm.min.css [`46ec36ff`](https://github.com/Eoxia/reedcrm/commit/46ec36ff)
* [#1526] [CallList] fix: libellé « Dans N listes d'appels » et pictos du sélecteur alignés sur le texte [`e73277a8`](https://github.com/Eoxia/reedcrm/commit/e73277a8)
* [#1524] [Assets] chore: rebuild reedcrm.min.js and reedcrm.min.css [`e5e05f47`](https://github.com/Eoxia/reedcrm/commit/e5e05f47)
* [#1524] [Relaunch] fix: panneau des relances en cartes sur téléphone, replacé une fois chargé ; nom du contact entier dans l'App [`fdb47510`](https://github.com/Eoxia/reedcrm/commit/fdb47510)
* [#1522] [Assets] chore: rebuild reedcrm.min.js and reedcrm.min.css [`6ea6ae5d`](https://github.com/Eoxia/reedcrm/commit/6ea6ae5d)
* [#1522] [QuickCreation] feat: tiers existants proposés à la saisie du nom, un tiers utilisé au lieu d'en créer un [`75685c89`](https://github.com/Eoxia/reedcrm/commit/75685c89)
* [#1517] [Assets] chore: rebuild reedcrm.min.css [`1375ead7`](https://github.com/Eoxia/reedcrm/commit/1375ead7)
* [#1517] [Telephony] feat: tableau de bord Téléphonie par ligne et par service [`a9b3b145`](https://github.com/Eoxia/reedcrm/commit/a9b3b145)
* [#1517] [Keyyo] feat: chaque appel notifié est enregistré, avec sa ligne, son décroché et sa fin [`3fed5b39`](https://github.com/Eoxia/reedcrm/commit/3fed5b39)
* [#1519] [Propal] fix: libellé du modèle repris par le devis créé depuis lui [`767594aa`](https://github.com/Eoxia/reedcrm/commit/767594aa)
* [#1516] [App] feat: type du rappel « Me rappeler plus tard » de l'ajout rapide [`ebce551e`](https://github.com/Eoxia/reedcrm/commit/ebce551e)
* [#855] [Assets] chore: rebuild reedcrm.min.js and reedcrm.min.css [`17f8666c`](https://github.com/Eoxia/reedcrm/commit/17f8666c)
* [#855] [Admin] refactor: onglet App de Saturne retiré, doublon d'App-ReedCRM [`2ca313be`](https://github.com/Eoxia/reedcrm/commit/2ca313be)
* [#855] [App] feat: champs visibles et obligatoires de l'ajout rapide d'opportunité, commercial [`3f0d1ad8`](https://github.com/Eoxia/reedcrm/commit/3f0d1ad8)
* [#1513] [Assets] chore: rebuild reedcrm.min.js and reedcrm.min.css [`f9897f6f`](https://github.com/Eoxia/reedcrm/commit/f9897f6f)
* [#1513] [CallList] feat: listes d'appel de l'objet dans le sélecteur du bandeau, ajout et retrait en un clic [`76cb7ffb`](https://github.com/Eoxia/reedcrm/commit/76cb7ffb)
* [#1511] [Assets] chore: rebuild reedcrm.min.js and reedcrm.min.css [`d6c35315`](https://github.com/Eoxia/reedcrm/commit/d6c35315)
* [#1511] [App] fix: pas de panneau des relances au survol sur la fiche opportunité et la liste d'appels [`2887db98`](https://github.com/Eoxia/reedcrm/commit/2887db98)
* [#1511] [Relance] fix: widget de relance sans panneau au survol, au choix de l'appelant [`550ca408`](https://github.com/Eoxia/reedcrm/commit/550ca408)
* [#1455] [QuickCreation] fix: probabilité de l'opportunité prise dans le dictionnaire des statuts [`c81b5476`](https://github.com/Eoxia/reedcrm/commit/c81b5476)
* [#1506] [Hook] fix: no fatal TypeError when a module builds a hook manager without database handler [`c6495d84`](https://github.com/Eoxia/reedcrm/commit/c6495d84)
* [#1507] [Assets] chore: rebuild reedcrm.min.js [`32469a3b`](https://github.com/Eoxia/reedcrm/commit/32469a3b)
* [#1507] [Tableau de bord] fix: relances à traiter comptées sur leur code, hors actions du jour et en retard [`1a660261`](https://github.com/Eoxia/reedcrm/commit/1a660261)
* [#1507] [Relance] fix: relances du cron reconnues à leur code dans le bloc de clôture [`234adad8`](https://github.com/Eoxia/reedcrm/commit/234adad8)
* [#1507] [Todo] fix: colonnes de relance = toutes les relances ouvertes, datées ou non [`baa50e61`](https://github.com/Eoxia/reedcrm/commit/baa50e61)
* [#1507] [Cron] fix: relances créées datées du jour en journée entière, rattrapage des relances sans date [`59320284`](https://github.com/Eoxia/reedcrm/commit/59320284)
* [#1504] [Cron] fix: délai avant une nouvelle relance compté depuis la fermeture de la précédente [`90e66da7`](https://github.com/Eoxia/reedcrm/commit/90e66da7)
* [#1504] [Todo] fix: relances auto passées à Terminé quand leur devis ou leur facture est modifié [`5315776f`](https://github.com/Eoxia/reedcrm/commit/5315776f)
* [#1501] [Assets] chore: rebuild reedcrm.min.css [`34c19589`](https://github.com/Eoxia/reedcrm/commit/34c19589)
* [#1501] [Frise] rework: sous 1500 px, une ligne de points et l'étape en cours écrite dessous [`c98dbe1f`](https://github.com/Eoxia/reedcrm/commit/c98dbe1f)
* [#1500] [Relance] fix: bloc des relances rangé à la fin du bloc de la réf. du bandeau [`641a723b`](https://github.com/Eoxia/reedcrm/commit/641a723b)
* [#1497] [Assets] chore: rebuild reedcrm.min.css and reedcrm.min.js [`b3258058`](https://github.com/Eoxia/reedcrm/commit/b3258058)
* [#1497] [Pocket] rework: bouton « Je viens de raccrocher » au même style partout, rangé dans le bloc liste d'appel ou des relances [`3a916993`](https://github.com/Eoxia/reedcrm/commit/3a916993)
* [#1496] [Assets] chore: rebuild reedcrm.min.css [`0338b41b`](https://github.com/Eoxia/reedcrm/commit/0338b41b)
* [#1496] [Facture] fix: mention « Pas encore transféré en comptabilité » sous le badge de statut [`5b49b447`](https://github.com/Eoxia/reedcrm/commit/5b49b447)
* [#1494] [Projet] fix: also reload by its ID a project card shown with ?socid= [`cc7369e9`](https://github.com/Eoxia/reedcrm/commit/cc7369e9)
* [#1494] [Projet] fix: reload the project card by its ID after a change saved in AJAX [`3760e209`](https://github.com/Eoxia/reedcrm/commit/3760e209)
* [#1492] [Newsletter] fix: après la création, un mail par projet [`77853717`](https://github.com/Eoxia/reedcrm/commit/77853717)
* [#650] [Assets] chore: rebuild reedcrm.min.js [`6e53d256`](https://github.com/Eoxia/reedcrm/commit/6e53d256)
* [#650] [EventPro] feat: job position in the quick creation of a contact, on desktop and in the App [`60cd4bb2`](https://github.com/Eoxia/reedcrm/commit/60cd4bb2)
* [#1457] [Assets] chore: rebuild reedcrm.min.js [`6b6e86b3`](https://github.com/Eoxia/reedcrm/commit/6b6e86b3)
* [#1457] [Projet] fix: other sales representatives kept when the one shown is changed in place [`4da13fd5`](https://github.com/Eoxia/reedcrm/commit/4da13fd5)
* [#1457] [Projet] fix: first sales representative linked on the project card and in the sales figures, as on the Pipeline [`80a27bd5`](https://github.com/Eoxia/reedcrm/commit/80a27bd5)
* [#1488] [Commercial] feat: paid proposals as the last step of the sales funnel [`59b46aa5`](https://github.com/Eoxia/reedcrm/commit/59b46aa5)
* [#1488] [Direction] feat: graph of the open proposals per commercial status [`67d2f2ab`](https://github.com/Eoxia/reedcrm/commit/67d2f2ab)
* [#1486] [Assets] chore: rebuild reedcrm.min.css and reedcrm.min.js [`05e27481`](https://github.com/Eoxia/reedcrm/commit/05e27481)
* [#1486] [Intervention] remove: planning of the interventions, moved to DoliCal [`882cc902`](https://github.com/Eoxia/reedcrm/commit/882cc902)
* [#1486] [Followup] rework: appointments and time sold taken from the interventions of DoliCal [`22bfcda7`](https://github.com/Eoxia/reedcrm/commit/22bfcda7)
* [#851] [Assets] chore: rebuild reedcrm.min.js [`064421e7`](https://github.com/Eoxia/reedcrm/commit/064421e7)
* [#851] [Agenda] feat: colleagues assigned to the events shown in the timelines [`9aee862b`](https://github.com/Eoxia/reedcrm/commit/9aee862b)
* [#851] [EventPro] remove: e-mail to the colleagues mentioned, a mention only links them to the event [`d550ed62`](https://github.com/Eoxia/reedcrm/commit/d550ed62)
* [#1482] [Assets] chore: rebuild reedcrm.min.css et reedcrm.min.js [`ea13bed4`](https://github.com/Eoxia/reedcrm/commit/ea13bed4)
* [#1482] [IHM] rework: couleurs en dur du PHP et du JS remplacées par celles de la charte [`51d6e7d0`](https://github.com/Eoxia/reedcrm/commit/51d6e7d0)
* [#1482] [SCSS] rework: couleurs en dur remplacées par celles de la charte [`9c9287e5`](https://github.com/Eoxia/reedcrm/commit/9c9287e5)
* [#1482] [IHM] feat: charte graphique sur les pages de ReedCRM, l'App et les pages de son menu [`2d242b5e`](https://github.com/Eoxia/reedcrm/commit/2d242b5e)
* [#1483] [Assets] chore: rebuild reedcrm.min.css [`c96518ed`](https://github.com/Eoxia/reedcrm/commit/c96518ed)
* [#1483] [SCSS] feat: look of the phone with a plus [`08c76d7c`](https://github.com/Eoxia/reedcrm/commit/08c76d7c)
* [#1483] [Projet] feat: phone with a plus on the call list button of the Pipeline columns [`a2274e64`](https://github.com/Eoxia/reedcrm/commit/a2274e64)
* [#1479] [Assets] chore: rebuild reedcrm.min.js and reedcrm.min.css [`6c38b3a8`](https://github.com/Eoxia/reedcrm/commit/6c38b3a8)
* [#1479] [Todo] fix: photo of the users given by Dolibarr, Gravatar included [`51d15980`](https://github.com/Eoxia/reedcrm/commit/51d15980)
* [#1479] [SCSS] feat: look of the criteria of the Pipeline taking several values [`97d019a0`](https://github.com/Eoxia/reedcrm/commit/97d019a0)
* [#1479] [JS] feat: criteria of the Pipeline taking several values, the people shown by their faces [`1baf2cb0`](https://github.com/Eoxia/reedcrm/commit/1baf2cb0)
* [#1479] [Projet] feat: several sales representatives and tags in the criteria of the Pipeline [`5ae2e108`](https://github.com/Eoxia/reedcrm/commit/5ae2e108)
* [#1478] [CallList] feat: number of lines and last person called in the list of call lists [`8af639af`](https://github.com/Eoxia/reedcrm/commit/8af639af)
* [#1456] [Projet] fix: phone numbers grouped by pairs on the Pipeline, the project card and the other screens [`05a90280`](https://github.com/Eoxia/reedcrm/commit/05a90280)
* [#1456] [Assets] chore: rebuild reedcrm.min.js [`b58f64cc`](https://github.com/Eoxia/reedcrm/commit/b58f64cc)
* [#1456] [JS] fix: phone number grouped by pairs once edited or picked in place [`8e8eb49c`](https://github.com/Eoxia/reedcrm/commit/8e8eb49c)
* [#1456] [Admin] fix: title of the quick event section of the configuration [`c22eb01f`](https://github.com/Eoxia/reedcrm/commit/c22eb01f)
* [#1475] [Assets] chore: rebuild reedcrm.min.css and reedcrm.min.js [`8fb8c133`](https://github.com/Eoxia/reedcrm/commit/8fb8c133)
* [#1475] [SCSS] feat: duration in the date box of the reminder [`eb0c1e97`](https://github.com/Eoxia/reedcrm/commit/eb0c1e97)
* [#1475] [Todo] feat: duration of the reminder set when closing an event [`205b0857`](https://github.com/Eoxia/reedcrm/commit/205b0857)
* [#1475] [EventPro] feat: user first and duration in the reminder fields [`0af5b71e`](https://github.com/Eoxia/reedcrm/commit/0af5b71e)
* [#1472] [Projet] feat: mass action turning the projects of a list into opportunities [`2288509e`](https://github.com/Eoxia/reedcrm/commit/2288509e)
* [#1471] [Import] fix: every imported row is an opportunity, with or without a note [`bf8b46c9`](https://github.com/Eoxia/reedcrm/commit/bf8b46c9)
* [#1468] [Assets] chore: rebuild reedcrm.min.js and reedcrm.min.css [`9191091c`](https://github.com/Eoxia/reedcrm/commit/9191091c)
* [#1468] [SCSS] feat: tree of the tags and look of the criteria lists of the Pipeline [`e29d81fb`](https://github.com/Eoxia/reedcrm/commit/e29d81fb)
* [#1468] [JS] feat: tags of the Pipeline criteria drawn as a tree with their colour, searched with their parents [`0c0edb06`](https://github.com/Eoxia/reedcrm/commit/0c0edb06)
* [#1468] [Projet] feat: tags of the Pipeline criteria read in the order of their tree [`e4f8490e`](https://github.com/Eoxia/reedcrm/commit/e4f8490e)
* [#1467] [Assets] chore: rebuild reedcrm.min.js and reedcrm.min.css [`a00a3579`](https://github.com/Eoxia/reedcrm/commit/a00a3579)
* [#1467] [SCSS] fix: panel of the quick event no wider than the screen of a phone [`9f5c9986`](https://github.com/Eoxia/reedcrm/commit/9f5c9986)
* [#1467] [Todo] feat: new task from the board, with the quick event form [`aa6026bd`](https://github.com/Eoxia/reedcrm/commit/aa6026bd)
* [#1467] [EventPro] feat: quick event form of a task, tied to no object yet and for anybody [`bca08ac4`](https://github.com/Eoxia/reedcrm/commit/bca08ac4)
* [#1465] [Projet] feat: email of the project in the recipient field of the mails sent from it [`ba6d3d16`](https://github.com/Eoxia/reedcrm/commit/ba6d3d16)
* [#851] [EventPro] feat: mentions « @ » et type « / » dans le titre et la description des événements [`022bac83`](https://github.com/Eoxia/reedcrm/commit/022bac83)
