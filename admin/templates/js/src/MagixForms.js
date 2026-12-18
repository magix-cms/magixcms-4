/**
 * Composant de gestion globale des formulaires pour MagixCMS 4
 * Remplace l'ancien globalForm (jQuery) par une approche Vanilla JS / Fetch / Bootstrap 5
 */
class MagixForms {
    constructor(controller) {
        this.controller = controller;
        this.init();
    }

    init() {
        this.initValidation();
        this.initOptionalFields();
        this.initUploadForms(); // L'upload avec barre de progression
        this.initSeoCounters();
    }

    // ==========================================
    // 1. VALIDATION ET SOUMISSION CLASSIQUE (Fetch)
    // ==========================================
    initValidation() {
        const forms = document.querySelectorAll('.validate_form');

        forms.forEach(form => {
            // Empêcher la validation HTML5 par défaut pour utiliser l'UI Bootstrap
            form.setAttribute('novalidate', '');

            form.addEventListener('submit', async (e) => {
                e.preventDefault();

                // Validation HTML5 (required, type="email", etc.)
                if (!form.checkValidity()) {
                    e.stopPropagation();
                    form.classList.add('was-validated');
                    if (typeof MagixToast !== 'undefined') {
                        MagixToast.warning('Veuillez corriger les erreurs dans le formulaire.');
                    }
                    return;
                }

                this.displayLoader(form);
                const formData = new FormData(form);

                // ASTUCE : Si un bouton a déclenché le submit, on l'ajoute manuellement
                if (e.submitter && e.submitter.name) {
                    formData.append(e.submitter.name, e.submitter.value);
                }

                // On injecte automatiquement le hashtoken de la balise meta
                const csrfMeta = document.querySelector('meta[name="csrf-token"]');
                if (csrfMeta && csrfMeta.getAttribute('content')) {
                    formData.set('hashtoken', csrfMeta.getAttribute('content'));
                }

                const url = form.getAttribute('action') || `/admin/index.php?controller=${this.controller}`;
                const method = form.classList.contains('search_form') ? 'GET' : 'POST';

                try {
                    let fetchUrl = url;
                    let fetchOptions = {
                        method: method,
                        headers: { 'X-Requested-With': 'XMLHttpRequest' }
                    };

                    if (method === 'POST') {
                        fetchOptions.body = formData;
                    } else {
                        const params = new URLSearchParams(formData).toString();
                        fetchUrl = `${url}${url.includes('?') ? '&' : '?'}${params}&ajax=true`;
                    }

                    const response = await fetch(fetchUrl, fetchOptions);
                    const data = await response.json();

                    this.removeLoader(form);
                    this.handleSuccessResponse(form, data);

                } catch (error) {
                    this.removeLoader(form);
                    console.error('Erreur Formulaire AJAX:', error);
                    if (typeof MagixToast !== 'undefined') {
                        MagixToast.error('Une erreur réseau est survenue.');
                    }
                }
            });
        });
    }

