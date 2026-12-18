<?php

declare(strict_types=1);

namespace App\Backend\Model;

use App\Component\Hook\HookManager;
use Magepattern\Component\Database\QueryBuilder;
use Magepattern\Component\Database\QueryHelper;

/**
 * Moteur générique de surcharge des listings principaux de l'administration.
 *
 * Destiné uniquement aux listings primaires (Product, Category, Pages, News, About...).
 * Ne doit pas être utilisé sur les sous-listes secondaires (ex: produits associés, sous-pages).
 */
class AdminListExtender
{
    /** @var array<string, array> Cache mémoire par requête HTTP */
    private static array $cache = [];

    /**
     * Récupère les extensions déclarées par les plugins pour une entité, triées par priorité croissante.
     * Convention de hook : entity = 'product' => 'extendAdminProductList'.
     */
    public static function getExtensions(string $entity): array
    {
        $hookName = 'extendAdmin' . ucfirst($entity) . 'List';

        if (!isset(self::$cache[$hookName])) {
            $extensions = HookManager::triggerFilter($hookName, []);
            $extensions = is_array($extensions) ? $extensions : [];

            // Tri stable par priorité croissante (défaut : 10)
            usort($extensions, static function ($a, $b): int {
                $prioA = is_array($a) ? (int)($a['priority'] ?? 10) : 10;
                $prioB = is_array($b) ? (int)($b['priority'] ?? 10) : 10;
                return $prioA <=> $prioB;
            });

            self::$cache[$hookName] = $extensions;
        }

        return self::$cache[$hookName];
    }

    /**
     * Enrichit et réordonne les colonnes ($rawScheme, $targetColumns, $associations).
     * La colonne $idColumn est toujours verrouillée en position 0.
     */
    public static function extendScheme(
        string $entity,
        string $idColumn,
        array &$rawScheme,
        array &$targetColumns,
        array &$associations
    ): void {
        $extensions = self::getExtensions($entity);
        if (empty($extensions)) {
            return;
        }

        // 1. Verrouillage de la colonne ID en première position
        $idEntry = isset($associations[$idColumn]) ? [$idColumn => $associations[$idColumn]] : [];
        $secondary = $associations;
        unset($secondary[$idColumn]);

        $existingRawCols = array_column($rawScheme, 'column');

        // 2. Ajout, repositionnement relatif et modification des colonnes secondaires
        foreach ($extensions as $ext) {
            if (!is_array($ext)) {
                continue;
            }

            // Ajustements sur des colonnes existantes (titre, classes CSS, champ de recherche...)
            if (!empty($ext['modify']) && is_array($ext['modify'])) {
                foreach ($ext['modify'] as $colName => $override) {
                    if ($colName === $idColumn || !isset($secondary[$colName]) || !is_array($override)) {
                        continue;
                    }
                    $secondary[$colName] = array_merge($secondary[$colName], $override);
                }
            }

            // Ajout ou déplacement relatif de colonnes secondaires
            if (!empty($ext['columns']) && is_array($ext['columns'])) {
                foreach ($ext['columns'] as $colName => $def) {
                    if ($colName === $idColumn || !is_array($def)) {
                        continue;
                    }

                    if (!in_array($colName, $existingRawCols, true)) {
                        $rawScheme[] = [
                            'column' => $colName,
                            'type'   => $def['sql_type'] ?? 'varchar(255)'
                        ];
                        $existingRawCols[] = $colName;
                    }

                    if (!in_array($colName, $targetColumns, true)) {
                        $targetColumns[] = $colName;
                    }

                    if (isset($secondary[$colName])) {
                        $colConfig = (!empty($def['config']) && is_array($def['config']))
                            ? array_merge($secondary[$colName], $def['config'])
                            : $secondary[$colName];
                    } else {
                        $colConfig = (!empty($def['config']) && is_array($def['config']))
                            ? $def['config']
                            : ['title' => $colName, 'type' => 'text'];
                    }

                    unset($secondary[$colName]);

                    $secondary = self::insertRelative(
                        $secondary,
                        $colName,
                        $colConfig,
                        $idColumn,
                        $def['after'] ?? null,
                        $def['before'] ?? null
                    );
                }
            }
        }

        // 3. Masquage optionnel de colonnes secondaires (jamais l'ID)
        foreach ($extensions as $ext) {
            if (!empty($ext['hide']) && is_array($ext['hide'])) {
                foreach ($ext['hide'] as $colToHide) {
                    if ($colToHide !== $idColumn) {
                        unset($secondary[$colToHide]);
                    }
                }
            }
        }

        // 4. Réordonnancement global non destructif (la priorité la plus élevée gagne)
        $customOrder = null;
        foreach ($extensions as $ext) {
            if (!empty($ext['order']) && is_array($ext['order'])) {
                $customOrder = $ext['order'];
            }
        }

        if ($customOrder !== null) {
            $reordered = [];
            foreach ($customOrder as $colName) {
                if ($colName !== $idColumn && isset($secondary[$colName])) {
                    $reordered[$colName] = $secondary[$colName];
                    unset($secondary[$colName]);
                }
            }
            // Toute colonne non listée (core ou issue d'un autre plugin) est conservée à la fin
            $secondary = $reordered + $secondary;
        }

        // 5. Réassemblage final avec l'ID garanti en tête
        $associations = $idEntry + $secondary;
    }

