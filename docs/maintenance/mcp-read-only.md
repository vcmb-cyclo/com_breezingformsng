# BFNG MCP

Le point d’accès API `POST /api/index.php/v1/breezingformsng/mcp` expose les
outils de lecture `bfng_list_forms`, `bfng_get_form`, `bfng_check_form` et
`bfng_audit_database`, et des outils d’écriture pour créer et configurer des
formulaires, gérer leurs champs, les mettre à la corbeille et les restaurer.
Il agit avec les droits du compte Joomla dont le jeton API est fourni. Il ne
lit pas les soumissions.

## Activation et accès

1. Activer l’option « Activer le MCP » de BFNG (Options, onglet « Assistants IA
   (MCP) »). Elle est désactivée par défaut : tant qu’elle l’est, le point
   d’accès n’existe pas. Le plugin de services web BreezingForms NG est activé à
   l’installation et le plugin Joomla de jeton API l’est par défaut ; s’ils ont
   été désactivés, l’état affiché sur la page Configuration de BFNG l’indique.
2. Utiliser un compte Joomla autorisé à se connecter à l’API et à gérer BFNG.
   La lecture du code nécessite en plus le droit BFNG correspondant.
3. Utiliser HTTPS et transmettre le jeton dans `Authorization: Bearer …`.
   Ne pas inclure le jeton dans une URL, un formulaire ou un journal.
4. Configurer le serveur web pour accepter uniquement les noms d’hôte prévus et
   ne faire confiance aux en-têtes de proxy qu’aux proxys maîtrisés. Configurer
   l’URL publique Joomla si nécessaire. La comparaison de `Origin` avec l’URL
   publique ne remplace pas cette validation du serveur web.

Le serveur utilise le jeton API Joomla : la prise en charge de la découverte et
du parcours OAuth MCP n’est pas implémentée. La compatibilité avec un client
précis, notamment une application ChatGPT ou Claude, doit être vérifiée avant
de la promettre. Un client doit pouvoir envoyer le jeton Joomla avec ses requêtes.

## Outils

Tous demandent le droit de gérer BFNG. La lecture du code des formulaires
demande en plus le droit de code. La création exige `core.create` et la
modification des métadonnées ou des champs exige `core.edit`. La corbeille
exige `core.delete` et `core.edit.state`; la restauration exige
`core.edit.state`. Un droit absent masque l’outil et bloque aussi son exécution.

- `bfng_list_forms` : liste paginée des formulaires (recherche, état,
  `limit`, `offset`).
- `bfng_get_form` : un formulaire par ID ou par nom, avec sa version, ses
  réglages et ses éléments. Pour QuickMode, chaque élément inclut aussi les réglages sûrs comme
  l’aide, les dimensions, la valeur initiale, la longueur maximale, le mode
  lecture seule et l’état obligatoire (`null` si une validation personnalisée
  empêche de le déterminer). Les pages donnent leur introduction en texte brut ;
  les introductions contenant du balisage ou une syntaxe de module sont signalées
  sans que leur contenu soit renvoyé. `include_code` ajoute les scripts et
  pièces, et demande le droit de code.
- `bfng_check_form` : contrôle d’un formulaire par ID ou par nom, sans rien
  modifier.
  - Erreurs : un champ de saisie sans nom, des noms en double, un script de
    bibliothèque d’initialisation, d’action ou de validation qui n’existe plus,
    est dépublié ou n’est pas du bon type. Les boutons radio d’un même groupe
    d’un formulaire classique partagent un nom volontairement et ne sont pas des
    doublons ; un autre élément qui porte ce nom en est un.
  - Avertissements : un champ de saisie sans libellé, un élément placé sur une
    page que le formulaire n’a pas, un script personnalisé dont le code est vide.
  - Propositions : une validation de la bibliothèque (e-mail, URL, date, nombre
    entier, montant) pour un champ texte qui n’en a aucune, d’après son nom ou
    son libellé. Ce sont des propositions à confirmer dans l’éditeur : rien
    n’est appliqué.
  - Le code des scripts n’est jamais lu, seulement le fait qu’un script
    personnalisé soit vide. Au plus 200 problèmes sont renvoyés ; `summary`
    garde les totaux.