    // ==========================================
    // 2. GESTION DU RÉSULTAT DU FORMULAIRE
    // ==========================================
    handleSuccessResponse(form, data) {
        // Notification globale
        const msg = data.notify || data.message;
        if (msg && typeof MagixToast !== 'undefined') {
            data.status ? MagixToast.success(msg) : MagixToast.error(msg);
        }

        if (!data.status) return;

        // Interception du traitement par lots (Batch)
        if (data.action === 'start_batch') {
            this.runBatchProcess(data.module, data.attribute);
            return;
        }

        // 🛡️ FIX : On force le rafraîchissement global après installation ou désinstallation d'un plugin
        // Cela évite la désynchronisation du jeton CSRF pour les requêtes AJAX suivantes
        if (data.reload || data.type === 'install_success' || data.type === 'uninstall_success') {
            setTimeout(() => { window.location.reload(); }, 1500);
            return;
        }

        //  AJOUT IMPORTANT : Si le PHP ordonne explicitement une redirection !
        if (data.url || data.redirect) {
            setTimeout(() => { window.location.href = data.redirect || data.url; }, 1500);
            return;
        }
        // --- MISE À JOUR DES URLS PUBLIQUES ---
        if (data.public_urls) {
            for (const [idLang, url] of Object.entries(data.public_urls)) {
                const inputPublic = document.getElementById(`public_url_${idLang}`);
                const inputSlug = document.getElementById(`url_pages_${idLang}`);

                if (inputPublic) inputPublic.value = url;

                // Optionnel : on met aussi à jour le champ slug si le serveur l'a recalculé
                if (inputSlug) {
                    // On extrait le slug de l'url complète pour le remettre dans le champ url_pages
                    const parts = url.split('-');
                    const cleanSlug = parts.slice(1).join('-').replace(/\/$/, '');
                    inputSlug.value = cleanSlug;
                }
            }
        }
        // Routage selon les classes du formulaire
        if (form.classList.contains('search_form')) {
            const tbody = document.querySelector(`#table-${this.controller} tbody`);
            if (tbody && data.result) tbody.innerHTML = data.result;
        }
        else if (form.classList.contains('add_form')) {
            setTimeout(() => { window.location.href = `index.php?controller=${this.controller}`; }, 1500);
        }
        else if (form.classList.contains('add_modal_form')) {
            const modalEl = form.closest('.modal');
            if (modalEl) bootstrap.Modal.getInstance(modalEl).hide();

            const tbody = document.querySelector(`#table-${this.controller} tbody`);
            if (tbody && data.result) {
                tbody.insertAdjacentHTML('afterbegin', data.result);
                const noEntry = document.querySelector('.alert-warning.no-entry');
                if (noEntry) noEntry.classList.add('d-none');
            }
            form.reset();
            form.classList.remove('was-validated');
            // Plus besoin d'appeler initDeleteModals() ici grâce à la nouvelle logique globale
        }
        else if (form.classList.contains('delete_form')) {
            if (data.result && data.result.id) {
                const ids = String(data.result.id).split(',');
                ids.forEach(id => {
                    const row = document.getElementById(`${this.controller}_${id}`);
                    if (row) row.remove();
                });

                const modalEl = document.getElementById('delete_modal');
                if (modalEl) bootstrap.Modal.getInstance(modalEl).hide();
            }
        }
    }
    // ==========================================
    // X. TRAITEMENT PAR LOTS (SERVER-SIDE BATCH)
    // ==========================================
    // ==========================================
    // X. TRAITEMENT PAR LOTS (SERVER-SIDE BATCH)
    // ==========================================
    async runBatchProcess(moduleName, attributeName) {
        const modalEl = document.getElementById('batch-progress-modal');
        const progressBar = document.getElementById('batch-progress-bar');
        const progressText = document.getElementById('batch-progress-text');

        if (!modalEl || !progressBar) {
            console.error('Éléments UI manquants pour la barre de progression Batch.');
            return;
        }

        // 1. Afficher la modale
        const batchModal = new bootstrap.Modal(modalEl, { backdrop: 'static', keyboard: false });
        batchModal.show();

        progressBar.style.width = '0%';
        progressBar.classList.add('progress-bar-animated');
        progressText.textContent = 'Calcul du nombre d\'images...';

        try {
            // 2. Initialisation
            let initData = new FormData();
            initData.append('module', moduleName);
            initData.append('attribute', attributeName);

            // FIX CSRF GLOBAL
            const csrfMeta = document.querySelector('meta[name="csrf-token"]');
            if (csrfMeta && csrfMeta.getAttribute('content')) {
                initData.set('hashtoken', csrfMeta.getAttribute('content'));
            }

            const initRes = await fetch(`/admin/index.php?controller=${this.controller}&action=initBatch`, {
                method: 'POST',
                headers: { 'X-Requested-With': 'XMLHttpRequest' },
                body: initData
            }).then(res => res.json());

            //  CORRECTION ICI : On utilise initRes.total et non initRes.data.total
            if (!initRes.status || initRes.total === 0) {
                progressText.textContent = 'Aucune image à traiter.';
                setTimeout(() => { batchModal.hide(); window.location.reload(); }, 1500);
                return;
            }

            // 3. Lancer la boucle récursive
            await this._loopBatchProcess(moduleName, attributeName, 0, batchModal, progressBar, progressText);

        } catch (error) {
            console.error('Erreur Batch Init:', error);
            progressText.textContent = 'Erreur lors de l\'initialisation.';
            progressBar.classList.replace('bg-primary', 'bg-danger');
        }
    }

