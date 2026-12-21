# Hosting check (phase 0)

Before building the app we check that the shared hosting can run it (see ADR-0003).
The check consists of three parts:

- `public/check.php`: a status page, protected by a secret token.
- `cron/heartbeat.php`: a tiny job that the hosting's cron runs every 15 minutes.
- `.github/workflows/deploy.yml`: uploads the app to the hosting by FTPS on every change to `main`.

## Setup

1. In the hosting control panel, create a dedicated FTP user limited to one folder for this
   project, for example `/geileplakate/`.
   Log in once with this user in an FTP client and create a text file named
   `.geileplakate-deploy-target` in the target folder, containing only `geile-plakate-berlin`.
   The deploy refuses to upload anywhere this file is missing, so a wrong login or folder
   cannot write files into the wrong place.
2. Point a (sub)domain at the `public/` folder inside it, for example `/geileplakate/public/`.
   Only `public/` may be reachable from the web; `config/`, `cron/` and `var/` sit next to it.
3. In GitHub, under Settings > Secrets and variables > Actions, add the secrets
   `FTP_SERVER`, `FTP_USERNAME`, `FTP_PASSWORD`, `FTP_SERVER_DIR` (the target folder as the FTP user sees it, ending in `/`;
   `./` when the user is locked to the project folder)
   and `CHECK_TOKEN` (a long random string, at least 24 characters). Optional:
   `OPENROUTER_API_KEY` and `DB_HOST`, `DB_NAME`, `DB_USER`, `DB_PASS`.
4. Start the Deploy workflow under Actions > Deploy > Run workflow.
5. In the control panel, add a cron job every 15 minutes that runs `cron/heartbeat.php` with PHP.
6. Open `https://<your domain>/check.php?token=<CHECK_TOKEN>`.

## Reading the result

Green is fine, yellow needs a look, red blocks the plan. The most important rows are
**Outbound HTTPS** (needed for AI tagging and Pixelfed) and **Cron** (needed for timed publishing).
Upload limits in yellow can usually be raised in the control panel's PHP settings.

The check page is temporary and will be replaced by a status page inside the app.
