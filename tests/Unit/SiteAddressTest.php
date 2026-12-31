<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace GeilePlakate\Tests\Unit;

use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\TestCase;

/** Spec: public-website, tips about an unknown designer (the address in the email). */
final class SiteAddressTest extends TestCase
{
    #[TestDox('Site address: the configured address goes in front of the path; without one, or with anything odd, the path stays alone')]
    public function testSiteAddress(): void
    {
        self::assertSame('https://geileplakate.berlin/de/12', site_address('https://geileplakate.berlin/', '/de/12'));
        self::assertSame('http://127.0.0.1:8080/en/3/2', site_address('http://127.0.0.1:8080', '/en/3/2'));
        foreach (['', 'geileplakate.berlin', 'javascript:alert(1)', 'https://a.example/x', "https://a.example\n", 'https://user@a.example'] as $odd) {
            self::assertSame('/de/12', site_address($odd, '/de/12'), $odd);
        }
    }
}