- `bfng_audit_database` : le rapport de l’audit de l’écran À propos, sans
  argument et sans réparation (elles restent sur cet écran). Le rapport ne
  donne que des identifiants et des codes : les valeurs des paramètres d’un lien
  de menu sont masquées (sauf `option`, `view`, `layout`, `task` et `Itemid`),
  les chemins sont relatifs au site, le détail d’un échec de l’audit est omis et
  les jetons de réparation ne sont jamais renvoyés. Chaque liste, y compris
  celles qui sont dans les éléments d’une autre, est limitée à 50 éléments :
  `truncated` nomme les listes coupées par leur chemin (par exemple
  `duplicate_forms[].drop`), une liste imbriquée coupée reçoit un champ
  `<nom>_total`, et `summary` garde les totaux. Les noms de formulaires, de
  tables et d’extensions restent dans le rapport.
- `bfng_create_form` : crée un formulaire dépublié avec le nom interne, le
  titre, une description facultative, une introduction en texte brut pour la
  première page et jusqu’à 30 champs texte, zone de texte, nombre, liste simple
  ou multiple, radio, groupe de cases à cocher ou case à cocher.
  Les noms de champ sont uniques et les libellés, espaces réservés et choix
  sont du texte brut. Les choix peuvent définir les valeurs initiales, une case
  peut être précochée et une liste peut accepter plusieurs réponses. Les champs
  texte, zone de texte, nombre, liste et radio peuvent être obligatoires, avec un message
  facultatif (voir « Champs obligatoires »). Les champs texte, zone de texte et
  nombre peuvent être en lecture seule, avec une indication d’aide, une valeur initiale, une longueur
  maximale et des dimensions de présentation. Les dimensions acceptent seulement
  des valeurs CSS simples en px, %, em, rem, ch, vw ou vh, ou `auto`.
  Seule la validation standard « valeur non vide » est disponible. Les scripts
  personnalisés, autres validations, intégrations, téléversements et paiements
  ne sont pas configurables.
- `bfng_update_form` : modifie par ID un ou plusieurs champs parmi le nom, le
  titre et la description, ou règle la largeur en pixels ou en pourcentage,
  la hauteur fixe ou automatique, l’ajustement automatique, la publication et
  les notifications administrateur. Il est possible d’activer ou désactiver
  l’envoi et de définir un destinataire unique ; une adresse valide est requise
  pour activer l’envoi. Cette adresse n’est pas renvoyée par MCP. Publier ou
  dépublier exige aussi le droit Joomla `core.edit.state`. Les champs, les
  scripts, les modèles de courriel et les intégrations restent inchangés. Les
  formulaires supprimés ne peuvent pas être modifiés. Le verrouillage et
  l’historique Joomla sont appliqués comme lors d’une sauvegarde dans
  l’administration.
- `bfng_manage_form_fields` : ajoute, modifie, supprime ou réordonne des champs
  texte, zone de texte, nombre, liste, radio, groupe de cases à cocher et cases à cocher sur
  les formulaires QuickMode compatibles. La modification peut changer entre
  texte et zone de texte, régler le libellé, l’espace réservé, le caractère
  obligatoire ou en lecture seule, l’indication d’aide, les dimensions, la valeur
  initiale et la longueur maximale des champs texte et zone de texte, la valeur
  d’une case, la sélection
  multiple d’une liste et ses choix. Le renommage est refusé si des soumissions,
  scripts, validations,
  modèles de courriel ou intégrations peuvent référencer le nom du champ. Les
  nouveaux champs peuvent être placés sur une page QuickMode existante ;
  `add_pages` ajoute jusqu’à 10 pages vierges,
  que les nouveaux champs peuvent cibler au même appel. `update_pages` définit
  ou efface une introduction de page en texte brut, sans balisage ni syntaxe de
  module. `remove_pages` retire
  les pages vides uniquement, et seulement sans soumission. Les champs existants
  peuvent être déplacés entre les pages déjà présentes. Les choix, le mode
  multiple et les valeurs de case ne peuvent pas
  être modifiés après une soumission ;
  la suppression est également refusée dès qu’il existe une soumission. Les
  formulaires avec d’autres types de champs ou des structures imbriquées sont
  refusés. Les
  scripts personnalisés et réglages existants sont préservés et ne peuvent pas
  être modifiés avec cet outil. L’outil ne gère que la validation standard de
  champ obligatoire pour les champs texte, zone de texte, nombre, liste et radio.
  `expected_version` (la version lue par `bfng_get_form`) fait refuser la
  modification si le formulaire a une autre version. L’opération est
  verrouillée, versionnée et synchronisée avec
  les vues ContentBuilder NG associées.
  Les champs texte peuvent aussi activer les widgets courriel, URL, téléphone,
  date/heure, pays ou adresse, avec leurs réglages QuickMode sûrs par défaut ;
  les réglages spécifiques à ces widgets restent dans l’éditeur QuickMode.
  Les widgets de consentement, anti-robots et de note ne peuvent être ni
  remplacés ni retirés par MCP.
  `visibility_rules` remplace les règles de visibilité compatibles entre les
  champs : une règle affiche ou masque un champ lorsque la valeur d’un autre
  champ est égale ou différente d’un texte simple. Les règles existantes dont
  la structure ne peut pas être préservée sont refusées, sans modification du
  formulaire.
