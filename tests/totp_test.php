<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// RFC 6238 test vectors (SHA-1), last 6 digits of the 8-digit values.

declare(strict_types=1);

require_once APP_ROOT_TESTS . '/src/totp.php';

$secret = base32_encode('12345678901234567890');
check($secret === 'GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ', 'base32 encode of RFC secret');
check(base32_decode($secret) === '12345678901234567890', 'base32 round trip');

$vectors = [59 => '287082', 1111111109 => '081804', 1111111111 => '050471',
    1234567890 => '005924', 2000000000 => '279037', 20000000000 => '353130'];
foreach ($vectors as $time => $code) {
    check(totp_code($secret, intdiv($time, 30)) === $code, "RFC 6238 vector at $time");
}

$now = 1234567890;
$step = intdiv($now, 30);
check(totp_verify($secret, '005924', 0, $now) === $step, 'current code accepted');
check(totp_verify($secret, '005 924', 0, $now) === $step, 'spaces ignored');
check(totp_verify($secret, totp_code($secret, $step - 1), 0, $now) === $step - 1, 'previous step accepted (clock drift)');
check(totp_verify($secret, totp_code($secret, $step - 2), 0, $now) === null, 'two steps old refused');
check(totp_verify($secret, '005924', $step, $now) === null, 'code cannot be used twice');
check(totp_verify($secret, 'abcdef', 0, $now) === null, 'non-digits refused');
check(strlen(totp_new_secret()) === 32, 'new secret has 32 base32 characters');
