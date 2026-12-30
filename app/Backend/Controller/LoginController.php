<?php

declare(strict_types=1);

namespace App\Backend\Controller;

use App\Backend\Db\LoginDb;
use Magepattern\Component\HTTP\Request;
use Magepattern\Component\Tool\FormTool;
use Magepattern\Component\Tool\StringTool;
use Magepattern\Component\Tool\MailTool;
use Magepattern\Component\Security\CryptTool;
use Magepattern\Component\Security\PasswordTool;
use Magepattern\Component\Security\RSATool;
use Magepattern\Component\Security\TotpTool;

class LoginController extends BaseController
{
    protected bool $requireAuth = false;

    private const PENDING_TTL  = 300;  // 5 minutes pour saisir le code 2FA
    private const RECOVERY_TTL = 1800; // 30 minutes de validité du mot de passe temporaire

    public function __construct()
    {
        parent::__construct();

        if ($this->session->get('id_admin') && !isset($_GET['action'])) {
            header('Location: index.php?controller=Dashboard');
            exit;
        }
    }

    public function run(): void
    {
        if (Request::isGet('action')) {
            if ($_GET['action'] === 'logout') {
                $this->logout();
            }
            if ($_GET['action'] === 'cancelTotp') {
                $this->clearPendingTotp();
                header('Location: index.php?controller=Login');
                exit;
            }
        }

        if (Request::isMethod('POST')) {
            if (Request::isPost('email_forgot')) {
                $this->processForgotPassword();
            } elseif (Request::isPost('totp_code')) {
                $this->processTotpVerify();
            } else {
                $this->processLogin();
            }
            return;
        }

        if ($this->hasValidPendingTotp()) {
            $this->showTotpForm();
        } else {
            $this->clearPendingTotp();
            $this->showForm();
        }
    }

    private function processLogin(): void
    {
        $email     = Request::isPost('email_admin') ? FormTool::simpleClean($_POST['email_admin']) : '';
        $password  = isset($_POST['passwd_admin']) ? (string)$_POST['passwd_admin'] : '';
        $csrfToken = Request::isPost('hashtoken') ? FormTool::simpleClean($_POST['hashtoken']) : '';

        if (!$this->session->validateToken($csrfToken)) {
            $this->view->assign('error', 'Session expirée ou jeton de sécurité invalide.');
            $this->showForm();
            return;
        }

        $loginDb   = new LoginDb();
        $adminData = $loginDb->getAdminCredentials($email);

        if ($adminData !== null) {
            if (!empty($adminData['locked_until']) && strtotime((string)$adminData['locked_until']) > time()) {
                $remaining = (int)ceil((strtotime((string)$adminData['locked_until']) - time()) / 60);
                $this->view->assign('error', "Compte temporairement bloqué suite à de multiples échecs. Réessayez dans {$remaining} minute(s).");
                $this->showForm();
                return;
            }

            if ((int)$adminData['active_admin'] === 1) {
                $isMainValid     = PasswordTool::verify($password, (string)$adminData['passwd_admin']);
                $isRecoveryValid = false;

                if (!$isMainValid && !empty($adminData['change_passwd']) && !empty($adminData['last_change_admin'])) {
                    $generatedAt = strtotime((string)$adminData['last_change_admin']);
                    if ($generatedAt !== false && ($generatedAt + self::RECOVERY_TTL) >= time()) {
                        $isRecoveryValid = PasswordTool::verify($password, (string)$adminData['change_passwd']);
                    }
                }

                if ($isMainValid || $isRecoveryValid) {
                    $loginDb->resetFailedAttempts($email);

                    if ($isMainValid && !empty($adminData['change_passwd'])) {
                        $loginDb->clearRecoveryPassword((int)$adminData['id_admin']);
                    }

                    if ($isRecoveryValid) {
                        $newKey = RSATool::uniqID(32);
                        $loginDb->promoteRecoveryPassword(
                            (int)$adminData['id_admin'],
                            (string)$adminData['change_passwd'],
                            $newKey
                        );
                        $adminData['keyuniqid_admin'] = $newKey;
                        $this->session->set('force_password_change', true);
                    }

                    // Vérification 2FA si activée sur le compte (Post/Redirect/Get)
                    if ((int)($adminData['totp_enabled'] ?? 0) === 1 && !empty($adminData['totp_secret'])) {
                        $this->session->regenerate();
                        $this->session->set('2fa_pending_admin_id', (int)$adminData['id_admin']);
                        $this->session->set('2fa_pending_expires', time() + self::PENDING_TTL);
                        header('Location: index.php?controller=Login');
                        exit;
                    }

                    $this->completeLogin($adminData, $loginDb);
                }
            }

            $attempts = $loginDb->recordFailedAttempt($email);

            if ($attempts >= 5) {
                $this->view->assign('error', 'Compte bloqué pour 15 minutes suite à 5 tentatives échouées.');
            } else {
                $this->view->assign('error', 'Email ou mot de passe incorrect.');
            }
            $this->showForm();
            return;
        }

        usleep(400000);

        $this->view->assign('error', 'Email ou mot de passe incorrect.');
        $this->showForm();
    }

