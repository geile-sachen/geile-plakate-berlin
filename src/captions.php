<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
//
// The text of a social post (spec: social-captions, ADR-0010). Built from the
// same checked fields as the poster's page, in English, by a fixed pattern;
// no AI writes it (ADR-0006). Hashtags come from data/hashtags.json.

declare(strict_types=1);

const CAPTION_MAX = 2000;
const IMAGE_DESCRIPTION_MAX = 1000;
/** At most this many Ortsteile are named for a series; with more it says only Berlin. */
const CAPTION_ORTSTEILE = 3;

/**
 * The caption for one poster or the motifs of a series, in their order.
 * $link is the English address of the poster's page.
 * @param list<int> $posterIds
 */
function social_caption(array $posterIds, string $link): string
{
    $posters = array_values(array_filter(array_map(find_poster(...), $posterIds)));
    if (!$posters) {
        return '';
    }
    $facts = array_map(static fn($p) => poster_public_facts($p, 'en'), $posters);
    $names = static fn(string $kind): array => array_values(array_unique(array_merge(...array_map(
        static fn($f) => array_column($f[$kind], 'name'), $facts))));
    [$designers, $clients] = [$names('designers'), $names('clients')];

    $title = $facts[0]['title'] !== '' ? $facts[0]['title'] : ($clients ? 'Poster for ' . $clients[0] : 'Untitled poster');
    if (count($posters) > 1) {
        $title .= ' (series of ' . count($posters) . ')';
    }
    $sentence = '';
    foreach ($facts as $f) {
        if (trim($f['note']) !== '') {
            $sentence = trim($f['note']);
            break;
        }
    }
    $credits = array_filter([
        $designers ? 'Design: ' . implode(', ', $designers) : '',
        $clients ? 'For: ' . implode(', ', $clients) : '',
        ($seen = caption_seen($posters, $facts)) !== '' ? 'Seen: ' . $seen : '',
    ]);
    $link = ($designers ? '' : 'Designer unknown, tips welcome: ') . $link;
    $tags = implode(' ', array_map(static fn($tag) => '#' . $tag, post_hashtags($posterIds)));

    $build = static fn(string $sentence): string => implode("\n\n", array_filter([$title, $sentence, implode("\n", $credits), $link, $tags]));
    $caption = $build($sentence);
    // The owner's sentence goes first when the network's limit is reached.
    return mb_strlen($caption) <= CAPTION_MAX ? $caption : mb_substr($build(''), 0, CAPTION_MAX);
}

/** English address of the page with this number; only the path while the website address is not set (config site_url). */
function caption_link(int $number): string
{
    $site = rtrim((string)config('site_url', ''), '/');
    return (preg_match('~^https://[a-z0-9.-]+(:\d+)?$~iD', $site) ? $site : '') . '/en/' . $number;
}

/** "Hasenheide, Neukölln, Berlin, November 14, 2026": place and date, each left out when unknown. */
function caption_seen(array $posters, array $facts): string
{
    $places = array_values(array_filter(array_column($facts, 'place')));
    $place = '';
    if ($places) {
        $kieze = array_unique(array_column($places, 'code'));
        if (count($kieze) === 1) {
            $one = $places[0];
            $place = implode(', ', array_unique([$one['name'], $one['ortsteil']])) . ', Berlin';
        } else {
            $ortsteile = caption_by_count(array_column($places, 'ortsteil'));
            $place = count($ortsteile) <= CAPTION_ORTSTEILE ? caption_and($ortsteile) . ', Berlin' : 'Berlin';
        }
    }
    $days = [];
    foreach ($posters as $p) {
        if ($p['spotted_on'] !== null && $p['spotted_source'] !== 'upload') {
            $days[] = (string)$p['spotted_on'];
        }
    }
    $date = '';
    if ($days) {
        sort($days);
        [$first, $last] = [$days[0], end($days)];
        $month = static fn(string $day, bool $year = true): string => date('F' . ($year ? ' Y' : ''), (int)strtotime($day));
        $date = match (true) {
            $first === $last => format_date($first, 'en'),
            substr($first, 0, 7) === substr($last, 0, 7) => $month($first),
            substr($first, 0, 4) === substr($last, 0, 4) => $month($first, false) . ' to ' . $month($last),
            default => $month($first) . ' to ' . $month($last),
        };
    }
    return implode(', ', array_filter([$place, $date]));
}

