-- SPDX-License-Identifier: AGPL-3.0-or-later
-- US spelling in tag and family keys, which become public addresses (/en/tag/{tag_key}); spec: tag-vocabulary,
-- "US English". The rows are renamed in place, so posters keep their tags and tags keep their ids. Runs before
-- the vocabulary file with the new keys is loaded; safe to run again, because the old keys are gone after the first run.

-- tags.family_key follows the family through its foreign key (ON UPDATE CASCADE); tag proposals have none.
UPDATE families SET family_key = 'color_scheme' WHERE family_key = 'colour_scheme';
UPDATE families SET family_key = 'colors' WHERE family_key = 'colours';
UPDATE tag_proposals SET family_key = 'color_scheme' WHERE family_key = 'colour_scheme';
UPDATE tag_proposals SET family_key = 'colors' WHERE family_key = 'colours';

UPDATE tags SET tag_key = CONCAT('color.', SUBSTRING(tag_key, 8)) WHERE tag_key LIKE 'colour.%';
UPDATE tags SET tag_key = 'layout.centered' WHERE tag_key = 'layout.centred';

-- The vocabulary file refreshes the English names of tags the owner never edited. These follow even where the
-- owner edited something else, as long as the English name is still the British one.
UPDATE tags SET name_en = 'Centered' WHERE tag_key = 'layout.centered' AND name_en = 'Centred';
UPDATE tags SET name_en = 'Neighborhood' WHERE tag_key = 'occasion.local' AND name_en = 'Neighbourhood';
UPDATE tags SET name_en = 'One color' WHERE tag_key = 'color.one' AND name_en = 'One colour';
UPDATE tags SET name_en = 'Two colors' WHERE tag_key = 'color.two' AND name_en = 'Two colours';
UPDATE tags SET name_en = 'Many colors' WHERE tag_key = 'color.full' AND name_en = 'Many colours';
