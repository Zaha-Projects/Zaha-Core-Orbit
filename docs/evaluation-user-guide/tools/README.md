# Evaluation guide: screenshot tools

The capture and build scripts are shared by every illustrated guide: see [docs/guide-tools/README.md](../../guide-tools/README.md).

This folder holds only what is specific to this guide:

| File | Content |
|---|---|
| `guide.json` | Demo seeder (`EvaluationDemoSeeder`), output HTML file, title and chapter order. |
| `cases.mjs` | Demo users (`USERS`, `PASSWORD`) and one entry per use case (`CASES`, UC-01 … UC-19). |

```bash
docs/guide-tools/run.sh docs/evaluation-user-guide                # every use case
docs/guide-tools/run.sh docs/evaluation-user-guide UC-04 UC-05    # only these (others keep their images)
docs/guide-tools/run.sh docs/evaluation-user-guide --html-only    # rebuild evaluation-user-guide.html only
```

`console-or-server-error` findings for the fullcalendar CDN files are a known layout issue and can be ignored.
