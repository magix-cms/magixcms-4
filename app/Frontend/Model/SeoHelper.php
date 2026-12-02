<?php
declare(strict_types=1);

namespace App\Frontend\Model;

class SeoHelper
{
    public const COMPANY_TYPES = [
        'org'    => 'Organization',
        'locb'   => 'LocalBusiness',
        'corp'   => 'Corporation',
        'store'  => 'Store',
        'food'   => 'FoodEstablishment',
        'place'  => 'Place',
        'person' => 'Person'
    ];

    public const SOCIAL_KEYS = [
        'facebook', 'twitter', 'instagram', 'linkedin', 'youtube', 'github', 'tiktok'
    ];

    private const JSON_FLAGS = JSON_UNESCAPED_SLASHES
    | JSON_UNESCAPED_UNICODE
    | JSON_HEX_TAG
    | JSON_HEX_AMP
    | JSON_HEX_APOS
    | JSON_HEX_QUOT;

    private static string $globalLogoUrl = '';

    /**
     * Mémorise l'URL absolue du logo actif (alimentée par BaseController::initGlobalData)
     */
    public static function setLogoUrl(string $logoUrl): void
    {
        self::$globalLogoUrl = trim($logoUrl);
    }

    public static function getWebSiteId(string $siteUrl): string
    {
        return rtrim($siteUrl, '/') . '/#website';
    }

    public static function getOrganizationId(string $siteUrl): string
    {
        return rtrim($siteUrl, '/') . '/#organization';
    }

    public static function getCompanyType(array $companyInfo): string
    {
        return self::COMPANY_TYPES[$companyInfo['type'] ?? 'org'] ?? 'Organization';
    }

    public static function getSocialUrls(array $companyInfo): array
    {
        $sameAs = [];
        foreach (self::SOCIAL_KEYS as $key) {
            if (!empty($companyInfo[$key])) {
                $sameAs[] = trim((string)$companyInfo[$key]);
            }
        }
        return $sameAs;
    }

    public static function resolveLogoUrl(string $siteUrl, string $logoUrl = ''): string
    {
        $candidate = trim($logoUrl !== '' ? $logoUrl : self::$globalLogoUrl);
        $baseUrl = rtrim($siteUrl, '/');

        if ($candidate !== '') {
            if (preg_match('#^https?://#i', $candidate)) {
                return $candidate;
            }
            return $baseUrl . '/' . ltrim($candidate, '/');
        }

        foreach (['img/logo/l_logo-1.png', 'img/logo/logo.png'] as $fallbackPath) {
            if (defined('ROOT_DIR') && file_exists(ROOT_DIR . $fallbackPath)) {
                return $baseUrl . '/' . $fallbackPath;
            }
        }

        return '';
    }

    /**
     * Référence légère vers l'entité globale (#organization) pour les schémas métier (WebPage, NewsArticle, Event...)
     */
    public static function buildPublisherReference(string $siteUrl, array $companyInfo = [], bool $includeLogo = false): array
    {
        $publisher = [
            '@id'   => self::getOrganizationId($siteUrl),
            '@type' => self::getCompanyType($companyInfo),
            'name'  => $companyInfo['name'] ?? ''
        ];

        if ($includeLogo) {
            $logoUrl = self::resolveLogoUrl($siteUrl);
            if ($logoUrl !== '') {
                $publisher['logo'] = [
                    '@type' => 'ImageObject',
                    'url'   => $logoUrl
                ];
            }
        }

        return $publisher;
    }