    /**
     * Injecte les clauses SQL (SELECT, JOIN, WHERE) et les filtres de recherche ($search).
     * Par défaut, le tri SQL (ORDER BY) du core n'est pas modifié, sauf si 'override_order' => true.
     */
    public static function extendQuery(string $entity, QueryBuilder $qb, array $search = []): void
    {
        $extensions = self::getExtensions($entity);
        if (empty($extensions)) {
            return;
        }

        $paramIndex = 1;

        foreach ($extensions as $ext) {
            if (!is_array($ext)) {
                continue;
            }

            if (!empty($ext['extendQueryParams']) && is_array($ext['extendQueryParams'])) {
                $queryParams = $ext['extendQueryParams'];
                $overrideOrder = !empty($ext['override_order']);

                if ($overrideOrder && !empty($queryParams['order'])) {
                    $qb->clearOrderBy();
                } else {
                    // Comportement par défaut : on préserve l'ORDER BY du contrôleur core
                    unset($queryParams['order']);
                }

                QueryHelper::applyExtendParams($qb, $queryParams);
            }

            if (!empty($search) && !empty($ext['search']) && is_array($ext['search'])) {
                foreach ($ext['search'] as $searchKey => $rule) {
                    if (!isset($search[$searchKey]) || $search[$searchKey] === '') {
                        continue;
                    }

                    $value = $search[$searchKey];
                    $paramName = 'ext_s_' . $paramIndex++;

                    if (is_callable($rule)) {
                        $rule($qb, $value, $paramName);
                        continue;
                    }

                    if (is_array($rule) && !empty($rule['column'])) {
                        $column = (string)$rule['column'];
                        $operator = strtoupper((string)($rule['operator'] ?? 'LIKE'));

                        if (!in_array($operator, ['=', 'LIKE', '>', '<', '>=', '<='], true)) {
                            $operator = 'LIKE';
                        }

                        $bindValue = ($operator === 'LIKE') ? '%' . $value . '%' : $value;
                        $qb->where("{$column} {$operator} :{$paramName}", [$paramName => $bindValue]);
                    }
                }
            }
        }
    }

    /**
     * Applique les formateurs de lignes optionnels déclarés par les plugins avant l'affichage Smarty.
     */
    public static function formatRows(string $entity, array $rows): array
    {
        $extensions = self::getExtensions($entity);
        if (empty($extensions) || empty($rows)) {
            return $rows;
        }

        $formatters = [];
        foreach ($extensions as $ext) {
            if (isset($ext['formatRow']) && is_callable($ext['formatRow'])) {
                $formatters[] = $ext['formatRow'];
            }
        }

        if (empty($formatters)) {
            return $rows;
        }

        foreach ($rows as &$row) {
            foreach ($formatters as $formatter) {
                $row = $formatter($row);
            }
        }
        unset($row);

        return $rows;
    }

    private static function insertRelative(
        array $columns,
        string $key,
        array $value,
        string $idColumn,
        ?string $after,
        ?string $before
    ): array {
        if ($after === $idColumn || $before === $idColumn) {
            return [$key => $value] + $columns;
        }

        $result = [];
        $inserted = false;

        foreach ($columns as $k => $v) {
            if ($before !== null && $k === $before && !$inserted) {
                $result[$key] = $value;
                $inserted = true;
            }

            $result[$k] = $v;

            if ($after !== null && $k === $after && !$inserted) {
                $result[$key] = $value;
                $inserted = true;
            }
        }

        if (!$inserted) {
            $result[$key] = $value;
        }

        return $result;
    }
}
?>