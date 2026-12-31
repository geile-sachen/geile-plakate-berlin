# Spec Delta

## Purpose

Builds the English text of a social post from the checked fields of the poster, without AI.

## ADDED Requirements

### Requirement: Caption from checked fields
The caption SHALL be English and SHALL be made of these lines, in this order, each left out when its
field is empty: title; the owner's English sentence; "Design:" with the designers, or "Know the designer?
Let us know:" when none is known; "For:" with the organisers; "Seen:" with Kiez and Ortsteil (not "Berlin", the account's name says it) and
the month photographed (never the day); the English address of the poster's page; the hashtags. It SHALL never contain
an empty label, a German sentence, the exact place or an unconfirmed date.

#### Scenario: Single poster
- **WHEN** a poster has title, sentence, designer, organiser, Kiez and confirmed date
- **THEN** the caption has every line in the order above, with the link to `/en/<number>`

#### Scenario: Designer unknown
- **WHEN** no designer is known
- **THEN** the line "Know the designer? Let us know:" stands directly before the link, and there is no "Design:" line

#### Scenario: No title
- **WHEN** a poster has no title and an organiser
- **THEN** the caption starts with "Poster for" and the organiser, and with neither it starts with "Untitled poster"

#### Scenario: Only a German sentence
- **WHEN** the owner wrote only a German sentence
- **THEN** the caption has no sentence

#### Scenario: Only the upload date
- **WHEN** the date photographed only comes from the upload
- **THEN** the "Seen:" line has the place and no date

### Requirement: Caption of a series
For a series the caption SHALL use the title of the first motif with the number of motifs, the first
English sentence in the order of the motifs, every designer and organiser once, one Kiez if all motifs
share it, otherwise up to three Ortsteile, otherwise no place, and one month or a span of months.

#### Scenario: Two Ortsteile
- **WHEN** a series of four was photographed in Neukölln and Wedding between October and November 2026
- **THEN** the caption starts with "<title> (series of 4)" and says "Seen: Neukölln and Wedding, October to November 2026"

### Requirement: Hashtags from the fixed table
The hashtags SHALL come from `data/hashtags.json`: the fixed ones first, then the Ortsteil, then at most
one per tag group in the table's order, without duplicates, at most `max_total` in all. Only confirmed,
active tags SHALL count. For a series, tags on more motifs SHALL come first.

#### Scenario: Poster with tags
- **WHEN** a poster in Neukölln has the confirmed tags music, blackletter and drawing
- **THEN** the hashtags are #Poster #PosterDesign #GraphicDesign #Berlin #Neukölln #GigPoster #Blackletter #Illustration

#### Scenario: Too many
- **WHEN** a poster has tags in six groups that all have hashtags
- **THEN** there are eight hashtags and the groups late in the order are left out

#### Scenario: Unconfirmed tag
- **WHEN** a tag is only an AI suggestion
- **THEN** it gives no hashtag

### Requirement: Limits of the network
The caption SHALL fit 2000 characters and each image description 1000 characters. When the caption is
too long, the owner's sentence SHALL be left out first.

#### Scenario: Long sentence
- **WHEN** the caption with the sentence would be longer than 2000 characters
- **THEN** the sentence is left out and the rest stays