    async _loopBatchProcess(moduleName, attributeName, currentOffset, batchModal, progressBar, progressText) {
        try {
            let formData = new FormData();
            formData.append('module', moduleName);
            formData.append('attribute', attributeName);
            formData.append('offset', currentOffset);

            // FIX CSRF GLOBAL
            const csrfMeta = document.querySelector('meta[name="csrf-token"]');
            if (csrfMeta && csrfMeta.getAttribute('content')) {
                formData.set('hashtoken', csrfMeta.getAttribute('content'));
            }

            const res = await fetch(`/admin/index.php?controller=${this.controller}&action=processBatch`, {
                method: 'POST',
                headers: { 'X-Requested-With': 'XMLHttpRequest' },
                body: formData
            }).then(r => r.json());

            //  CORRECTION ICI : On utilise res.finished, res.progress et res.next_offset directement
            if (res.finished) {
                // TERMINÉ !
                progressBar.style.width = '100%';
                progressBar.classList.replace('bg-primary', 'bg-success');
                progressBar.classList.remove('progress-bar-animated');
                progressText.textContent = '100% - Regénération terminée !';

                setTimeout(() => {
                    batchModal.hide();
                    window.location.reload();
                }, 1500);

            } else if (res.progress !== undefined) {
                // EN COURS
                progressBar.style.width = res.progress + '%';
                progressText.textContent = `Traitement en cours : ${res.progress}%`;

                // On rappelle la fonction avec le nouvel offset
                await this._loopBatchProcess(moduleName, attributeName, res.next_offset, batchModal, progressBar, progressText);
            }
        } catch (error) {
            console.error('Erreur boucle Batch:', error);
            progressText.textContent = 'Erreur réseau pendant le traitement. Regénération stoppée.';
            progressBar.classList.replace('bg-primary', 'bg-danger');
        }
    }
    // ==========================================
    // 3. CHAMPS CONDITIONNELS (Optional Fields)
    // ==========================================
    initOptionalFields() {
        const triggers = document.querySelectorAll('.has-optional-fields');

        triggers.forEach(select => {
            select.addEventListener('change', (e) => {
                const selectedOption = e.target.options[e.target.selectedIndex];
                const targetIds = selectedOption.dataset.target;

                Array.from(e.target.options).forEach(opt => {
                    if (opt.dataset.target) {
                        opt.dataset.target.split('|').forEach(id => {
                            const el = document.querySelector(id);
                            if (el && !el.classList.contains('d-none')) {
                                el.classList.add('d-none');
                            }
                        });
                    }
                });

                if (targetIds) {
                    targetIds.split('|').forEach(id => {
                        const el = document.querySelector(id);
                        if (el) el.classList.remove('d-none');
                    });
                }
            });
            select.dispatchEvent(new Event('change'));
        });
    }

