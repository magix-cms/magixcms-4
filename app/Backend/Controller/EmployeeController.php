<?php

declare(strict_types=1);

namespace App\Backend\Controller;

use App\Backend\Db\EmployeeDb;
use Magepattern\Component\HTTP\Request;
use Magepattern\Component\Tool\FormTool;
use Magepattern\Component\Security\PasswordTool;
use Magepattern\Component\Security\RSATool;
use Magepattern\Component\Security\CryptTool;
use Magepattern\Component\Security\TotpTool;

class EmployeeController extends BaseController
{
    public function __construct()
    {
        parent::__construct();
    }

    public function run(): void
    {
        $action = $_GET['action'] ?? null;
        if ($action && $action !== 'run' && method_exists($this, $action)) {
            $this->$action();
            return;
        }

        $this->index();
    }

    private function index(): void
    {
        $db = new EmployeeDb();

        $targetColumns = ['id_admin', 'firstname_admin', 'lastname_admin', 'email_admin', 'role_name', 'totp_enabled', 'active_admin'];

        $rawScheme = $db->getTableScheme('mc_admin_employee');
        $rawScheme[] = ['column' => 'role_name', 'type' => 'varchar(50)'];

        $associations = [
            'id_admin'        => ['title' => 'ID', 'type' => 'text', 'class' => 'text-center text-muted small px-4'],
            'firstname_admin' => ['title' => 'Prénom', 'type' => 'text', 'class' => 'fw-bold'],
            'lastname_admin'  => ['title' => 'Nom', 'type' => 'text', 'class' => 'fw-bold'],
            'email_admin'     => ['title' => 'E-mail', 'type' => 'text', 'class' => 'text-muted small'],
            'role_name'       => ['title' => 'Rôle', 'type' => 'text', 'class' => 'text-center text-uppercase small font-monospace'],
            'totp_enabled'    => ['title' => '2FA', 'type' => 'bin', 'class' => 'text-center px-3', 'enum' => 'status_'],
            'active_admin'    => ['title' => 'Actif', 'type' => 'bin', 'class' => 'text-center px-3', 'enum' => 'status_']
        ];

        $this->getScheme($rawScheme, $targetColumns, $associations);

        $page   = Request::isGet('page') ? (int)$_GET['page'] : 1;
        $limit  = Request::isGet('offset') ? (int)$_GET['offset'] : 25;
        $search = $_GET['search'] ?? [];

        $result = $db->fetchAllEmployees($page, $limit, $search);

        if ($result !== false) {
            $this->getItems('employee_list', $result['data'], true, $result['meta']);
        }

        $this->view->assign([
            'idcolumn'   => 'id_admin',
            'hashtoken'  => $this->session->getToken(),
            'get_search' => $search,
            'sortable'   => false,
            'checkbox'   => true,
            'edit'       => true,
            'dlt'        => true
        ]);

        $this->view->display('employee/index.tpl');
    }

    public function add(): void
    {
        if (Request::isMethod('POST')) {
            $this->processAdd();
            return;
        }

        $db = new EmployeeDb();
        $this->view->assign([
            'roles'     => $db->fetchAllRoles(),
            'hashtoken' => $this->session->getToken()
        ]);

        $this->view->display('employee/add.tpl');
    }

