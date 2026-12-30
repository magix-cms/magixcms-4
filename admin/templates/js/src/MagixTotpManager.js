/**
 * MagixTotpManager.js
 * Gère l'activation, la désactivation et les codes de secours 2FA sur la fiche employé.
 * Licence GPLv3 - Copyright (C) 2008 - 2026 Gerits Aurelien (Magix CMS)
 */
class MagixTotpManager {
    constructor() {
        this.card = document.getElementById('totp-security-card');
        if (!this.card) return;

        this.adminId = this.card.dataset.adminId || '';
        this.lastRecoveryCodes = [];
        this.bindEvents();
    }

    getCsrfToken() {
        const meta = document.querySelector('meta[name="csrf-token"]');
        if (meta && meta.content) return meta.content;
        const input = document.querySelector('input[name="hashtoken"]');
        return input ? input.value : '';
    }

    notify(ok, message) {
        if (typeof MagixToast !== 'undefined') {
            ok ? MagixToast.success(message) : MagixToast.error(message);
        } else {
            alert(message);
        }
    }

    async postAction(action, payload = {}) {
        const formData = new FormData();
        formData.append('hashtoken', this.getCsrfToken());
        formData.append('id_admin', this.adminId);
        for (const [k, v] of Object.entries(payload)) {
            formData.append(k, v);
        }

        const res = await fetch(`index.php?controller=Employee&action=${action}`, {
            method: 'POST',
            headers: { 'X-Requested-With': 'XMLHttpRequest' },
            body: formData
        });
        return res.json();
    }

    bindEvents() {
        const btnStart   = document.getElementById('btn-totp-start-setup');
        const btnCancel  = document.getElementById('btn-totp-cancel');
        const btnConfirm = document.getElementById('btn-totp-confirm');
        const btnDisable = document.getElementById('btn-totp-disable');
        const btnRegen   = document.getElementById('btn-totp-regen-codes');
        const btnReset   = document.getElementById('btn-totp-admin-reset');
        const btnCopySec = document.getElementById('btn-totp-copy-secret');
        const btnCopyCod = document.getElementById('btn-totp-copy-codes');
        const btnDlCod   = document.getElementById('btn-totp-download-codes');

        if (btnStart)   btnStart.addEventListener('click', () => this.startSetup(btnStart));
        if (btnCancel)  btnCancel.addEventListener('click', () => this.cancelSetup());
        if (btnConfirm) btnConfirm.addEventListener('click', () => this.confirmSetup(btnConfirm));
        if (btnDisable) btnDisable.addEventListener('click', () => this.disableSelf(btnDisable));
        if (btnRegen)   btnRegen.addEventListener('click', () => this.regenerateCodes(btnRegen));
        if (btnReset)   btnReset.addEventListener('click', () => this.adminReset(btnReset));

        if (btnCopySec) {
            btnCopySec.addEventListener('click', () => {
                const input = document.getElementById('totp-manual-secret');
                if (input && input.value) {
                    navigator.clipboard.writeText(input.value.replace(/\s+/g, ''));
                    this.notify(true, 'Clé copiée dans le presse-papiers.');
                }
            });
        }

        if (btnCopyCod) {
            btnCopyCod.addEventListener('click', () => {
                if (this.lastRecoveryCodes.length) {
                    navigator.clipboard.writeText(this.lastRecoveryCodes.join('\n'));
                    this.notify(true, 'Codes de secours copiés.');
                }
            });
        }

        if (btnDlCod) {
            btnDlCod.addEventListener('click', () => {
                if (!this.lastRecoveryCodes.length) return;
                const content = 'Magix CMS - Codes de secours 2FA (usage unique)\n'
                    + '===============================================\n\n'
                    + this.lastRecoveryCodes.join('\n') + '\n';
                const blob = new Blob([content], { type: 'text/plain;charset=utf-8' });
                const url = URL.createObjectURL(blob);
                const a = document.createElement('a');
                a.href = url;
                a.download = `magix-2fa-recovery-codes-${this.adminId}.txt`;
                document.body.appendChild(a);
                a.click();
                a.remove();
                URL.revokeObjectURL(url);
            });
        }
    }

    async startSetup(btn) {
        btn.disabled = true;
        try {
            const data = await this.postAction('setupTotp');
            if (!data.status) {
                this.notify(false, data.message || 'Erreur de configuration.');
                return;
            }

            const qrBox = document.getElementById('totp-qr-container');
            const secretInput = document.getElementById('totp-manual-secret');
            const panel = document.getElementById('totp-setup-panel');

            if (qrBox && typeof MagixQrCode !== 'undefined') {
                qrBox.innerHTML = MagixQrCode.toSvg(data.otpauth_uri, 200, 4);
            }
            if (secretInput) secretInput.value = data.secret_formatted || data.secret || '';
            if (panel) panel.classList.remove('d-none');
            btn.classList.add('d-none');
        } catch (err) {
            console.error(err);
            this.notify(false, 'Erreur réseau.');
        } finally {
            btn.disabled = false;
        }
    }

