# [ReedCRM] [23.5.0] - Pipeline des opportunités - Newsletters et rappels par e-mail

Description : ReedCRM ajoute un **Pipeline** où les opportunités passent d'une étape à l'autre par glisser-déposer, et des **newsletters et rappels par e-mail** envoyés depuis ReedCRM aux contacts choisis, avec un onglet **Destinataires** pour composer la liste. La fiche projet tient en une carte, une note se prend sans quitter la fiche, et la Todo, l'ajout rapide, les tickets, les listes d'appel et l'application gagnent chacun leurs nouveautés.

**Cette version demande Saturne 23.13.0 ou supérieur.**

## 🎬 La nouveauté en vidéo

<a href="https://youtu.be/IqzinhVkgNk"><img src="https://raw.githubusercontent.com/nicolas-eoxia/easycrm/refs/heads/assets/release-23.5.0/video_poster_23.5.0.jpeg" alt="ReedCRM 23.5.0 en vidéo (65 s) : pipeline des opportunités, newsletters et rappels par e-mail"></a>

*Cliquez sur l'image pour voir la vidéo sur YouTube (65 s).*

## Nouvelles fonctionnalités et innovations

### Pipeline des opportunités

* Nouvelle entrée **Commerce > Pipeline** du menu : une colonne par étape de l'opportunité, jusqu'à « Gagné » et « Perdu ». Chaque colonne donne son nombre d'opportunités, son montant et son montant pondéré ; l'en-tête, le total de la sélection.
* **Glisser une carte** dans une autre colonne change l'étape de l'opportunité et lui donne la probabilité de l'étape. Vers « Gagné », l'opportunité est close gagnée ; vers « Perdu », le motif est demandé avant de la clore ; sortie de « Gagné » ou « Perdu », elle est rouverte. Pendant le glisser, les colonnes où la carte peut aller sont mises en avant.
* Sur la carte : le tiers, le contact avec son téléphone et son e-mail, **toutes les personnes de l'opportunité** sur une ligne (le commercial, puis les autres commerciaux et les chefs de projet, chacun avec sa photo ou, à défaut, ses initiales ; nom et rôle au survol), les **dates de début et de fin** (pastille « En retard » une fois la fin dépassée), les **documents du projet** comptés par type (devis, commandes, factures, contrats, interventions, tickets ; un clic ouvre la vue d'ensemble du projet), le montant et la probabilité. Libellé, commercial, dates de début et de fin, montant et probabilité **se modifient sur place**.
* **Jauge de probabilité** sur chaque carte, comme sur la fiche projet et de la couleur de sa colonne : une étape enregistre la probabilité et range la carte dans la colonne de l'étape atteinte (100 % la passe en « Gagné ») ; le visage souriant envoie la carte en « Gagné », le visage triste en « Perdu » après avoir demandé le motif.
* Un **bouton Todo** rond, en haut à droite de chaque carte, ouvre la Todo du projet.
* Critères écrits comme une phrase : opportunités ouvertes, en retard, gagnées, perdues ou toutes, d'un commercial (avec sa photo ou ses initiales), d'un **groupe d'utilisateurs** (choisir un groupe affiche toute son équipe), d'un **tag** (le tag ou l'un de ses sous-tags), d'une origine, contenant un texte (référence, titre, tiers). La page s'ouvre **toujours** sur les opportunités ouvertes de l'utilisateur connecté, quelle que soit la recherche précédente ; « tous les commerciaux » reste au choix.
* Le bouton téléphone d'une colonne **crée une liste d'appel** avec ses opportunités ; celles sans numéro de téléphone sont laissées de côté.
* Sur l'accueil de ReedCRM, le bloc « Pipeline » et la tuile « Pipeline ouvert » ouvrent le Pipeline.

<img src="https://raw.githubusercontent.com/nicolas-eoxia/easycrm/refs/heads/assets/release-23.5.0/pipeline.png" alt="Pipeline : 7 opportunités, 33 500 € au total et 12 440 € pondérés, critères « Opportunités ouvertes de Camille Martin, groupe tous, tag tous, origine toutes, contenant… », colonnes Prospection, Qualification, Proposition, Négociation, En attente, Gagné et Perdu avec leur probabilité, leur nombre, leur montant et leur pondéré ; chaque carte porte son bouton Todo rond, sa jauge de probabilité de la couleur de sa colonne entre visage triste et visage souriant, le tiers, le contact et son téléphone, les personnes de l'opportunité, les dates de début et de fin, le montant et la probabilité ; la carte PJ2612-6415 compte trois personnes et un devis">

<img src="https://raw.githubusercontent.com/nicolas-eoxia/easycrm/refs/heads/assets/release-23.5.0/pipeline-carte.png" width="30%" alt="Carte PJ2612-6415 « Accompagnement RPS » du Pipeline en gros plan : bouton Todo rond, jauge de probabilité violette à 40 % entre visage triste et visage souriant, tiers Imprimerie Ardent, contact Inès Olivain, téléphone et e-mail, personnes de l'opportunité sur une ligne (Camille Martin, puis TB et LG en initiales), date de début 18/11/2026 et date de fin 22/01/2027, compteur d'un devis, montant de 6 500 € et probabilité de 40 %">

<img src="https://raw.githubusercontent.com/nicolas-eoxia/easycrm/refs/heads/assets/release-23.5.0/pipeline-liste-appel.png" width="50%" alt="Pipeline : fenêtre Nouvelle liste d'appel ouverte depuis la colonne Proposition, libellé « Proposition - 09/12/2026 » et message « Les 2 opportunités de Proposition y seront ajoutées, celles sans numéro de téléphone laissées de côté », boutons Annuler et Créer la liste ; derrière, les cartes avec leur jauge, leurs personnes, leurs dates et le compteur de devis">

### Newsletters et rappels par e-mail

* Nouveau menu **Newsletters et rappels** : une newsletter ou un rappel par e-mail, envoyé depuis ReedCRM aux contacts choisis par leurs **tags**, ou aux contacts des projets tagués (contacts externes du projet, sinon e-mail de l'opportunité, sinon e-mail du tiers ; projets clos exclus). Sous « Options avancées » : tags à exclure, clients ou prospects, commercial du tiers. Les destinataires restent dans le périmètre commercial de l'utilisateur, les adresses désinscrites sont écartées et leur nombre s'affiche pendant la saisie.
* **Éditeur simple par blocs** : titre, texte (gras, liens), image (médiathèque ou envoi depuis l'ordinateur), bouton et séparateur ; trois mises en page, couleur, logo de la société et texte d'aperçu, avec l'aperçu du mail à côté. Les clés de substitution (prénom, nom, tiers, lien de désinscription…) se remplissent pour chaque destinataire. Le contenu peut aussi être du HTML pur ou un modèle d'e-mail Dolibarr.
* **Envoi** maintenant, à une date, ou un nombre de jours ou de mois après la création du contact ou du projet, avec répétition possible (rappel mensuel, annuel…). Une tâche planifiée envoie par lots toutes les 15 minutes, sans double envoi. « Envoyer un test » avant de planifier ; historique des envois par destinataire et, en option, un événement dans l'agenda à chaque envoi.
* **Chaque mois** : « Préparer le mois suivant » copie la newsletter au même jour du mois suivant, noms de mois décalés dans le libellé, l'objet et les titres. Avec la case « Tous les mois », le brouillon suivant se prépare à l'envoi et un événement de l'agenda le rappelle 7 jours avant.
* **Désinscription** : lien dans chaque mail et désinscription en un clic depuis la messagerie, page de confirmation, annulable pendant une heure. L'adresse rejoint la liste de désinscription de Dolibarr.
* **Onglet Destinataires** : comme l'E-mailing de Dolibarr, il ajoute à la liste des contacts, des tiers, des projets ReedCRM, une liste d'appel, des adresses tapées ou collées, ou un fichier CSV ou texte, chaque source avec ses filtres et son nombre d'e-mails uniques recompté à chaque filtre. Une adresse déjà dans la liste ou désinscrite n'est pas ajoutée. Sa colonne **Envoi** dit, pour chaque destinataire, si le mail est envoyé, prévu, en cours ou en erreur.
* Quatre droits (lire, créer et modifier, supprimer, envoyer) et un onglet Newsletters dans la configuration.

<img src="https://raw.githubusercontent.com/nicolas-eoxia/easycrm/refs/heads/assets/release-23.5.0/newsletter-editeur.png" alt="Éditeur simple d'une newsletter : mise en page Classique (bandeau de couleur), couleur, logo de la société et texte d'aperçu, blocs Titre « Bonne année 2027 ! », Texte avec ses boutons Gras et Lien, et Bouton « Réserver une session » ; à droite, l'aperçu du mail avec le logo, le bandeau, le texte, le bouton et le lien Se désinscrire">

<img src="https://raw.githubusercontent.com/nicolas-eoxia/easycrm/refs/heads/assets/release-23.5.0/newsletter-fiche.png" alt="Fiche de la newsletter NL2612-0001 « Newsletter de janvier 2027 » en brouillon : type d'envoi, cible Contacts, 8 destinataires ajoutés à la main, contenu Éditeur simple, expéditeur, déclenchement À une date, Tous les mois : Non, et aperçu du mail pour le premier destinataire avec l'objet « Les nouvelles de janvier, Julie »">

<img src="https://raw.githubusercontent.com/nicolas-eoxia/easycrm/refs/heads/assets/release-23.5.0/newsletter-destinataires.png" alt="Onglet Destinataires d'une newsletter : sources Contacts, Tiers, Projets ReedCRM, Liste d'appel, Saisie libre et Fichier, chacune avec ses filtres, son nombre d'e-mails uniques et son bouton Ajouter, puis la liste des 7 destinataires ajoutés avec leur e-mail, la colonne Envoi « Prévu le 16/12/2026 », le tiers, la source et la date d'ajout">

### Fiche projet

* L'en-tête de la fiche projet tient en **une seule carte**, en deux colonnes : **Contact** (tiers, contact, téléphone, e-mail) et **Affaire** (origine, commercial, probabilité, montant, dates).
* **Jauge de probabilité** dans la colonne Affaire : une étape de 20 à 80 % règle la probabilité sur place ; la dernière étape ou le visage souriant clôt l'opportunité gagnée ; le visage triste demande le motif et la clôt perdue. Une opportunité gagnée ou perdue se rouvre depuis une étape.
* **Saisie du temps** en bas de la carte : note, minutes et total du temps passé.
* « **+ Contact** » ouvre les contacts du projet, puis ceux de son tiers (avec une recherche au-delà de 6), et « Nouveau contact » pour en taper un comme avant. Le contact choisi remplit le nom, le prénom, le téléphone et l'e-mail de l'opportunité ; un contact du tiers est lié au projet comme intervenant.
* Une opportunité sans tiers **crée son tiers depuis l'en-tête**, dans une fenêtre, sans quitter la fiche.

<img src="https://raw.githubusercontent.com/nicolas-eoxia/easycrm/refs/heads/assets/release-23.5.0/fiche-projet.png" alt="En-tête de la fiche projet PJ2612-6415 « Accompagnement RPS » en une carte : colonne Contact avec le tiers Imprimerie Ardent, le contact, le téléphone et l'e-mail, colonne Affaire avec l'origine Bouche à oreille, le commercial, la probabilité de 40 % et sa jauge entre visage triste et visage souriant, le montant de 6 500 € et les dates, puis les relances et la saisie du temps ; à droite, la frise du cycle de vie">

<img src="https://raw.githubusercontent.com/nicolas-eoxia/easycrm/refs/heads/assets/release-23.5.0/fiche-projet-contact.png" alt="Fiche projet PJ2612-6418 sans contact : le lien + Contact a ouvert la liste Contacts du projet (Rémi Fontanel) puis Contacts de Transports Lestrade (Yannick Brissaud, Responsable sécurité), et Nouveau contact">

### Note rapide

* Sur la fiche d'un tiers, d'un contact, d'un projet, d'une proposition, d'une commande, d'une facture, d'un contrat, d'une intervention, d'un ticket ou d'une liste d'appel, l'onglet **Notes** ouvre un panneau sur la fiche : les notes publique et privée se lisent, et une ligne datée et signée s'ajoute **sans quitter la fiche** (Ctrl+Entrée). Ctrl+clic sur l'onglet ouvre toujours la page Notes.
* Le panneau rappelle que la note publique est imprimée sur le PDF envoyé au client.

<img src="https://raw.githubusercontent.com/nicolas-eoxia/easycrm/refs/heads/assets/release-23.5.0/note-rapide.png" width="45%" alt="Panneau de note rapide ouvert depuis l'onglet Notes d'un projet : onglets Publique et Privée (2), deux lignes datées et signées Camille Martin, champ de saisie avec une nouvelle ligne, lien Ouvrir l'onglet Notes, raccourci Ctrl+Entrée et bouton Ajouter">

### Liste des opportunités

* La colonne **Coordonnées** devient une carte de visite : initiales, nom du contact, e-mail et téléphone, avec les boutons **E-mail**, **Appel** et **SMS**.
* Nouvelles colonnes **Description** et **Carte** (vignette de la carte à l'adresse, « Pas d'adresse » sinon).

<img src="https://raw.githubusercontent.com/nicolas-eoxia/easycrm/refs/heads/assets/release-23.5.0/liste-opportunites.png" alt="Liste des opportunités avec les colonnes Réf., Libellé, Description, Tiers, Coordonnées et Carte : chaque contact en carte de visite avec ses initiales, son nom, son e-mail, son téléphone et les boutons e-mail, appel et SMS, vignette de carte à Nîmes, Villard-de-Lans ou Lyon, ou « Pas d'adresse »">

### Tableau Todo

* Critères écrits comme une phrase : « Todo liste de [utilisateur] du [date] au [date], [type], probabilité [>= 50], contenant [texte], ☑ sans les événements automatiques ». Le sélecteur d'utilisateurs montre la photo ou les initiales de chacun.
* Nouveau critère **projet** : le bouton Todo d'une carte du Pipeline ouvre la Todo du projet, pour tout le monde. Le critère n'apparaît dans la phrase que lorsqu'un projet est choisi, et « tous les projets » le retire.
* Barre allégée : une loupe à la place de « Rechercher » et une icône pour remettre les filtres à zéro (libellés en infobulle), sans le compteur d'événements. Le bandeau de la Todo, son onglet « Todo » et le bouton « Créer événement » sont retirés.

<img src="https://raw.githubusercontent.com/nicolas-eoxia/easycrm/refs/heads/assets/release-23.5.0/todo-criteres.png" alt="Barre de critères de la Todo écrite comme une phrase : Todo liste de Camille Martin (initiales CM) du jj/mm/aaaa au jj/mm/aaaa, tous les types, probabilité ex. >= 50, contenant libellé, lieu ou tiers, case sans les événements automatiques cochée, loupe et icône de remise à zéro">

### Événements et relances

* Sous le formulaire d'un événement passé (fiche pro, sa fenêtre sur les listes, application), les **relances encore à faire** de l'opportunité ou du tiers sont listées, y compris celles sans date : celles qu'on coche sont closes avec l'événement, et leur description nomme l'événement qui les a closes.
* Le formulaire d'événement complet et le rappel direct ont les mêmes champs, la carte de l'opportunité et le rappel ; leurs fenêtres latérales se ressemblent et descendent jusqu'en bas de l'écran.
* L'événement rapide de la fiche pro accepte **plusieurs contacts** ; le premier reste le contact principal.
* La fenêtre « **Clôturer l'événement** » programme le rappel suivant avec les mêmes champs que l'événement complet : objet, type (appel, e-mail, rendez-vous, autre), raccourcis demain, 3 jours et 1 semaine, date, heure et utilisateur. Le rappel porte l'alerte du navigateur, et le délai réglé dans la configuration préremplit sa date. Le réglage « Choix du type de rappel » disparaît : le type se choisit toujours avec les boutons.

<img src="https://raw.githubusercontent.com/nicolas-eoxia/easycrm/refs/heads/assets/release-23.5.0/evenement-cloture-rappel.png" width="45%" alt="Fenêtre Clôturer l'événement : nom Relancer le devis PR2612-0042, avancement 100 %, description, case Programmer un rappel cochée, puis l'objet du rappel, les types Appel, Email, RDV et Autre, les raccourcis Demain, Dans 3 jours et Dans 1 semaine, la date et l'heure, et l'utilisateur Camille Martin ; boutons Annuler et Clôturer">

### Ajout rapide

* Bloc tiers : **adresse**, code postal et ville (autocomplétés) et pays, affichés par un nouveau réglage, actif par défaut. Avec le module Sirene, la recherche remplit ces champs.
* La **position détectée** par le navigateur s'affiche sous l'adresse : « Utiliser cette adresse » remplit l'adresse, le code postal, la ville et le pays. Rien n'est écrit sans ce clic.
* Bloc contact : **Identique au tiers** (par défaut : le téléphone, l'e-mail et l'adresse du tiers, et son nom si aucun n'est saisi) ou **Nouveau contact**. Pour le contact de l'adresse et celui du projet, une case « Une autre personne que le contact ci-dessus » ; le contact du projet remplit les coordonnées vides du projet.
* L'ajout rapide ne crée plus la tâche de suivi commercial du projet : le premier temps passé sur le projet la crée.
* Application : un bouton « **Installer l'application** » sur l'écran de création rapide.

<img src="https://raw.githubusercontent.com/nicolas-eoxia/easycrm/refs/heads/assets/release-23.5.0/ajout-rapide-tiers.png" alt="Ajout rapide de tiers : nom Fromagerie des Alpages, Prospect, champ Adresse avec dessous « Position détectée : Place Bellecour, 69002, Lyon - Utiliser cette adresse », code postal, ville, pays France et téléphone">

<img src="https://raw.githubusercontent.com/nicolas-eoxia/easycrm/refs/heads/assets/release-23.5.0/ajout-rapide-contact.png" alt="Ajout rapide de contact : choix Identique au tiers (coché) ou Nouveau contact, avec l'aide « Reprend le téléphone, l'e-mail et l'adresse du tiers, et son nom si aucun n'est saisi », nom, prénom, poste, tags, adresse du projet, et cases « Une autre personne que le contact ci-dessus » pour le contact de l'adresse et le contact du projet">

### Tickets : clôture rapide

* Dans la liste des tickets (seule, ou dans l'onglet Tickets d'un tiers ou d'un projet), le **statut d'un ticket ouvert** ouvre la fenêtre « Clôturer le ticket » : Résolu ou Abandonné, et prévenir ou non les contacts du ticket par e-mail. La liste se met à jour sur place, sans ouvrir la fiche du ticket, comme pour la clôture rapide des événements.

<img src="https://raw.githubusercontent.com/nicolas-eoxia/easycrm/refs/heads/assets/release-23.5.0/ticket-cloture-rapide.png" width="45%" alt="Fenêtre Clôturer le ticket ouverte depuis la liste des tickets : référence et sujet du ticket, résultat Résolu (choisi) ou Abandonné, case Prévenir les contacts du ticket par e-mail, boutons Annuler et Clôturer">

### Listes d'appel

* **Copier ou déplacer** des lignes vers une autre liste d'appel, depuis la fiche de la liste (actions de masse) et depuis l'application. Une ligne déjà présente dans la liste choisie reste où elle est, avec un avertissement.
* « Vue mobile » devient un bouton bien visible dans l'en-tête de la liste d'appel.

### Application mobile

* **Barre de chaîne** (liste de l'application, fiche pro et vue d'ensemble du projet) : un clic ou un toucher sur une étape liste toutes ses pièces (référence, statut, montant, pièces refusées ou annulées barrées, total pour les commandes, factures et règlements), et un badge donne leur nombre. L'alerte « Document annulé/refusé » ne s'allume plus que si toutes les pièces de l'étape le sont.
* Carte projet : les boutons photo, galerie, micro et lecture passent à droite du libellé.

### Accueil

* Le graphique suit la période choisie : l'exercice ou le trimestre mois par mois (mois à venir grisés), le mois jour par jour, face à la période précédente.
* Les encaissements ne s'affichent que si les règlements sont saisis dans Dolibarr.
* « Mes ventes » à côté des ventes de l'entreprise ; tuiles disposées selon leur nombre, listes de produits qui défilent dans leur carte.
* Le **Pipeline** arrive sur l'accueil : le bloc du pipe s'appelle désormais « Pipeline » et sa tuile « Pipeline ouvert ». La tuile et le « Tout voir » du bloc ouvrent le Pipeline sur les opportunités ouvertes de toute l'entreprise ou sur les vôtres, selon « Toute l'entreprise » ou « Mes chiffres ».
* Chaque étape du Pipeline de l'accueil ouvre la liste des opportunités de ReedCRM filtrée sur l'étape.

<img src="https://raw.githubusercontent.com/nicolas-eoxia/easycrm/refs/heads/assets/release-23.5.0/accueil.png" alt="Accueil de ReedCRM sur l'exercice en cours et Mes chiffres, du 01/07/2026 au 30/06/2027, chiffres au 09/12/2026 : tuiles Chiffre d'affaires HT, Devis signés HT, Pipeline ouvert (33 500 €, pondéré 12 440 €, 7 opportunités) et Encaissements TTC avec leur évolution par rapport à l'exercice précédent ; graphique du chiffre d'affaires HT de l'exercice 2026-2027 mois par mois face à l'exercice 2025-2026, mois à venir grisés ; bloc Pipeline avec le brut et le pondéré de chaque étape, Tout voir et les opportunités gagnées sur la période">

### Groupes d'utilisateurs prêts à l'emploi

* ReedCRM crée dans l'entité deux groupes d'utilisateurs avec leurs droits : **Commercial** et **Direction commerciale**. Un nouvel utilisateur reçoit ses droits en entrant dans l'un d'eux.
  * **Commercial** (23 droits) : ses tiers et contacts, les propositions commerciales (lire, créer, envoyer), les projets dont il est contact, son agenda, ses listes d'appel et enregistrements Pocket, son tableau de bord commercial.
  * **Direction commerciale** (49 droits) : tout Commercial, plus tous les tiers et projets, la validation et la clôture des propositions, les exports, l'agenda des autres, les listes d'appel de l'équipe, les tableaux de bord de l'équipe et Direction, les newsletters.
  * Restent notamment hors des deux groupes : les suppressions de tiers, de propositions et de projets, et la configuration de ReedCRM.
* **Sur une instance déjà en service, rien à faire** : après la mise à jour, l'accueil de ReedCRM réinitialise seul le module à sa première ouverture, et les groupes se créent à ce moment-là. Cela n'arrive qu'une fois :
  * un groupe du même nom fait à la main avant est repris tel quel, sans droit ajouté ni retiré ;
  * un groupe modifié, renommé ou supprimé ensuite n'est jamais touché ni recréé ;
  * aucun droit n'est jamais retiré.

<img src="https://raw.githubusercontent.com/nicolas-eoxia/easycrm/refs/heads/assets/release-23.5.0/groupes-utilisateurs.png" alt="Liste des groupes d'utilisateurs : Commercial avec 23 permissions et Direction commerciale avec 49 permissions, créés par ReedCRM">

### Propositions et factures

* **Origine partagée** : le tiers reçoit un champ Origine. Une proposition créée sans origine prend celle de son opportunité, sinon celle de son tiers ; à sa création, à sa modification et à sa validation, son origine est recopiée sur l'opportunité et sur le tiers qui n'en ont pas encore. Une origine déjà posée n'est jamais remplacée.
* **Factures clients** : colonne **Dernier événement**, à ajouter depuis le sélecteur de colonnes : date, type et libellé du dernier événement passé de la facture, avec un lien vers lui. Elle se trie et se filtre par type d'événement ; le type e-mail compte aussi les factures envoyées depuis leur fiche.

### Configuration

* Les onglets de la configuration sont regroupés en **Appels**, **Communication**, **Ventes** et **Paramètres**.
* Nouveau réglage « **Ne pas suivre le temps des événements** », désactivé par défaut : la durée d'un événement fait (fiche pro, application) n'est plus comptée en temps passé sur la tâche de suivi commercial du projet, et cette tâche n'est pas créée pour elle. Les listes d'appel gardent leur propre réglage.

<img src="https://raw.githubusercontent.com/nicolas-eoxia/easycrm/refs/heads/assets/release-23.5.0/configuration-onglets.png" alt="Configuration du module ReedCRM : onglets Appels, Communication, Ventes et Paramètres (ouvert), sous-onglets Réglages, App, App-ReedCRM et À propos, puis les ancres Fonctionnalités optionnelles, Configuration des ajouts rapides, des ajouts rapides d'événement, des clôtures rapides d'événement et des ajouts rapides via l'API">

## Améliorations & corrections

### Application mobile

* L'application suit les droits par projet : sans « Lire tous les projets », sa liste et la création rapide ne proposent que les projets publics et ceux dont l'utilisateur est contact, comme la liste des projets de Dolibarr ; la fiche d'un projet et les actions de ses cartes suivent les droits sur ce projet.
* Retirer un contact tout juste ajouté sur une carte retirait un autre lien de contact.
* Plus de page blanche quand l'enregistrement d'une opportunité échoue : le formulaire prévient d'une erreur technique et recharge la page.
* Modifier un événement depuis l'opportunité ramène à l'application, sans page « Confirmer le nouvel envoi ».
* Le formulaire d'e-mail de la relance tient dans l'écran du téléphone, et sur petit écran la barre de l'éditeur garde gras, italique, souligné, listes et lien.
* Les pastilles des contacts liés, qui ne s'affichaient jamais dans la liste des opportunités de l'application, apparaissent.
* Plus d'avertissement PHP pour un utilisateur à qui il manque un droit (fiches, carte de l'application, adresses, contacts de facture, événement rapide, listes de l'application).

### Tableau Todo

* Menu de gauche réduit : le tableau prend toute la largeur au lieu de laisser une bande vide à droite.
* Sans le droit Agenda, la Todo dit quel droit manque au lieu d'une entrée de menu grisée.
* La liste ouverte par le casque d'une carte montre le libellé entier de chaque relance.

### Fiche projet, fiche pro et événements

* En-tête de la fiche projet lisible entre 900 et 1 280 px de large : la carte Contact | Affaire ne coupe plus ses mots lettre par lettre.
* Clôturer ou rouvrir une opportunité demande le droit de modifier le projet, comme sur la fiche projet de Dolibarr. Dans l'application, changer la probabilité choisit l'étape correspondante du dictionnaire (gagné et perdu restent à la clôture), et seul l'événement de cette modification est renommé.
* Le téléphone et l'e-mail du contact d'une opportunité sont contrôlés avant d'être enregistrés, sur la fiche projet, dans la liste des opportunités et dans l'application : les lettres sont retirées du téléphone, un numéro incomplet ou un e-mail sans extension de domaine est refusé. Une ancienne valeur invalide n'empêche pas de modifier le reste.
* Contact d'une opportunité : le champ vide dit s'il attend le nom ou le prénom, et le survol dans la liste passe en bleu, comme sur la fiche projet.
* Fiche pro : les « + » contact et « + » projet créaient deux fiches.
* Les raccourcis de date d'un rappel règlent la date de leur propre formulaire ; le bouton calendrier de la date se place contre l'heure.
* Les pastilles de type du formulaire d'événement complet gardent leur style et leur ligne, même sans le thème moderne.
* L'onglet « Fiche pro » des tiers et des projets n'apparaît plus qu'avec les droits EventPro (la page était refusée aux autres), et les « + » du widget de relance les demandent aussi, au lieu d'ouvrir une fenêtre « Accès refusé ».

### Listes d'appel

* L'étoile « ma liste d'appel » s'allume au chargement et après l'ajout, et un second clic retire l'élément.

### Géolocalisation

* Une adresse à l'ouest de Greenwich (Bretagne, Nantes, Bordeaux…) est géolocalisée : elle manquait sur la carte et sur celle de l'application.
* L'adresse d'un contact est cherchée en entier (rue, code postal, ville, dans le pays du contact) et sa fiche n'est plus réécrite : seuls le code postal, la ville et le pays vides sont complétés.

### Appels

* Les notifications d'appel n'interrogent le serveur qu'une fois par page (trois fois auparavant).

### Tickets

* Vue tech : la légende dit que « À faire » liste les tickets assignés au technicien, et la fenêtre Clore / Abandonner s'ajuste à son contenu (la question était coupée).

### Expéditions

* Plus d'avertissement PHP à l'ouverture de la liste des expéditions quand le module Expéditions est désactivé.

### Installation et mise à jour

* Cette version demande **Saturne 23.13.0** ou supérieur.
* Rien à désactiver ni à réactiver : après la mise à jour, l'accueil de ReedCRM réinitialise seul le module à sa première ouverture (menus, droits, onglets, champ Origine du tiers, tâches planifiées, groupes d'utilisateurs). Les tables des newsletters sont créées par la mise à jour, sans rien lancer à la main.
* Les tâches planifiées ne se dupliquent plus d'une langue à l'autre : les copies existantes sont supprimées à la mise à jour.
* Le message « Configuration supprimée » est traduit.

## Testez les nouveautés maintenant

**Allez tester le Pipeline des opportunités sur la démo : [https://demodoli.digirisk.com/](https://demodoli.digirisk.com/)**

## Comparaison des versions [23.4.0](https://github.com/Eoxia/reedcrm/compare/23.4.0...23.5.0) et 23.5.0

* [#1459] [Assets] chore: rebuild reedcrm.min.css and reedcrm.min.js [`242bd7b0`](https://github.com/Eoxia/reedcrm/commit/242bd7b0)
* [#1459] [SCSS] fix: contact of the opportunity list in blue when hovered, as on the project card [`7aa7c715`](https://github.com/Eoxia/reedcrm/commit/7aa7c715)
* [#1459] [Projet] fix: phone and email of the contact checked before they are saved, wording of the name being typed [`b3cc9908`](https://github.com/Eoxia/reedcrm/commit/b3cc9908)
* [#1458] [Assets] chore: rebuild reedcrm.min.js and reedcrm.min.css [`4bda1673`](https://github.com/Eoxia/reedcrm/commit/4bda1673)
* [#1458] [Langs] feat: wording of the reminder box, unused keys of the quick close modal removed [`af3f9063`](https://github.com/Eoxia/reedcrm/commit/af3f9063)
* [#1458] [SCSS] feat: same reminder fields in the quick close modal as in the event form [`00b0cd33`](https://github.com/Eoxia/reedcrm/commit/00b0cd33)
* [#1458] [Todo] feat: set the reminder of the quick close modal with the fields of the event form [`bb234843`](https://github.com/Eoxia/reedcrm/commit/bb234843)
* [#1458] [EventPro] feat: reminder fields usable outside the event form, same wording for its box [`0acd67c8`](https://github.com/Eoxia/reedcrm/commit/0acd67c8)
* [#1453] [Projet] fix: callback of array_filter returning a bool, as PHPStan expects [`108b260a`](https://github.com/Eoxia/reedcrm/commit/108b260a)
* [#1453] [Assets] chore: rebuild reedcrm.min.js and reedcrm.min.css [`b07d125a`](https://github.com/Eoxia/reedcrm/commit/b07d125a)
* [#1453] [Langs] feat: tag criteria of the Pipeline [`7e49756a`](https://github.com/Eoxia/reedcrm/commit/7e49756a)
* [#1453] [SCSS] feat: gauge of the cards in the colour of their column, people on one line [`5186440d`](https://github.com/Eoxia/reedcrm/commit/5186440d)
* [#1453] [JS] feat: select2 on the tag criteria, photo of the sales representative picked, missing photos left to the initials [`92c427a6`](https://github.com/Eoxia/reedcrm/commit/92c427a6)
* [#1453] [Projet] feat: people of the cards on one line, with their photo over their initials [`f7271c63`](https://github.com/Eoxia/reedcrm/commit/f7271c63)
* [#1453] [Projet] feat: tag criteria of the Pipeline, the tag or one of its sub tags [`35a503fe`](https://github.com/Eoxia/reedcrm/commit/35a503fe)
* [#1451] [Assets] chore: rebuild reedcrm.min.js and reedcrm.min.css [`4b0aa88e`](https://github.com/Eoxia/reedcrm/commit/4b0aa88e)
* [#1451] [Langs] feat: document counters of the cards [`ee2c90aa`](https://github.com/Eoxia/reedcrm/commit/ee2c90aa)
* [#1451] [SCSS] feat: gauge, documents and people on the cards of the Pipeline [`f6256d21`](https://github.com/Eoxia/reedcrm/commit/f6256d21)
* [#1451] [JS] feat: gauge of the cards, a step saves the probability, the faces move the card to won or lost [`63960d2d`](https://github.com/Eoxia/reedcrm/commit/63960d2d)
* [#1451] [Projet] feat: gauge, document counters and every person of the opportunity on the cards of the Pipeline [`3940501b`](https://github.com/Eoxia/reedcrm/commit/3940501b)
* [#1451] [JS] rework: handlers of the gauge of the project card scoped to its root [`860c71d5`](https://github.com/Eoxia/reedcrm/commit/860c71d5)
* [#1451] [SCSS] rework: probability gauge of the project card in a mixin shared with the Pipeline, same CSS [`06a42c35`](https://github.com/Eoxia/reedcrm/commit/06a42c35)
* [#1449] [Assets] chore: rebuild reedcrm.min.js and reedcrm.min.css [`3d78df2c`](https://github.com/Eoxia/reedcrm/commit/3d78df2c)
* [#1449] [SCSS] feat: row of the start and end dates on the cards [`60b3701c`](https://github.com/Eoxia/reedcrm/commit/60b3701c)
* [#1449] [JS] feat: start date changed in place on the cards, as the end date [`72461474`](https://github.com/Eoxia/reedcrm/commit/72461474)
* [#1449] [Projet] feat: start date beside the end date on the cards of the Pipeline [`4e3a1122`](https://github.com/Eoxia/reedcrm/commit/4e3a1122)
* [#1449] [Assets] chore: rebuild reedcrm.min.js and reedcrm.min.css [`ad4d77ab`](https://github.com/Eoxia/reedcrm/commit/ad4d77ab)
* [#1449] [Langs] feat: Pipeline on the home page, group and project criteria, todo button [`b8cc5a99`](https://github.com/Eoxia/reedcrm/commit/b8cc5a99)
* [#1449] [SCSS] feat: round todo button at the right of the card header [`8e37d3b7`](https://github.com/Eoxia/reedcrm/commit/8e37d3b7)
* [#1449] [JS] feat: select2 on the group criteria of the Pipeline, everybody once a group is picked [`35a3c5ea`](https://github.com/Eoxia/reedcrm/commit/35a3c5ea)
* [#1449] [Todo] feat: project criteria of the todo board, shown while set [`2638c909`](https://github.com/Eoxia/reedcrm/commit/2638c909)
* [#1449] [Projet] feat: the Pipeline opens on the connected user every time, group criteria, todo button on the cards [`471c4eb1`](https://github.com/Eoxia/reedcrm/commit/471c4eb1)
* [#1447] [Dashboard] feat: the pipe of the home page opens the Pipeline [`a042b6da`](https://github.com/Eoxia/reedcrm/commit/a042b6da)
* [#1447] [Assets] chore: rebuild reedcrm.min.js [`a96fc058`](https://github.com/Eoxia/reedcrm/commit/a96fc058)
* [#1447] [JS] feat: select2 on the criteria of the Pipeline, the sales representatives with their face [`ef1b22ef`](https://github.com/Eoxia/reedcrm/commit/ef1b22ef)
* [#1447] [Projet] feat: the Pipeline opens on the opportunities of the connected user [`d293bc03`](https://github.com/Eoxia/reedcrm/commit/d293bc03)
* [#1447] [Menu] feat: chart-line icon for the Pipeline entry [`6323af45`](https://github.com/Eoxia/reedcrm/commit/6323af45)
* [#1351] [Menu] feat: name the board Pipeline, an entry of the Commerce section of the menu [`0d5d6119`](https://github.com/Eoxia/reedcrm/commit/0d5d6119)
* [#1351] [Assets] chore: rebuild reedcrm.min.js and reedcrm.min.css [`0e3f31f1`](https://github.com/Eoxia/reedcrm/commit/0e3f31f1)
* [#1351] [SCSS] feat: opportunity board on the columns and cards of the todo board [`9979c658`](https://github.com/Eoxia/reedcrm/commit/9979c658)
* [#1351] [JS] feat: drag, in place edition and call list of a column on the opportunity board [`4f504130`](https://github.com/Eoxia/reedcrm/commit/4f504130)
* [#1351] [Projet] feat: updateopppercent takes the step a card is dropped on, answers the step and the amount saved [`acdf84c3`](https://github.com/Eoxia/reedcrm/commit/acdf84c3)
* [#1351] [Projet] feat: opportunity board, one column per step of the opportunity status and a call list per column [`5ad9556f`](https://github.com/Eoxia/reedcrm/commit/5ad9556f)
* [#1444] [Documentation] fix: dol_sanitizeFileName() dans les règles de sécurité d'AGENTS.md [`5c98b163`](https://github.com/Eoxia/reedcrm/commit/5c98b163)
* [#1442] [Assets] chore: rebuild reedcrm.min.css [`390fe97f`](https://github.com/Eoxia/reedcrm/commit/390fe97f)
* [#1442] [SCSS] feat: one set of rules for the event form of the CardPro page and of the side modal [`8fbc69b9`](https://github.com/Eoxia/reedcrm/commit/8fbc69b9)
* [#1442] [EventPro] feat: ids on the form column of the CardPro page, of the same weight as those of the side modal [`f9ce8473`](https://github.com/Eoxia/reedcrm/commit/f9ce8473)
* [#1440] [Assets] chore: rebuild reedcrm.min.css and reedcrm.min.js [`6d8199b7`](https://github.com/Eoxia/reedcrm/commit/6d8199b7)
* [#1440] [Projet] feat: pick an existing contact of the project or its third party from the banner card [`e0e5b0ce`](https://github.com/Eoxia/reedcrm/commit/e0e5b0ce)
* [#1438] [Assets] chore: rebuild reedcrm.min.css [`2b3cb4df`](https://github.com/Eoxia/reedcrm/commit/2b3cb4df)
* [#1438] [SCSS] fix: calendar button of the date pushed to the right, against the hour [`1b82baeb`](https://github.com/Eoxia/reedcrm/commit/1b82baeb)
* [#1436] [Ticket] fix: retrait de view/ticket_reedcrm.php, page vide jamais reliée qui finissait en fatale [`054bb0dc`](https://github.com/Eoxia/reedcrm/commit/054bb0dc)
* [#1434] [EventPro] feat: name the closing event in the description of the to-do events it closes [`65f26839`](https://github.com/Eoxia/reedcrm/commit/65f26839)
* [#1432] [Assets] chore: rebuild reedcrm.min.js [`ed7d6d4d`](https://github.com/Eoxia/reedcrm/commit/ed7d6d4d)
* [#1432] [CallList] feat: quick note panel on the Notes tab of the call list [`17531981`](https://github.com/Eoxia/reedcrm/commit/17531981)
* [#1429] [Assets] chore: rebuild reedcrm.min.css [`3af155f7`](https://github.com/Eoxia/reedcrm/commit/3af155f7)
* [#1429] [Projet] fix: en-tête de la fiche projet lisible entre 900 et 1280 px [`474fd721`](https://github.com/Eoxia/reedcrm/commit/474fd721)
* [#1428] [Assets] chore: rebuild reedcrm.min.css and reedcrm.min.js [`79c6bc67`](https://github.com/Eoxia/reedcrm/commit/79c6bc67)
* [#1428] [SCSS] feat: side modal of the event and the reminder drawn alike, down to the bottom of the screen [`bd974ee5`](https://github.com/Eoxia/reedcrm/commit/bd974ee5)
* [#1428] [JS] fix: date shortcuts of a reminder set the date of their own form [`0822ffd1`](https://github.com/Eoxia/reedcrm/commit/0822ffd1)
* [#1428] [EventPro] feat: same fields, opportunity card and reminder in the complete event and direct reminder forms [`7ef5553f`](https://github.com/Eoxia/reedcrm/commit/7ef5553f)
* [#1426] [Setup] fix: add missing DeletedConfig translation [`20edb69f`](https://github.com/Eoxia/reedcrm/commit/20edb69f)
* [#1424] [EventPro] feat: événements à faire sans date dans le bloc de clôture du formulaire d'événement [`9aedf418`](https://github.com/Eoxia/reedcrm/commit/9aedf418)
* [#1422] [Newsletter] feat: colonne Envoi dans l'onglet Destinataires [`90e93789`](https://github.com/Eoxia/reedcrm/commit/90e93789)
* [#1420] [Assets] chore: rebuild reedcrm.min.css and reedcrm.min.js [`e266dea2`](https://github.com/Eoxia/reedcrm/commit/e266dea2)
* [#1420] [JS] feat: photo ou initiales des utilisateurs dans le sélecteur de la Todo [`a416f0d6`](https://github.com/Eoxia/reedcrm/commit/a416f0d6)
* [#1420] [SCSS] feat: champs soulignés de la phrase des critères et têtes des utilisateurs [`4dac2f13`](https://github.com/Eoxia/reedcrm/commit/4dac2f13)
* [#1420] [Todo] feat: critères de la Todo écrits comme une phrase [`994cdcd7`](https://github.com/Eoxia/reedcrm/commit/994cdcd7)
* [#1420] [Todo] fix: photo des utilisateurs lue dans <id>/photos/, comme Form::showphoto() [`18051cff`](https://github.com/Eoxia/reedcrm/commit/18051cff)
* [#1418] [Assets] chore: rebuild reedcrm.min.css and reedcrm.min.js [`0d2d560e`](https://github.com/Eoxia/reedcrm/commit/0d2d560e)
* [#1418] [SCSS] feat: tuiles selon leur nombre, axe des jours, zone à venir et listes de produits qui défilent dans la carte [`93022ff7`](https://github.com/Eoxia/reedcrm/commit/93022ff7)
* [#1418] [Accueil] feat: graphique de la période choisie, pipe vers la liste des opportunités, encaissements si saisis, mes ventes et ventes de l'entreprise [`dec9cd49`](https://github.com/Eoxia/reedcrm/commit/dec9cd49)
* [#1416] [Assets] chore: rebuild reedcrm.min.css [`b3f080f6`](https://github.com/Eoxia/reedcrm/commit/b3f080f6)
* [#1416] [SCSS] remove: styles .todo-toolbar devenus inutiles [`032f7b03`](https://github.com/Eoxia/reedcrm/commit/032f7b03)
* [#1416] [Todo] remove: bandeau de la todo, onglet « Todo » et bouton « Créer événement » [`2cf8574e`](https://github.com/Eoxia/reedcrm/commit/2cf8574e)
* [#1414] [Assets] chore: rebuild reedcrm.min.css [`3701b69e`](https://github.com/Eoxia/reedcrm/commit/3701b69e)
* [#1414] [SCSS] rework: classe commune .tdf-btn-icon pour les boutons carrés à icône seule [`6847e146`](https://github.com/Eoxia/reedcrm/commit/6847e146)
* [#1414] [Todo] rework: loupe seule à la place de « Rechercher », libellé en infobulle [`00797775`](https://github.com/Eoxia/reedcrm/commit/00797775)
* [#1411] [Assets] chore: rebuild reedcrm.min.css [`bf830745`](https://github.com/Eoxia/reedcrm/commit/bf830745)
* [#1411] [Langs] remove: traduction TodoFilterCount devenue inutile [`cc4b44c1`](https://github.com/Eoxia/reedcrm/commit/cc4b44c1)
* [#1411] [SCSS] remove: styles .tdf-count devenus inutiles [`e63f4679`](https://github.com/Eoxia/reedcrm/commit/e63f4679)
* [#1411] [Todo] remove: compteur d'événements de la barre de filtres [`1398c6a5`](https://github.com/Eoxia/reedcrm/commit/1398c6a5)
* [#1410] [Assets] chore: rebuild reedcrm.min.css [`f61b2478`](https://github.com/Eoxia/reedcrm/commit/f61b2478)
* [#1410] [SCSS] add: bouton carré et petite croix posée sur le coin de l'entonnoir [`7fb9a3f5`](https://github.com/Eoxia/reedcrm/commit/7fb9a3f5)
* [#1410] [Todo] rework: bouton de remise à zéro des filtres en icône seule, libellé en infobulle [`3548dcdc`](https://github.com/Eoxia/reedcrm/commit/3548dcdc)
* [#1408] [Assets] chore: rebuild reedcrm.min.css and reedcrm.min.js [`0657222c`](https://github.com/Eoxia/reedcrm/commit/0657222c)
* [#1408] [SCSS] add: champ des contacts sur deux colonnes de la fiche pro, à la hauteur des autres champs, libellés en ellipsis [`af910643`](https://github.com/Eoxia/reedcrm/commit/af910643)
* [#1408] [JS] fix: « + » contact et « + » projet liés une seule fois, ils créaient deux fiches sur la fiche pro [`5b6381da`](https://github.com/Eoxia/reedcrm/commit/5b6381da)
* [#1408] [EventPro] add: plusieurs contacts sur l'événement rapide, le premier reste le contact principal [`fbd3cc0f`](https://github.com/Eoxia/reedcrm/commit/fbd3cc0f)
* [#1406] [Projet] feat: jauge de probabilité perdu / gagné dans l'en-tête de la fiche projet [`6b8c05d0`](https://github.com/Eoxia/reedcrm/commit/6b8c05d0)
* [#1406] [Projet] fix: droit d'écriture à la clôture et événement renommé à la modification de probabilité [`da3f6944`](https://github.com/Eoxia/reedcrm/commit/da3f6944)
* [#1404] [Assets] chore: rebuild reedcrm.min.css and reedcrm.min.js [`f2deb0b8`](https://github.com/Eoxia/reedcrm/commit/f2deb0b8)
* [#1404] [Temps] feat: saisie du temps en bas de la carte Temps du projet [`e7962b59`](https://github.com/Eoxia/reedcrm/commit/e7962b59)
* [#1404] [Projet] feat: en-tête de la fiche projet en deux colonnes Contact | Affaire [`c4c4e659`](https://github.com/Eoxia/reedcrm/commit/c4c4e659)
* [#1402] [IHM] feat: onglets de l'administration regroupés (Appels, Communication, Ventes, Paramètres) [`c0fee8c7`](https://github.com/Eoxia/reedcrm/commit/c0fee8c7)
* [#1400] [Assets] chore: rebuild reedcrm.min.css and reedcrm.min.js [`0efd1eac`](https://github.com/Eoxia/reedcrm/commit/0efd1eac)
* [#1400] [CallList] fix: étoile « ma liste d'appel » allumée au chargement et après l'ajout, retrait au second clic [`79b77295`](https://github.com/Eoxia/reedcrm/commit/79b77295)
* [#1400] [Projet] feat: bandeau de la fiche projet en une seule carte [`f1094839`](https://github.com/Eoxia/reedcrm/commit/f1094839)
* [#1398] [Assets] chore: rebuild reedcrm.min.css and reedcrm.min.js [`382874ba`](https://github.com/Eoxia/reedcrm/commit/382874ba)
* [#1398] [SCSS] add: mise en page de l'onglet Destinataires, empilée sur téléphone [`4933c17f`](https://github.com/Eoxia/reedcrm/commit/4933c17f)
* [#1398] [JS] add: nombre d'e-mails uniques d'une source recompté au changement d'un filtre [`5d658301`](https://github.com/Eoxia/reedcrm/commit/5d658301)
* [#1398] [Newsletter] add: onglet Destinataires pour ajouter contacts, tiers, projets, liste d'appel, adresses collées ou fichier, comme l'E-mailing natif [`1b034ad6`](https://github.com/Eoxia/reedcrm/commit/1b034ad6)
* [#638] [Assets] chore: rebuild reedcrm.min.css and reedcrm.min.js [`9ed18ccf`](https://github.com/Eoxia/reedcrm/commit/9ed18ccf)
* [#638] [JS] add: l'onglet « Notes » des fiches ouvre la note rapide [`0f61d92f`](https://github.com/Eoxia/reedcrm/commit/0f61d92f)
* [#638] [Notes] add: panneau de note rapide des fiches, lecture et ligne datée sans quitter la fiche [`8020ccf8`](https://github.com/Eoxia/reedcrm/commit/8020ccf8)
* [#1395] [PWA] add: bouton « Installer l'application » sur l'écran de création rapide [`9ee15cea`](https://github.com/Eoxia/reedcrm/commit/9ee15cea)
* [#1393] [PWA] fix: l'App respecte les droits par projet [`4d8522ff`](https://github.com/Eoxia/reedcrm/commit/4d8522ff)
* [#515] [Geolocation] fix: l'adresse d'un contact est cherchée en entier et sa fiche n'est plus réécrite [`e9c05729`](https://github.com/Eoxia/reedcrm/commit/e9c05729)
* [#634] [Assets] chore: rebuild reedcrm.min.css and reedcrm.min.js [`d1ea4f01`](https://github.com/Eoxia/reedcrm/commit/d1ea4f01)
* [#634] [Projet] feat: create the third party of an opportunity from its banner [`80a538bf`](https://github.com/Eoxia/reedcrm/commit/80a538bf)
* [#623] [PWA] delete: infobulle de description morte sur le libellé de la carte projet [`57c9a2f2`](https://github.com/Eoxia/reedcrm/commit/57c9a2f2)
* [#653] [Todo] fix: full relaunch label in the list opened by the headset of a card [`f398d080`](https://github.com/Eoxia/reedcrm/commit/f398d080)
* [#671] [PWA] rework: photos et vocaux à droite du libellé sur la carte projet [`61f766c1`](https://github.com/Eoxia/reedcrm/commit/61f766c1)
* [#671] [PWA] delete: requêtes de montants devis/factures inutilisées de la carte projet [`74d7a842`](https://github.com/Eoxia/reedcrm/commit/74d7a842)
* [#1383] [Todo] fix: la Todo nomme le droit Agenda qui manque au lieu d'une entrée de menu grisée [`905620c9`](https://github.com/Eoxia/reedcrm/commit/905620c9)
* [#1384] [Todo] fix: board takes the whole width when the left menu is minimized [`6fdc4817`](https://github.com/Eoxia/reedcrm/commit/6fdc4817)
* [#1381] [PWA] fix: le formulaire d'envoi de mail de la relance tient dans l'écran du téléphone [`f6ee8746`](https://github.com/Eoxia/reedcrm/commit/f6ee8746)
* [#1378] [Appels] fix: les notifications d'appel n'interrogent le serveur qu'une fois par page [`c43bebe8`](https://github.com/Eoxia/reedcrm/commit/c43bebe8)
* [#1376] [PWA] fix: contacts liés filtrés sur la source du type de contact [`e0c95f7a`](https://github.com/Eoxia/reedcrm/commit/e0c95f7a)
* [#647] [Config] feat: réglage « Ne pas suivre le temps des événements » [`ddf01115`](https://github.com/Eoxia/reedcrm/commit/ddf01115)
* [#489] [Module] feat: groupes Commercial et Direction commerciale créés à l'activation [`63fba94b`](https://github.com/Eoxia/reedcrm/commit/63fba94b)
* [#631] [PWA] fix: barre de mise en forme courte dans l'éditeur de l'App sur petit écran [`151258f8`](https://github.com/Eoxia/reedcrm/commit/151258f8)
* [#438] [Project] feat: liste des opportunités, coordonnées en carte de visite avec Email / Appel / SMS, colonnes Carte et Description [`4ba77eac`](https://github.com/Eoxia/reedcrm/commit/4ba77eac)
* [#630] [QuickCreation] fix: plus de page blanche dans l'App quand l'enregistrement d'une opportunité échoue côté serveur [`46f5d5b8`](https://github.com/Eoxia/reedcrm/commit/46f5d5b8)
* [#628] [PWA] fix: modifier un événement depuis l'opportunité ramène à l'App, sans page « Confirmer le nouvel envoi » [`0daafe0f`](https://github.com/Eoxia/reedcrm/commit/0daafe0f)
* [#1352] [Propal] feat: origine partagée entre la proposition, son opportunité et son tiers [`ac8c5e7c`](https://github.com/Eoxia/reedcrm/commit/ac8c5e7c)
* [#1353] [QuickCreation] feat: proposer l'adresse de la position détectée au tiers créé [`04882bf2`](https://github.com/Eoxia/reedcrm/commit/04882bf2)
* [#1265] [CallList] fix: « Vue mobile » en bouton, bien visible dans le bandeau de la liste d'appel [`5f4cfa80`](https://github.com/Eoxia/reedcrm/commit/5f4cfa80)
* [#1197] [PWA] feat: barre de chaîne, toutes les pièces d'une étape au clic [`512dddd1`](https://github.com/Eoxia/reedcrm/commit/512dddd1)
* [#1287] [Ticket] rework: clôture depuis le statut de la liste des tickets, comme pour les événements [`a581a360`](https://github.com/Eoxia/reedcrm/commit/a581a360)
* [#122] [Saturne] rework: remove object.lib includes already loaded by reedcrm main [`fa43f3d9`](https://github.com/Eoxia/reedcrm/commit/fa43f3d9)
* [#1287] [Ticket] feat: clôture rapide des tickets depuis les listes, sans quitter la page [`28f13b7b`](https://github.com/Eoxia/reedcrm/commit/28f13b7b)
* [#352] [Invoice] feat: colonne « Dernier événement » dans la liste des factures clients, filtrable par type [`e03e0a8e`](https://github.com/Eoxia/reedcrm/commit/e03e0a8e)
* [#1360] [EventPro] fix: onglet « Fiche pro » des tiers et des projets réservé aux droits EventPro [`a34d8f0b`](https://github.com/Eoxia/reedcrm/commit/a34d8f0b)
* [#1357] [Cron] fix: scheduled jobs declared with their translation keys [`c6f601e0`](https://github.com/Eoxia/reedcrm/commit/c6f601e0)
* [#1358] [Expedition] fix: liste refusée d'entrée quand le module Expéditions est désactivé [`86d7285d`](https://github.com/Eoxia/reedcrm/commit/86d7285d)
* [#1355] [Rights] fix: listes de l'App refusées avant l'en-tête, liste d'adresses vide initialisée [`a5393d4b`](https://github.com/Eoxia/reedcrm/commit/a5393d4b)
* [#1355] [Rights] fix: droits lus par hasRight(), sans warning pour un utilisateur qui ne les a pas [`44b12016`](https://github.com/Eoxia/reedcrm/commit/44b12016)
* [#572] [EventPro] fix: les « + » du widget de relance et des bulles de la carte demandent les droits EventPro [`d43d19f8`](https://github.com/Eoxia/reedcrm/commit/d43d19f8)
* [#1349] [Geolocation] fix: une adresse à l'ouest de Greenwich est géolocalisée [`8029c462`](https://github.com/Eoxia/reedcrm/commit/8029c462)
* [#1264] [Project] remove: commercial follow-up task created by the quick creation [`111bccfa`](https://github.com/Eoxia/reedcrm/commit/111bccfa)
* [#1264] [QuickCreation] feat: third party address, contact same as the third party or new, project details from its contact [`377f3ce7`](https://github.com/Eoxia/reedcrm/commit/377f3ce7)
* [#1345] [Newsletter] fix: fields typed as in CommonObject, string defaults, as PHPStan requires [`5fe2fc9b`](https://github.com/Eoxia/reedcrm/commit/5fe2fc9b)
* [#1345] [Newsletter] feat: newsletters and mail reminders sent to contacts chosen by tags, next month's edition in one click [`104d8b13`](https://github.com/Eoxia/reedcrm/commit/104d8b13)
* [#1344] [Assets] fix: version the time spent block script through saturne_asset_full_url() [`78a4fe51`](https://github.com/Eoxia/reedcrm/commit/78a4fe51)
* [#1344] [Assets] rework: replace reedcrm_asset_full_url() with saturne_asset_full_url() [`ebba0263`](https://github.com/Eoxia/reedcrm/commit/ebba0263)
* [#1342] [EventPro] feat: tick the events to do of the object under the past event form, closed with it [`031ad8ec`](https://github.com/Eoxia/reedcrm/commit/031ad8ec)
* [#1340] [CallList] fix: PHPDoc and types read by PHPStan [`c592ec2a`](https://github.com/Eoxia/reedcrm/commit/c592ec2a)
* [#1340] [CallList] feat: copy or move call list lines to another call list, from the card (mass actions) and from the App [`45ae883f`](https://github.com/Eoxia/reedcrm/commit/45ae883f)
* [#1338] [EventPro] fix: type chips of the complete event form on a line of their own without the modern theme too [`7fe290eb`](https://github.com/Eoxia/reedcrm/commit/7fe290eb)
* [#1338] [EventPro] fix: type chips keep their own style outside the modern theme, left out of the generic label boxes [`2470cb36`](https://github.com/Eoxia/reedcrm/commit/2470cb36)
* [#1336] [TicketTech] fix: legend says that To do lists the tickets assigned to the technician [`10a67bb9`](https://github.com/Eoxia/reedcrm/commit/10a67bb9)
* [#1336] [TicketTech] fix: close and abandon dialog sized to its content, the question was cut [`21333904`](https://github.com/Eoxia/reedcrm/commit/21333904)
