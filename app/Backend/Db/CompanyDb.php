<?php

declare(strict_types=1);

namespace App\Backend\Db;

use Magepattern\Component\Database\QueryBuilder;

class CompanyDb extends BaseDb
{
    /**
     * Récupère toutes les infos sous forme de tableau associatif [ 'mail' => '...', 'phone' => '...' ]
     */
    public function getCompanyInfo(): array
    {
        $qb = new QueryBuilder();
        $qb->select(['name_info', 'value_info'])
            ->from('mc_company_info');

        $results = $this->executeAll($qb);
        $config = [];

        if ($results) {
            foreach ($results as $row) {
                $config[$row['name_info']] = $row['value_info'];
            }
        }

        return $config;
    }

    /**
     * Met à jour une valeur spécifique ou l'insère si la clé n'existe pas encore en base
     */
    public function updateInfo(string $key, ?string $value): bool
    {
        $qbCheck = new QueryBuilder();
        $qbCheck->select(['id_info'])
            ->from('mc_company_info')
            ->where('name_info = :name', ['name' => $key]);

        $exists = $this->executeRow($qbCheck);
        $qb = new QueryBuilder();

        if ($exists) {
            $qb->update('mc_company_info', ['value_info' => $value])
                ->where('name_info = :name', ['name' => $key]);
            return $this->executeUpdate($qb);
        }

        $qb->insert('mc_company_info', [
            'name_info'  => $key,
            'value_info' => $value
        ]);

        return $this->executeInsert($qb);
    }

    /**
     * Met à jour tout un tableau de configuration d'un coup
     */
    public function updateAllInfos(array $data): void
    {
        foreach ($data as $key => $value) {
            $cleanValue = trim(strip_tags((string)$value));
            $this->updateInfo((string)$key, $cleanValue !== '' ? $cleanValue : null);
        }
    }
}