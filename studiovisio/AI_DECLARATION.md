# AI declaration: Studio Visio (CS442 E-commerce final project)

Student: Andrew Quarcoo · Faculty: David Sampah · Ashesi University, 2026

The brief requires AI use to be declared on every page of the application,
in a comment on every source file, and overall in the report. This file is
what those comments point to.

## Where the declaration appears

| Place | What it shows | Source |
|-------|---------------|--------|
| Every source file | An `AI use:` line in its header comment | the files themselves |
| The report: declaration page, Chapter 8 and Table 8.1 | The overall figure, and for every page of the application the AI-generated/assisted % and independent % (they add up to 100%), the AI-assisted parts and what was done independently | `docs/report/ai_declaration.php`, read by `docs/report/build_report.py` |

The declaration is not shown on the website itself (removed at the
author's request).

## The figures

**Overall share generated or assisted by AI: _to be entered by the author_.**

The percentages are the author's own honest estimate and are set in one
place: `AI_DECLARATION_OVERALL` (and, optionally, a page's `'ai'` value) in
`docs/report/ai_declaration.php`. Until they are entered the report shows a
highlighted blank instead of an unconfirmed number. After editing, run
`python3 docs/report/build_report.py`.

## Tool

Claude (Anthropic), used through Claude Code.

## Why AI was used

To speed up drafting of routine code (page templates, form handling, SQL
statements) and to get a second opinion on security, so more time went into
the business rules, testing and the parts that make this shop different.

## Implications

AI output can be wrong or insecure while looking confident. Every
AI-assisted part was read, run and tested before use (`tests/unit.php`,
`tests/parity.mjs`, `tests/http_test.php`, `deploy/worker` tests), and the
student remains responsible for all of it. No customer data was ever given
to the AI.

## Page by page

The per-page account of what AI assisted with and what was done
independently is in `AI_DECLARATION_PAGES` in `docs/report/ai_declaration.php`
and appears in the report as Table 8.1. The author must check that every
"done independently" line is true before submission.
