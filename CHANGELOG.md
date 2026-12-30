## [4.0.4] - 2026-12-30

### Ajouté
- **Authentification à deux facteurs native (2FA TOTP RFC 6238 + codes de secours)** :
  - **Base de données (`mc_admin_employee`, `install.sql`)** : Ajout des colonnes `totp_enabled` (`tinyint(1)`), `totp_secret` (`varchar(255)`, chiffré au repos via `CryptTool` AES-256-CBC), `totp_recovery_codes` (`text`, tableau JSON de hash bcrypt) et `totp_last_step` (`int UNSIGNED`, protection anti-rejeu).
  - **Librairie interne (`Magepattern\Component\Security\TotpTool`, `Session::remove`)** : Création d'une classe agnostique en PHP natif sans dépendance externe gérant la génération de secrets Base32, l'URI standard `otpauth://` (paramètre `$issuer` vide par défaut pour réutilisation hors Magix CMS), le calcul et la vérification TOTP (fenêtre ±1 tranche de 30 s, comparaison en temps constant `hash_equals()` et blocage anti-rejeu) ainsi que les codes de secours `XXXX-XXXX` à usage unique ; ajout de `Session::remove()` pour purger les clés temporaires de session.
  - **Flux de connexion en 2 étapes (`LoginDb`, `LoginController`, `login/login.tpl`)** : Ajout de `getAdminCredentialsById()`, `updateTotpLastStep()` et `updateTotpRecoveryCodes()` dans `LoginDb`. Validation de l'étape 1 sans poser `id_admin` ni `keyuniqid_admin` en session tant que la 2FA n'est pas validée, redirection Post/Redirect/Get vers l'écran dédié (`totp_step`, TTL de 5 minutes, action `cancelTotp`), acceptation des codes TOTP à 6 chiffres ou des codes de secours à usage unique, et application de la protection anti brute-force (`failed_attempts`, `locked_until` et temporisation) sur l'étape 2.
  - **Gestion sur le profil administrateur (`EmployeeDb`, `EmployeeController`, `employee/edit.tpl`)** : Affichage de la colonne `totp_enabled` (`2FA`) dans le listing, compteur de codes de secours restants sur la fiche, ajout des actions AJAX protégées par CSRF `setupTotp()`, `confirmTotp()`, `disableTotp()` et `regenerateRecoveryCodes()` (activation réservée au titulaire avec confirmation du mot de passe actuel ; réinitialisation d'urgence par un Super-Admin révoquant la session du compte cible via rotation de `keyuniqid_admin`), et ajout de la carte `#totp-security-card` hors du formulaire principal avec affichage unique des 8 codes de secours (copie et téléchargement `.txt`).
  - **Générateur QR Code SVG local et UI (`MagixQrCode.js`, `MagixTotpManager.js`)** : Implémentation Vanilla JS autonome de la norme ISO/IEC 18004 (correction d'erreur niveau M, versions 1 à 12, jusqu'à 287 octets UTF-8) rendant le QR code en SVG côté navigateur sans aucune API externe ni dépendance, accompagnée de `MagixTotpManager.js` (et versions `.min.js`).
- **Interface de connexion (`login/login.tpl`)** : Ajout du bouton d'affichage/masquage du mot de passe (`#toggle_passwd_admin` relié à `MagixPasswordUtility.min.js`) et des attributs `autocomplete` standards (`username`, `current-password`, `one-time-code`).

### Corrigé
- **Récupération de mot de passe administrateur (`mc_admin_employee`, `LoginDb`, `LoginController`, `login/login.tpl`)** :
  - Élargissement de la colonne `change_passwd` de `varchar(32)` à `varchar(255)` afin de stocker le hash `password_hash()` du mot de passe temporaire.
  - Remplacement du jeton hexadécimal de 8 caractères par `PasswordTool::generateRandom(16)` haché dans `change_passwd` avec horodatage dans `last_change_admin` (validité de 30 minutes) et échappement HTML (`htmlspecialchars()`) dans le corps de l'e-mail.
  - Prise en charge de `change_passwd` dans `LoginDb::getAdminCredentials()` et `LoginController::processLogin()` : promotion sécurisée en `passwd_admin` à la première connexion avec rotation de `keyuniqid_admin` et redirection directe vers la fiche profil (`Employee&action=edit`) pour définir un nouveau mot de passe, ou effacement automatique (`clearRecoveryPassword()`) lors d'une connexion réussie avec le mot de passe habituel.
  - Ajout de l'attribut `action`, du champ caché CSRF `hashtoken_forgot` et de l'affichage des messages de succès (`$success`) dans `login/login.tpl`.
- **Qualité PHP (`LoginController`, `EmployeeController`)** : Lecture brute de `$_POST['passwd_admin']` dans `LoginController::processLogin()` (sans `FormTool::simpleClean()` pour préserver les caractères spéciaux), typage `: never` sur `completeLogin()` et `logout()` supprimant les `return;` inatteignables, suppression de la balise fermante `?>` dans `LoginController.php`, et remplacement de `$_REQUEST['edit']` par `$_GET['edit']` dans `EmployeeController::edit()`.

### Sécurité
- **Permissions et protection des comptes (`BaseController`, `EmployeeController`)** :
  - Exception ciblée dans `BaseController::checkPermissions()` autorisant un administrateur connecté à éditer sa propre fiche et gérer sa propre 2FA (`edit`, `setupTotp`, `confirmTotp`, `disableTotp`, `regenerateRecoveryCodes`) même sans accès complet au module `Employee`.
  - Verrouillage de l'auto-modification de rôle (`id_role`) pour les administrateurs non Super-Admin dans `EmployeeController::processEdit()`, protection du super-administrateur principal (ID 1) contre toute réinitialisation 2FA par un tiers dans `disableTotp()`, ajout de la garde `$action !== 'run'` dans `run()`, validation CSRF (`hashtoken`) et blocage de l'auto-suppression dans `delete()`.

## [4.0.4] - 2026-12-29

### Ajouté
- **Hook natif `displayProductPrivateVideos` (`mc_hook`, `install.sql`)** : Ajout du 13e hook natif (`id_hook = 13`, position `13`, *« Vidéos privées (Produit) »*) destiné aux contenus vidéo privés débloqués après achat (ex. `Magixcartpay`), permettant de piloter leur activation et leur ordre depuis le gestionnaire de Layout, avec requête de migration idempotente `INSERT IGNORE` pour les sites existants.
- **Création et suppression de hooks personnalisés (`LayoutController`, `LayoutDb`, `layout/index.tpl`)** :
  - Déclaration de la constante `CORE_HOOKS` verrouillant les 13 hooks natifs du cœur (incluant `displayProductPrivateVideos`) et transmission du drapeau `is_core` dans `LayoutController::index()`.
  - Ajout des méthodes `getHookById()`, `hookExists()`, `addHook()`, `countItemsByHook()` et `deleteHook()` dans `App\Backend\Db\LayoutDb`.
  - Ajout des actions protégées par CSRF `addHook()` (validation stricte `/^[a-zA-Z][a-zA-Z0-9_]{2,63}$/`, vérification d'unicité, purge `CacheManager::clearFrontend('layout')` et rechargement) et `deleteHook()` (refus sur les hooks natifs et tant que des widgets restent greffés).
  - Mise à jour de `layout/index.tpl` : bouton **Créer un hook**, modales `#modalAddHook` et `#modalDeleteHook` (avec écouteur `show.bs.modal`), badge `custom`, affichage de la balise Smarty `{hook name="..."}` prête à copier dans l'en-tête de chaque zone et bouton de suppression réservé aux hooks personnalisés vides.

### Modifié
- **Généralisation de l'upload XHR et de la barre de progression (`MagixForms.js` / `MagixForms.min.js`)** :
  - Support des formulaires hybrides ajout/édition : lorsque le champ `<input type="file">` est désactivé (`disabled`), la sélection de fichier n'est plus exigée et la barre de progression ainsi que `form.reset()` sont contournés afin d'éviter un flash visuel en mode édition.
  - Lecture dynamique de l'attribut `action` au moment du `submit` (bascule `upload` / `update`), libellés et limite de poids configurables via `data-max-size`, `data-upload-label` et `data-processing-label` (rétrocompatible avec les galeries d'images natives).
  - Validation du poids étendue à tous les fichiers sur les champs `multiple` (`hasOversizedFile()`), condition de succès JSON élargie (`success === true`, `1`, `status === true`, `'success'`), notification via `data.notify || data.message`, repli `alert()` si `MagixToast` est absent et émission de l'événement DOM `magix:uploadSuccess` (`bubbles: true`) pour les plugins tout en conservant `refreshImagesBlock()`.
  - Annulation du timer de masquage (`hideProgressTimer`) entre deux envois successifs, réinitialisation propre des classes Bootstrap (`text-primary`, `text-danger`, `text-success`) et barre d'erreur rouge unie (`progress-bar bg-danger`).

### Corrigé
- **Nettoyage du Layout et du cache à l'installation/désinstallation des plugins (`App\Backend\Db\PluginDb`, `PluginController`)** :
  - Correction du nom de table dans `PluginDb::removePluginFromFrontendLayout()` (`mc_hook_item` au lieu de `mc_layout_item`), évitant la persistance d'entrées orphelines après désinstallation.
  - Ajout de l'import `CacheManager`, vérification anti-doublon avant la greffe automatique de `default_hooks` dans `PluginController::install()`, et purge automatique de `CacheManager::clearFrontend('layout')` à l'installation et à la désinstallation (ainsi que `CacheManager::clearFrontend(strtolower($pluginName))` à la désinstallation).
- **Affichage de la cible des addons (`plugin/index.tpl`)** : Remplacement de l'ancienne lecture de `$plugin.plugin_targets` par `$plugin.addon_target` déjà fourni par `PluginController::index()`.

### Sécurité
- **Durcissement de l'upload vidéo temporaire (`App\Component\File\VideoUploadTool`)** : Génération par défaut d'un suffixe aléatoire unique (`bin2hex(random_bytes(8))`, désactivable via `unique => false`) empêchant les collisions et chemins prédictibles, et création automatique d'un fichier `.htaccess` (`Require all denied` / `Deny from all` via `protectDirectory()`, activé par défaut via `protect_dir => true`) bloquant tout accès HTTP direct aux vidéos privées en transit ou orphelines.
- **Échappement des messages d'erreur d'upload (`MagixForms.js`)** : Injection du texte d'erreur via `document.createTextNode()` dans `_handleUploadError()` pour éviter toute injection HTML/XSS dans le DOM.

## [4.0.4] - 2026-12-22

### Corrigé
- **Routage des URLs avec paramètres de tracking et fallback 404 (`.htaccess`, `index.php`)** :
  - Ancrage strict de toutes les conditions `RewriteCond %{QUERY_STRING}` de la réécriture en cascade avec `(^|&)<param>=` (`lang`, `page`, `tag`, `id`, `year`, `action`, `hash`), empêchant les paramètres marketing se terminant par `id=` (`?fbclid=`, `?gclid=`, `?srsltid=`, `?msclkid=`, etc.) de bloquer l'extraction des identifiants et de renvoyer vers la page d'accueil.
  - Ajout d'une règle de repli 404 (`controller=error`) en fin de `.htaccess` pour les URLs inconnues contenant des tirets ou segments non reconnus (tout en préservant `?lang=` et en excluant les ressources statiques).
  - Prise en charge de `$_GET['http_error']` dans `index.php` afin de router les `ErrorDocument` Apache vers `ErrorController` au lieu de `HomeController`, et ajout d'un `exit;` après la redirection vers `/install/`.
- **Galeries d'images Catalogue et À propos (`CategoryController`, `ProductController`, `AboutController`, `MagixGallery.js`)** :
  - Ajout des actions manquantes `processSetDefaultImage()` et `processOrderImages()` dans `App\Backend\Controller\CategoryController`, corrigeant l'erreur JSON (`Unexpected token '<'`) provoquée par le repli sur le rendu HTML du listing.
  - Correction de la suppression physique des images dans `CategoryController::processDeleteImage()` et `ProductController::processDeleteImage()` : résolution du dossier cible en priorité depuis l'identifiant retourné par la base (`$imgData['id_cat']` / `$imgData['id_product']` avec repli sur `$_POST`) pour supprimer effectivement les fichiers sans créer de dossier `0/`, et alignement des tailles sur `fetchImageSizes('catalog', 'category')` et `fetchImageSizes('catalog', 'product')` (avec repli rétrocompatible) afin de supprimer également les variantes préfixées et `.webp`.
  - Même fiabilisation de `processDeleteImage()` et sécurisation de `processSetDefaultImage()` (`ob_clean()` et validation stricte `> 0`) dans `App\Backend\Controller\AboutController`, avec ajout de la garde `$action !== 'run'` dans `run()`.
  - Ajout de la gestion d'erreurs (`.catch()` et notification `MagixToast.error`) dans `MagixGallery.js` (`handleSetDefault()`).

## [4.0.4] - 2026-12-21

### Ajouté
- **Menu principal — Lien natif Agenda (`mc_menu`, `install.sql`, `MenuController`, `MenuDb`, `UrlTool`, `appearance/menu/index.tpl`)** :
  - **Base de données** : Ajout de la valeur `'calendar'` dans l'`ENUM` `mc_menu.type_link`.
  - **Administration** : Ajout de l'option `Agenda (Root)` dans le formulaire d'ajout (affichée uniquement lorsque `calendar_enabled` est actif), validation par liste blanche dans `MenuController::add()`, forçage en mode `'simple'` pour les racines (`home`, `news`, `calendar`, `external`) et libellés par défaut directs dans `Backend\Db\MenuDb::getTargetName()` (`Accueil`, `Catalogue`, `Actualités`, `Agenda`).
  - **Routage & Frontend** : Ajout de la route `'calendar'` (`/{iso}/calendar/`) dans `UrlTool::buildUrl()` et prise en charge dans `Frontend\Db\MenuDb::getFrontendTree()` avec masquage automatique du lien si `calendar_enabled` est désactivé dans `mc_setting` (requête exécutée uniquement lorsqu'un lien `calendar` existe dans le menu).

### Modifié
- **Tri de l'Agenda et cache SQL (`App\Frontend\Db\NewsDb`)** : En mode `is_event === true`, classement des évènements à venir ou en cours du plus proche au plus éloigné (`CASE WHEN COALESCE(n.date_event_end, n.date_event_start) >= CURDATE() ...`), suivi des évènements passés du plus récent au plus ancien pour conserver un bloc rempli en l'absence d'évènements futurs. Ajout du paramètre optionnel `upcoming_only`, ajout de `event_day` (`Y-m-d`) dans la clé de cache SQL `news_list` pour basculer au changement de jour et gardes `is_array()` sur `extendNewsList`.

### Corrigé
- **Widget `MagixLastNews` (`Plugins\MagixLastNews\src\FrontendController`)** : Lecture prioritaire de `instance_slug` fourni par `HookManager::execFront()` pour distinguer fiablement le mode `calendar` du mode `news` (avec repli sur `getWidgetOrder()`), transmission de `$skinFolder` à `NewsPresenter::format()`, et inclusion de `$idLang` (ainsi que de la date du jour en mode agenda) dans le `$cacheId` Smarty.
- **Requêtes préparées dans `App\Backend\Db\MenuDb::getTargetName()`** : Remplacement des concaténations SQL par des paramètres liés PDO (`:id`, `:lang`) pour `pages`, `about_page` et `category`.

### Sécurité
- **Validation CSRF sur la gestion du menu (`App\Backend\Controller\MenuController`, `MenuManager.js` / `MenuManager.min.js`)** : Garde `$action !== 'run'` dans `MenuController::run()`, contrôle du jeton `hashtoken` sur `update()`, `delete()` et `reorder()`, validation de `mode_link` par liste blanche dans `update()`, et ajout de `getCsrfToken()` dans `MenuManager.js` pour transmettre `hashtoken` sur les suppressions et réordonnancements (avec notification toast d'erreur en cas de refus).

## [4.0.4] - 2026-12-18

### Ajouté
- **Surcharge des listings d'administration (`App\Backend\Model\AdminListExtender`, `ProductController`, `ProductDb`)** : Création d'un modèle générique permettant aux plugins d'étendre les listings principaux via le filtre `extendAdmin{Entité}List` (ajout, modification, masquage et réordonnancement global ou relatif non destructif des colonnes secondaires par priorité avec verrouillage de la colonne ID, injection SQL compatible `QueryHelper`, filtres de recherche, tri SQL préservé par défaut sauf `override_order` explicite et formatage de lignes), déployé sur le listing des produits.
- **Hooks génériques Catalogue & Produits Frontend (`ProductDb`, `ProductPresenter`, `skin/default`)** : Ajout du filtre `extendProductSchema` après fusion des champs étendus dans `ProductPresenter` pour enrichir dynamiquement le JSON-LD `Product` (ex. `brand` avec repli sur le nom de la société), prise en charge du contexte de listing (`list`, `paginated`, `ids`, `related`) avec `allow_front_filters` et callbacks PDO préparés `apply` sur `extendProductList` (sans affecter les produits associés ni les sélections par IDs), et ajout des hooks Smarty `displayProductCardMeta` (`product-grid.tpl`), `displayCatalogFilters` (`catalog/index.tpl`, `catalog/category.tpl`) et `displayProductMeta` (`catalog/product.tpl`).

### Corrigé
- **Filtrage catalogue sans pagination (`App\Frontend\Controller\CategoryController`)** : Activation explicite de `allow_front_filters` lorsque `product_per_page` vaut `0` afin d'appliquer les filtres plugins même quand la pagination est désactivée.
- **Sécurisation des retours de hooks (`App\Frontend\Db\ProductDb`, `ProductPresenter`)** : Ajout de contrôles `is_array()` sur les filtres `extendProductData`, `extendProductList` et `extendProductSchema` pour éviter tout plantage en cas d'absence de plugin ou de retour incomplet.
- **URLs canoniques et `hreflang` des fiches produits (`App\Frontend\Controller\ProductController`)** : Priorisation des alias `default_id_cat` et `default_url_cat` retournés par `ProductDb::getProductPage()` lors du calcul de l'URL officielle et des liens multilingues `hreflang`.
- **Initialisation des plugins et mode dev (`App\Backend\Controller\BaseController`)** : Ajout d'une garde anti-double exécution dans `initPlugins()` et correction de la comparaison du mode `dev` en PHP 8+.

## [4.0.4] - 2026-12-10

### Ajouté
- **Réseau social TikTok (`mc_company_info`, `CompanyController`, `CompanyDb`, `SeoHelper`)** : Ajout du champ TikTok dans la configuration entreprise (`company/index.tpl` avec validation par liste blanche et insertion automatique si la clé manque en base), intégration dans la propriété `sameAs` du graphe JSON-LD global (`SeoHelper`) et affichage dans le widget social du pied de page (`_footer.scss`).
- **Catalogue — Nom complet / long des produits (`product/add.tpl`, `product/edit.tpl`, `ProductPresenter`, `catalog/product.tpl`)** : Ajout du champ `longname_p` (`varchar(125)`) dans les formulaires d'ajout et d'édition produit, exposition de la clé standard `$product.longname` dans `ProductPresenter::format()` et affichage dans le `<h1>` de la fiche produit avec repli sur `$product.name`.
- **Vignettes produits — Badge de disponibilité et réglage admin (`mc_setting`, `SettingController`, `SettingDb`, `setting/index.tpl`, `product-grid.tpl`, SCSS)** : Ajout du paramètre `show_product_availability` (avec upsert automatique si la clé manque en base) et de son interrupteur dans l'onglet Général → Catalogue de l'administration, raccordement dans `product-grid.tpl` (avec priorité au paramètre d'inclusion `showAvailability`), purge des caches catalogue/catégorie/produit à l'enregistrement et affichage d'un badge dédié (`.availability-badge` en bas à gauche sur `.product-card` et `.product-card-large`) pour `InStock`, `OutOfStock` et `PreOrder`.

### Modifié
- **Centralisation du JSON-LD global (`SeoHelper`, `BaseController`, `HomeController`, `layout.tpl`)** : Génération unique du graphe Schema.org global (`@graph` associant `#website` et `#organization` avec logo actif issu de `LogoDb`, coordonnées, TVA et réseaux sociaux `sameAs`) dans `BaseController::initGlobalData()` et injection dans `layout.tpl` (`{$global_json_ld nofilter}`), rendant les données structurées globales disponibles sur tous les modules core ainsi que sur les pages de plugins frontend.
- **Unification de la référence éditeur dans les Presenters (`AboutPresenter`, `PagesPresenter`, `CategoryPresenter`, `NewsPresenter`)** : Remplacement des constructions dupliquées de `publisher` par `SeoHelper::buildPublisherReference()` et liaison `isPartOf` vers `#website`, sans altérer les schémas propres à chaque module (`WebPage`, `CollectionPage`, `NewsArticle`, `Event`), tout en complétant les types d'entités et le logo dynamique dans `NewsPresenter`.
- **Disponibilité dynamique dans le JSON-LD Produit (`ProductPresenter`)** : Validation par liste blanche de `availability_p` et transmission dynamique de `https://schema.org/{availability_p}` dans `offers.availability` au lieu de la valeur fixe `InStock`.
- **Pagination des catégories et des actualités (`CategoryController`, `NewsController`, `catalog/category.tpl`, `SettingController`)** : Activation de la pagination des produits par catégorie selon `product_per_page` (affichage complet sans limite si `0`) avec intégration de `components/pagination.tpl` dans `catalog/category.tpl`, utilisation effective du paramètre `news_per_page` dans `NewsController::renderList()` (à la place de la valeur fixe `12`) et purge du cache `news_list` lors de la sauvegarde des réglages.

### Corrigé
- **Statut de publication des pages d'accueil et option d'évènement en ligne (`HomepageController`, `CatalogController`, `NewsHomeController`, `NewsController`)** : Remplacement des tests `isset()` sur `published` et `is_online_event` par une comparaison stricte `((int)(... ?? 0) === 1)` afin de respecter l'état décoché lors de la sauvegarde, et remplacement de `clearPublicSqlCache('homepage')` par `CacheManager::clearFrontend('homepage')` dans `HomepageController`.
- **Galerie d'images et purge des caches Actualités / Agenda (`components/gallery.tpl`, `AboutController`, `NewsController`, `NewsTagController`)** : Ajout de `$id_news` dans la résolution d'identifiant de `components/gallery.tpl`, harmonisation des paramètres de suppression unitaire et par lots (`id_about`, `id_news`, `id_img`), et purge automatique des caches frontend `calendar_events_v4` (agenda) et `news_list` (tags) lors des créations, éditions et suppressions.
- **Traductions anglaises des fiches produits (`en.conf`)** : Ajout des 6 clés manquantes dans la section `# Product Detail Page` (`product_stock_preorder`, `product_specs_title`, `product_width`, `product_height`, `product_depth`, `product_weight`) pour aligner le fichier de langue anglaise avec `fr.conf`.
- **Statut de publication des catégories et produits (`CategoryController`, `ProductController`)** : Remplacement de `isset($_POST['published_*'][$idLang])` par une comparaison stricte `((int)($_POST['published_*'][$idLang] ?? 0) === 1)` dans `saveTranslations()`, corrigeant la mise en ligne forcée provoquée par le champ caché `value="0"` lors de la création ou de la dépublication.
- **Sous-catégories dans le menu frontend (`MenuDb::getSubCategories`)** : Correction de l'alias de table dans la clause `WHERE` (`cc.published_cat = 1` sur `mc_catalog_cat_content` au lieu de `c.published_cat = 1` sur `mc_catalog_cat`).
- **Tris SQL déterministes et ordre des produits par catégorie (`CategoryDb`, `MenuDb`, `ProductDb`, `AboutDb`, `PagesDb`, `NewsDb`)** : Ajout de tris secondaires sur les clés primaires (`id_cat`, `id_product`, `id_pages`, `id_about`, `id_news`, `id_link`, `id_img`) en cas d'égalité sur `order_*` ou sur les dates de publication, et prise en compte de l'ordre d'association catégorie dans `ProductDb`.

### Sécurité
- **Validation CSRF sur les actions de suppression et de tri (`AboutController`, `NewsTagController`, `NewsController`)** : Ajout du contrôle du jeton `hashtoken` sur `AboutController::delete()`, `AboutController::reorder()` et `NewsTagController::delete()`, ainsi que la prise en charge conjointe `POST` et `GET` sur `NewsController::delete()`.
- **Plugin Contact (`Plugins\Contact\src\FrontendController`)** : Neutralisation systématique du HTML saisi dans le message du formulaire de contact (`strip_tags()` + `htmlspecialchars()` avant `nl2br()`) afin d'empêcher l'injection de liens malveillants (phishing) ou de balises actives dans les e-mails reçus, et purification du contenu éditorial (`content_page`) via `SecurityTool::purifyHtml()`.

## [4.0.3] - 2026-11-27

### Modifié
- **Internationalisation SEO Frontend (`fr.conf`, `en.conf`, `BaseController`, `CatalogController`, `CategoryController`, `NewsController`)** : Externalisation des titres par défaut, libellés de pagination (`seo_page_label`) et métadonnées SEO (page 404, accueil catalogue, catégories, liste des actualités, tags et archives) via `$this->view->getConfigVars()`.

### Corrigé
- **Localisation des archives et traductions agenda (`NewsController`, `en.conf`)** : Remplacement de `date('F')` par `\IntlDateFormatter` dans `NewsController::renderList()` pour afficher le mois des archives dans la langue active, et traduction anglaise complète des clés de la section `# News calendar` dans `en.conf`.
- **Statut de publication par défaut à la création (`news/add.tpl`, `pages/add.tpl`, `about/add.tpl`, `category/add.tpl`, `product/add.tpl`)** : Désactivation par défaut des interrupteurs de publication multilingues (`published_news`, `published_pages`, `published_about`, `published_cat`, `published_p`) lors de l'ajout d'un contenu afin d'éviter la mise en ligne automatique de langues non encore traduites.
- **TinyMCE 7 — Extension IA (`mc_ai_gemini`)** : Transmission du jeton CSRF (`X-CSRF-Token` / `hashtoken`) vers le contrôleur `GeminiAI`, ajout d'un timeout client (`AbortController` à 65 s avec annulation à la fermeture de la modale) et sécurisation de l'analyse des réponses JSON.

## [4.0.3] - 2026-11-25

### Ajouté
- **Galeries d'images (`modal-img-meta.tpl`, `MagixGallery.js`)** : Ajout de compteurs de caractères dynamiques (badges Bootstrap 5.3 avec seuils d'alerte) et des attributs `maxlength` sur les champs `title_img` (150), `alt_img` (150) et `caption_img` (255).
- **Catalogue — Produits associés (`mc_catalog_product_rel`)** :
  - **Administration (`ProductController`, `ProductDb`, `product/edit.tpl`)** : Ajout d'un onglet dédié sur la fiche produit permettant d'associer des produits via recherche AJAX instantanée (nom, référence SKU ou ID), de définir leur ordre d'affichage par glisser-déposer (`Sortable.js`) et de purger automatiquement les liaisons à la suppression.
  - **Frontend (`ProductController`, `ProductDb`, `catalog/product.tpl`)** : Ajout de `ProductDb::getRelatedProducts()` (avec cache SQL et support du hook `extendProductList`) et affichage des produits associés via le composant de grille partagé `catalog/loop/product-grid.tpl` (`{#product_related_title#}`).
- **TinyMCE 7 — Sélecteur visuel de boutons (`mcbuttons`)** :
  - Ajout du modèle `App\Backend\Model\ButtonScanner` pour analyser dynamiquement le fichier `button.css` / `buttons.css` du thème actif (avec repli sur `default` et support des annotations `/* @label: ... */`).
  - Ajout de l'action `getButtons` dans `SettingController` exposant les variantes et tailles disponibles en JSON.
  - Création du plugin `mcbuttons` avec modale native TinyMCE 7 et aperçu isolé via **Shadow DOM** chargeant la feuille de style du thème courant.
  - Intégration de filtres dynamiques par groupe de couleur (`Main`, `SD`, `Dark`, `Green`, `White`...), recherche instantanée et bascule fond clair / fond sombre.
  - Ajout des sélecteurs Bootstrap 5.3 avec prévisualisation en direct : tailles (`btn-sm`, `btn-lg`), arrondis (`rounded-0` à `rounded-5`, `rounded-pill`, `rounded-circle`) et paddings (`px-0` à `px-5`, `py-0` à `py-5`).
  - Support complet du mode édition sur les liens `a.btn` existants (pré-sélection de la variante et de la pastille couleur, centrage automatique du défilement, conservation des classes utilitaires et des icônes `bsicons`).
  - Internationalisation complète du plugin (`langs/en_US.js` et `langs/fr_FR.js`).
- **TinyMCE 7 (`editor.js`)** : Génération dynamique des échelles complètes Bootstrap 5.3 pour les espacements internes (`p`, `px`, `py`, `pt`, `pb`, `ps`, `pe` de `0` à `5`) et les marges externes (`m`, `mx`, `my`, `mt`, `mb`, `ms`, `me` de `0` à `5` ainsi que `mx-auto`), applicables directement sur les balises `<a>`.
- **TinyMCE 7 (`editor.js`)** : Ajout des tailles de police sémantiques Bootstrap (`fs-1` à `fs-6`) et des couleurs de fond pastel Bootstrap 5.3 (`bg-primary-subtle`, `bg-success-subtle`, `bg-secondary-subtle`, `bg-warning-subtle`, `bg-danger-subtle`) dans `style_formats`.
- **Utilitaire de mots de passe (`MagixPasswordUtility.js`)** : Création d'une classe Vanilla JS générique permettant d'afficher ou masquer les mots de passe (`password` / `text`) et de générer des mots de passe robustes (16 caractères incluant minuscule, majuscule, chiffre et caractère spécial).
- **Gestion des administrateurs (`employee/add.tpl`, `employee/edit.tpl`)** : Intégration de l'affichage/masquage et du générateur de mot de passe sur le champ `passwd_admin`, ainsi que du bouton d'affichage sur le champ `current_passwd_admin`.
- **Configuration E-mails & SMTP (`mail_setting/index.tpl`)** : Intégration de `MagixPasswordUtility` (affichage/masquage et génération) sur le champ mot de passe SMTP (`settings[set_password]`), avec désactivation synchronisée via l'interrupteur `smtp_enabled`.
- **Installateur (`step3.tpl`)** : Intégration autonome (Vanilla JS compatible Smarty) de l'affichage/masquage sur les champs `admin_password` et `admin_password_conf`, ainsi que du générateur de mot de passe robuste (16 caractères) remplissant et validant automatiquement les deux champs.

### Modifié
- **Structure SQL — Métadonnées d'images (`install.sql`)** : Élargissement des colonnes `alt_img` et `title_img` à `varchar(150)` et `caption_img` à `varchar(255)` sur les tables `mc_cms_page_img_content`, `mc_catalog_product_img_content`, `mc_catalog_cat_img_content`, `mc_about_img_content` et `mc_news_img_content`.
- **Structure SQL (`mc_catalog_product_rel`)** : Passage de `id_rel` en `int UNSIGNED`, ajout de l'index unique `idx_product_rel_unique` (`id_product`, `id_product_2`) et ajout de la colonne `order_rel` pour le tri personnalisé.
- **Librairie interne (`Magepattern`)** : Mise à jour vers la version **3.1.0** intégrant `CryptTool` (AES-256-CBC), `SecurityTool` et `HTMLPurifier`, les timeouts de session (`Session`), le durcissement de `RedirectTool`, le Singleton PDO dans `Layer::connection()`, `QueryHelper`, les clauses `GROUP BY` / `HAVING` dans `QueryBuilder`, `FileTool::removeDirectory()` ainsi que `symfony/mailer` `7.4.22` (PHP 8.2+).
- **Moteur de templates (`Smarty`)** : Mise à jour de `smarty/smarty` de la version `5.8.4` vers la branche `5.9` (`composer.lock` et autoloader optimisé).
- **TinyMCE 7 (`editor.js`)** : Ajout d'un sélecteur ciblé (`a, button, h1, h2, h3, h4, h5, h6, span`) sur les formats de casse (`text-uppercase`, `text-lowercase`, `text-capitalize`) afin d'appliquer la classe directement sur la balise `<a>` ou le titre sans encapsuler dans un `<span>` ni cibler le `<p>` parent.
- **TinyMCE 7 (`editor.js`)** : Mise à jour des expressions régulières exclusives dans l'événement `FormatApply` (`exclusiveRegexes`) afin de remplacer proprement les classes d'une même famille (paddings, marges, tailles `fs-*`, fonds `bg-*-subtle`) sans empilement.

### Corrigé
- **Modification du mot de passe administrateur (`EmployeeController`)** : Récupération effective de `$_POST['passwd_admin']` dans `processEdit()` permettant la mise à jour du mot de passe d'un autre administrateur, accompagnée du contrôle de ré-authentification (`current_passwd_admin`) lors de la modification de son propre compte.
- **Sauvegarde des métadonnées d'images (`MagixGallery.js`, `modal-img-meta.tpl`)** : Correction de l'échec d'enregistrement en mode SQL strict lors du dépassement des anciennes limites de 70/125 caractères et ajout d'un paramètre anti-cache lors du chargement de la modale (`getImgMeta`).
- **Exécution SQL (`Magepattern\Component\Database\Layer`)** : Vérification explicite du retour booléen de `PDOStatement::execute()` dans `execute()` et `transaction()` avec journalisation SQLSTATE (`Logger`) afin d'éviter tout faux positif lors d'un rejet SQL.
- **Édition d'administrateur (`employee/edit.tpl`)** : Ajout du champ de ré-authentification `current_passwd_admin` lors de la modification de son propre compte, affichage du champ `passwd_admin` avec générateur pour l'édition des autres comptes et suppression du champ de mot de passe dupliqué dans le formulaire.

## [4.0.3] - 2026-11-22

### Ajouté
- **Catalogue — Produits associés (`mc_catalog_product_rel`)** :
  - **Administration (`ProductController`, `ProductDb`, `product/edit.tpl`)** : Ajout d'un onglet dédié sur la fiche produit permettant d'associer des produits via recherche AJAX instantanée (nom, référence SKU ou ID), de définir leur ordre d'affichage par glisser-déposer (`Sortable.js`) et de purger automatiquement les liaisons à la suppression.
  - **Frontend (`ProductController`, `ProductDb`, `catalog/product.tpl`)** : Ajout de `ProductDb::getRelatedProducts()` (avec cache SQL et support du hook `extendProductList`) et affichage des produits associés via le composant de grille partagé `catalog/loop/product-grid.tpl` (`{#product_related_title#}`).
- **TinyMCE 7 — Sélecteur visuel de boutons (`mcbuttons`)** :
  - Ajout du modèle `App\Backend\Model\ButtonScanner` pour analyser dynamiquement le fichier `button.css` / `buttons.css` du thème actif (avec repli sur `default` et support des annotations `/* @label: ... */`).
  - Ajout de l'action `getButtons` dans `SettingController` exposant les variantes et tailles disponibles en JSON.
  - Création du plugin `mcbuttons` avec modale native TinyMCE 7 et aperçu isolé via **Shadow DOM** chargeant la feuille de style du thème courant.
  - Intégration de filtres dynamiques par groupe de couleur (`Main`, `SD`, `Dark`, `Green`, `White`...), recherche instantanée et bascule fond clair / fond sombre.
  - Ajout des sélecteurs Bootstrap 5.3 avec prévisualisation en direct : tailles (`btn-sm`, `btn-lg`), arrondis (`rounded-0` à `rounded-5`, `rounded-pill`, `rounded-circle`) et paddings (`px-0` à `px-5`, `py-0` à `py-5`).
  - Support complet du mode édition sur les liens `a.btn` existants (pré-sélection de la variante et de la pastille couleur, centrage automatique du défilement, conservation des classes utilitaires et des icônes `bsicons`).
  - Internationalisation complète du plugin (`langs/en_US.js` et `langs/fr_FR.js`).
- **TinyMCE 7 (`editor.js`)** : Génération dynamique des échelles complètes Bootstrap 5.3 pour les espacements internes (`p`, `px`, `py`, `pt`, `pb`, `ps`, `pe` de `0` à `5`) et les marges externes (`m`, `mx`, `my`, `mt`, `mb`, `ms`, `me` de `0` à `5` ainsi que `mx-auto`), applicables directement sur les balises `<a>`.
- **TinyMCE 7 (`editor.js`)** : Ajout des tailles de police sémantiques Bootstrap (`fs-1` à `fs-6`) et des couleurs de fond pastel Bootstrap 5.3 (`bg-primary-subtle`, `bg-success-subtle`, `bg-secondary-subtle`, `bg-warning-subtle`, `bg-danger-subtle`) dans `style_formats`.
- **Utilitaire de mots de passe (`MagixPasswordUtility.js`)** : Création d'une classe Vanilla JS générique permettant d'afficher ou masquer les mots de passe (`password` / `text`) et de générer des mots de passe robustes (16 caractères incluant minuscule, majuscule, chiffre et caractère spécial).
- **Gestion des administrateurs (`employee/add.tpl`, `employee/edit.tpl`)** : Intégration de l'affichage/masquage et du générateur de mot de passe sur le champ `passwd_admin`, ainsi que du bouton d'affichage sur le champ `current_passwd_admin`.
- **Configuration E-mails & SMTP (`mail_setting/index.tpl`)** : Intégration de `MagixPasswordUtility` (affichage/masquage et génération) sur le champ mot de passe SMTP (`settings[set_password]`), avec désactivation synchronisée via l'interrupteur `smtp_enabled`.
- **Installateur (`step3.tpl`)** : Intégration autonome (Vanilla JS compatible Smarty) de l'affichage/masquage sur les champs `admin_password` et `admin_password_conf`, ainsi que du générateur de mot de passe robuste (16 caractères) remplissant et validant automatiquement les deux champs.

### Modifié
- **Structure SQL (`mc_catalog_product_rel`)** : Passage de `id_rel` en `int UNSIGNED`, ajout de l'index unique `idx_product_rel_unique` (`id_product`, `id_product_2`) et ajout de la colonne `order_rel` pour le tri personnalisé.
- **Librairie interne (`Magepattern`)** : Mise à jour vers la version **3.1.0** intégrant `CryptTool` (AES-256-CBC), `SecurityTool` et `HTMLPurifier`, les timeouts de session (`Session`), le durcissement de `RedirectTool`, le Singleton PDO dans `Layer::connection()`, `QueryHelper`, les clauses `GROUP BY` / `HAVING` dans `QueryBuilder`, `FileTool::removeDirectory()` ainsi que `symfony/mailer` `7.4.22` (PHP 8.2+).
- **Moteur de templates (`Smarty`)** : Mise à jour de `smarty/smarty` de la version `5.8.4` vers la branche `5.9` (`composer.lock` et autoloader optimisé).
- **TinyMCE 7 (`editor.js`)** : Ajout d'un sélecteur ciblé (`a, button, h1, h2, h3, h4, h5, h6, span`) sur les formats de casse (`text-uppercase`, `text-lowercase`, `text-capitalize`) afin d'appliquer la classe directement sur la balise `<a>` ou le titre sans encapsuler dans un `<span>` ni cibler le `<p>` parent.
- **TinyMCE 7 (`editor.js`)** : Mise à jour des expressions régulières exclusives dans l'événement `FormatApply` (`exclusiveRegexes`) afin de remplacer proprement les classes d'une même famille (paddings, marges, tailles `fs-*`, fonds `bg-*-subtle`) sans empilement.

### Corrigé
- **Édition d'administrateur (`employee/edit.tpl`)** : Ajout du champ de ré-authentification `current_passwd_admin` lors de la modification de son propre compte, affichage du champ `passwd_admin` avec générateur pour l'édition des autres comptes et suppression du champ de mot de passe dupliqué dans le formulaire.

## [4.0.2] - 2026-11-12

### Ajouté
- **MagixClear** : Ajout de boutons d'action dédiés (« Tout cocher » / « Tout décocher ») séparés pour le **Site Public (Frontend)** et l'**Administration (Backend)**, accompagnés d'un bouton permettant de restaurer la sélection recommandée par défaut.
- **MagixClear** : Calcul et affichage asynchrone (AJAX) du poids des dossiers de cache (`templates_c`, `tpl_caches`, `caches`, `caches/sql`) et de logs, avec purge automatique d'OPcache après nettoyage.
- **Formulaires Backend (`MagixForms.js`)** : Support du comptage par mots (`count-words`) en plus du comptage par caractères pour les compteurs SEO, et mise à jour dynamique des champs d'URLs publiques après sauvegarde.

### Modifié
- **Gestionnaire de plugins** : Amélioration de l'extraction et de l'affichage du module cible pour les extensions de type `addon` (`PluginController` et `plugin/index.tpl`).

### Corrigé
- **Paramètres (`SettingController`)** : Ajout des clés manquantes (`content_css`, `analytics`, `product_per_page`, `vat_rate`, `price_display`, `news_per_page`, `holder_bgcolor`, `logo_percent`) dans la liste blanche (`$allowedKeys`) afin de rétablir leur enregistrement en base de données.
- **Accessibilité (`layout.tpl`)** : Libération automatique du focus actif (`blur()`) lors de l'événement `hide.bs.modal` pour corriger les erreurs WAI-ARIA à la fermeture des modales Bootstrap.
- **MagixClear** : Correction de l'imbrication des balises HTML et des listes Bootstrap dans la vue d'administration (`index.tpl`).

### Sécurité
- **Protection CSRF globale** : Récupération et injection dynamique du jeton `hashtoken` (via `<meta name="csrf-token">`) dans toutes les requêtes AJAX/Fetch de `MagixForms.js` (formulaires, traitement par lots, uploads XHR) et de `MagixPlugins.js` (installation et désinstallation des plugins).
- **Synchronisation de session** : Rechargement automatique de la page après l'installation ou la désinstallation d'un plugin afin d'éviter toute expiration ou désynchronisation du jeton CSRF.

## [4.0.2] - 2026-10-27
### Sécurité & Stabilité
- **Protection contre l'assignation en masse des réglages (F7) :**
  - Ajout d'une liste blanche stricte (`allowedKeys`) dans `SettingController` interdisant l'écrasement de clés système sensibles (notamment `theme`).
- **Assainissement des traductions & Neutralisation XSS :**
  - Ajout de la méthode `sanitizeTranslation()` dans `TranslationController` pour filtrer les balises actives et attributs JavaScript avant écriture dans les fichiers `.conf`.
  - Neutralisation des schémas malveillants (`javascript:`, `vbscript:`, `data:`) sur les variables d'URLs.
- **Résilience du thème et prévention DoS (DOS-1) :**
  - Validation stricte du chemin de thème dans `BaseController::initSkin()` pour bloquer toute traversée de dossier (Path Traversal).
  - Mise en place d'un repli (fallback) garanti sur le thème `default` si le dossier cible est manquant ou incomplet, protégeant l'affichage lors des purges de cache.
- **Sécurisation du module Logo & Accessibilité (#50) :**
  - Validation du jeton CSRF (`hashtoken`) dans `LogoController::updateContent()`.
  - Assainissement HTML des champs `alt_logo` et `title_logo` via `FormTool::simpleClean()`.
  - Transmission explicite du paramètre `title` au composant `img.tpl` dans le header frontend.
- **Chiffrement des clés d'API tierces (Google reCAPTCHA) :**
  - Stockage chiffré (AES-256-CBC) de la clé secrète reCAPTCHA en base de données et masquage visuel (`********`) dans l'administration.
  - Déchiffrement automatique et transparent lors de la vérification du score côté serveur dans `FrontendController`.
- **Homogénéisation de l'authentification SMTP :**
  - Déchiffrement à la volée du mot de passe SMTP dans le plugin Contact (`FrontendController::processSend()`).
  - Déchiffrement et prise en compte de la configuration SMTP globale lors de l'envoi de réinitialisation de mot de passe administrateur (`LoginController::processForgotPassword()`).
- **Prévention des fuites d'URL non-publiées (#68) :**
  - Ajout des conditions de publication (`published_pages = 1`, `published_about = 1`, `published_cat = 1`) dans les jointures de `MenuDb::getFrontendTree()`, empêchant l'exposition des slugs de brouillons dans le DOM du menu.

## [4.0.2] - 2026-10-26

### Sécurité (Correctifs d'audit)
- **Correction du Déni de Service Frontend (DOS-1) et Path Traversal :**
  - Refonte de la méthode `BaseController::initSkin()` côté Frontend.
  - Implémentation d'un assainissement strict de la variable `theme` (`basename` + regex alphanumérique) empêchant l'injection de chemins relatifs (ex: `../media`).
  - Validation absolue de l'existence du dossier du thème cible et de son fichier maître `layout.tpl`.
  - En cas d'anomalie (thème introuvable, dossier vide), mise en place d'un mécanisme de repli (fallback) garanti sur le thème `default`, assurant la continuité de service même en cas de purge du cache (qui menait à un DoS en cas d'erreur de thème).
  - Synchronisation de `BaseController::initTranslations()` pour exploiter ce paramètre sécurisé.
- **Protection contre l'assignation de masse des paramètres (F7) :**
  - Implémentation d'une liste blanche stricte (`allowedKeys`) dans `SettingController::processSave()`.
  - Blocage de la modification arbitraire de clés système sensibles (notamment l'écrasement de `theme`), empêchant les attaques par traversée de répertoire (Path Traversal) vers des dossiers de médias.
- **Assainissement des traductions & Prévention Stored XSS (i18n) :**
  - Ajout de la méthode `sanitizeTranslation()` dans `TranslationController::save()`.
  - Purgation systématique des balises actives (`<script>`, `<iframe>`, `<object>`, `<embed>`) et des gestionnaires d'événements JavaScript (`onload`, `onerror`, `onclick`) avant l'écriture dans les fichiers `.conf` (protégeant les templates utilisant le modificateur `nofilter`).
  - Validation stricte des clés contenant des URLs (`legal_url`, `footer_website_url`, etc.) avec neutralisation immédiate des protocoles exécutables (`javascript:`, `vbscript:`, `data:`).
- **Chiffrement des identifiants SMTP (#55) :**
    - Ajout du composant réversible `Magepattern\Component\Security\CryptTool` (chiffrement AES-256-CBC).
    - Gestion sécurisée et autonome de la clé de chiffrement (support de la constante `SECRET_KEY` ou génération persistante d'un fichier `crypt_secret.php` protégé).
    - Chiffrement du mot de passe SMTP au repos dans la table `mc_setting` et masquage systématique (`********`) dans l'interface d'administration.
- **Protection Brute-Force & Lockout Admin (#59) :**
    - Ajout des colonnes `failed_attempts` et `locked_until` dans la table `mc_admin_employee`.
    - Verrouillage temporaire automatique de 15 minutes après 5 tentatives de connexion consécutives infructueuses.
    - Temporisation anti-énumération sur les requêtes d'authentification invalides.
    - Blocage de la demande de réinitialisation de mot de passe sur un compte temporairement verrouillé.
- **Gestion de l'expiration et Timeout de Session (#60) :**
    - Implémentation d'un timeout d'inactivité (Idle Timeout : 1 heure) et d'un timeout absolu (Absolute Lifetime : 12 heures) au sein de la classe `Magepattern\Component\HTTP\Session`.
- **Révocation des sessions actives au changement de mot de passe (#61) :**
    - Régénération de `keyuniqid_admin` lors de toute modification de mot de passe dans `EmployeeController`.
    - Vérification continue de la concordance entre le jeton de session et la valeur en base de données dans `BaseController::checkAuthentication()`, déconnectant instantanément tout accès tiers concurrent.
- **Renforcement de la politique de mot de passe (#62) :**
    - Relèvement du seuil de robustesse à 12 caractères minimum (avec majuscule, minuscule, chiffre et caractère spécial) pour tous les comptes administrateurs.
    - Intégration de la validation stricte côté serveur dans `FinalizeController` afin d'interdire l'installation du CMS avec un mot de passe vide ou faible.
    - Mise à jour des formulaires de saisie et modèles de vues correspondants (`add.tpl`, `edit.tpl`, `step3.tpl`).
- **Prévention Stored XSS sur les fichiers SVG (XSS-2) :**
    - Interception des flux d'upload dans le connecteur elFinder avec assainissement automatique des fichiers au format `image/svg+xml`.
    - Éradication des balises `<script>`, des gestionnaires d'événements JavaScript en ligne (`onload`, `onclick`, `onmouseover`), des schémas `javascript:` et des conteneurs `<foreignObject>`.

## [4.0.2] - 2026-10-26

### Sécurité (Correctifs critiques)
- **Open Redirect :** Blocage des redirections externes non autorisées et des protocoles dangereux (`javascript:`, `data:`) au sein du composant de routage `RedirectTool`.
- **BOLA / Élévation de privilèges :** Renforcement de l'autorisation au niveau objet (Object-Level Authorization) dans la gestion des administrateurs. Les rôles restreints ne peuvent plus éditer un Super-Administrateur.
- **Ré-authentification :** Exigence du mot de passe actuel pour toute modification de l'adresse e-mail ou du mot de passe par l'utilisateur connecté (`EmployeeController`).
- **Path Traversal (Plugins) :** Assainissement strict (Regex) des paramètres d'URL et validation des chemins absolus (`realpath()`) lors de l'installation et la désinstallation des plugins.
- **CSRF (Plugins) :** Obligation de fournir un jeton de sécurité (`hashtoken`) valide pour exécuter les scripts SQL d'installation et de désinstallation des plugins.
- **Stored XSS (Contenu Riche) :** Intégration de la librairie `HTMLPurifier` dans le framework natif (`Magepattern\Component\Tool\SecurityTool`). Tout le contenu HTML issu des éditeurs WYSIWYG est désormais purgé des scripts malveillants avant affichage (Pages, News, Catalogue, About).
- **BFLA (Gestionnaire de médias) :** Verrouillage du connecteur elFinder. L'accès direct est désormais conditionné par la vérification stricte du rôle et exige la possession d'au moins un droit d'écriture (ajout ou modification) sur le CMS.
- **Upload elFinder :** Mise à jour des règles d'exclusion d'extensions pour bloquer les contournements par extensions multiples (`.phps`, `.phtml`, `.inc`, etc.).
- **JSON-LD (XSS) :** Ajout des drapeaux d'échappement hexadécimal (`JSON_HEX_TAG`, etc.) lors de la sérialisation des schémas Schema.org dans l'ensemble des `Presenter` et de `SeoHelper`.
- **Contrôle d'accès global (RBAC) :** Renforcement de `BaseController` pour vérifier dynamiquement les permissions granulaires (`append`, `edit`, `del`, `action`) au niveau du noyau, au-delà de la simple consultation (`view`).

### Ajouté
- **Sécurité Magepattern :** Nouveau composant `SecurityTool` intégré au `Bootstrap` pour centraliser les méthodes de purification et de sécurisation du CMS.
- **Interface Éditeur :** Ajout d'un champ "Mot de passe actuel" dynamique dans le formulaire d'édition du profil administrateur.

## [4.0.2] - 2026-10-24

### Sécurité
- **JSON-LD (XSS) :** Ajout des drapeaux d'échappement hexadécimal (`JSON_HEX_TAG`, `JSON_HEX_AMP`, `JSON_HEX_APOS`, `JSON_HEX_QUOT`) lors de la sérialisation des schémas Schema.org dans l'ensemble des `Presenter` et de `SeoHelper`.
- **Contrôle d'accès (RBAC) :** Renforcement de `BaseController` pour vérifier dynamiquement les permissions granulaires (`append`, `edit`, `del`, `action`) en plus de la consultation (`view`).
- **Élévation de privilèges :** Verrouillage dans `EmployeeController` interdisant l'édition du super-administrateur principal (ID 1) et l'attribution non autorisée du rôle super-admin.
- **Path Traversal :** Assainissement strict des paramètres d'URL et formulaires (`basename`, regex alphanumérique) dans `ThemeController` et `TranslationController`.
- **Upload elFinder :** Mise à jour des règles d'exclusion d'extensions pour bloquer les contournements par extensions multiples (`.phps`, `.phtml`, `.inc`, etc.).

### Corrigé
- **Routage AMP :** Priorisation de la redirection 301 des URL AMP dans le `.htaccess` pour conserver le préfixe de langue (`/fr/...`) avant la réécriture interne.
- **Tags MagixLastNews :** Nettoyage automatique des slugs avec `Url::clean` pour éliminer les accents dans les widgets d'accueil.
- **Filtres de recherche Admin :** Correction de la recherche par date partielle dans le listing des actualités.

### Ajouté
- **Fil d'Ariane Pages :** Prise en compte du parent direct dans le breadcrumb des pages de contenu.
- **Listing News Admin :** Ajout de la colonne type (Évènement / Article) avec badge visuel et filtre par menu déroulant, ainsi que l'affichage des dates d'évènement.