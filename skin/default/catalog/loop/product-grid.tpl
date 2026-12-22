{strip}
    {if isset($data.id)}
        {$data = [$data]}
    {/if}
    {$lazy = $lazy|default:true}

    {* Suffixe dynamique *}
    {$class = ""}
    {if isset($classType) && $classType != "normal" && $classType != ""}
        {$class = "-$classType"}
    {/if}

    {* Classes supplémentaires et troncature *}
    {$extraClass = $extraClass|default:""}
    {$truncate = $truncate|default:200}
    {* Options d'animation *}
    {$animate = $animate|default:false}
    {* Choix par défaut parmi : fade-up, fade-down, fade-left, fade-right, zoom-in *}
    {$animType = $animType|default:'fade-up'}
    {* Affichage du badge de disponibilité (activable par paramètre d'inclusion) *}
    {if !isset($showAvailability)}
        {$showAvailability = ($mc_settings.show_product_availability.value|default:'0') == '1'}
    {/if}
{/strip}

{if isset($data) && $data|count > 0}
    <div class="product-list{$class} list-grid mb-0 {$extraClass}">
        {foreach $data as $index => $item}
            {$delay = ($index % 5) + 1}
            <div class="product-card{$class}{if $animate} animate-on-scroll {$animType} delay-{$delay}{/if}">
                <div class="figure bg-body transition-hover">
                    <div class="time-figure rounded-top position-relative">
                        {if $item.has_promo}
                            <span class="badge bg-danger position-absolute top-0 start-0 m-2 z-1 shadow-sm">
                                -{$item.promo_percent}%
                            </span>
                        {/if}

                        {if $showAvailability && !empty($item.availability_p)}
                            {if $item.availability_p === 'InStock'}
                                <span class="badge bg-success availability-badge">
                                    <i class="bi bi-check-circle me-1"></i>{#product_stock_in#|default:'En stock'}
                                </span>
                            {elseif $item.availability_p === 'OutOfStock'}
                                <span class="badge bg-danger availability-badge">
                                    <i class="bi bi-x-circle me-1"></i>{#product_stock_out#|default:'Rupture de stock'}
                                </span>
                            {elseif $item.availability_p === 'PreOrder'}
                                <span class="badge bg-warning text-dark availability-badge">
                                    <i class="bi bi-clock me-1"></i>{#product_stock_preorder#|default:'Pré-commande'}
                                </span>
                            {/if}
                        {/if}

                        {include file="components/img.tpl" img=$item.img size="medium" responsiveC=true lazy=$lazy}
                        {if !empty($item.cat_name)}
                            <span class="cat-label small fw-bold">{$item.cat_name}</span>
                        {/if}
                    </div>
                    <div class="desc">
                        <h3>
                            <a href="{$item.url}" class="text-decoration-none stretched-link{* text-reset*}" title="{$item.name}">{$item.name}</a>
                        </h3>
                        {hook name="displayProductCardMeta" product=$item}

                        <p class="mb-0 mt-2">
                            {if !empty($item.resume)}
                                {$item.resume|strip_tags|truncate:$truncate:"..."}
                            {else}
                                {$item.content|strip_tags|truncate:$truncate:"..."}
                            {/if}
                        </p>
                    </div>
                    <div class="product-price flex-column gap-1 mt-2">
                        {if !empty($item.price_final) && $item.price_final > 0}
                            <div class="d-flex align-items-center flex-wrap gap-2">
                                {if $item.has_promo}
                                    <span class="price fw-bold text-danger fs-5">
                                        {$item.price_formatted} € <small class="fs-6">{$item.price_suffix}</small>
                                    </span>
                                    <span class="text-decoration-line-through text-muted small">
                                        {$item.price_original_formatted} €
                                    </span>
                                {else}
                                    <span class="price fw-bold text-primary fs-5">
                                        {$item.price_formatted} € <small class="text-muted fs-6">{$item.price_suffix}</small>
                                    </span>
                                {/if}
                            </div>
                        {/if}
                        <a href="{$item.url}" class="btn btn-main-outline btn-sm w-100 mt-2 position-relative z-2">Voir le produit</a>
                    </div>

                </div>
            </div>
        {/foreach}
    </div>
{/if}