    private function processAdd(): void
    {
        $token = $_POST['hashtoken'] ?? '';
        if (!$this->session->validateToken($token)) {
            $this->jsonResponse(false, 'Session expirée.');
        }

        $email = FormTool::simpleClean($_POST['email_admin'] ?? '');
        $db = new EmployeeDb();

        $idRolePosted = (int)($_POST['id_role'] ?? 0);
        $currentUserId = (int)$this->session->get('id_admin');
        $currentUser = $db->fetchEmployeeById($currentUserId);
        $isCurrentUserSuperAdmin = ($currentUser && (int)$currentUser['id_role'] === 1);

        if ($idRolePosted === 1 && !$isCurrentUserSuperAdmin) {
            $this->jsonResponse(false, "Escalade de privilège bloquée : vous ne pouvez pas créer un Super-Administrateur.");
        }

        if (empty($email) || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->jsonResponse(false, 'L\'adresse e-mail est invalide.');
        }

        if ($db->emailExists($email)) {
            $this->jsonResponse(false, 'Cet e-mail est déjà utilisé par un autre employé.');
        }

        $password = $_POST['passwd_admin'] ?? '';
        if (empty($password)) {
            $this->jsonResponse(false, 'Le mot de passe est obligatoire.');
        }

        if (!PasswordTool::checkStrength($password, 12)) {
            $this->jsonResponse(false, 'Le mot de passe doit contenir au moins 12 caractères (incluant majuscule, minuscule, chiffre et caractère spécial).');
        }

        $data = [
            'keyuniqid_admin' => RSATool::uniqID(32),
            'title_admin'     => in_array($_POST['title_admin'] ?? 'm', ['m', 'w'], true) ? $_POST['title_admin'] : 'm',
            'firstname_admin' => ($_POST['firstname_admin'] ?? ''),
            'lastname_admin'  => ($_POST['lastname_admin'] ?? ''),
            'pseudo_admin'    => FormTool::simpleClean($_POST['pseudo_admin'] ?? ''),
            'email_admin'     => $email,
            'phone_admin'     => FormTool::simpleClean($_POST['phone_admin'] ?? ''),
            'address_admin'   => FormTool::simpleClean($_POST['address_admin'] ?? ''),
            'postcode_admin'  => FormTool::simpleClean($_POST['postcode_admin'] ?? ''),
            'city_admin'      => FormTool::simpleClean($_POST['city_admin'] ?? ''),
            'country_admin'   => FormTool::simpleClean($_POST['country_admin'] ?? ''),
            'passwd_admin'    => PasswordTool::hash($password),
            'active_admin'    => (int)($_POST['active_admin'] ?? 0)
        ];

        $newId = $db->insertEmployee($data);

        if ($newId) {
            $idRole = (int)($_POST['id_role'] ?? 0);
            $db->syncEmployeeRole($newId, $idRole);

            $this->jsonResponse(true, 'Employé créé avec succès.', ['type' => 'add', 'id' => $newId]);
        } else {
            $this->jsonResponse(false, 'Erreur lors de la création de l\'employé.');
        }
    }

    public function edit(): void
    {
        $id = (int)($_GET['edit'] ?? $_POST['id_admin'] ?? 0);
        $db = new EmployeeDb();

        if (Request::isMethod('POST')) {
            $this->processEdit($db, $id);
            return;
        }

        $employee = $db->fetchEmployeeById($id);
        if (!$employee) {
            return;
        }

        $recoveryCodes = json_decode((string)($employee['totp_recovery_codes'] ?? '[]'), true);
        $recoveryCount = is_array($recoveryCodes) ? count($recoveryCodes) : 0;

        $this->view->assign([
            'employee'            => $employee,
            'totp_recovery_count' => $recoveryCount,
            'roles'               => $db->fetchAllRoles(),
            'hashtoken'           => $this->session->getToken()
        ]);

        $this->view->display('employee/edit.tpl');
    }

