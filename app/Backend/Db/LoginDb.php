<?php

declare(strict_types=1);

namespace App\Backend\Db;

use Magepattern\Component\Database\QueryBuilder;

class LoginDb extends BaseDb
{
    /**
     * Recherche un employé par son e-mail et récupère son état de blocage, récupération et 2FA.
     */
    public function getAdminCredentials(string $email): ?array
    {
        $qb = new QueryBuilder();

        $qb->select([
            'em.id_admin',
            'em.email_admin',
            'em.keyuniqid_admin',
            'em.passwd_admin',
            'em.change_passwd',
            'em.last_change_admin',
            'em.active_admin',
            'em.failed_attempts',
            'em.locked_until',
            'em.totp_enabled',
            'em.totp_secret',
            'em.totp_recovery_codes',
            'em.totp_last_step'
        ])
            ->from('mc_admin_employee', 'em')
            ->join('mc_admin_access_rel', 'rel', 'em.id_admin = rel.id_admin')
            ->where('em.email_admin = :email', ['email' => $email]);

        $result = $this->executeRow($qb);

        return $result ?: null;
    }

    /**
     * Recherche un employé par son ID (utilisé lors de l'étape 2 de validation 2FA).
     */
    public function getAdminCredentialsById(int $idAdmin): ?array
    {
        $qb = new QueryBuilder();

        $qb->select([
            'em.id_admin',
            'em.email_admin',
            'em.keyuniqid_admin',
            'em.passwd_admin',
            'em.active_admin',
            'em.failed_attempts',
            'em.locked_until',
            'em.totp_enabled',
            'em.totp_secret',
            'em.totp_recovery_codes',
            'em.totp_last_step'
        ])
            ->from('mc_admin_employee', 'em')
            ->join('mc_admin_access_rel', 'rel', 'em.id_admin = rel.id_admin')
            ->where('em.id_admin = :id_admin', ['id_admin' => $idAdmin]);

        $result = $this->executeRow($qb);

        return $result ?: null;
    }

    /**
     * Enregistre le dernier pas de temps TOTP validé (protection anti-rejeu).
     */
    public function updateTotpLastStep(int $idAdmin, int $timeStep): bool
    {
        $qb = new QueryBuilder();
        $qb->update('mc_admin_employee', [
            'totp_last_step' => $timeStep
        ])->where('id_admin = :id_admin', ['id_admin' => $idAdmin]);

        return $this->executeUpdate($qb);
    }

    /**
     * Met à jour les codes de secours restants après consommation d'un code.
     */
    public function updateTotpRecoveryCodes(int $idAdmin, array $hashes): bool
    {
        $qb = new QueryBuilder();
        $qb->update('mc_admin_employee', [
            'totp_recovery_codes' => json_encode(array_values($hashes))
        ])->where('id_admin = :id_admin', ['id_admin' => $idAdmin]);

        return $this->executeUpdate($qb);
    }

    /**
     * Incrémente le compteur d'échecs et verrouille le compte si la limite est atteinte.
     */
    public function recordFailedAttempt(string $email, int $maxAttempts = 5, int $lockoutMinutes = 15): int
    {
        $admin = $this->getAdminCredentials($email);
        if (!$admin) return 0;

        $attempts = (int)($admin['failed_attempts'] ?? 0) + 1;
        $data = ['failed_attempts' => $attempts];

        if ($attempts >= $maxAttempts) {
            $data['locked_until'] = date('Y-m-d H:i:s', strtotime("+$lockoutMinutes minutes"));
        }

        $qb = new QueryBuilder();
        $qb->update('mc_admin_employee', $data)
            ->where('email_admin = :email', ['email' => $email]);

        $this->executeUpdate($qb);

        return $attempts;
    }

    /**
     * Remet à zéro les échecs après une connexion réussie.
     */
    public function resetFailedAttempts(string $email): void
    {
        $qb = new QueryBuilder();
        $qb->update('mc_admin_employee', [
            'failed_attempts' => 0,
            'locked_until'    => null
        ])->where('email_admin = :email', ['email' => $email]);

        $this->executeUpdate($qb);
    }

    /**
     * Vérifie si l'e-mail correspond à un administrateur et retourne sa clé unique.
     */
    public function getAdminKeyByEmail(string $email): ?string
    {
        $qb = new QueryBuilder();
        $qb->select(['keyuniqid_admin'])
            ->from('mc_admin_employee')
            ->where('email_admin = :email_forgot', ['email_forgot' => $email]);

        $result = $this->executeRow($qb);
        return $result ? $result['keyuniqid_admin'] : null;
    }

    /**
     * Enregistre le hash du mot de passe temporaire et son horodatage de création.
     */
    public function updateRecoveryPassword(string $email, string $hashedTemporaryPassword): bool
    {
        $qb = new QueryBuilder();
        $qb->update('mc_admin_employee', [
            'change_passwd'     => $hashedTemporaryPassword,
            'last_change_admin' => date('Y-m-d H:i:s')
        ])->where('email_admin = :email_admin', ['email_admin' => $email]);

        return $this->executeUpdate($qb);
    }

    /**
     * Promeut le mot de passe temporaire en mot de passe principal à la première connexion,
     * vide change_passwd et renouvelle la clé de session pour révoquer les anciennes sessions.
     */
    public function promoteRecoveryPassword(int $idAdmin, string $hashedPassword, string $newKeyUniqId): bool
    {
        $qb = new QueryBuilder();
        $qb->update('mc_admin_employee', [
            'passwd_admin'      => $hashedPassword,
            'keyuniqid_admin'   => $newKeyUniqId,
            'change_passwd'     => null,
            'last_change_admin' => date('Y-m-d H:i:s')
        ])->where('id_admin = :id_admin', ['id_admin' => $idAdmin]);

        return $this->executeUpdate($qb);
    }

    /**
     * Efface un mot de passe temporaire inutilisé après une connexion réussie avec le mot de passe habituel.
     */
    public function clearRecoveryPassword(int $idAdmin): bool
    {
        $qb = new QueryBuilder();
        $qb->update('mc_admin_employee', [
            'change_passwd' => null
        ])->where('id_admin = :id_admin', ['id_admin' => $idAdmin]);

        return $this->executeUpdate($qb);
    }
}
