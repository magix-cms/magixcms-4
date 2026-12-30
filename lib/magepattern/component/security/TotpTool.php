<?php

declare(strict_types=1);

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
# DISCLAIMER
*/

namespace Magepattern\Component\Security;

class TotpTool
{
    private const BASE32_ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    private const RECOVERY_ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    /**
     * Génère un secret TOTP encodé en Base32 (160 bits par défaut = 32 caractères).
     *
     * @throws \Random\RandomException
     */
    public static function generateSecret(int $byteLength = 20): string
    {
        return self::base32Encode(random_bytes(max(16, $byteLength)));
    }

    /**
     * Formate un secret Base32 par groupes de 4 caractères pour faciliter la saisie manuelle.
     */
    public static function formatSecret(string $secret): string
    {
        $clean = strtoupper(preg_replace('/[^A-Z2-7]/i', '', $secret) ?? '');
        return trim(chunk_split($clean, 4, ' '));
    }

    /**
     * Construit l'URI standard otpauth:// (compatible Aegis, FreeOTP, Ente, Bitwarden, Google/Apple).
     */
    /**
     * Construit l'URI standard otpauth:// (compatible Aegis, FreeOTP, Ente, Bitwarden, Google/Apple).
     */
    public static function getProvisioningUri(
        string $secret,
        string $accountName,
        string $issuer = '',
        int $period = 30,
        int $digits = 6
    ): string {
        $cleanSecret = strtoupper(preg_replace('/[^A-Z2-7]/i', '', $secret) ?? '');
        $cleanIssuer = trim(str_replace(':', ' ', $issuer));

        $label = $cleanIssuer !== ''
            ? rawurlencode($cleanIssuer) . ':' . rawurlencode($accountName)
            : rawurlencode($accountName);

        $params = [
            'secret' => $cleanSecret
        ];

        if ($cleanIssuer !== '') {
            $params['issuer'] = $cleanIssuer;
        }

        $params['algorithm'] = 'SHA1';
        $params['digits']    = $digits;
        $params['period']    = $period;

        $query = http_build_query($params, '', '&', PHP_QUERY_RFC3986);

        return "otpauth://totp/{$label}?{$query}";
    }

    /**
     * Calcule le code TOTP pour un instant donné.
     */
    public static function getCode(
        string $secret,
        ?int $timestamp = null,
        int $period = 30,
        int $digits = 6
    ): string {
        $timeStep = intdiv($timestamp ?? time(), $period);
        return self::getCodeAtStep($secret, $timeStep, $digits);
    }

    /**
     * Vérifie un code TOTP avec tolérance de fenêtre (±$window tranches) et protection anti-rejeu.
     * Retourne le timeStep validé (à sauvegarder dans totp_last_step) ou false en cas d'échec.
     */
    public static function verifyCode(
        string $secret,
        string $code,
        ?int $lastTimeStep = null,
        int $window = 1,
        int $period = 30,
        int $digits = 6,
        ?int $timestamp = null
    ): int|false {
        $cleanCode = preg_replace('/[\s-]+/', '', trim($code)) ?? '';
        if (strlen($cleanCode) !== $digits || !ctype_digit($cleanCode)) {
            return false;
        }

        $currentStep = intdiv($timestamp ?? time(), $period);

        for ($offset = -$window; $offset <= $window; $offset++) {
            $step = $currentStep + $offset;

            // Protection anti-rejeu : refuse tout code déjà utilisé ou antérieur
            if ($lastTimeStep !== null && $step <= $lastTimeStep) {
                continue;
            }

            $expected = self::getCodeAtStep($secret, $step, $digits);
            if ($expected !== '' && hash_equals($expected, $cleanCode)) {
                return $step;
            }
        }

        return false;
    }

