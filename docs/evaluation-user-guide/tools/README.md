# Regenerating the evaluation & follow-up user guide screenshots

The guide (`docs/evaluation-user-guide/*.md`, Arabic) refers to the screenshots in `docs/evaluation-user-guide/images/UC-xx/`. These tools regenerate them, and the combined `evaluation-user-guide.html`, from the working tree. They run on the local machine, without Docker. Nothing writes to `.env` or to the development database.

## Usage

```bash
docs/evaluation-user-guide/tools/run.sh                 # every use case
docs/evaluation-user-guide/tools/run.sh UC-04 UC-05     # only these (others keep their images)
docs/evaluation-user-guide/tools/run.sh --html-only     # rebuild evaluation-user-guide.html only
```

| Variable | Default | Meaning |
|---|---|---|
| `GUIDE_DB` | `orbit_guide` | Database created for the run and dropped afterwards. **Must differ** from `DB_DATABASE` in `.env`; the script refuses otherwise. |
| `KEEP_DB` | `0` | `1` keeps the guide database after the run. |
| `PORT` | `8765` | Port of the temporary `php -S` server. |
| `CHROME` | `/usr/bin/google-chrome` | Browser driven by `playwright-core`. |
| `NODE_DIR` | temp folder | Folder with `node_modules` (`playwright-core`, `marked`, `mermaid`). Installed there when missing; reuse one to skip the install. |
| `LOG_DIR` | `~/evaluation-guide-logs` | Capture log (`log-*.jsonl`) and the last `server.log`. **Never commit these.** |

Requirements: PHP 8.3 with `intl`, the MySQL client and `mysqldump` (the credentials are read from `.env`), Node 18+, Google Chrome, and `pngquant` or Python Pillow for image optimisation.

## What happens

1. **Database.** `GUIDE_DB` is recreated, then `migrate --seed` and `EvaluationDemoSeeder`, then a `mysqldump` snapshot.
2. **Per use case.** Restore the snapshot, so every use case starts from the same data. Start the app with `php -S … server.php`. Every PHP process gets `DB_DATABASE=$GUIDE_DB`, `APP_ENV=local`, `SESSION_DRIVER=file`, `MAIL_MAILER=log`, `QUEUE_CONNECTION=sync` and `CACHE_DRIVER=array` through the environment. Then `capture.mjs UC-xx` runs.
3. **Optimise** with `pngquant`, or a Pillow palette fallback, and copy to `docs/evaluation-user-guide/images/`.
4. **HTML.** `build-html.mjs` joins the chapters into `evaluation-user-guide.html`. Images become data URIs, and Mermaid diagrams are rendered to static SVG. **The build fails if any image or chapter link in the Markdown is broken.**
5. **Clean-up.** The server stops, the guide database is dropped (unless `KEEP_DB=1`) and the work folder is removed.

The browser may reach only the app and the CDNs the layout uses (jsDelivr, cdnjs, Google Fonts, unpkg, jQuery). Every other request is aborted.

### Dates

There is no frozen clock. `EvaluationDemoSeeder` places its records relative to the start of the current month, so screenshots taken in another month show other dates with the same layout.

## Demo data (`database/seeders/EvaluationDemoSeeder.php`)

Runs only when `APP_ENV` is `local` or `testing`. Every account uses the password `Demo@2026`:

| Key | E-mail | Role | Branch |
|---|---|---|---|
| `followup` | `followup@evaluation-demo.test` | `followup_officer` | Mansoura |
| `evaluator` | `evaluator@evaluation-demo.test` | `evaluation_officer` | all |
| `viewer` | `viewer@evaluation-demo.test` | `evaluation_followup_viewer` | all |
| `relations` | `relations@evaluation-demo.test` | `relations_officer` | Mansoura |
| `manager` | `manager@evaluation-demo.test` | `relations_manager` | all |
| `admin` | `admin@evaluation-demo.test` | `super_admin` | all |

Activities (ids 2–12, created through the real services): three approved activities awaiting or past pre-evaluation, one closed activity with pending verifications, one verified and ready for evaluation, and evaluated activities in four branches so the branch scorecard has a ranking.

## Files

| File | Role |
|---|---|
| `run.sh` | The pipeline above. |
| `capture.mjs` | Logs in, runs one use case, annotates (numbered orange badges) and saves the screenshots; writes findings (missing annotation targets, console or server errors, untranslated keys) to the log. |
| `cases.mjs` | One entry per use case, in guide order. Record ids at the top match the seeder. |
| `build-html.mjs` | Builds `evaluation-user-guide.html`. |

## Adding or changing a use case

1. Add or edit the entry in `cases.mjs`. Take each shot with `shot(page, 'name', { marks: [...] })`; the marks are numbered in order, and the chapter text explains them as ①, ②, …
2. Run `run.sh UC-xx` and check `grep '"finding"' $LOG_DIR/log-*.jsonl`. `console-or-server-error` entries for the fullcalendar CDN files are a known layout issue and can be ignored.
3. Update the chapter and rebuild the HTML.
