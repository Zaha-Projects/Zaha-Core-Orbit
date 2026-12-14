# Illustrated user guide tools

Shared tools that regenerate the screenshots and the combined HTML of the illustrated Arabic user guides:

| Guide | Folder | Seeder |
|---|---|---|
| Bazaars & Ramadan iftars | `docs/events-user-guide` | `EventsGuideDemoSeeder` |

They run on the local machine, without Docker. Nothing writes to `.env` or to the development database.

## Usage

```bash
docs/guide-tools/run.sh docs/events-user-guide                 # every use case of that guide
docs/guide-tools/run.sh docs/events-user-guide UC-04 UC-05     # only these (others keep their images)
docs/guide-tools/run.sh docs/events-user-guide --html-only     # rebuild the combined HTML only
```

| Variable | Default | Meaning |
|---|---|---|
| `GUIDE_DB` | `orbit_guide` | Database created for the run and dropped afterwards. **Must differ** from `DB_DATABASE` in `.env`; the script refuses otherwise. |
| `KEEP_DB` | `0` | `1` keeps the guide database after the run. |
| `PORT` | `8765` | Port of the temporary `php -S` server. The run stops if the port is already in use. |
| `CHROME` | `/usr/bin/google-chrome` | Browser driven by `playwright-core`. |
| `NODE_DIR` | temp folder | Folder with `node_modules` (`playwright-core`, `marked`, `mermaid`). Installed there when missing; reuse one to skip the install. |
| `LOG_DIR` | `~/guide-logs/<guide>` | Capture log (`log-*.jsonl`) and the last `server.log`. **Never commit these.** |

Requirements: PHP 8.3 with `intl`, the MySQL client and `mysqldump` (credentials read from `.env`), Node 18+, Google Chrome, and `pngquant` or Python Pillow.

## A guide folder

```text
docs/<guide>/
  index.md, 01-….md, …          chapters (Arabic)
  images/UC-xx/step-nn-….png    generated screenshots
  <guide>.html                  generated combined HTML
  tools/guide.json              {"seeder", "html", "title", "chapters"}
  tools/cases.mjs               exports CASES, USERS and optionally PASSWORD (default Demo@2026)
```

`cases.mjs` holds one entry per use case, in guide order: `{ hidden?: true, run: async (h) => {} }`. The helpers are:
- `as(userKey)`: logs in and returns a page;
- `shot(page, name, { marks, full, clip })`: annotates and saves one step, with numbered orange badges in mark order;
- `submit(page, button)` and `navigating(page, action)`: click and wait for the next page;
- `withConfirm` and `confirmDialog`: SweetAlert2 confirmations.

A `hidden` case (such as `UC-00`) is captured only when named explicitly: use it to explore screens while writing cases.

## What happens

1. **Database.** `GUIDE_DB` is recreated, then `migrate --seed` and the guide's seeder, then a `mysqldump` snapshot.
2. **Per use case.**
   - The snapshot is restored and the app starts with `php -S … server.php`.
   - Every PHP process gets `DB_DATABASE=$GUIDE_DB`, `APP_ENV=local`, `SESSION_DRIVER=file`, `MAIL_MAILER=log`, `QUEUE_CONNECTION=sync` and `CACHE_DRIVER=array` through the environment.
   - `capture.mjs UC-xx` runs.
   - The server and its workers are stopped after each use case.
3. **Optimise** with `pngquant` (or a Pillow palette fallback) and copy into `<guide>/images/`.
4. **HTML.** `build-html.mjs` joins the chapters into one page. Images become data URIs, and Mermaid diagrams are pre-rendered to SVG. **The build fails if any image or chapter link is broken.**
5. **Clean-up.** The guide database is dropped (unless `KEEP_DB=1`) and the work folder is removed.

The browser may reach only the app and the CDNs the layout uses; every other request is aborted.

### Findings

`grep '"finding"' $LOG_DIR/log-*.jsonl` lists:
- marks whose target was not found;
- console or server errors;
- untranslated keys visible on a page.

The fullcalendar CDN files (`index.global.min.css` returns 404) are a known layout issue.
