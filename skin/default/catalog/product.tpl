{extends file="layout.tpl"}

{* --- SEO --- *}
{block name='head:title'}{$seo_title}{/block}
{block name='head:description'}{$seo_desc}{/block}
{block name="head:structured_data"}
    {$product.json_ld|default:'' nofilter}
{/block}
{* --- CSS --- *}
{block name="styleSheet" append}
    {$page_css = ["catalog", "splide.min", "gallery"] scope="parent"}
{/block}

{block name="article:content"}

    {* --- EN-TÊTE --- *}
    <header class="product-header mb-5">

        {* --- FIL D'ARIANE DYNAMIQUE --- *}
        {if !empty($product.cat_name)}
            {$breadcrumbs = [
            ['url' => "{$base_url}{$current_lang.iso_lang}/catalog/", 'label' => {#product_breadcrumb_catalog#}],
            ['url' => $product.url_cat, 'label' => $product.cat_name],
            ['label' => $product.name]
            ]}
        {else}
            {$breadcrumbs = [
            ['url' => "{$base_url}{$current_lang.iso_lang}/catalog/", 'label' => {#product_breadcrumb_catalog#}],
            ['label' => $product.name]
            ]}
        {/if}
        {include file="components/breadcrumbs.tpl" breadcrumbs=$breadcrumbs}

        <div class="row mt-3">
            <div class="col-12 text-center text-lg-start">

                <div class="mb-3 d-flex flex-wrap align-items-center justify-content-center justify-content-lg-start gap-2">

                    {* 1. Le Prix *}
                    {if !empty($product.price_final) && $product.price_final > 0}
                        {if $product.has_promo}
                            <span class="badge bg-danger fs-5 py-2 px-3 shadow-sm">
                                {$product.price_formatted} € {$product.price_suffix}
                            </span>
                            <span class="badge bg-body-tertiary text-muted text-decoration-line-through fs-5 py-2 px-3 border">
                                {$product.price_original_formatted} €
                            </span>
                            <span class="badge bg-warning text-dark fs-6 py-2 px-2 ms-1">
                                -{$product.promo_percent}%
                            </span>
                        {else}
                            <span class="badge bg-primary fs-5 py-2 px-3 shadow-sm">
                                {$product.price_formatted} € {$product.price_suffix}
                            </span>
                        {/if}
                    {/if}

                    {* 2. La Référence (SKU) *}
                    {if !empty($product.reference)}
                        <span class="badge bg-secondary fs-6 fw-normal text-uppercase" title="{#product_ref_title#}">
                            <i class="bi bi-hash me-1"></i> {#product_ref_label#} {$product.reference}
                        </span>
                    {/if}

                    {* 3. Le Code EAN *}
                    {if !empty($product.ean_p)}
                        <span class="badge bg-body-tertiary text-dark border fs-6 fw-normal" title="{#product_ean_title#}">
                            <i class="bi bi-upc-scan me-1"></i> {#product_ean_label#} {$product.ean_p}
                        </span>
                    {/if}

                    {* 4. Disponibilité *}
                    {if !empty($product.availability_p)}
                        {if $product.availability_p === 'InStock'}
                            <span class="badge bg-success bg-opacity-10 text-success fs-6 fw-normal border border-success">
                                <i class="bi bi-check-circle me-1"></i> {#product_stock_in#}
                            </span>
                        {elseif $product.availability_p === 'PreOrder'}
                            <span class="badge bg-warning bg-opacity-10 text-warning-emphasis fs-6 fw-normal border border-warning">
                                <i class="bi bi-bookmark-check me-1"></i> {#product_stock_preorder#}
                            </span>
                        {elseif $product.availability_p === 'OutOfStock'}
                            <span class="badge bg-danger bg-opacity-10 text-danger fs-6 fw-normal border border-danger">
                                <i class="bi bi-x-circle me-1"></i> {#product_stock_out#}
                            </span>
                        {/if}
                    {/if}
                    {hook name="displayProductMeta" product=$product}

                </div>

                <h1 class="display-4 fw-bold text-dark mb-3">{$product.longname|default:$product.name}</h1>

                {*{if !empty($product.resume)}
                    <p class="lead text-muted">{$product.resume}</p>
                {/if}*}
            </div>
        </div>
    </header>

    {* --- CONTENU TEXTE ET GALERIE --- *}
    <section class="product-body mb-5">
        <div class="row">
            <div class="col-lg-{$product.gallery|count > 0 ? '6' : '12'} mb-4">
                <div class="content-formatted">
                    {$product.content|default:'' nofilter}
                </div>
                {* --- CARACTÉRISTIQUES TECHNIQUES (DIMENSIONS & POIDS) --- *}
                {$has_width  = (($product.width_p|default:0) > 0)}
                {$has_height = (($product.height_p|default:0) > 0)}
                {$has_depth  = (($product.depth_p|default:0) > 0)}
                {$has_weight = (($product.weight_p|default:0) > 0)}

                {if $has_width || $has_height || $has_depth || $has_weight}
                    <div class="product-specs mt-4 pt-4 border-top">
                        <h2 class="h6 fw-bold mb-3">{#product_specs_title#}</h2>
                        <div class="row g-2">

                            {if $has_width}
                                <div class="col-6 col-sm-3">
                                    <div class="bg-body-tertiary border rounded p-3 text-center h-100">
                                        <i class="bi bi-arrow-left-right text-muted d-block mb-1 fs-5" aria-hidden="true"></i>
                                        <span class="d-block small text-muted">{#product_width#}</span>
                                        <strong class="text-dark">
                                            {$product.width_p|number_format:2:',':' '|replace:',00':''} cm
                                        </strong>
                                    </div>
                                </div>
                            {/if}

                            {if $has_height}
                                <div class="col-6 col-sm-3">
                                    <div class="bg-body-tertiary border rounded p-3 text-center h-100">
                                        <i class="bi bi-arrow-down-up text-muted d-block mb-1 fs-5" aria-hidden="true"></i>
                                        <span class="d-block small text-muted">{#product_height#}</span>
                                        <strong class="text-dark">
                                            {$product.height_p|number_format:2:',':' '|replace:',00':''} cm
                                        </strong>
                                    </div>
                                </div>
                            {/if}

                            {if $has_depth}
                                <div class="col-6 col-sm-3">
                                    <div class="bg-body-tertiary border rounded p-3 text-center h-100">
                                        <i class="bi bi-arrows-angle-expand text-muted d-block mb-1 fs-5" aria-hidden="true"></i>
                                        <span class="d-block small text-muted">{#product_depth#}</span>
                                        <strong class="text-dark">
                                            {$product.depth_p|number_format:2:',':' '|replace:',00':''} cm
                                        </strong>
                                    </div>
                                </div>
                            {/if}

                            {if $has_weight}
                                <div class="col-6 col-sm-3">
                                    <div class="bg-body-tertiary border rounded p-3 text-center h-100">
                                        <i class="bi bi-box-seam text-muted d-block mb-1 fs-5" aria-hidden="true"></i>
                                        <span class="d-block small text-muted">{#product_weight#}</span>
                                        <strong class="text-dark">
                                            {$product.weight_p|number_format:2:',':' '|replace:',00':''} kg
                                        </strong>
                                    </div>
                                </div>
                            {/if}

                        </div>
                    </div>
                {/if}
                {* --- DOCUMENTS JOINTS --- *}
                {if !empty($product.documents)}
                    <div class="mt-5 pt-4 border-top">
                        <h5 class="mb-3 h6 fw-bold">{#product_docs_title#}</h5>
                        <ul class="list-unstyled">
                            {foreach $product.documents as $doc}
                                <li class="mb-2">
                                    <a href="{$doc.url}" target="_blank" class="text-decoration-none text-primary">
                                        <i class="bi bi-file-earmark-pdf me-2"></i> {$doc.name}
                                    </a>
                                </li>
                            {/foreach}
                        </ul>
                    </div>
                {/if}
            </div>

            {* --- GALERIE D'IMAGES --- *}
            {if isset($product.gallery) && $product.gallery|count > 0}
                <div class="col-lg-6">
                    <div class="c-gallery c-gallery--page">

                        <div class="c-gallery__main shadow-sm rounded mb-3">
                            {foreach $product.gallery as $index => $image}
                                <div class="gallery-main-item {if $index == 0}is-active{/if}" id="main-image-{$index}">
                                    {$zoom_url = $image.original.src|default:$image.default.src}
                                    <a href="{$zoom_url}" class="glightbox" data-gallery="product-gallery" data-title="{$image.title}">
                                        {include file="components/img.tpl" img=$image class="img-fluid w-100"}
                                    </a>
                                </div>
                            {/foreach}
                        </div>

                        {if $product.gallery|count > 1}
                            <div id="thumbnail-slider" class="splide c-gallery__thumbs mt-3">
                                <div class="splide__track">
                                    <ul class="splide__list">
                                        {foreach $product.gallery as $index => $image}
                                            <li class="splide__slide">
                                                <div class="thumb-wrapper p-1">
                                                    {include file="components/img.tpl" img=$image class="img-fluid rounded" size="small"}
                                                </div>
                                            </li>
                                        {/foreach}
                                    </ul>
                                </div>
                            </div>
                        {/if}

                    </div>
                </div>
            {/if}
        </div>
    </section>
    {hook name="displayProductExtraContent" id_product=$product.id}

    {* --- PRODUITS ASSOCIÉS --- *}
    {if isset($product.related) && $product.related|count > 0}
        <section class="product-related mt-5 pt-4 border-top">
            <div class="row">
                <div class="col-12 mb-4">
                    <h2 class="fw-bold text-dark mb-0">{#product_related_title#}</h2>
                </div>
                {include file="catalog/loop/product-grid.tpl" data=$product.related classType="normal"}
            </div>
        </section>
    {/if}
{/block}

{block name="javascript_data"}
    {$page_js = [
    'defer' => ['vendor/splide', 'GalleryManager']
    ] scope="parent"}
{/block}

{block name="javascript" append}
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            if (typeof GalleryManager !== 'undefined') {
                new GalleryManager();
            }
        });
    </script>
{/block}