    /**
     * Génère un jeu de codes de secours (format XXXX-XXXX) et leurs empreintes hachées.
     *
     * @return array{plain: array<int, string>, hashes: array<int, string>}
     * @throws \Random\RandomException
     */
    public static function generateRecoveryCodes(int $count = 8): array
    {
        $plain  = [];
        $hashes = [];
        $maxIdx = strlen(self::RECOVERY_ALPHABET) - 1;

        for ($i = 0; $i < $count; $i++) {
            $raw = '';
            for ($c = 0; $c < 8; $c++) {
                $raw .= self::RECOVERY_ALPHABET[random_int(0, $maxIdx)];
            }

            $formatted = substr($raw, 0, 4) . '-' . substr($raw, 4, 4);
            $plain[]   = $formatted;
            $hashes[]  = PasswordTool::hash($raw);
        }

        return [
            'plain'  => $plain,
            'hashes' => $hashes
        ];
    }

    /**
     * Vérifie un code de secours saisi face aux empreintes stockées en JSON.
     * Retourne l'index du code consommé (à supprimer de la liste) ou false.
     */
    public static function verifyRecoveryCode(string $inputCode, array $storedHashes): int|false
    {
        $normalized = strtoupper(preg_replace('/[^A-Z0-9]/i', '', trim($inputCode)) ?? '');
        if (strlen($normalized) !== 8) {
            return false;
        }

        foreach ($storedHashes as $index => $hash) {
            if (is_string($hash) && PasswordTool::verify($normalized, $hash)) {
                return (int)$index;
            }
        }

        return false;
    }

    /**
     * Calcule l'OTP pour un compteur (timeStep) précis selon RFC 4226 / RFC 6238.
     */
    private static function getCodeAtStep(string $secret, int $timeStep, int $digits): string
    {
        $secretKey = self::base32Decode($secret);
        if ($secretKey === '') {
            return '';
        }

        $high = ($timeStep >> 32) & 0xFFFFFFFF;
        $low  = $timeStep & 0xFFFFFFFF;
        $binaryCounter = pack('N2', $high, $low);

        $hash = hash_hmac('sha1', $binaryCounter, $secretKey, true);
        $offset = ord($hash[strlen($hash) - 1]) & 0x0F;

        $binary = (
            ((ord($hash[$offset]) & 0x7F) << 24) |
            ((ord($hash[$offset + 1]) & 0xFF) << 16) |
            ((ord($hash[$offset + 2]) & 0xFF) << 8) |
            (ord($hash[$offset + 3]) & 0xFF)
        );

        $otp = $binary % (10 ** $digits);
        return str_pad((string)$otp, $digits, '0', STR_PAD_LEFT);
    }

    /**
     * Encode une chaîne binaire en Base32 (RFC 4648, sans padding '=').
     */
    private static function base32Encode(string $binary): string
    {
        $buffer   = 0;
        $bitsLeft = 0;
        $output   = '';
        $length   = strlen($binary);

        for ($i = 0; $i < $length; $i++) {
            $buffer = ($buffer << 8) | ord($binary[$i]);
            $bitsLeft += 8;

            while ($bitsLeft >= 5) {
                $bitsLeft -= 5;
                $output .= self::BASE32_ALPHABET[($buffer >> $bitsLeft) & 0x1F];
            }
        }

        if ($bitsLeft > 0) {
            $output .= self::BASE32_ALPHABET[($buffer << (5 - $bitsLeft)) & 0x1F];
        }

        return $output;
    }

    /**
     * Décode une chaîne Base32 (RFC 4648) en binaire.
     */
    private static function base32Decode(string $base32): string
    {
        $clean = strtoupper(preg_replace('/[^A-Z2-7]/i', '', $base32) ?? '');
        if ($clean === '') {
            return '';
        }

        $buffer   = 0;
        $bitsLeft = 0;
        $output   = '';
        $length   = strlen($clean);

        for ($i = 0; $i < $length; $i++) {
            $val = strpos(self::BASE32_ALPHABET, $clean[$i]);
            if ($val === false) {
                continue;
            }

            $buffer = ($buffer << 5) | $val;
            $bitsLeft += 5;

            if ($bitsLeft >= 8) {
                $bitsLeft -= 8;
                $output .= chr(($buffer >> $bitsLeft) & 0xFF);
            }
        }

        return $output;
    }
}
?>