    // ==========================================
    // 5. UPLOAD AVEC BARRE DE PROGRESSION (XHR)
    // ==========================================
    // ==========================================
    // 5. UPLOAD AVEC BARRE DE PROGRESSION (XHR)
    // ==========================================
    initUploadForms() {
        const uploadForms = document.querySelectorAll('.upload_form');

        const notifyError = (msg) => {
            if (typeof MagixToast !== 'undefined') {
                MagixToast.error(msg);
            } else {
                alert(msg);
            }
        };

        const hasOversizedFile = (input, limitMb) => {
            if (!input || limitMb <= 0 || !input.files.length) return false;
            const maxBytes = limitMb * 1024 * 1024;
            return Array.from(input.files).some(file => file.size > maxBytes);
        };

        uploadForms.forEach(form => {
            // SÉCURITÉ ANTI-DOUBLON : si le formulaire est déjà initialisé, on arrête
            if (form.dataset.magixInitialized === "true") return;
            form.dataset.magixInitialized = "true";

            const submitBtn = form.querySelector('button[type="submit"]');
            const fileInput = form.querySelector('input[type="file"]');

            // Libellés et limites personnalisables via data-attributes (rétrocompatible images)
            const maxSizeMb = parseFloat(form.dataset.maxSize || '0');
            const uploadLabel = form.dataset.uploadLabel || 'Envoi du fichier...';
            const processingLabel = form.dataset.processingLabel || 'Traitement en cours...';

            let hideProgressTimer = null;

            // 1. Gestion État Bouton + Contrôle taille (compatible single et multiple)
            if (submitBtn && fileInput) {
                if (!fileInput.disabled) {
                    submitBtn.disabled = true;
                    submitBtn.classList.add('disabled');
                }

                fileInput.addEventListener('change', () => {
                    if (fileInput.disabled) return;

                    if (fileInput.files.length > 0) {
                        if (hasOversizedFile(fileInput, maxSizeMb)) {
                            notifyError(`Un fichier est trop volumineux. La limite est de ${maxSizeMb} Mo.`);
                            fileInput.value = '';
                            submitBtn.disabled = true;
                            submitBtn.classList.add('disabled');
                            return;
                        }
                        submitBtn.disabled = false;
                        submitBtn.classList.remove('disabled');
                    } else {
                        submitBtn.disabled = true;
                        submitBtn.classList.add('disabled');
                    }
                });
            }

            // 2. Écouteur Submit
            form.addEventListener('submit', (e) => {
                e.preventDefault();
                e.stopImmediatePropagation();

                // SÉCURITÉ ANTI-DOUBLE CLIC
                if (form.dataset.uploading === "true") return;

                // Un champ file désactivé (ex: mode édition MagixFiles) dispense de l'upload binaire
                const isFileActive = Boolean(fileInput && !fileInput.disabled);

                if (isFileActive && fileInput.files.length === 0) {
                    notifyError('Veuillez sélectionner un fichier.');
                    return;
                }

                if (isFileActive && hasOversizedFile(fileInput, maxSizeMb)) {
                    notifyError(`Un fichier dépasse la limite autorisée (${maxSizeMb} Mo).`);
                    return;
                }

                // Annule un éventuel masquage de barre d'un envoi précédent
                if (hideProgressTimer) {
                    clearTimeout(hideProgressTimer);
                    hideProgressTimer = null;
                }

                // VERROUILLAGE
                form.dataset.uploading = "true";
                if (submitBtn) {
                    submitBtn.disabled = true;
                    submitBtn.classList.add('disabled');
                }

                const formData = new FormData(form);

                // FIX CSRF GLOBAL
                const csrfMeta = document.querySelector('meta[name="csrf-token"]');
                if (csrfMeta && csrfMeta.getAttribute('content')) {
                    formData.set('hashtoken', csrfMeta.getAttribute('content'));
                }

                // Lu dynamiquement au moment du submit (permet de basculer upload <-> update)
                const url = form.getAttribute('action');

                // UI Elements
                const progressContainer = form.querySelector('.progress-container');
                const progressBar = form.querySelector('.progress-bar');
                const progressStatus = form.querySelector('.progress-status');
                const progressPercentage = form.querySelector('.progress-percentage');

                if (isFileActive) {
                    if (progressContainer) progressContainer.classList.remove('d-none');
                    if (progressStatus) {
                        progressStatus.classList.remove('text-danger', 'text-success');
                        progressStatus.classList.add('text-primary');
                        progressStatus.innerHTML = `<i class="bi bi-cloud-arrow-up me-1"></i> ${uploadLabel}`;
                    }
                    if (progressBar) {
                        progressBar.style.width = '0%';
                        progressBar.className = 'progress-bar progress-bar-striped progress-bar-animated bg-primary';
                    }
                    if (progressPercentage) progressPercentage.textContent = '0%';
                }

                const xhr = new XMLHttpRequest();
                xhr.open('POST', url, true);
                xhr.setRequestHeader('X-Requested-With', 'XMLHttpRequest');

                xhr.upload.addEventListener('progress', (event) => {
                    if (isFileActive && event.lengthComputable && progressBar) {
                        const percent = Math.round((event.loaded / event.total) * 100);
                        progressBar.style.width = percent + '%';
                        if (progressPercentage) progressPercentage.textContent = percent + '%';

                        if (progressStatus) {
                            if (percent < 100) {
                                progressStatus.innerHTML = `<i class="bi bi-cloud-arrow-up me-1"></i> ${uploadLabel}`;
                            } else {
                                progressStatus.innerHTML = `<span class="spinner-border spinner-border-sm me-1"></span> ${processingLabel}`;
                            }
                        }
                    }
                });

                const unlockOnError = () => {
                    form.dataset.uploading = "false";
                    if (submitBtn) {
                        submitBtn.disabled = false;
                        submitBtn.classList.remove('disabled');
                    }
                };

                xhr.onload = async () => {
                    form.dataset.uploading = "false";

                    if (xhr.status >= 200 && xhr.status < 300) {
                        try {
                            // Nettoyage de la réponse si des warnings PHP précèdent le JSON
                            let responseText = xhr.responseText;
                            const jsonStart = responseText.indexOf('{');
                            if (jsonStart > -1) responseText = responseText.substring(jsonStart);

                            const data = JSON.parse(responseText);
                            const isSuccess = (
                                data.success === true ||
                                data.success === 1 ||
                                data.status === true ||
                                data.status === 'success'
                            );

                            if (isSuccess) {
                                if (isFileActive) {
                                    if (progressBar) {
                                        progressBar.style.width = '100%';
                                        progressBar.className = 'progress-bar bg-success';
                                    }
                                    if (progressStatus) {
                                        progressStatus.classList.remove('text-primary', 'text-danger');
                                        progressStatus.classList.add('text-success');
                                        progressStatus.innerHTML = '<i class="bi bi-check-circle me-1"></i> Terminé !';
                                    }
                                }

                                if (typeof MagixToast !== 'undefined') {
                                    MagixToast.success(data.notify || data.message || 'Upload réussi.');
                                }

                                // 1. Comportement natif pour les galeries d'images
                                if (form.dataset.editId) {
                                    const targetCtrl = form.dataset.controller || this.controller;
                                    this.refreshImagesBlock(
                                        form.dataset.editId,
                                        form.dataset.targetBlock || 'block-img',
                                        targetCtrl
                                    );
                                }

                                // 2. Événement générique pour les plugins (MagixFiles, MagixDailymotion, MagixBunnyStream...)
                                form.dispatchEvent(new CustomEvent('magix:uploadSuccess', {
                                    detail: data,
                                    bubbles: true
                                }));

                                // Reset uniquement en mode upload pour éviter un flash visuel en mode édition
                                if (isFileActive) {
                                    form.reset();
                                    if (submitBtn) {
                                        submitBtn.disabled = true;
                                        submitBtn.classList.add('disabled');
                                    }

                                    hideProgressTimer = setTimeout(() => {
                                        if (progressContainer) progressContainer.classList.add('d-none');
                                        if (progressBar) progressBar.style.width = '0%';
                                        hideProgressTimer = null;
                                    }, 1500);
                                } else if (submitBtn) {
                                    submitBtn.disabled = false;
                                    submitBtn.classList.remove('disabled');
                                }
                            } else {
                                unlockOnError();
                                this._handleUploadError(
                                    data,
                                    isFileActive ? progressBar : null,
                                    isFileActive ? progressStatus : null
                                );
                            }
                        } catch (err) {
                            console.error("JSON Error:", err, xhr.responseText);
                            unlockOnError();
                            this._handleUploadError(
                                { message: 'Erreur réponse serveur.' },
                                isFileActive ? progressBar : null,
                                isFileActive ? progressStatus : null
                            );
                        }
                    } else {
                        unlockOnError();
                        this._handleUploadError(
                            { message: 'Erreur HTTP ' + xhr.status },
                            isFileActive ? progressBar : null,
                            isFileActive ? progressStatus : null
                        );
                    }
                };

                xhr.onerror = () => {
                    unlockOnError();
                    this._handleUploadError(
                        { message: 'Erreur réseau.' },
                        isFileActive ? progressBar : null,
                        isFileActive ? progressStatus : null
                    );
                };

                xhr.send(formData);
            });
        });
    }