    cancelSetup() {
        const panel = document.getElementById('totp-setup-panel');
        const btnStart = document.getElementById('btn-totp-start-setup');
        if (panel) panel.classList.add('d-none');
        if (btnStart) btnStart.classList.remove('d-none');
        const pwd = document.getElementById('totp_confirm_password');
        const code = document.getElementById('totp_confirm_code');
        if (pwd) pwd.value = '';
        if (code) code.value = '';
    }

    async confirmSetup(btn) {
        const pwd  = (document.getElementById('totp_confirm_password')?.value || '').trim();
        const code = (document.getElementById('totp_confirm_code')?.value || '').trim();

        if (!pwd || !code) {
            this.notify(false, 'Renseignez votre mot de passe actuel et le code à 6 chiffres.');
            return;
        }

        btn.disabled = true;
        try {
            const data = await this.postAction('confirmTotp', {
                current_passwd_admin: pwd,
                totp_code: code
            });

            this.notify(Boolean(data.status), data.message || '');

            if (data.status) {
                this.setEnabledUi(true, (data.recovery_codes || []).length);
                this.showRecoveryCodes(data.recovery_codes || []);
                this.cancelSetup();
            }
        } catch (err) {
            console.error(err);
            this.notify(false, 'Erreur réseau.');
        } finally {
            btn.disabled = false;
        }
    }

    async disableSelf(btn) {
        const pwd = (document.getElementById('totp_manage_password')?.value || '').trim();
        if (!pwd) {
            this.notify(false, 'Saisissez votre mot de passe actuel pour désactiver la 2FA.');
            return;
        }

        btn.disabled = true;
        try {
            const data = await this.postAction('disableTotp', { current_passwd_admin: pwd });
            this.notify(Boolean(data.status), data.message || '');
            if (data.status) {
                document.getElementById('totp_manage_password').value = '';
                this.setEnabledUi(false, 0);
                document.getElementById('totp-recovery-box')?.classList.add('d-none');
            }
        } catch (err) {
            console.error(err);
            this.notify(false, 'Erreur réseau.');
        } finally {
            btn.disabled = false;
        }
    }

    async regenerateCodes(btn) {
        const pwd = (document.getElementById('totp_manage_password')?.value || '').trim();
        if (!pwd) {
            this.notify(false, 'Saisissez votre mot de passe actuel pour régénérer les codes.');
            return;
        }

        btn.disabled = true;
        try {
            const data = await this.postAction('regenerateRecoveryCodes', { current_passwd_admin: pwd });
            this.notify(Boolean(data.status), data.message || '');
            if (data.status) {
                document.getElementById('totp_manage_password').value = '';
                this.showRecoveryCodes(data.recovery_codes || []);
                const countEl = document.getElementById('totp-recovery-count');
                if (countEl) countEl.textContent = String((data.recovery_codes || []).length);
            }
        } catch (err) {
            console.error(err);
            this.notify(false, 'Erreur réseau.');
        } finally {
            btn.disabled = false;
        }
    }

    async adminReset(btn) {
        if (!confirm('Réinitialiser la 2FA et révoquer les sessions actives de cet administrateur ?')) {
            return;
        }
        btn.disabled = true;
        try {
            const data = await this.postAction('disableTotp');
            this.notify(Boolean(data.status), data.message || '');
            if (data.status) {
                setTimeout(() => window.location.reload(), 1000);
            }
        } catch (err) {
            console.error(err);
            this.notify(false, 'Erreur réseau.');
        } finally {
            btn.disabled = false;
        }
    }

    setEnabledUi(enabled, recoveryCount) {
        const stateDisabled = document.getElementById('totp-state-disabled');
        const stateEnabled  = document.getElementById('totp-state-enabled');
        const badge         = document.getElementById('totp-status-badge');
        const countEl       = document.getElementById('totp-recovery-count');

        if (stateDisabled) stateDisabled.classList.toggle('d-none', enabled);
        if (stateEnabled)  stateEnabled.classList.toggle('d-none', !enabled);
        if (countEl)       countEl.textContent = String(recoveryCount);

        if (badge) {
            if (enabled) {
                badge.className = 'badge bg-success-subtle text-success border border-success-subtle px-3 py-2';
                badge.innerHTML = '<i class="bi bi-shield-check me-1"></i> Activée';
            } else {
                badge.className = 'badge bg-secondary-subtle text-secondary border border-secondary-subtle px-3 py-2';
                badge.innerHTML = '<i class="bi bi-shield-slash me-1"></i> Désactivée';
            }
        }
    }

    showRecoveryCodes(codes) {
        this.lastRecoveryCodes = codes;
        const box  = document.getElementById('totp-recovery-box');
        const list = document.getElementById('totp-recovery-list');
        if (!box || !list || !codes.length) return;

        list.innerHTML = codes
            .map(c => `<div class="col-6 col-sm-3"><div class="bg-white border rounded py-1 px-2 text-center fw-bold">${c}</div></div>`)
            .join('');
        box.classList.remove('d-none');
    }
}

document.addEventListener('DOMContentLoaded', () => {
    new MagixTotpManager();
});