    private function processEdit(EmployeeDb $db, int $id): void
    {
        $token = $_POST['hashtoken'] ?? '';
        if (!$this->session->validateToken($token)) {
            $this->jsonResponse(false, 'Session expirée.');
        }

        $currentUserId = (int)$this->session->get('id_admin');
        $currentUser = $db->fetchEmployeeById($currentUserId);
        $isCurrentUserSuperAdmin = ($currentUser && (int)$currentUser['id_role'] === 1);

        $targetUser = $db->fetchEmployeeById($id);
        if (!$targetUser) {
            $this->jsonResponse(false, 'Utilisateur introuvable.');
        }

        // 1. SÉCURITÉ BOLA : un administrateur restreint ne peut pas modifier un Super-Administrateur
        if (!$isCurrentUserSuperAdmin && (int)$targetUser['id_role'] === 1) {
            $this->jsonResponse(false, 'Opération interdite : vous ne pouvez pas modifier un compte Super-Administrateur.');
        }

        $idRolePosted = (int)($_POST['id_role'] ?? $targetUser['id_role']);

        // Un non Super-Admin qui édite sa propre fiche ne peut pas changer son propre rôle
        if ($id === $currentUserId && !$isCurrentUserSuperAdmin) {
            $idRolePosted = (int)$targetUser['id_role'];
        }

        if ($idRolePosted === 1 && !$isCurrentUserSuperAdmin) {
            $this->jsonResponse(false, 'Escalade bloquée : vous ne pouvez pas attribuer le rôle Super-Administrateur.');
        }

        $email = FormTool::simpleClean($_POST['email_admin'] ?? '');
        if (empty($email) || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->jsonResponse(false, 'L\'adresse e-mail est invalide.');
        }

        if ($db->emailExists($email, $id)) {
            $this->jsonResponse(false, 'Cet e-mail est déjà utilisé.');
        }

        $password = $_POST['passwd_admin'] ?? '';

        // Ré-authentification obligatoire si l'utilisateur modifie son propre e-mail ou mot de passe
        if ($id === $currentUserId && (!empty($password) || $email !== $targetUser['email_admin'])) {
            $currentPassword = $_POST['current_passwd_admin'] ?? '';
            if (empty($currentPassword) || !password_verify($currentPassword, (string)($targetUser['passwd_admin'] ?? ''))) {
                $this->jsonResponse(false, 'Le mot de passe actuel est incorrect.');
            }
        }

        $data = [
            'title_admin'     => in_array($_POST['title_admin'] ?? 'm', ['m', 'w'], true) ? $_POST['title_admin'] : 'm',
            'firstname_admin' => ($_POST['firstname_admin'] ?? ''),
            'lastname_admin'  => ($_POST['lastname_admin'] ?? ''),
            'pseudo_admin'    => FormTool::simpleClean($_POST['pseudo_admin'] ?? ''),
            'email_admin'     => $email,
            'phone_admin'     => FormTool::simpleClean($_POST['phone_admin'] ?? ''),
            'address_admin'   => FormTool::simpleClean($_POST['address_admin'] ?? ''),
            'postcode_admin'  => FormTool::simpleClean($_POST['postcode_admin'] ?? ''),
            'city_admin'      => FormTool::simpleClean($_POST['city_admin'] ?? ''),
            'country_admin'   => FormTool::simpleClean($_POST['country_admin'] ?? ''),
            // Anti lock-out : impossible de désactiver son propre compte
            'active_admin'    => ($id === $currentUserId) ? $targetUser['active_admin'] : (int)($_POST['active_admin'] ?? 0)
        ];

        // Gestion du mot de passe et invalidation des sessions concurrentes
        if (!empty($password)) {
            if (!PasswordTool::checkStrength($password, 12)) {
                $this->jsonResponse(false, 'Le nouveau mot de passe doit contenir au moins 12 caractères (incluant majuscule, minuscule, chiffre et caractère spécial).');
            }
            $data['passwd_admin'] = PasswordTool::hash($password);
            $data['last_change_admin'] = date('Y-m-d H:i:s');
            $data['keyuniqid_admin'] = RSATool::uniqID(32);
        }

        if ($db->updateEmployee($id, $data)) {
            if (!empty($password) && $id === $currentUserId) {
                $this->session->set('keyuniqid_admin', $data['keyuniqid_admin']);
            }

            if ($id !== 1) {
                $db->syncEmployeeRole($id, $idRolePosted);
            }
            $this->jsonResponse(true, 'Employé mis à jour avec succès.', ['type' => 'update']);
        } else {
            $this->jsonResponse(false, 'Erreur lors de la mise à jour.');
        }
    }

    public function delete(): void
    {
        $rawToken = $_POST['hashtoken'] ?? $_GET['hashtoken'] ?? '';
        if (!$this->session->validateToken(str_replace(' ', '+', $rawToken))) {
            $this->jsonResponse(false, 'Session expirée.');
        }

        $ids = $_POST['ids'] ?? [$_POST['id'] ?? null];
        $cleanIds = array_filter(array_map('intval', (array)$ids));
        $currentUserId = (int)$this->session->get('id_admin');

        if (!empty($cleanIds)) {
            if (in_array(1, $cleanIds, true)) {
                $this->jsonResponse(false, 'Impossible de supprimer le super-administrateur principal (ID 1).');
            }

            if (in_array($currentUserId, $cleanIds, true)) {
                $this->jsonResponse(false, 'Impossible de supprimer votre propre compte.');
            }

            if ((new EmployeeDb())->deleteEmployees($cleanIds)) {
                $this->jsonResponse(true, 'Employé(s) supprimé(s).');
            }
        }
        $this->jsonResponse(false, 'Erreur lors de la suppression.');
    }

