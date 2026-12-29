{extends file="layout.tpl"}

{block name='head:title'}Gestion des Plugins{/block}

{block name='article'}
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h1 class="h3 mb-0 text-gray-800">
            <i class="bi bi-puzzle me-2"></i> Extensions & Plugins
        </h1>
    </div>

    <div class="card shadow-sm border-0">
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="bg-light text-muted small text-uppercase">
                    <tr>
                        <th class="ps-4">Plugin / Version</th>
                        <th class="text-center">Type</th>
                        <th class="text-center">Cibles Core</th>
                        <th class="text-center">Statut</th>
                        <th class="text-end pe-4">Actions</th>
                    </tr>
                    </thead>
                    <tbody>
                    {foreach $plugins_list as $plugin}
                        <tr>
                            <td class="ps-4">
                                <div class="fw-bold text-dark">{$plugin.name}</div>
                                <small class="text-muted">v{$plugin.version}</small>
                            </td>

                            <td class="text-center">
                                {assign var="p_type" value=$plugin.type|default:'backend'}

                                {if $p_type == 'backend'}
                                    <span class="badge bg-secondary bg-opacity-10 text-secondary border border-secondary-subtle px-2 py-1" title="Outil d'administration (Invisible côté public)">
                                        <i class="bi bi-gear-fill me-1"></i> Backend
                                    </span>
                                {elseif $p_type == 'widget'}
                                    <span class="badge bg-info bg-opacity-10 text-info border border-info-subtle px-2 py-1" title="Composant d'interface (S'accroche via les Hooks)">
                                        <i class="bi bi-puzzle-fill me-1"></i> Widget
                                    </span>
                                {elseif $p_type == 'frontend'}
                                    <span class="badge bg-primary bg-opacity-10 text-primary border border-primary-subtle px-2 py-1" title="Application publique (Possède sa propre URL)">
                                        <i class="bi bi-window-sidebar me-1"></i> Frontend
                                    </span>
                                {elseif $p_type == 'hybrid'}
                                    <span class="badge bg-warning bg-opacity-10 text-warning border border-warning-subtle px-2 py-1" title="Plugin complet (Page publique + Widgets)">
                                        <i class="bi bi-layers-fill me-1"></i> Hybride
                                    </span>
                                {elseif $p_type == 'addon'}
                                    <span class="badge bg-success bg-opacity-10 text-success border border-success-subtle px-2 py-1" title="Extension pour un autre plugin (Ex: Module de paiement)">
                                        <i class="bi bi-plug-fill me-1"></i> Addon
                                    </span>
                                {else}
                                    <span class="badge bg-light text-dark border">
                                        {$p_type|escape}
                                    </span>
                                {/if}
                            </td>

                            <td class="text-center">
                                {if $p_type == 'addon'}
                                    {if !empty($plugin.addon_target)}
                                        <span class="text-muted small fst-italic">Lié à <strong>{$plugin.addon_target|escape}</strong></span>
                                    {else}
                                        <span class="text-muted small fst-italic">Lié à un autre plugin</span>
                                    {/if}
                                {else}
                                    <div class="d-flex justify-content-center gap-2">
                                        <i class="bi bi-house-door {if isset($plugin.home) && $plugin.home}text-primary{else}text-light{/if}" title="Home"></i>
                                        <i class="bi bi-person-badge {if isset($plugin.about) && $plugin.about}text-primary{else}text-light{/if}" title="About"></i>
                                        <i class="bi bi-file-earmark-text {if isset($plugin.pages) && $plugin.pages}text-primary{else}text-light{/if}" title="Pages"></i>
                                        <i class="bi bi-newspaper {if isset($plugin.news) && $plugin.news}text-primary{else}text-light{/if}" title="News"></i>
                                        <i class="bi bi-collection {if isset($plugin.catalog) && $plugin.catalog}text-primary{else}text-light{/if}" title="Catalog"></i>
                                        <i class="bi bi-folder {if isset($plugin.category) && $plugin.category}text-primary{else}text-light{/if}" title="Category"></i>
                                        <i class="bi bi-box-seam {if isset($plugin.product) && $plugin.product}text-primary{else}text-light{/if}" title="Product"></i>
                                        <i class="bi bi-search {if isset($plugin.seo) && $plugin.seo}text-primary{else}text-light{/if}" title="SEO"></i>
                                    </div>
                                {/if}
                            </td>

                            <td class="text-center">
                                {if $plugin.is_installed}
                                    <span class="badge bg-success-soft text-success px-3">
                                        <i class="bi bi-check-circle-fill me-1"></i> Installé
                                    </span>
                                {else}
                                    <span class="badge bg-warning-soft text-warning px-3">
                                        <i class="bi bi-cloud-download me-1"></i> Disponible
                                    </span>
                                {/if}
                            </td>
                            <td class="text-end pe-4">
                                {if $plugin.is_installed}
                                    <div class="btn-group btn-group-sm">
                                        {if !isset($plugin.has_config) || $plugin.has_config == 1}
                                            <a href="index.php?controller={$plugin.name}" class="btn btn-outline-secondary" title="Configurer">
                                                <i class="bi bi-gear"></i>
                                            </a>
                                        {/if}

                                        <button type="button" class="btn btn-outline-danger btn-uninstall-plugin" data-plugin="{$plugin.name}" title="Désinstaller">
                                            <i class="bi bi-trash"></i>
                                        </button>
                                    </div>
                                {else}
                                    <button type="button" class="btn btn-sm btn-primary px-3 btn-install-plugin" data-plugin="{$plugin.name}">
                                        <i class="bi bi-plus-lg me-1"></i> Installer
                                    </button>
                                {/if}
                            </td>
                        </tr>
                    {/foreach}
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    {* Modale de confirmation *}
    <div class="modal fade" id="pluginConfirmModal" tabindex="-1" aria-labelledby="pluginModalTitle" aria-hidden="true">
        {* ... (reste du code de la modale inchangé) ... *}
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content border-0 shadow">
                <div class="modal-header bg-light border-bottom-0">
                    <h5 class="modal-title fw-bold" id="pluginModalTitle">Confirmation</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body fs-5" id="pluginModalBody">
                </div>
                <div class="modal-footer border-top-0 bg-light">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Annuler</button>
                    <button type="button" class="btn btn-primary px-4" id="pluginModalConfirmBtn">Confirmer</button>
                </div>
            </div>
        </div>
    </div>
{/block}

{block name="javascripts" append}
    <script src="{$site_url}/{$baseadmin}/templates/js/MagixPlugins.min.js?v={$smarty.now}"></script>
{/block}