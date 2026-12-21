<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Point-in-polygon for the Kiez lookup (spec: poster-location).

declare(strict_types=1);

if (!defined('APP_ROOT')) {
    define('APP_ROOT', APP_ROOT_TESTS);
}
require_once APP_ROOT_TESTS . '/src/location.php';

// A square around a point in Neukölln (Reuterkiez area) with a hole in the middle.
$square = [[[13.42, 52.48], [13.44, 52.48], [13.44, 52.50], [13.42, 52.50], [13.42, 52.48]]];
$hole = [[13.429, 52.489], [13.431, 52.489], [13.431, 52.491], [13.429, 52.491], [13.429, 52.489]];
check(point_in_polygons(13.4280, 52.4895, [$square]), 'point inside');
check(!point_in_polygons(13.4500, 52.4895, [$square]), 'point outside');
check(!point_in_polygons(13.4300, 52.4900, [[$square[0], $hole]]), 'point in a hole is outside');
check(point_in_polygons(13.4250, 52.4850, [[$square[0], $hole]]), 'point beside the hole is inside');
check(point_in_polygons(13.5, 52.5, [[[[1, 1], [2, 1], [2, 2], [1, 2], [1, 1]]], $square]) === false, 'multipolygon: in neither part');
check(point_in_polygons(13.43, 52.49 + 0.005, [[[[1, 1], [2, 1], [2, 2], [1, 2], [1, 1]]], $square]), 'multipolygon: in second part');
check(bbox_of([$square]) === [13.42, 52.48, 13.44, 52.5], 'bounding box');
