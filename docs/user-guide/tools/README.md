# Regenerating the Movement user guide screenshots

The guide (`docs/user-guide/*.md`, Arabic) refers to the screenshots in `docs/user-guide/images/UC-xx/`. These tools regenerate them, and the combined `movement-user-guide.html`, from the code. Everything runs in throwaway Docker containers. Nothing touches your `.env`, your database or any shared server (plan Revision 20, CLAUDE.md "Test runs").

## Usage

```bash
docs/user-guide/tools/run.sh                 # every use case, from the committed HEAD
SOURCE=worktree docs/user-guide/tools/run.sh # include uncommitted changes
docs/user-guide/tools/run.sh UC-08 UC-09     # only these use cases (others keep their images)
docs/user-guide/tools/run.sh --html-only     # rebuild movement-user-guide.html only
```

Options (environment variables):

| Variable | Default | Meaning |
|---|---|---|
| `SOURCE` | `head` | `head`: `git archive HEAD`. `worktree`: tracked and untracked, non-ignored files |
| `KEEP_IMAGES` | `0` | `1` keeps the Docker images it built or pulled |
| `KEEP_RAW` | `0` | `1` keeps the temporary work folder: tree, raw PNGs, snapshot |
| `LOG_DIR` | `~/movement-guide-logs` | Capture log (`log-*.jsonl`) and the app log tail. **Never commit these.** |

Requirements: Docker and about 6 GB of free disk. Internet is needed only while the images are built, for the base images, apt and npm packages, and the CDN recording. At run time, the app, MySQL and the browser share an `--internal` Docker network with no route out.

## What happens

1. **Images.**
   - `php.Dockerfile` is PHP 8.3 CLI with `pdo_mysql`, `intl`, `gd`, `zip` and `bcmath`, plus `libfaketime`, the MySQL client and Composer.
   - `playwright.Dockerfile` is Chromium, `pngquant`, `optipng`, `marked`, `mermaid` and Noto fonts. At build time it loads `cdn-page.html` once with `record-cdn.mjs` and records every CDN file the layout uses (Bootstrap, Font Awesome, Google Fonts, SweetAlert2, …) into `/tools/cdn.har`. At capture time those files are served from that recording.
2. **Tree.** A copy of the source without `.env`. `.env.example` becomes `.env` with a random `APP_KEY`, a random DB password and `APP_ENV=local`. `composer install` runs on the unchanged `composer.lock`.
3. **Database.** MySQL 8.0 on tmpfs. `migrate:fresh`, then `rightDatabaseSeeder`, `BranchSeeder`, `SettingSeeder` and `MovementDemoSeeder`, then a `mysqldump` snapshot.
4. **Per use case.**
   - Restore the snapshot, so every use case starts from the same data.
   - Start the app with `php -S … server.php`. `artisan serve` would drop the environment variables below.
   - Run `capture.mjs UC-xx` in the browser container.
5. **Optimise.** `pngquant --quality 80-95`, near-lossless and text stays sharp, then `optipng -o2`. Copy to `docs/user-guide/images/`.
6. **HTML.** `build-html.mjs` joins the chapters into `movement-user-guide.html`. Images become data URIs, and Mermaid diagrams are rendered to static SVG. **The build fails if any image or chapter link in the Markdown is broken.**
7. **Clean-up.** Containers, the network and the work folder are removed. Images are removed too, unless they existed before or `KEEP_IMAGES=1`.

### Frozen clock

Every screenshot shows **Tuesday 2026-12-15 09:00 Asia/Amman** (06:00 UTC):

- PHP runs under `libfaketime` (`LD_PRELOAD`, `FAKETIME=@2026-12-15 06:00:00`, `FAKETIME_DONT_RESET=1`). The demo seeder places its records around that instant.
- The browser clock is fixed with Playwright `page.clock.setFixedTime`.
- Sessions use the **cookie** driver. The file driver compares the real file times with the faked clock and expires every session.

No application code is changed for this.

### Booking mode and joining switch

Each use case can set `mode` (`auto_confirm` or `manager_approval`) and `joining` (`true` or `false`) in `cases.mjs`. `run.sh` passes them to the app as `MOVEMENT_BOOKING_MODE` and `MOVEMENT_JOINING_ENABLED` and restarts it. UC-09 and UC-47 run in `manager_approval` mode. `UC-08-off` and `UC-44-off` run with joining switched off and add their steps to UC-08 and UC-44.

### Phone screenshots and the stale minified stylesheet

The committed `public/assets/theme/css/Style.min.css` is older than `Style.css`: it lacks the mobile guard that resets the sidebar margin below 992 px, so on a phone every RTL page sits about 230 px off-screen. The project's asset build (`npm run prod`, `mix.minify` in `webpack.mix.js`) regenerates the file from `Style.css`. For phone-sized contexts only, `capture.mjs` serves `Style.css` in place of `Style.min.css`, so the phone shots show the built layout. No application file is changed; desktop shots use the committed files as they are. Once `Style.min.css` is rebuilt and committed, this route can be removed.

## Files

| File | Role |
|---|---|
| `run.sh` | The whole pipeline above |
| `capture.mjs` | Logs in as a demo user, captures and annotates screenshots, audits each page |
| `cases.mjs` | One entry per use case (UC-01 … UC-61): the steps, the demo user and the mode |
| `build-html.mjs` | Builds the combined HTML and checks every image and link |
| `php.Dockerfile`, `playwright.Dockerfile` | The two images |
| `cdn-page.html`, `record-cdn.mjs` | CDN recording at image build time |

Demo data comes from `database/seeders/MovementDemoSeeder.php`. It **refuses to run unless `APP_ENV` is `local` or `testing`**, no other seeder calls it, and it must never run in production (plan Revision 20; runbook §7). Demo users are `<key>@movement-demo.test` with the password `Demo@2026`, for example `manager@movement-demo.test`.

## Annotations and audit

- `shot(page, name, { marks })` draws an orange box and a numbered badge on each target. The numbers match the numbered explanations under the image in the guide.
- Native `confirm()` dialogs are not part of the page, so `withConfirm()` reads the real message, draws a replica with that exact text, captures it, then accepts.
- Each screenshot also writes one line to the log. The line records the user, mode, URL, the visible alert texts and the labels of the numbered targets.
- `audit()` also logs findings:
  - untranslated `movement.*` keys;
  - Latin-only labels;
  - horizontal overflow, especially at the 390 px mobile width;
  - console errors and HTTP 5xx responses.

  Review them after a run: `grep '"finding"' ~/movement-guide-logs/log-*.jsonl`.

## Changing a use case

Edit its entry in `cases.mjs`, run `SOURCE=worktree docs/user-guide/tools/run.sh UC-xx`, look at the new images, and update the step text in the chapter if the screen changed. Step file names are `step-NN-<name>[-mobile].png`. Keep the numbering in step with the text.