    // Modifiez la signature et le getElementById :
    // Modifiez la signature et l'URL :
    async refreshImagesBlock(editId, targetBlockId = 'block-img', customController = null) {
        if (!editId) return;

        // Détermination du contrôleur final
        const ctrl = customController || this.controller;

        try {
            // Utilisation de la variable ctrl au lieu de this.controller
            const response = await fetch(`/admin/index.php?controller=${ctrl}&edit=${editId}&action=getImages`, {
                headers: { 'X-Requested-With': 'XMLHttpRequest' }
            });
            const data = await response.json();

            const blockImg = document.getElementById(targetBlockId);
            if (blockImg && data.result) {
                blockImg.innerHTML = data.result;
                document.dispatchEvent(new Event('magix:imagesReloaded'));
            }
        } catch (error) {
            console.error('Erreur de rafraîchissement des images', error);
        }
    }

    _handleUploadError(data, progressBar, progressStatus) {
        const errorMsg = (data && (data.message || data.notify)) || 'Erreur inconnue';

        if (progressBar) {
            progressBar.className = 'progress-bar bg-danger';
        }
        if (progressStatus) {
            progressStatus.classList.remove('text-primary', 'text-success');
            progressStatus.classList.add('text-danger');
            progressStatus.innerHTML = '<i class="bi bi-exclamation-triangle me-1"></i> ';
            progressStatus.appendChild(document.createTextNode(errorMsg));
        }
        if (typeof MagixToast !== 'undefined') {
            MagixToast.error(errorMsg);
        } else {
            alert(errorMsg);
        }
    }