    /**
     * Génère le JSON-LD global du site (@graph : WebSite + Organization/LocalBusiness + sameAs)
     * Chargé sur toutes les pages (core + plugins frontend) via layout.tpl
     */
    public static function generateGlobalGraphJsonLd(
        string $siteName,
        string $siteUrl,
        string $isoLang,
        string $seoDesc,
        array $companyInfo,
        string $logoUrl = ''
    ): string {
        $baseUrl     = rtrim($siteUrl, '/') . '/';
        $companyType = self::getCompanyType($companyInfo);
        $entityName  = !empty($companyInfo['name']) ? $companyInfo['name'] : $siteName;
        $resolvedLogo = self::resolveLogoUrl($siteUrl, $logoUrl);

        $organization = [
            '@type' => $companyType,
            '@id'   => self::getOrganizationId($siteUrl),
            'name'  => $entityName,
            'url'   => $baseUrl
        ];

        if ($resolvedLogo !== '') {
            $organization['logo'] = [
                '@type' => 'ImageObject',
                'url'   => $resolvedLogo
            ];
        }

        if (!empty($companyInfo['street']) || !empty($companyInfo['city'])) {
            $organization['address'] = [
                '@type'           => 'PostalAddress',
                'streetAddress'   => $companyInfo['street'] ?? '',
                'postalCode'      => $companyInfo['postcode'] ?? '',
                'addressLocality' => $companyInfo['city'] ?? '',
                'addressCountry'  => $companyInfo['country'] ?? 'BE'
            ];
        }

        if (!empty($companyInfo['phone'])) {
            $organization['telephone'] = $companyInfo['phone'];
        } elseif (!empty($companyInfo['mobile'])) {
            $organization['telephone'] = $companyInfo['mobile'];
        }

        if (!empty($companyInfo['mail'])) {
            $organization['email'] = $companyInfo['mail'];
        }

        if (!empty($organization['telephone'])) {
            $contactPoint = [
                '@type'       => 'ContactPoint',
                'telephone'   => $organization['telephone'],
                'contactType' => 'customer service'
            ];
            if (!empty($organization['email'])) {
                $contactPoint['email'] = $organization['email'];
            }
            $organization['contactPoint'] = [$contactPoint];
        }

        if (!empty($companyInfo['tva'])) {
            $organization['vatID'] = $companyInfo['tva'];
        }

        $sameAs = self::getSocialUrls($companyInfo);
        if (!empty($sameAs)) {
            $organization['sameAs'] = $sameAs;
        }

        $website = [
            '@type'      => 'WebSite',
            '@id'        => self::getWebSiteId($siteUrl),
            'url'        => $baseUrl,
            'name'       => $entityName,
            'inLanguage' => $isoLang,
            'publisher'  => ['@id' => self::getOrganizationId($siteUrl)]
        ];

        if ($seoDesc !== '') {
            $website['description'] = $seoDesc;
        }

        $schema = [
            '@context' => 'https://schema.org',
            '@graph'   => [$website, $organization]
        ];

        return self::encodeScript($schema);
    }

    /**
     * Alias rétrocompatible
     */
    public static function generateHomeGraphJsonLd(string $siteName, string $siteUrl, string $isoLang, string $seoDesc, array $companyInfo): string
    {
        return self::generateGlobalGraphJsonLd($siteName, $siteUrl, $isoLang, $seoDesc, $companyInfo);
    }

    /**
     * Génère un JSON-LD de type ItemList pour n'importe quel tableau d'items formatés.
     */
    public static function generateItemListJsonLd(array $formattedItems): string
    {
        if (empty($formattedItems)) {
            return '';
        }

        $elements = [];
        $position = 1;

        foreach ($formattedItems as $item) {
            if (!empty($item['url']) && !empty($item['name'])) {
                $elements[] = [
                    '@type'    => 'ListItem',
                    'position' => $position,
                    'url'      => $item['url'],
                    'name'     => trim(html_entity_decode(stripslashes((string)$item['name']), ENT_QUOTES, 'UTF-8'))
                ];
                $position++;
            }
        }

        if (empty($elements)) {
            return '';
        }

        return self::encodeScript([
            '@context'        => 'https://schema.org',
            '@type'           => 'ItemList',
            'itemListElement' => $elements
        ]);
    }

    /**
     * Génère un JSON-LD minimal WebSite (conservé pour rétrocompatibilité)
     */
    public static function generateWebSiteJsonLd(string $siteName, string $siteUrl): string
    {
        return self::encodeScript([
            '@context' => 'https://schema.org',
            '@type'    => 'WebSite',
            'name'     => $siteName,
            'url'      => rtrim($siteUrl, '/') . '/'
        ]);
    }

    /**
     * Génère le JSON-LD FAQPage de manière universelle
     */
    public static function generateFaqJsonLd(array $data): string
    {
        if (empty($data)) {
            return '';
        }

        $mainEntity = [];

        foreach ($data as $item) {
            $question = $item['question'] ?? '';
            $answer   = $item['answer'] ?? '';

            if (!empty($question) && !empty($answer)) {
                $cleanQuestion = trim((string)preg_replace('/\s+/', ' ', html_entity_decode(stripslashes(strip_tags((string)$question)), ENT_QUOTES, 'UTF-8')));
                $cleanAnswer   = trim((string)preg_replace('/\s+/', ' ', html_entity_decode(stripslashes(strip_tags((string)$answer)), ENT_QUOTES, 'UTF-8')));

                $mainEntity[] = [
                    '@type'          => 'Question',
                    'name'           => $cleanQuestion,
                    'acceptedAnswer' => [
                        '@type' => 'Answer',
                        'text'  => $cleanAnswer
                    ]
                ];
            }
        }

        if (empty($mainEntity)) {
            return '';
        }

        return self::encodeScript([
            '@context'   => 'https://schema.org',
            '@type'      => 'FAQPage',
            'mainEntity' => $mainEntity
        ]);
    }

    private static function encodeScript(array $schema): string
    {
        return '<script type="application/ld+json">' . "\n"
            . json_encode($schema, self::JSON_FLAGS)
            . "\n" . '</script>';
    }
}