    /**
     * Étape 1 : Génère un secret TOTP temporaire en session et retourne l'URI otpauth://.
     * Réservé au titulaire du compte.
     */
    public function setupTotp(): void
    {
        $token = $_POST['hashtoken'] ?? '';
        if (!$this->session->validateToken($token)) {
            $this->jsonResponse(false, 'Session expirée.');
        }

        $targetId      = (int)($_POST['id_admin'] ?? 0);
        $currentUserId = (int)$this->session->get('id_admin');

        if ($targetId <= 0 || $targetId !== $currentUserId) {
            $this->jsonResponse(false, 'Vous ne pouvez activer la 2FA que sur votre propre compte.');
        }

        $db   = new EmployeeDb();
        $user = $db->fetchEmployeeById($currentUserId);
        if (!$user) {
            $this->jsonResponse(false, 'Utilisateur introuvable.');
        }

        $secret = TotpTool::generateSecret(20);
        $this->session->set('totp_setup_secret', $secret);
        $this->session->set('totp_setup_admin_id', $currentUserId);
        $this->session->set('totp_setup_expires', time() + 600);

        $company   = $this->view->getTemplateVars('company');
        $rawIssuer = (is_array($company) && !empty($company['name'])) ? (string)$company['name'] : 'Magix CMS';
        $issuer    = trim(str_replace(':', ' ', $rawIssuer)) ?: 'Magix CMS';

        $uri = TotpTool::getProvisioningUri($secret, (string)$user['email_admin'], $issuer);

        $this->jsonResponse(true, 'Secret généré.', [
            'secret'           => $secret,
            'secret_formatted' => TotpTool::formatSecret($secret),
            'otpauth_uri'      => $uri,
            'issuer'           => $issuer
        ]);
    }

    /**
     * Étape 2 : Vérifie le mot de passe actuel + le 1er code à 6 chiffres, puis active la 2FA.
     */
    public function confirmTotp(): void
    {
        $token = $_POST['hashtoken'] ?? '';
        if (!$this->session->validateToken($token)) {
            $this->jsonResponse(false, 'Session expirée.');
        }

        $targetId        = (int)($_POST['id_admin'] ?? 0);
        $currentUserId   = (int)$this->session->get('id_admin');
        $currentPassword = (string)($_POST['current_passwd_admin'] ?? '');
        $code            = trim((string)($_POST['totp_code'] ?? ''));

        if ($targetId <= 0 || $targetId !== $currentUserId) {
            $this->jsonResponse(false, 'Action non autorisée.');
        }

        $setupSecret  = (string)$this->session->get('totp_setup_secret', '');
        $setupAdminId = (int)$this->session->get('totp_setup_admin_id', 0);
        $setupExpires = (int)$this->session->get('totp_setup_expires', 0);

        if ($setupSecret === '' || $setupAdminId !== $currentUserId || $setupExpires < time()) {
            $this->jsonResponse(false, 'La session de configuration 2FA a expiré. Relancez la configuration.');
        }

        $db   = new EmployeeDb();
        $user = $db->fetchEmployeeById($currentUserId);
        if (!$user || $currentPassword === '' || !password_verify($currentPassword, (string)($user['passwd_admin'] ?? ''))) {
            $this->jsonResponse(false, 'Le mot de passe actuel est incorrect.');
        }

        $validStep = TotpTool::verifyCode($setupSecret, $code);
        if ($validStep === false) {
            $this->jsonResponse(false, 'Code à 6 chiffres invalide. Vérifiez l\'heure de votre appareil et réessayez.');
        }

        $recovery = TotpTool::generateRecoveryCodes(8);

        $updated = $db->updateEmployee($currentUserId, [
            'totp_enabled'        => 1,
            'totp_secret'         => CryptTool::encrypt($setupSecret),
            'totp_recovery_codes' => json_encode($recovery['hashes']),
            'totp_last_step'      => $validStep
        ]);

        if (!$updated) {
            $this->jsonResponse(false, 'Erreur SQL lors de l\'activation de la 2FA.');
        }

        $this->session->remove('totp_setup_secret');
        $this->session->remove('totp_setup_admin_id');
        $this->session->remove('totp_setup_expires');

        $this->jsonResponse(true, 'Authentification à deux facteurs activée.', [
            'recovery_codes' => $recovery['plain']
        ]);
    }

