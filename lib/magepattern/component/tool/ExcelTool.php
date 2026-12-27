<?php

/*
# -- BEGIN LICENSE BLOCK ----------------------------------
#
# This file is part of Mage Pattern.
# The toolkit PHP for developer
# Copyright (C) 2012 - 2026 Gerits Aurelien contact[at]gerits-aurelien[dot]be
#
# OFFICIAL TEAM MAGE PATTERN:
#
#   * Gerits Aurelien (Author - Developer) contact[at]gerits-aurelien[dot]be
#
# This program is free software: you can redistribute it and/or modify
# it under the terms of the GNU General Public License as published by
# the Free Software Foundation, either version 3 of the License, or
# (at your option) any later version.
#
# This program is distributed in the hope that it will be useful,
# but WITHOUT ANY WARRANTY; without even the implied warranty of
# MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
# GNU General Public License for more details.
#
# You should have received a copy of the GNU General Public License
# along with this program.  If not, see <http://www.gnu.org/licenses/>.
#
# -- END LICENSE BLOCK ------------------------------------
*/

declare(strict_types=1);

namespace Magepattern\Component\Tool;

use Magepattern\Bootstrap;
use Magepattern\Component\Debug\Logger;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Color;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Reader\CSV\Options as CsvReaderOptions;
use OpenSpout\Reader\CSV\Reader as CsvReader;
use OpenSpout\Reader\XLSX\Reader as XlsxReader;
use OpenSpout\Writer\CSV\Options as CsvWriterOptions;
use OpenSpout\Writer\CSV\Writer as CsvWriter;
use OpenSpout\Writer\XLSX\Options as XlsxWriterOptions;
use OpenSpout\Writer\XLSX\Writer as XlsxWriter;

/**
 * ExcelTool - Moteur d'export et de lecture tableur (XLSX / CSV) pour Magepattern 3
 * Basé sur OpenSpout v4 (faible empreinte mémoire en streaming).
 */
class ExcelTool
{
    private bool $protectFormulas = true;
    private string $csvDelimiter = ';';
    private bool $csvAddBom = true;

    public function __construct()
    {
        Bootstrap::getInstance()->load('openspout');
    }

    /**
     * Active ou désactive la neutralisation des cellules texte débutant par =, +, -, @
     */
    public function setProtectFormulas(bool $protect): self
    {
        $this->protectFormulas = $protect;
        return $this;
    }

    /**
     * Configure le séparateur et le BOM UTF-8 pour les exports CSV
     */
    public function setCsvOptions(string $delimiter = ';', bool $addBom = true): self
    {
        $this->csvDelimiter = $delimiter;
        $this->csvAddBom = $addBom;
        return $this;
    }

    /**
     * Télécharge directement un fichier mono-onglet (.xlsx ou .csv) dans le navigateur
     *
     * @param string $filename Nom du fichier (ex: 'ventes-2026-Q4.xlsx' ou 'ventes.csv')
     * @param array  $headers  En-têtes de colonnes
     * @param iterable $rows   Lignes de données (tableau ou générateur)
     * @param array  $options  Options de mise en forme :
     *                         - sheet_name (string) : nom de l'onglet XLSX
     *                         - column_widths (array<int, float>) : largeurs indexées à partir de 1
     *                         - column_formats (array<int, string>) : formats Excel par index 0-based (ex: [3 => '#,##0.00'])
     *                         - footer_row (array) : ligne de totaux en gras ajoutée en fin de tableau
     */
    public function download(string $filename, array $headers, iterable $rows, array $options = []): void
    {
        $sheets = [
            [
                'name'           => (string)($options['sheet_name'] ?? 'Export'),
                'headers'        => $headers,
                'rows'           => $rows,
                'column_formats' => $options['column_formats'] ?? [],
                'footer_row'     => $options['footer_row'] ?? [],
            ]
        ];

        $this->downloadSheets($filename, $sheets, $options);
    }

    /**
     * Sauvegarde un fichier mono-onglet (.xlsx ou .csv) sur le disque
     */
    public function save(string $filePath, array $headers, iterable $rows, array $options = []): bool
    {
        $sheets = [
            [
                'name'           => (string)($options['sheet_name'] ?? 'Export'),
                'headers'        => $headers,
                'rows'           => $rows,
                'column_formats' => $options['column_formats'] ?? [],
                'footer_row'     => $options['footer_row'] ?? [],
            ]
        ];

        return $this->saveSheets($filePath, $sheets, $options);
    }