### Champs numériques

`min`, `max`, `step` et la valeur initiale sont des nombres décimaux donnés en
texte. Sont refusés : un pas nul ou négatif, un minimum supérieur au maximum et
une valeur initiale hors bornes. Un champ déjà mal réglé dans l’éditeur reste
modifiable tant que ces réglages ne sont pas touchés ; ceux d’un champ à widget
(note), caractère obligatoire compris, se règlent dans l’éditeur. Les bornes ne
sont pas contrôlées par le serveur à l’envoi.

### Ordre des champs et des pages

- `field_order` donne, pour une ou plusieurs pages, tous leurs champs une seule
  fois dans le nouvel ordre ; `page_order` donne tous les numéros de page une
  seule fois. Un ordre incomplet ou avec doublon est refusé.
- Un réordonnancement se fait dans un appel à part et exige `expected_version`.
  Il est permis quand le formulaire a des soumissions : les valeurs
  enregistrées ne changent pas.
- Il est refusé si un champ testé par une règle de visibilité passait sous le
  champ qu’elle affiche ou masque, ou si les règles ne sont pas lisibles par
  MCP.
- Un ordre des pages est aussi refusé s’il déplace la page de remerciement, ou
  si le formulaire a des scripts ou pièces de formulaire, ou du code propre à un
  champ, qui peuvent désigner des numéros de page.

### Champs obligatoires

- Un groupe radio obligatoire a au moins deux choix.
- La première option d’une liste simple peut avoir une valeur vide (entrée
  « Choisir ») : la laisser sélectionnée ne compte pas comme une réponse.
- Une liste, un groupe radio ou un champ numérique rendu obligatoire par MCP
  est contrôlé par le navigateur et par le serveur ; zéro est une réponse. Les champs obligatoires réglés auparavant
  restent contrôlés par le navigateur seul.
- Le serveur n’exige pas un champ que les règles de visibilité ont pu masquer
  (seule une règle qui l’affiche et correspond aux réponses prouve qu’il était
  visible), un champ placé dans une section, ni les champs d’un envoi passant
  par ContentBuilder NG.

- `bfng_trash_form` et `bfng_restore_form` : déplacent un formulaire dans la
  corbeille Joomla, puis le restaurent à l’état dépublié. Le déplacement à la
  corbeille conserve le formulaire et ses soumissions ; aucune suppression
  définitive n’est exposée par MCP.

## Comportement

- `initialize`, `ping`, `tools/list` et `tools/call` sont disponibles ; les
  réponses sont en JSON. Les notifications ne reçoivent pas de corps de réponse.
- Les versions MCP 2025-03-26, 2025-06-18 et 2025-11-25 sont reconnues. Les
  lots JSON-RPC sont limités à 32 messages et réservés à 2025-03-26 ; en
  l’absence d’en-tête de version, cette version est utilisée pour le transport.
- `bfng_list_forms` est paginé. `bfng_get_form` accepte un ID ou un nom ; si
  plusieurs formulaires portent ce nom, utiliser leur ID.
- Les colonnes connues de secrets et les adresses de notification ne sont pas
  renvoyées, mais le contenu des champs et le code éventuellement demandé
  peuvent contenir des données sensibles. Vérifier le fournisseur et les
  données partagées avant d’utiliser un assistant externe.
- Les champs des éléments (`data1` à `data3`) peuvent contenir des blocs
  `<?php … ?>`, que le moteur exécute à l’affichage du formulaire : ils sont
  renvoyés tels quels à tout compte autorisé à gérer BFNG, comme l’éditeur
  QuickMode de l’interface les lui montre. Seuls les scripts et pièces des
  formulaires demandent le droit de code.
- Les textes du site sont des données non fiables ; les outils et leurs
  résultats ne confèrent aucune autorisation supplémentaire au client. Les
  les outils d’écriture modifient l’état du site : vérifier les valeurs et
  l’ID avant l’appel. La publication et les fonctions avancées restent à
  confirmer dans l’administration.