    /**
     * Désactive la 2FA (titulaire avec mot de passe actuel, ou Super-Admin pour dépanner un autre compte).
     */
    public function disableTotp(): void
    {
        $token = $_POST['hashtoken'] ?? '';
        if (!$this->session->validateToken($token)) {
            $this->jsonResponse(false, 'Session expirée.');
        }

        $targetId      = (int)($_POST['id_admin'] ?? 0);
        $currentUserId = (int)$this->session->get('id_admin');

        $db          = new EmployeeDb();
        $currentUser = $db->fetchEmployeeById($currentUserId);
        $targetUser  = $db->fetchEmployeeById($targetId);

        if (!$currentUser || !$targetUser) {
            $this->jsonResponse(false, 'Utilisateur introuvable.');
        }

        $isSuperAdmin = ((int)$currentUser['id_role'] === 1);
        $isSelf       = ($targetId === $currentUserId);

        if (!$isSelf && !$isSuperAdmin) {
            $this->jsonResponse(false, 'Opération interdite.');
        }

        if ($targetId === 1 && !$isSelf) {
            $this->jsonResponse(false, 'Impossible de réinitialiser la 2FA du super-administrateur principal (ID 1).');
        }

        if ($isSelf) {
            $currentPassword = (string)($_POST['current_passwd_admin'] ?? '');
            if ($currentPassword === '' || !password_verify($currentPassword, (string)($targetUser['passwd_admin'] ?? ''))) {
                $this->jsonResponse(false, 'Le mot de passe actuel est incorrect.');
            }
        }

        $updateData = [
            'totp_enabled'        => 0,
            'totp_secret'         => null,
            'totp_recovery_codes' => null,
            'totp_last_step'      => null
        ];

        // Si un Super-Admin réinitialise un autre compte, on révoque aussi ses sessions actives
        if (!$isSelf) {
            $updateData['keyuniqid_admin'] = RSATool::uniqID(32);
        }

        if ($db->updateEmployee($targetId, $updateData)) {
            $this->jsonResponse(true, 'Authentification à deux facteurs désactivée.');
        }

        $this->jsonResponse(false, 'Erreur lors de la désactivation de la 2FA.');
    }

    /**
     * Régénère 8 nouveaux codes de secours (écrase les anciens). Réservé au titulaire du compte.
     */
    public function regenerateRecoveryCodes(): void
    {
        $token = $_POST['hashtoken'] ?? '';
        if (!$this->session->validateToken($token)) {
            $this->jsonResponse(false, 'Session expirée.');
        }

        $targetId        = (int)($_POST['id_admin'] ?? 0);
        $currentUserId   = (int)$this->session->get('id_admin');
        $currentPassword = (string)($_POST['current_passwd_admin'] ?? '');

        if ($targetId <= 0 || $targetId !== $currentUserId) {
            $this->jsonResponse(false, 'Action non autorisée.');
        }

        $db   = new EmployeeDb();
        $user = $db->fetchEmployeeById($currentUserId);

        if (!$user || (int)($user['totp_enabled'] ?? 0) !== 1) {
            $this->jsonResponse(false, 'La 2FA doit être activée pour générer des codes de secours.');
        }

        if ($currentPassword === '' || !password_verify($currentPassword, (string)($user['passwd_admin'] ?? ''))) {
            $this->jsonResponse(false, 'Le mot de passe actuel est incorrect.');
        }

        $recovery = TotpTool::generateRecoveryCodes(8);

        if ($db->updateEmployee($currentUserId, ['totp_recovery_codes' => json_encode($recovery['hashes'])])) {
            $this->jsonResponse(true, 'Nouveaux codes de secours générés.', [
                'recovery_codes' => $recovery['plain']
            ]);
        }

        $this->jsonResponse(false, 'Erreur lors de la régénération des codes.');
    }
}
