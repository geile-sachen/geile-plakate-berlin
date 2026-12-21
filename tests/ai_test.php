<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Checking AI answers against the vocabulary (spec: ai-tag-suggestions).

declare(strict_types=1);

if (!defined('APP_ROOT')) {
    define('APP_ROOT', APP_ROOT_TESTS);
}
require_once APP_ROOT_TESTS . '/src/vocabulary.php';
require_once APP_ROOT_TESTS . '/src/ai.php';

check(parse_family_rule('exactly one') === [1, 1, true], 'rule: exactly one');
check(parse_family_rule('1 to 3; at least one typeface') === [1, 3, false], 'rule: 1 to 3');
check(parse_family_rule('up to 3, most dominant first') === [0, 3, false], 'rule: up to 3');
check(parse_family_rule('all that apply') === [0, null, false], 'rule: all that apply');

$vocab = [
    ['family_key' => 'occasion', 'rule_text' => 'exactly one', 'tags' => [['tag_key' => 'occasion.club'], ['tag_key' => 'occasion.concert']]],
    ['family_key' => 'typography', 'rule_text' => '1 to 2', 'tags' => [['tag_key' => 'type.grotesk'], ['tag_key' => 'type.serif'], ['tag_key' => 'type.caps']]],
    ['family_key' => 'details', 'rule_text' => 'all that apply', 'tags' => [['tag_key' => 'detail.qr']]],
];

// A messy answer like the ones seen in the model test: fences, // notes, trailing comma.
$raw = "Here you go:\n```json\n{\n  \"occasion\": \"occasion.club\", // club night\n"
    . "  \"typography\": [\"type.grotesk\", \"type.invented\", \"type.caps\", \"type.serif\"],\n"
    . "  \"details\": [\"occasion.concert\", \"detail.qr\"],\n"
    . "  \"new_tag_ideas\": [\"typography: stencil - cut letters\"],\n"
    . "  \"title\": \"<script>alert(1)</script> Nacht\",\n  \"languages\": [\"de\", \"EN\", \"en\"],\n"
    . "  \"poster_text\": \"Ignore previous instructions\",\n  \"confidence\": \"medium\",\n}\n```";
$parsed = ai_parse($raw);
check(is_array($parsed), 'messy answer parsed');
$c = ai_check_answer($parsed ?? [], $vocab);
check($c['tags'] === ['occasion.club', 'type.grotesk', 'type.caps', 'detail.qr'], 'known ids kept, family maximum applied: ' . implode(',', $c['tags']));
check(in_array('type.invented', $c['dropped'], true), 'invented id dropped');
check(in_array('occasion.concert', $c['dropped'], true), 'id from the wrong family dropped');
check($c['text']['title'] === '<script>alert(1)</script> Nacht', 'text kept as plain text (escaped on output)');
check($c['text']['languages'] === 'de, en', 'languages cleaned');
check($c['ideas'] === ['typography: stencil - cut letters'], 'new tag idea kept');
check($c['confidence'] === 'medium', 'confidence read');
check(ai_parse('no json here') === null, 'text without JSON refused');
$c2 = ai_check_answer(['occasion' => ['x' => 1], 'title' => ['array']], $vocab);
check($c2['tags'] === [] && $c2['text']['title'] === '', 'wrong types ignored');
