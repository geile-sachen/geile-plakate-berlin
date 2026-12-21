# AI model test (phase 0)

Before building AI tagging (ADR-0006) we compare a few vision models on real posters.
`public/bakeoff.php` sends each test photo to every model through OpenRouter, shows the answers
side by side, and lets you rate each one.

## Running it

1. Upload about 20 poster photos (JPEG, PNG or WebP) by FTP to `var/bakeoff/photos/` in the
   project folder. The folder sits outside the web folder, so the photos are not public.
   The page creates the folder on first visit if it does not exist yet.
2. Open `https://<your domain>/bakeoff.php?token=<CHECK_TOKEN>`.
3. Click **Run all missing**. Each photo goes to each model, two at a time; keep the tab open.
   20 photos × 4 models take roughly 5 to 15 minutes. Failed cells can be retried with the same button.
4. Rate each answer **good**, **ok** or **poor**. The table at the top sums up time, cost and
   average rating per model.

## Changing the prompt and vocabulary

The built-in prompt holds a first, rough tag vocabulary. To test a refined taxonomy, put the
complete prompt text in `var/bakeoff/prompt.txt` (start from the built-in one in `bakeoff.php`).
Each prompt version gets its own results, so earlier runs stay available: removing `prompt.txt`
brings the built-in prompt and its results back.

## Models

Default models (checked on 21 December 2026): `google/gemma-4-31b-it`, `qwen/qwen3.8-27b`,
`mistralai/mistral-large-4-0` (open-weight) and `anthropic/claude-sonnet-5.5` (closed baseline).
To test others, put one OpenRouter model id per line in `var/bakeoff/models.txt`.

## Corpus discovery

To find out which tags the real posters need, the page has a second mode with its own photos,
so the model test photos stay unchanged for later comparisons.

1. Upload photos by FTP to `var/discovery/photos/`.
2. Open `https://<your domain>/bakeoff.php?token=<CHECK_TOKEN>&set=discovery`
   (or follow the link at the top of the model test).
3. Click **Describe all missing**. One model describes each poster in its own words, sorted into
   the taxonomy families (occasion, typography, layout, colour, imagery, technique, style,
   street, mood, other), without a fixed list of words.
4. Click **Make summary**. All descriptions go to the model in one text-only request, which
   merges synonyms and counts how many photos use each term. The page also shows plain counts
   of the exact words, made without AI.
5. Click **Download results** for a JSON file with all descriptions, counts and the summary.

The discovery prompt can be replaced with `var/discovery/prompt.txt`; its model with
`var/discovery/models.txt` (only the first line is used for the summary).

## Privacy and cost

- Photos are scaled down to 1,600 px and stripped of all metadata (including GPS) before they
  are sent. Originals never leave the server.
- Requests ask OpenRouter to use only providers that do not store or train on the data.
- The OpenRouter key's spending limit caps the cost. A full run is expected to cost well under
  one euro (estimate); the page shows the real cost per answer.

The page is temporary and will be removed once a model is chosen.