    private function processTotpVerify(): void
    {
        $code      = Request::isPost('totp_code') ? trim((string)$_POST['totp_code']) : '';
        $csrfToken = Request::isPost('hashtoken') ? FormTool::simpleClean($_POST['hashtoken']) : '';

        if (!$this->session->validateToken($csrfToken)) {
            $this->view->assign('error', 'Session expirée ou jeton de sécurité invalide.');
            $this->showTotpForm();
            return;
        }

        if (!$this->hasValidPendingTotp()) {
            $this->clearPendingTotp();
            $this->view->assign('error', 'Délai de vérification expiré. Veuillez vous reconnecter.');
            $this->showForm();
            return;
        }

        $pendingAdminId = (int)$this->session->get('2fa_pending_admin_id');
        $loginDb        = new LoginDb();
        $adminData      = $loginDb->getAdminCredentialsById($pendingAdminId);

        if ($adminData === null || (int)$adminData['active_admin'] !== 1 || (int)($adminData['totp_enabled'] ?? 0) !== 1 || empty($adminData['totp_secret'])) {
            $this->clearPendingTotp();
            $this->view->assign('error', 'Session de connexion invalide.');
            $this->showForm();
            return;
        }

        if (!empty($adminData['locked_until']) && strtotime((string)$adminData['locked_until']) > time()) {
            $this->clearPendingTotp();
            $remaining = (int)ceil((strtotime((string)$adminData['locked_until']) - time()) / 60);
            $this->view->assign('error', "Compte temporairement bloqué. Réessayez dans {$remaining} minute(s).");
            $this->showForm();
            return;
        }

        $secret   = CryptTool::decrypt((string)$adminData['totp_secret']);
        $lastStep = isset($adminData['totp_last_step']) && $adminData['totp_last_step'] !== null
            ? (int)$adminData['totp_last_step']
            : null;

        // 1. Validation par code TOTP (6 chiffres)
        $validStep = TotpTool::verifyCode($secret, $code, $lastStep);
        if ($validStep !== false) {
            $loginDb->updateTotpLastStep($pendingAdminId, $validStep);
            $this->completeLogin($adminData, $loginDb);
        }

        // 2. Validation par code de secours à usage unique (XXXX-XXXX)
        $storedHashes = json_decode((string)($adminData['totp_recovery_codes'] ?? '[]'), true);
        if (is_array($storedHashes) && !empty($storedHashes)) {
            $matchedIdx = TotpTool::verifyRecoveryCode($code, $storedHashes);
            if ($matchedIdx !== false) {
                unset($storedHashes[$matchedIdx]);
                $loginDb->updateTotpRecoveryCodes($pendingAdminId, $storedHashes);
                $this->completeLogin($adminData, $loginDb);
            }
        }

        // 3. Échec : incrémentation du compteur anti brute-force
        $attempts = $loginDb->recordFailedAttempt((string)$adminData['email_admin']);
        if ($attempts >= 5) {
            $this->clearPendingTotp();
            $this->view->assign('error', 'Compte bloqué pour 15 minutes suite à 5 tentatives échouées.');
            $this->showForm();
            return;
        }

        usleep(300000);
        $this->view->assign('error', 'Code de vérification invalide ou déjà utilisé.');
        $this->showTotpForm();
    }

    private function completeLogin(array $adminData, LoginDb $loginDb): never
    {
        $forcePasswordChange = (bool)$this->session->get('force_password_change', false);

        $loginDb->resetFailedAttempts((string)$adminData['email_admin']);
        $this->clearPendingTotp();

        $this->session->regenerate();
        $this->session->set('keyuniqid_admin', $adminData['keyuniqid_admin']);
        $this->session->set('id_admin', $adminData['id_admin']);
        $this->session->set('email_admin', $adminData['email_admin']);

        if ($forcePasswordChange) {
            header('Location: index.php?controller=Employee&action=edit&edit=' . (int)$adminData['id_admin']);
            exit;
        }

        header('Location: index.php?controller=Dashboard');
        exit;
    }

    private function hasValidPendingTotp(): bool
    {
        $adminId = (int)$this->session->get('2fa_pending_admin_id', 0);
        $expires = (int)$this->session->get('2fa_pending_expires', 0);

        return $adminId > 0 && $expires >= time();
    }

