<?php

declare(strict_types=1);

namespace App\Backend\Controller;

use App\Backend\Db\CompanyDb;
use Magepattern\Component\HTTP\Request;

class CompanyController extends BaseController
{
    private const ALLOWED_KEYS = [
        'name', 'type', 'eshop', 'tva', 'adress', 'street', 'postcode', 'city',
        'mail', 'click_to_mail', 'crypt_mail', 'phone', 'mobile', 'click_to_call',
        'fax', 'languages', 'facebook', 'twitter', 'instagram', 'linkedin',
        'youtube', 'github', 'tiktok', 'openinghours'
    ];

    private const SOCIAL_KEYS = [
        'facebook', 'twitter', 'instagram', 'linkedin', 'youtube', 'github', 'tiktok'
    ];

    private const BOOL_KEYS = [
        'eshop', 'click_to_mail', 'crypt_mail', 'click_to_call', 'openinghours'
    ];

    private const COMPANY_TYPES = [
        'org'    => ['schema' => 'Organization',      'label' => 'Organisation'],
        'locb'   => ['schema' => 'LocalBusiness',     'label' => 'Entreprise locale'],
        'corp'   => ['schema' => 'Corporation',       'label' => 'Société commerciale'],
        'store'  => ['schema' => 'Store',             'label' => 'Magasin'],
        'food'   => ['schema' => 'FoodEstablishment', 'label' => 'Restaurant'],
        'place'  => ['schema' => 'Place',             'label' => 'Lieu'],
        'person' => ['schema' => 'Person',            'label' => 'Personne physique']
    ];

    public function __construct()
    {
        parent::__construct();
    }

    public function run(): void
    {
        $db = new CompanyDb();

        if (Request::isMethod('POST')) {
            $this->processSave($db);
            return;
        }

        $companyData = $db->getCompanyInfo();

        $this->view->assign([
            'company_data'  => $companyData,
            'company_types' => self::COMPANY_TYPES,
            'hashtoken'     => $this->session->getToken()
        ]);

        $this->view->display('company/index.tpl');
    }

    private function processSave(CompanyDb $db): void
    {
        $token = (string)($_POST['hashtoken'] ?? '');
        if (!$this->session->validateToken($token)) {
            $this->jsonResponse(false, 'Session expirée.');
        }

        $rawData = $_POST['company'] ?? [];
        if (empty($rawData) || !is_array($rawData)) {
            $this->jsonResponse(false, 'Aucune donnée reçue.');
        }

        $filteredData = [];

        foreach ($rawData as $key => $value) {
            $key = (string)$key;
            if (!in_array($key, self::ALLOWED_KEYS, true)) {
                continue;
            }

            $cleanValue = trim(strip_tags((string)$value));

            if (in_array($key, self::BOOL_KEYS, true)) {
                $filteredData[$key] = ($cleanValue === '1') ? '1' : '0';
                continue;
            }

            if ($key === 'type') {
                $filteredData[$key] = array_key_exists($cleanValue, self::COMPANY_TYPES) ? $cleanValue : 'org';
                continue;
            }

            if (in_array($key, self::SOCIAL_KEYS, true) && preg_match('/^(javascript|vbscript|data):/i', $cleanValue)) {
                $cleanValue = '';
            }

            $filteredData[$key] = mb_substr($cleanValue, 0, 255, 'UTF-8');
        }

        if (empty($filteredData)) {
            $this->jsonResponse(false, 'Aucune donnée valide reçue.');
        }

        try {
            $db->updateAllInfos($filteredData);
            $this->jsonResponse(true, 'Configuration mise à jour avec succès.');
        } catch (\Throwable $e) {
            $this->logger->log($e->getMessage(), 'sql', 'error');
            $this->jsonResponse(false, 'Erreur lors de la mise à jour.');
        }
    }
}