# Spec Delta

## Purpose

Holds the controlled, bilingual vocabulary of tag families and tags that posters are described with.

## ADDED Requirements

### Requirement: US English
English tag names, definitions, family names and rules, and the keys of tags and families, SHALL use US spelling, because tag keys become public addresses (`/en/tag/{tag_key}`) and English texts follow US spelling on the website. When a key changes, posters SHALL keep their tags.

#### Scenario: British spelling in the vocabulary file
- **WHEN** an English name, definition, rule, tag key or family key in `data/vocabulary.json` or a rule in `data/hashtags.json` uses a British spelling such as "colour" or "centred"
- **THEN** the automatic test names it

#### Scenario: Keys renamed to US spelling
- **WHEN** the app is updated on a database whose tags still have the keys `colour.…` and `layout.centred` and the families `colour_scheme` and `colours`, with posters that carry these tags
- **THEN** the tags are called `color.…` and `layout.centered` and the families `color_scheme` and `colors`, every poster keeps its tags with their confirmation, each tag keeps its number in the app and the visibility of its group, and no tag is added twice or retired

#### Scenario: Owner's own wording during the rename
- **WHEN** the owner has edited a renamed tag, for example its German name, and its English name still reads "Centred"
- **THEN** the German name stays as the owner wrote it and the English name reads "Centered"
