<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
//
// Time-based one-time passwords (RFC 6238, SHA-1, 6 digits, 30 s), as used
// by authenticator apps. No library needed.

declare(strict_types=1);

const TOTP_PERIOD = 30;

function base32_encode(string $bin): string
{
    $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    $bits = '';
    foreach (str_split($bin) as $c) {
        $bits .= str_pad(decbin(ord($c)), 8, '0', STR_PAD_LEFT);
    }
    $out = '';
    foreach (str_split($bits, 5) as $chunk) {
        $out .= $alphabet[bindec(str_pad($chunk, 5, '0'))];
    }
    return $out;
}

function base32_decode(string $b32): string
{
    $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    $b32 = strtoupper((string)preg_replace('~[^A-Za-z2-7]~', '', $b32));
    $bits = '';
    foreach (str_split($b32) as $c) {
        $bits .= str_pad(decbin(strpos($alphabet, $c)), 5, '0', STR_PAD_LEFT);
    }
    $out = '';
    foreach (str_split($bits, 8) as $byte) {
        if (strlen($byte) === 8) {
            $out .= chr(bindec($byte));
        }
    }
    return $out;
}

function totp_new_secret(): string
{
    return base32_encode(random_bytes(20));
}

/** The code for one time step. */
function totp_code(string $secretB32, int $step, int $digits = 6): string
{
    $hash = hash_hmac('sha1', pack('J', $step), base32_decode($secretB32), true);
    $offset = ord($hash[19]) & 0x0f;
    $num = ((ord($hash[$offset]) & 0x7f) << 24) | (ord($hash[$offset + 1]) << 16)
        | (ord($hash[$offset + 2]) << 8) | ord($hash[$offset + 3]);
    return str_pad((string)($num % (10 ** $digits)), $digits, '0', STR_PAD_LEFT);
}

/**
 * Checks a code against the current step and one step either side (phone
 * clocks drift). Returns the matching step, or null. Steps at or before
 * $lastUsedStep are refused, so a code cannot be used twice.
 */
function totp_verify(string $secretB32, string $code, int $lastUsedStep = 0, ?int $now = null): ?int
{
    $code = (string)preg_replace('~\s+~', '', $code);
    if (!preg_match('~^\d{6}$~', $code)) {
        return null;
    }
    $step = intdiv($now ?? time(), TOTP_PERIOD);
    foreach ([$step - 1, $step, $step + 1] as $s) {
        if ($s > $lastUsedStep && hash_equals(totp_code($secretB32, $s), $code)) {
            return $s;
        }
    }
    return null;
}

function totp_uri(string $secretB32, string $account): string
{
    return 'otpauth://totp/' . rawurlencode('geileplakate:' . $account)
        . '?secret=' . $secretB32 . '&issuer=geileplakate&algorithm=SHA1&digits=6&period=' . TOTP_PERIOD;
}