    /**
     * Télécharge un classeur multi-onglets (.xlsx) ou simple flux (.csv : premier onglet)
     *
     * @param string $filename Nom du fichier de sortie
     * @param array  $sheets   Liste d'onglets [['name' => '...', 'headers' => [...], 'rows' => [...], 'column_formats' => [...], 'footer_row' => [...]]]
     * @param array  $options  Options globales (column_widths, header_bg, header_color)
     */
    public function downloadSheets(string $filename, array $sheets, array $options = []): void
    {
        $safeFilename = $this->sanitizeFilename($filename);
        $format = $this->detectFormat($safeFilename);

        while (ob_get_level() > 0) {
            ob_end_clean();
        }

        try {
            $writer = $this->createWriter($format, $options);
            $writer->openToBrowser($safeFilename);
            $this->writeSheets($writer, $format, $sheets, $options);
            $writer->close();
            exit;
        } catch (\Throwable $e) {
            Logger::getInstance()->log($e, 'php', 'error', Logger::LOG_MONTH, Logger::LOG_LEVEL_ERROR);
            throw $e;
        }
    }

    /**
     * Sauvegarde un classeur multi-onglets (.xlsx) ou .csv sur le disque
     */
    public function saveSheets(string $filePath, array $sheets, array $options = []): bool
    {
        $format = $this->detectFormat($filePath);

        try {
            $writer = $this->createWriter($format, $options);
            $writer->openToFile($filePath);
            $this->writeSheets($writer, $format, $sheets, $options);
            $writer->close();
            return true;
        } catch (\Throwable $e) {
            Logger::getInstance()->log($e, 'php', 'error', Logger::LOG_MONTH, Logger::LOG_LEVEL_ERROR);
            return false;
        }
    }

    /**
     * Lit un fichier .xlsx ou .csv et retourne toutes ses lignes sous forme de tableau PHP
     * (À réserver aux petits/moyens fichiers ; utiliser eachRow() pour les imports volumineux)
     *
     * @param string $filePath   Chemin absolu vers le fichier
     * @param bool   $hasHeader  Si true, utilise la première ligne comme clés associatives
     * @param int    $sheetIndex Index de l'onglet à lire pour les XLSX (1 par défaut)
     * @return array<int, array<int|string, mixed>>
     */
    public function read(string $filePath, bool $hasHeader = true, int $sheetIndex = 1): array
    {
        $rows = [];

        $this->eachRow(
            $filePath,
            static function (array $row) use (&$rows): void {
                $rows[] = $row;
            },
            $hasHeader,
            $sheetIndex
        );

        return $rows;
    }

    /**
     * Parcourt un fichier .xlsx ou .csv ligne par ligne en streaming (mémoire constante)
     *
     * @param string   $filePath   Chemin absolu vers le fichier
     * @param callable $callback   Fonction appelée pour chaque ligne de données :
     *                             fn(array $row, int $lineNumber): mixed
     *                             Retourner strictement `false` interrompt la lecture.
     * @param bool     $hasHeader  Si true, utilise la première ligne comme clés associatives
     * @param int      $sheetIndex Index de l'onglet à lire pour les XLSX (1 par défaut)
     * @return int Nombre total de lignes de données traitées
     */
    public function eachRow(string $filePath, callable $callback, bool $hasHeader = true, int $sheetIndex = 1): int
    {
        if (!is_file($filePath) || !is_readable($filePath)) {
            return 0;
        }

        $format     = $this->detectFormat($filePath);
        $sheetIndex = max(1, $sheetIndex);

        if ($format === 'xlsx' && !self::isXlsxSupported()) {
            Logger::getInstance()->log(
                'Lecture XLSX impossible : extensions manquantes (' . implode(', ', self::getMissingXlsxExtensions()) . ')',
                'php',
                'error',
                Logger::LOG_MONTH,
                Logger::LOG_LEVEL_ERROR
            );
            return 0;
        }

        $reader     = null;
        $isOpen     = false;
        $inCallback = false;
        $processed  = 0;
        $headers    = [];

        try {
            if ($format === 'csv') {
                $csvOptions = new CsvReaderOptions();
                $csvOptions->FIELD_DELIMITER = $this->csvDelimiter;
                $reader = new CsvReader($csvOptions);
            } else {
                $reader = new XlsxReader();
            }

            $reader->open($filePath);
            $isOpen = true;

            $currentSheetIndex = 0;
            foreach ($reader->getSheetIterator() as $sheet) {
                $currentSheetIndex++;
                if ($format === 'xlsx' && $currentSheetIndex !== $sheetIndex) {
                    continue;
                }

                foreach ($sheet->getRowIterator() as $rowIndex => $row) {
                    $lineNumber = (int)$rowIndex;
                    $values     = $row->toArray();

                    if ($hasHeader && $lineNumber === 1) {
                        $headers = array_map(static fn($v): string => trim((string)$v), $values);
                        if (isset($headers[0]) && str_starts_with($headers[0], "\xEF\xBB\xBF")) {
                            $headers[0] = substr($headers[0], 3);
                        }
                        continue;
                    }

                    if ($hasHeader && !empty($headers)) {
                        $rowData = [];
                        foreach ($headers as $idx => $key) {
                            $colKey = $key !== '' ? $key : 'col_' . $idx;
                            $rowData[$colKey] = $values[$idx] ?? null;
                        }
                    } else {
                        $rowData = $values;
                    }

                    $inCallback = true;
                    $result     = $callback($rowData, $lineNumber);
                    $inCallback = false;

                    $processed++;

                    if ($result === false) {
                        break;
                    }
                }

                break;
            }
        } catch (\Throwable $e) {
            if ($inCallback) {
                // On laisse remonter les exceptions métier du développeur (ex. rollback transactionnel)
                throw $e;
            }
            Logger::getInstance()->log($e, 'php', 'error', Logger::LOG_MONTH, Logger::LOG_LEVEL_ERROR);
        } finally {
            if ($isOpen && $reader !== null) {
                try {
                    $reader->close();
                } catch (\Throwable $e) {
                    // Ignoré si le flux est déjà fermé
                }
            }
        }

        return $processed;
    }

