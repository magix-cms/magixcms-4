{extends file="layout.tpl"}
{block name='head:title'}Éditer un administrateur{/block}

{block name='article'}
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h1 class="h3 mb-0 text-gray-800">
            <i class="bi bi-pencil-square me-2"></i> Éditer le compte : <span class="text-primary">{$employee.firstname_admin} {$employee.lastname_admin}</span>
        </h1>
        <a href="index.php?controller=Employee" class="btn btn-outline-secondary btn-sm">
            <i class="bi bi-arrow-left"></i> Retour à la liste
        </a>
    </div>

    <div class="card shadow-sm border-0">
        <div class="card-body p-4">
            <form action="index.php?controller=Employee&action=edit" method="post" class="validate_form edit_form">
                <input type="hidden" name="hashtoken" value="{$hashtoken}">
                <input type="hidden" name="id_admin" value="{$employee.id_admin}">

                {* --- INFORMATIONS PERSONNELLES --- *}
                <h5 class="mb-3 fw-bold text-primary border-bottom pb-2">Informations personnelles</h5>
                <div class="row mb-4">
                    <div class="col-md-2 mb-3">
                        <label for="title_admin" class="form-label fw-medium">Civilité</label>
                        <select name="title_admin" id="title_admin" class="form-select">
                            <option value="m" {if $employee.title_admin == 'm'}selected{/if}>Monsieur</option>
                            <option value="w" {if $employee.title_admin == 'w'}selected{/if}>Madame</option>
                        </select>
                    </div>
                    <div class="col-md-3 mb-3">
                        <label for="firstname_admin" class="form-label fw-medium">Prénom</label>
                        <input type="text" id="firstname_admin" name="firstname_admin" class="form-control" value="{$employee.firstname_admin}" required>
                    </div>
                    <div class="col-md-3 mb-3">
                        <label for="lastname_admin" class="form-label fw-medium">Nom</label>
                        <input type="text" id="lastname_admin" name="lastname_admin" class="form-control" value="{$employee.lastname_admin}" required>
                    </div>
                    <div class="col-md-4 mb-3">
                        <label for="pseudo_admin" class="form-label fw-medium">Pseudo (Optionnel)</label>
                        <input type="text" id="pseudo_admin" name="pseudo_admin" class="form-control" value="{$employee.pseudo_admin|default:''}">
                    </div>
                </div>

                {* --- COORDONNÉES & ADRESSE --- *}
                <h5 class="mb-3 fw-bold text-primary border-bottom pb-2">Coordonnées & Adresse</h5>
                <div class="row mb-4 bg-light p-3 rounded border">
                    <div class="col-md-4 mb-3">
                        <label for="phone_admin" class="form-label fw-medium">Téléphone</label>
                        <div class="input-group">
                            <span class="input-group-text bg-white"><i class="bi bi-telephone text-muted"></i></span>
                            <input type="text" id="phone_admin" name="phone_admin" class="form-control" value="{$employee.phone_admin|default:''}">
                        </div>
                    </div>
                    <div class="col-md-8 mb-3">
                        <label for="address_admin" class="form-label fw-medium">Adresse complète</label>
                        <input type="text" id="address_admin" name="address_admin" class="form-control" value="{$employee.address_admin|default:''}">
                    </div>
                    <div class="col-md-4 mb-3 mb-md-0">
                        <label for="postcode_admin" class="form-label fw-medium">Code postal</label>
                        <input type="text" id="postcode_admin" name="postcode_admin" class="form-control" value="{$employee.postcode_admin|default:''}">
                    </div>
                    <div class="col-md-4 mb-3 mb-md-0">
                        <label for="city_admin" class="form-label fw-medium">Ville</label>
                        <input type="text" id="city_admin" name="city_admin" class="form-control" value="{$employee.city_admin|default:''}">
                    </div>
                    <div class="col-md-4">
                        <label for="country_admin" class="form-label fw-medium">Pays</label>
                        <input type="text" id="country_admin" name="country_admin" class="form-control" value="{$employee.country_admin|default:''}">
                    </div>
                </div>

                {* --- IDENTIFIANTS DE CONNEXION & SÉCURITÉ --- *}
                <h5 class="mb-3 fw-bold text-primary border-bottom pb-2">Identifiants de connexion & Sécurité</h5>

                <div class="row mb-4">
                    <div class="col-md-6 mb-3 mb-md-0">
                        <label for="email_admin" class="form-label fw-medium">Adresse E-mail <span class="text-danger">*</span></label>
                        <div class="input-group">
                            <span class="input-group-text bg-light"><i class="bi bi-envelope text-muted"></i></span>
                            <input type="email" id="email_admin" name="email_admin" class="form-control" value="{$employee.email_admin}" required>
                        </div>
                    </div>
                </div>

                {* Si l'employé édite son PROPRE compte (Affichage des champs de sécurité) *}
                {if $employee.id_admin == $current_user.id_admin}
                    <div class="alert alert-warning py-2 mb-3 small d-flex align-items-center">
                        <i class="bi bi-shield-lock-fill fs-5 me-2"></i>
                        <div><strong>Sécurité :</strong> Renseignez votre mot de passe actuel pour valider une modification de votre e-mail ou de votre mot de passe.</div>
                    </div>

                    <div class="row mb-4">
                        {* Champ Mot de passe actuel *}
                        <div class="col-md-6 mb-3 mb-md-0">
                            <label for="current_passwd_admin" class="form-label fw-medium text-warning-emphasis">Mot de passe actuel <span class="text-danger">*</span></label>
                            <div class="input-group">
                                <span class="input-group-text bg-light"><i class="bi bi-shield-lock text-warning"></i></span>
                                <input type="password" id="current_passwd_admin" name="current_passwd_admin" class="form-control">
                                <button class="btn btn-outline-secondary" type="button" id="toggle_current_passwd_admin" title="Afficher/Masquer">
                                    <i class="bi bi-eye"></i>
                                </button>
                            </div>
                        </div>

                        {* Champ Nouveau mot de passe (avec générateur) *}
                        <div class="col-md-6">
                            <label for="passwd_admin" class="form-label fw-medium">Nouveau mot de passe</label>
                            <div class="input-group">
                                <span class="input-group-text bg-light"><i class="bi bi-key text-muted"></i></span>
                                <input type="password" id="passwd_admin" name="passwd_admin" class="form-control" minlength="12">
                                <button class="btn btn-outline-secondary" type="button" id="toggle_passwd_admin" title="Afficher/Masquer">
                                    <i class="bi bi-eye"></i>
                                </button>
                                <button class="btn btn-outline-primary" type="button" id="generate_passwd_admin" title="Générer un mot de passe">
                                    <i class="bi bi-magic"></i> Générer
                                </button>
                            </div>
                            <div class="form-text text-muted small mt-1">
                                <i class="bi bi-info-circle me-1"></i> Laissez vide pour conserver le mot de passe actuel.<br>
                                <span class="text-danger">Si modifié :</span> Min. 12 caractères incluant majuscule, minuscule, chiffre et caractère spécial.
                            </div>
                        </div>
                    </div>

                    {* Si l'employé édite un AUTRE compte (Super-Admin modifiant un employé) *}
                {else}
                    <div class="row mb-4">
                        <div class="col-md-6 offset-md-6">
                            <label for="passwd_admin" class="form-label fw-medium">Nouveau mot de passe</label>
                            <div class="input-group">
                                <span class="input-group-text bg-light"><i class="bi bi-key text-muted"></i></span>
                                <input type="password" id="passwd_admin" name="passwd_admin" class="form-control" minlength="12">
                                <button class="btn btn-outline-secondary" type="button" id="toggle_passwd_admin" title="Afficher/Masquer">
                                    <i class="bi bi-eye"></i>
                                </button>
                                <button class="btn btn-outline-primary" type="button" id="generate_passwd_admin" title="Générer un mot de passe">
                                    <i class="bi bi-magic"></i> Générer
                                </button>
                            </div>
                            <div class="form-text text-muted small mt-1">
                                <i class="bi bi-info-circle me-1"></i> Laissez vide pour conserver le mot de passe actuel.<br>
                                <span class="text-danger">Si modifié :</span> Min. 12 caractères.
                            </div>
                        </div>
                    </div>
                {/if}

                {* --- DROITS D'ACCÈS --- *}
                <h5 class="mb-3 fw-bold text-primary border-bottom pb-2">Droits d'accès</h5>
                <div class="row mb-4">
                    <div class="col-md-6 mb-3">
                        <label for="id_role" class="form-label fw-medium">Rôle assigné <span class="text-danger">*</span></label>
                        {if $employee.id_admin == 1}
                            <input type="hidden" name="id_role" value="1">
                            <select class="form-select" disabled>
                                <option>Super Administrateur (Intouchable)</option>
                            </select>
                            <div class="form-text text-warning small mt-1"><i class="bi bi-exclamation-triangle"></i> Le rôle du créateur ne peut être modifié.</div>
                        {else}
                            <select name="id_role" id="id_role" class="form-select" required>
                                <option value="">-- Choisir un rôle --</option>
                                {if isset($roles)}
                                    {foreach $roles as $role}
                                        <option value="{$role.id_role}" {if isset($employee.id_role) && $employee.id_role == $role.id_role}selected{/if}>
                                            {$role.role_name|capitalize}
                                        </option>
                                    {/foreach}
                                {/if}
                            </select>
                        {/if}
                    </div>
                    <div class="col-md-6 mb-3">
                        <label class="form-label fw-medium">Statut du compte</label>
                        <div class="form-check form-switch fs-5 mt-1">
                            <input type="hidden" name="active_admin" value="0">
                            <input class="form-check-input" type="checkbox" role="switch" id="active_admin" name="active_admin" value="1" {if $employee.active_admin == 1}checked="checked"{/if} {if $employee.id_admin == 1}disabled{/if}>
                            <label class="form-check-label fs-6 text-muted" for="active_admin">Compte Actif</label>
                            {if $employee.id_admin == 1}
                                <input type="hidden" name="active_admin" value="1">
                            {/if}
                        </div>
                    </div>
                </div>

                <hr class="my-4">
                <div class="d-flex justify-content-end">
                    <button type="submit" name="action" value="save" class="btn btn-primary px-5">
                        <i class="bi bi-save me-2"></i> Enregistrer les modifications
                    </button>
                </div>
            </form>
        </div>
    </div>
    {* --- CARTE AUTHENTIFICATION À DEUX FACTEURS (2FA TOTP) --- *}
    <div class="card shadow-sm border-0 mt-4"
         id="totp-security-card"
         data-admin-id="{$employee.id_admin}"
         data-is-self="{if $employee.id_admin == $current_user.id_admin}1{else}0{/if}">
        <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center border-bottom">
            <h5 class="mb-0 fw-bold text-primary">
                <i class="bi bi-shield-lock me-2"></i> Authentification à deux facteurs (2FA)
            </h5>
            {if ($employee.totp_enabled|default:0) == 1}
                <span class="badge bg-success-subtle text-success border border-success-subtle px-3 py-2" id="totp-status-badge">
                    <i class="bi bi-shield-check me-1"></i> Activée
                </span>
            {else}
                <span class="badge bg-secondary-subtle text-secondary border border-secondary-subtle px-3 py-2" id="totp-status-badge">
                    <i class="bi bi-shield-slash me-1"></i> Désactivée
                </span>
            {/if}
        </div>

        <div class="card-body p-4">
            {if $employee.id_admin == $current_user.id_admin}
                {* ÉTAT 1 : 2FA DÉSACTIVÉE *}
                <div id="totp-state-disabled" class="{if ($employee.totp_enabled|default:0) == 1}d-none{/if}">
                    <p class="text-muted small mb-3">
                        Protégez votre compte administrateur avec un code temporaire à 6 chiffres généré par une application compatible TOTP (Aegis, FreeOTP, Ente Auth, Bitwarden, Google Authenticator, Apple Mots de passe).
                    </p>
                    <button type="button" class="btn btn-outline-primary" id="btn-totp-start-setup">
                        <i class="bi bi-qr-code me-2"></i> Configurer la 2FA
                    </button>

                    {* ZONE DE CONFIGURATION (affichée après clic) *}
                    <div id="totp-setup-panel" class="d-none mt-4 pt-4 border-top">
                        <div class="row g-4 align-items-start">
                            <div class="col-md-5 text-center">
                                <div id="totp-qr-container" class="d-inline-block p-3 bg-white border rounded shadow-sm mb-2"></div>
                                <div class="small text-muted mb-2">Ou saisissez cette clé manuellement :</div>
                                <div class="input-group input-group-sm">
                                    <input type="text" id="totp-manual-secret" class="form-control font-monospace text-center bg-light" readonly>
                                    <button type="button" class="btn btn-outline-secondary" id="btn-totp-copy-secret" title="Copier la clé">
                                        <i class="bi bi-clipboard"></i>
                                    </button>
                                </div>
                            </div>

                            <div class="col-md-7">
                                <h6 class="fw-bold mb-3">Finaliser l'activation</h6>
                                <ol class="small text-muted ps-3 mb-3">
                                    <li>Scannez le QR code (ou collez la clé) dans votre application d'authentification.</li>
                                    <li>Confirmez votre mot de passe actuel ainsi que le code à 6 chiffres affiché.</li>
                                </ol>

                                <div class="mb-3">
                                    <label for="totp_confirm_password" class="form-label small fw-medium">Mot de passe actuel <span class="text-danger">*</span></label>
                                    <input type="password" id="totp_confirm_password" class="form-control" autocomplete="current-password">
                                </div>

                                <div class="mb-3">
                                    <label for="totp_confirm_code" class="form-label small fw-medium">Code à 6 chiffres <span class="text-danger">*</span></label>
                                    <input type="text" id="totp_confirm_code" class="form-control font-monospace" placeholder="000 000" inputmode="numeric" maxlength="8" autocomplete="one-time-code">
                                </div>

                                <div class="d-flex gap-2">
                                    <button type="button" class="btn btn-success" id="btn-totp-confirm">
                                        <i class="bi bi-check-lg me-1"></i> Activer la 2FA
                                    </button>
                                    <button type="button" class="btn btn-light border" id="btn-totp-cancel">Annuler</button>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                {* ÉTAT 2 : 2FA ACTIVÉE *}
                <div id="totp-state-enabled" class="{if ($employee.totp_enabled|default:0) != 1}d-none{/if}">
                    <p class="text-muted small mb-3">
                        L'authentification à deux facteurs est active sur votre compte.
                        Codes de secours restants : <strong id="totp-recovery-count">{$totp_recovery_count|default:0}</strong>.
                    </p>

                    <div class="row g-3 align-items-end">
                        <div class="col-md-5">
                            <label for="totp_manage_password" class="form-label small fw-medium">Mot de passe actuel requis pour modifier la 2FA</label>
                            <input type="password" id="totp_manage_password" class="form-control" autocomplete="current-password" placeholder="Votre mot de passe actuel">
                        </div>
                        <div class="col-md-7 d-flex flex-wrap gap-2">
                            <button type="button" class="btn btn-outline-primary" id="btn-totp-regen-codes">
                                <i class="bi bi-arrow-repeat me-1"></i> Régénérer les codes de secours
                            </button>
                            <button type="button" class="btn btn-outline-danger" id="btn-totp-disable">
                                <i class="bi bi-shield-x me-1"></i> Désactiver la 2FA
                            </button>
                        </div>
                    </div>
                </div>

                {* ZONE D'AFFICHAGE UNIQUE DES CODES DE SECOURS *}
                <div id="totp-recovery-box" class="d-none alert alert-warning border mt-4 mb-0">
                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <strong class="small"><i class="bi bi-exclamation-triangle-fill me-1"></i> Conservez ces codes de secours en lieu sûr (affichés une seule fois)</strong>
                        <div class="btn-group btn-group-sm">
                            <button type="button" class="btn btn-outline-dark" id="btn-totp-copy-codes">
                                <i class="bi bi-clipboard me-1"></i> Copier
                            </button>
                            <button type="button" class="btn btn-outline-dark" id="btn-totp-download-codes">
                                <i class="bi bi-download me-1"></i> .txt
                            </button>
                        </div>
                    </div>
                    <div id="totp-recovery-list" class="row g-2 font-monospace small"></div>
                </div>

            {else}
                {* VUE SUPER-ADMIN SUR UN AUTRE COMPTE *}
                {if ($employee.totp_enabled|default:0) == 1}
                    <p class="text-muted small mb-3">
                        Cet administrateur a activé la 2FA sur son compte ({$totp_recovery_count|default:0} code(s) de secours restant(s)). En cas de perte de son appareil, vous pouvez réinitialiser sa 2FA (ses sessions actives seront révoquées).
                    </p>
                    {if $is_super_admin}
                        <button type="button" class="btn btn-outline-danger btn-sm" id="btn-totp-admin-reset">
                            <i class="bi bi-shield-x me-1"></i> Réinitialiser la 2FA de ce compte
                        </button>
                    {/if}
                {else}
                    <p class="text-muted small mb-0">
                        La 2FA n'est pas activée sur ce compte. Chaque administrateur l'active depuis son propre profil.
                    </p>
                {/if}
            {/if}
        </div>
    </div>

{/block}

{block name="javascripts" append}
    <script src="{$site_url}/{$baseadmin}/templates/js/MagixPasswordUtility.min.js?v={$smarty.now}"></script>
    <script src="{$site_url}/{$baseadmin}/templates/js/MagixQrCode.min.js?v={$smarty.now}"></script>
    <script src="{$site_url}/{$baseadmin}/templates/js/MagixTotpManager.min.js?v={$smarty.now}"></script>
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            // Initialisation pour le champ 'Nouveau mot de passe'
            if (document.getElementById('passwd_admin')) {
                new MagixPasswordUtility('passwd_admin', {
                    toggleBtnId: 'toggle_passwd_admin',
                    generateBtnId: 'generate_passwd_admin',
                    length: 16
                });
            }

            // Initialisation pour le champ 'Mot de passe actuel'
            if (document.getElementById('current_passwd_admin')) {
                new MagixPasswordUtility('current_passwd_admin', {
                    toggleBtnId: 'toggle_current_passwd_admin'
                });
            }
        });
    </script>
{/block}