    private function clearPendingTotp(): void
    {
        $this->session->remove('2fa_pending_admin_id');
        $this->session->remove('2fa_pending_expires');
        $this->session->remove('force_password_change');
    }

    private function showForm(): void
    {
        $this->view->assign([
            'totp_step' => false,
            'hashtoken' => $this->session->getToken()
        ]);
        $this->view->display('login/login.tpl');
    }

    private function showTotpForm(): void
    {
        $this->view->assign([
            'totp_step' => true,
            'hashtoken' => $this->session->getToken()
        ]);
        $this->view->display('login/login.tpl');
    }

    private function logout(): never
    {
        $this->session->destroy();
        header('Location: index.php?controller=Login');
        exit;
    }

    private function processForgotPassword(): void
    {
        $email     = Request::isPost('email_forgot') ? FormTool::simpleClean($_POST['email_forgot']) : '';
        $csrfToken = Request::isPost('hashtoken_forgot') ? FormTool::simpleClean($_POST['hashtoken_forgot']) : '';

        if (!$this->session->validateToken($csrfToken)) {
            $this->view->assign('error', 'Session expirée. Veuillez réessayer.');
            $this->showForm();
            return;
        }

        if (!empty($email) && StringTool::isMail($email)) {
            $loginDb   = new LoginDb();
            $adminData = $loginDb->getAdminCredentials($email);

            if ($adminData !== null && !empty($adminData['locked_until']) && strtotime((string)$adminData['locked_until']) > time()) {
                $this->view->assign('error', 'Action impossible. Ce compte est temporairement verrouillé.');
                $this->showForm();
                return;
            }

            if ($adminData !== null && (int)$adminData['active_admin'] === 1) {
                $tempPassword       = PasswordTool::generateRandom(16);
                $hashedTempPassword = PasswordTool::hash($tempPassword);

                if ($loginDb->updateRecoveryPassword($email, $hashedTempPassword)) {
                    try {
                        $isSmtp = isset($this->siteSettings['smtp_enabled']['value']) && $this->siteSettings['smtp_enabled']['value'] == '1';
                        $type   = $isSmtp ? 'smtp' : 'mail';

                        $encryptedPassword = $this->siteSettings['set_password']['value'] ?? '';
                        $smtpPassword      = !empty($encryptedPassword) ? CryptTool::decrypt($encryptedPassword) : '';

                        $options = [
                            'setHost'       => $this->siteSettings['set_host']['value'] ?? '',
                            'setPort'       => (int)($this->siteSettings['set_port']['value'] ?? 25),
                            'setEncryption' => $this->siteSettings['set_encryption']['value'] ?? '',
                            'setUsername'   => $this->siteSettings['set_username']['value'] ?? '',
                            'setPassword'   => $smtpPassword,
                        ];

                        $mailer = new MailTool($type, $options);
                        $sender = !empty($this->siteSettings['mail_sender']['value']) ? $this->siteSettings['mail_sender']['value'] : 'noreply@magix-cms.com';

                        $subject    = 'Récupération de votre mot de passe - Magix CMS';
                        $from       = $sender;
                        $recipients = [$email => 'Administrateur'];

                        $safeTempPassword = htmlspecialchars($tempPassword, ENT_QUOTES, 'UTF-8');

                        $htmlBody  = "<p>Bonjour,</p>";
                        $htmlBody .= "<p>Voici votre mot de passe temporaire (valable 30 minutes) : <strong>{$safeTempPassword}</strong></p>";
                        $htmlBody .= "<p>Veuillez le modifier dès votre prochaine connexion.</p>";

                        $emailMessage = $mailer->createMessage($subject, $from, $from, $recipients, $htmlBody);

                        if ($mailer->send($emailMessage)) {
                            $this->view->assign('success', 'Un e-mail contenant votre mot de passe temporaire a été envoyé.');
                        } else {
                            $this->view->assign('error', 'Erreur lors de l\'envoi de l\'e-mail.');
                        }
                    } catch (\Exception $e) {
                        $this->logger->log("Erreur MailTool : " . $e->getMessage(), "error");
                        $this->view->assign('error', 'Erreur technique lors de l\'envoi de l\'e-mail.');
                    }
                } else {
                    $this->view->assign('error', 'Erreur lors de la mise à jour du mot de passe.');
                }
            } else {
                $this->view->assign('success', 'Si cet e-mail existe, un message vous a été envoyé.');
            }
        } else {
            $this->view->assign('error', 'Format d\'e-mail invalide.');
        }

        $this->showForm();
    }
}