    /**
     * Instancie le writer OpenSpout adapté au format demandé
     */
    private function createWriter(string $format, array $options): XlsxWriter|CsvWriter
    {
        if ($format === 'csv') {
            $csvOptions = new CsvWriterOptions();
            $csvOptions->FIELD_DELIMITER = (string)($options['csv_delimiter'] ?? $this->csvDelimiter);
            $csvOptions->SHOULD_ADD_BOM = (bool)($options['csv_bom'] ?? $this->csvAddBom);
            return new CsvWriter($csvOptions);
        }

        $xlsxOptions = new XlsxWriterOptions();
        if (!empty($options['column_widths']) && is_array($options['column_widths'])) {
            foreach ($options['column_widths'] as $colIndex => $width) {
                $col = (int)$colIndex;
                $w = (float)$width;
                if ($col > 0 && $w > 0) {
                    $xlsxOptions->setColumnWidth($w, $col);
                }
            }
        }

        return new XlsxWriter($xlsxOptions);
    }

    /**
     * Écrit les onglets et les lignes dans le writer
     */
    private function writeSheets(XlsxWriter|CsvWriter $writer, string $format, array $sheets, array $options): void
    {
        $headerStyle = null;
        $footerStyle = null;

        if ($format === 'xlsx') {
            $headerBg = (string)($options['header_bg'] ?? 'E9ECEF');
            $headerColor = (string)($options['header_color'] ?? Color::BLACK);

            $headerStyle = (new Style())
                ->setFontBold()
                ->setFontColor($headerColor)
                ->setBackgroundColor($headerBg);

            $footerStyle = (new Style())
                ->setFontBold()
                ->setBackgroundColor('F8F9FA');
        }

        $isFirstSheet = true;
        foreach ($sheets as $sheetDef) {
            if ($format === 'xlsx') {
                if (!$isFirstSheet) {
                    $writer->addNewSheetAndMakeItCurrent();
                }

                $sheetName = $this->sanitizeSheetName((string)($sheetDef['name'] ?? 'Export'));
                if ($sheetName !== '') {
                    $writer->getCurrentSheet()->setName($sheetName);
                }
            } elseif (!$isFirstSheet) {
                // CSV ne gère qu'une seule feuille
                break;
            }

            $isFirstSheet = false;

            $headers = $sheetDef['headers'] ?? [];
            $rows = $sheetDef['rows'] ?? [];
            $columnFormats = is_array($sheetDef['column_formats'] ?? null) ? $sheetDef['column_formats'] : [];
            $footerRow = $sheetDef['footer_row'] ?? [];

            if (!empty($headers)) {
                $writer->addRow($this->buildRow($headers, $format, [], $headerStyle));
            }

            // Préparation des styles par colonne (évite de réinstancier Style sur chaque ligne)
            $colStyles = [];
            if ($format === 'xlsx' && !empty($columnFormats)) {
                foreach ($columnFormats as $idx => $numFormat) {
                    $colStyles[(int)$idx] = (new Style())->setFormat((string)$numFormat);
                }
            }

            foreach ($rows as $rowValues) {
                $writer->addRow($this->buildRow(array_values((array)$rowValues), $format, $colStyles));
            }

            if (!empty($footerRow)) {
                $footerColStyles = [];
                if ($format === 'xlsx' && !empty($columnFormats)) {
                    foreach ($columnFormats as $idx => $numFormat) {
                        $footerColStyles[(int)$idx] = (new Style())
                            ->setFontBold()
                            ->setBackgroundColor('F8F9FA')
                            ->setFormat((string)$numFormat);
                    }
                }
                $writer->addRow($this->buildRow(array_values((array)$footerRow), $format, $footerColStyles, $footerStyle));
            }
        }
    }