/** "A", "A and B", "A, B and C" */
function caption_and(array $words): string
{
    return count($words) < 2 ? implode('', $words) : implode(', ', array_slice($words, 0, -1)) . ' and ' . end($words);
}

/** @return list<string> the distinct values, the most frequent first, else in order of appearance */
function caption_by_count(array $values): array
{
    $counts = [];
    foreach ($values as $value) {
        $counts[$value] = ($counts[$value] ?? 0) + 1;
    }
    $order = array_flip(array_keys($counts));
    $keys = array_keys($counts);
    usort($keys, static fn($a, $b) => [$counts[$b], $order[$a]] <=> [$counts[$a], $order[$b]]);
    return array_map(strval(...), $keys);
}

/** @return array{fixed: list<string>, max_total: int, order: list<string>, terms: array, places: array} */
function hashtag_table(): array
{
    static $table = null;
    return $table ??= json_decode((string)file_get_contents(APP_ROOT . '/data/hashtags.json'), true, 512, JSON_THROW_ON_ERROR);
}

/**
 * The hashtags of a post, without "#": the fixed ones, the Ortsteil, then at
 * most one per tag group in the table's order, without doubles, at most
 * max_total. Only confirmed, active tags count; for a series, tags on more
 * motifs come first.
 * @param list<int> $posterIds
 * @return list<string>
 */
function post_hashtags(array $posterIds): array
{
    $table = hashtag_table();
    $ids = array_map(intval(...), $posterIds) ?: [0];
    $marks = implode(',', array_fill(0, count($ids), '?'));
    $st = db()->prepare("SELECT pl.ortsteil FROM posters p JOIN places pl ON pl.id = p.place_id WHERE p.id IN ($marks) ORDER BY p.series_sort, p.id");
    $st->execute($ids);
    $places = caption_by_count($st->fetchAll(PDO::FETCH_COLUMN));
    $st = db()->prepare("SELECT t.tag_key, t.family_key, COUNT(*) AS motifs, MIN(t.sort) AS sort FROM poster_tags pt JOIN tags t ON t.id = pt.tag_id
        WHERE pt.poster_id IN ($marks) AND pt.confirmed = 1 AND t.retired_at IS NULL GROUP BY t.id, t.tag_key, t.family_key ORDER BY motifs DESC, sort, t.id");
    $st->execute($ids);
    $tags = $st->fetchAll();

    $wanted = [];
    foreach ($table['order'] as $group) {
        if ($group === 'place') {
            foreach (array_slice($places, 0, CAPTION_ORTSTEILE) as $ortsteil) {
                if (isset($table['places'][$ortsteil])) {
                    $wanted[] = $table['places'][$ortsteil]['hashtag'];
                }
            }
            continue;
        }
        foreach ($tags as $tag) {
            if ($tag['family_key'] === $group && isset($table['terms'][$tag['tag_key']])) {
                $wanted[] = $table['terms'][$tag['tag_key']]['hashtag'];
                break;
            }
        }
    }
    $all = [];
    foreach ([...$table['fixed'], ...$wanted] as $tag) {
        if (!in_array(mb_strtolower($tag), array_map(mb_strtolower(...), $all), true)) {
            $all[] = $tag;
        }
    }
    return array_slice($all, 0, (int)$table['max_total']);
}

/**
 * The images of a post, at most 20, each with its description cut to the network's limit.
 * @param list<int> $posterIds
 * @return list<array{poster: int, description: string}>
 */
function post_images(array $posterIds): array
{
    $images = [];
    foreach (array_slice($posterIds, 0, 20) as $id) {
        $poster = find_poster((int)$id);
        if ($poster !== null) {
            $images[] = ['poster' => (int)$id, 'description' => mb_substr(trim((string)$poster['alt_text']), 0, IMAGE_DESCRIPTION_MAX)];
        }
    }
    return $images;
}