    // ==========================================
    // 6. UTILITAIRES VISUELS (Loaders)
    // ==========================================
    displayLoader(form) {
        const btn = form.querySelector('button[type="submit"]');
        if (btn && !btn.dataset.originalText) {
            btn.dataset.originalText = btn.innerHTML;
            btn.disabled = true;
            btn.innerHTML = `<span class="spinner-border spinner-border-sm" role="status" aria-hidden="true"></span> Traitement...`;
        }
    }

    removeLoader(form) {
        const btn = form.querySelector('button[type="submit"]');
        if (btn && btn.dataset.originalText) {
            btn.innerHTML = btn.dataset.originalText;
            btn.disabled = false;
            delete btn.dataset.originalText;
        }
    }

    // 7 SEO
    // Dans le constructor, ajoute : this.initSeoCounters();

    /*initSeoCounters() {
        const seoInputs = document.querySelectorAll('.seo-counter');

        seoInputs.forEach(input => {
            const target = document.querySelector(input.dataset.target);
            const maxLength = input.getAttribute('maxlength') || 180;

            if (target) {
                const updateCounter = () => {
                    const len = input.value.length;
                    target.textContent = `${len} / ${maxLength}`;

                    // Change de couleur si on approche de la limite
                    if (len > maxLength * 0.9) {
                        target.classList.replace('bg-success', 'bg-danger');
                    } else {
                        target.classList.replace('bg-danger', 'bg-success');
                    }
                };

                input.addEventListener('input', updateCounter);
                updateCounter(); // Initialisation
            }
        });
    }*/
    initSeoCounters() {
        const seoInputs = document.querySelectorAll('.seo-counter');

        seoInputs.forEach(input => {
            const target = document.querySelector(input.dataset.target);
            // On récupère la limite (mots ou caractères)
            const maxLimit = parseInt(input.getAttribute('data-max')) || 70;
            const isWordMode = input.classList.contains('count-words');

            if (target) {
                const updateCounter = () => {
                    let currentCount;

                    if (isWordMode) {
                        // Compter les mots : on nettoie les espaces et on split
                        const words = input.value.trim().split(/\s+/);
                        currentCount = input.value.trim() === '' ? 0 : words.length;
                    } else {
                        // Mode classique : caractères
                        currentCount = input.value.length;
                    }

                    target.textContent = `${currentCount} / ${maxLimit}`;

                    // Gestion des couleurs (Rouge si on dépasse la limite)
                    if (currentCount > maxLimit) {
                        target.classList.replace('bg-success', 'bg-danger');
                    } else if (currentCount > maxLimit * 0.9) {
                        // Orange/Warning si on approche (optionnel)
                        target.classList.add('bg-warning');
                        target.classList.remove('bg-success', 'bg-danger');
                    } else {
                        target.classList.replace('bg-danger', 'bg-success');
                        target.classList.remove('bg-warning');
                    }
                };

                input.addEventListener('input', updateCounter);
                updateCounter(); // Initialisation au chargement
            }
        });
    }
}