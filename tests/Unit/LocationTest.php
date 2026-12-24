<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace GeilePlakate\Tests\Unit;

use PHPUnit\Framework\TestCase;

/** Point-in-polygon for the Kiez lookup (spec: poster-location). */
final class LocationTest extends TestCase
{
    /** A square around a point in Neukölln, and a hole in its middle. */
    private const SQUARE = [[13.42, 52.48], [13.44, 52.48], [13.44, 52.50], [13.42, 52.50], [13.42, 52.48]];
    private const HOLE = [[13.429, 52.489], [13.431, 52.489], [13.431, 52.491], [13.429, 52.491], [13.429, 52.489]];
    private const ELSEWHERE = [[1, 1], [2, 1], [2, 2], [1, 2], [1, 1]];

    public function testPointInsideAndOutside(): void
    {
        self::assertTrue(point_in_polygons(13.4280, 52.4895, [[self::SQUARE]]));
        self::assertFalse(point_in_polygons(13.4500, 52.4895, [[self::SQUARE]]));
    }

    public function testHoleIsOutside(): void
    {
        self::assertFalse(point_in_polygons(13.4300, 52.4900, [[self::SQUARE, self::HOLE]]));
        self::assertTrue(point_in_polygons(13.4250, 52.4850, [[self::SQUARE, self::HOLE]]));
    }

    public function testAreaOfSeveralParts(): void
    {
        $parts = [[self::ELSEWHERE], [self::SQUARE]];
        self::assertTrue(point_in_polygons(13.43, 52.495, $parts));
        self::assertFalse(point_in_polygons(13.5, 52.5, $parts));
    }

    public function testBoundingBox(): void
    {
        self::assertSame([13.42, 52.48, 13.44, 52.5], bbox_of([[self::SQUARE]]));
    }
}