    /**
     * Construit une ligne OpenSpout en appliquant la protection formule et les styles de cellules
     *
     * @param array<int, mixed> $values
     * @param array<int, Style> $colStyles
     */
    private function buildRow(array $values, string $format, array $colStyles = [], ?Style $rowStyle = null): Row
    {
        $cells = [];
        foreach ($values as $idx => $value) {
            $safeValue = $this->sanitizeCellValue($value);
            $cellStyle = ($format === 'xlsx' && isset($colStyles[$idx])) ? $colStyles[$idx] : null;
            $cells[] = Cell::fromValue($safeValue, $cellStyle);
        }

        return new Row($cells, $format === 'xlsx' ? $rowStyle : null);
    }

    /**
     * Neutralise les valeurs chaîne pouvant être interprétées comme formules Excel (CSV/XLSX Injection)
     */
    private function sanitizeCellValue(mixed $value): mixed
    {
        if ($value === null) {
            return '';
        }

        if (is_string($value) && $this->protectFormulas && $value !== '') {
            $firstChar = $value[0];
            if ($firstChar === '=' || $firstChar === '+' || $firstChar === '-' || $firstChar === '@' || $firstChar === "\t" || $firstChar === "\r") {
                return "'" . $value;
            }
        }

        return $value;
    }

    private function detectFormat(string $filenameOrPath): string
    {
        $ext = strtolower(pathinfo($filenameOrPath, PATHINFO_EXTENSION));
        return $ext === 'csv' ? 'csv' : 'xlsx';
    }

    private function sanitizeFilename(string $filename): string
    {
        $clean = basename($filename);
        $clean = preg_replace('/[^a-zA-Z0-9._-]/', '_', $clean) ?: 'export.xlsx';
        $ext = strtolower(pathinfo($clean, PATHINFO_EXTENSION));

        if ($ext !== 'xlsx' && $ext !== 'csv') {
            $clean .= '.xlsx';
        }

        return $clean;
    }

    /**
     * Excel limite les noms d'onglets à 31 caractères et interdit \ / ? * [ ] :
     */
    private function sanitizeSheetName(string $name): string
    {
        $clean = preg_replace('/[\\\\\/\?\*\[\]\:]/', '', trim($name)) ?: 'Export';
        return function_exists('mb_substr') ? mb_substr($clean, 0, 31) : substr($clean, 0, 31);
    }
    /**
     * Retourne les extensions PHP requises pour l'export XLSX (OpenSpout) qui manquent sur le serveur
     *
     * @return string[]
     */
    public static function getMissingXlsxExtensions(): array
    {
        $required = ['zip', 'xml', 'xmlwriter', 'dom'];
        $missing = [];

        foreach ($required as $ext) {
            if (!extension_loaded($ext)) {
                $missing[] = $ext;
            }
        }

        if (!in_array('zip', $missing, true) && !class_exists(\ZipArchive::class)) {
            $missing[] = 'ZipArchive';
        }

        return $missing;
    }

    /**
     * Vérifie si l'hébergement peut générer un fichier .xlsx via OpenSpout
     *
     * @return array{xlsx_available: bool, openspout_loaded: bool, missing_extensions: string[]}
     */
    public static function getCapabilities(): array
    {
        $missing = self::getMissingXlsxExtensions();
        $openspoutLoaded = false;

        try {
            Bootstrap::getInstance()->load('openspout');
            $openspoutLoaded = class_exists(\OpenSpout\Writer\XLSX\Writer::class);
        } catch (\Throwable $e) {
            $openspoutLoaded = false;
        }

        return [
            'xlsx_available'     => empty($missing) && $openspoutLoaded,
            'openspout_loaded'   => $openspoutLoaded,
            'missing_extensions' => $missing,
        ];
    }

    public static function isXlsxSupported(): bool
    {
        return self::getCapabilities()['xlsx_available'];
    }

}
?>