# AGENTS.md — AI Orchestration Notes for Folio

This file documents how AI agents should be configured, scoped, and orchestrated
when working in this repo. It exists because "agent setup" is part of the exercise
and because these decisions matter on a real project.

---

## Why this file exists

AI agents working in a codebase without context files make predictable mistakes:
- They edit `schema.sql` instead of writing migrations
- They forget to call `audit_log()`
- They invent abstractions the codebase doesn't need
- They write tests that don't follow the existing pattern

`CLAUDE.md` gives agents the what. This file gives them the how and when.

---

## Agent permission boundaries

### Allowed without human review
- Reading any file
- Running `docker compose exec app php tests/test.php`
- Writing new migration files in `migrations/`
- Adding tests to `tests/test.php`
- Editing `public/*.php` for UI changes

### Requires human review before commit
- Any change to `lib/bootstrap.php` — core helpers, changes affect everything
- Any change to `seed.php` — affects the fresh-clone experience for reviewers
- Any change to `docker-compose.yml` or `Dockerfile`
- Deleting or renaming files

### Never allowed
- Editing `schema.sql` directly
- Adding `composer.json` or external dependencies
- Storing credentials or tokens in code
- Bypassing `h()` for output escaping

---

## Task decomposition — when to use subagents

For a 3-hour take-home, a single agent context is fine.
On a real project, here's how I'd decompose:

### Sequential (one agent, one task at a time)
Use when tasks share state or ordering matters:
- Migration → seed update → test → UI change
- Always run tests between steps, not just at the end

### Parallel (multiple agents, independent tasks)
Use when tasks are truly isolated:
- Writing tests for feature A while implementing feature B UI
- Generating migration SQL while writing the PHP that uses it

### This repo specifically
Features were independent enough to parallelize, but the shared `seed.php` and
`tests/test.php` create a merge conflict risk. Sequential was the right call here.

---

## Prompting conventions for this repo

When prompting an agent to work in this codebase, always include:

```
Read CLAUDE.md before writing any code.
After each change, run: docker compose exec app php tests/test.php
Do not edit schema.sql. Write migrations instead.
Call audit_log() for every write action.
```

Shorter version for inline prompts:
```
Follow CLAUDE.md conventions. Tests must pass. Migrations not schema.sql.
```

---

## Where AI helped in this exercise

- Reading and summarizing the existing codebase quickly
- Generating boilerplate PHP (prepared statements, audit_log calls)
- Writing comprehensive test cases faster than manual writing
- Catching the audit_log requirement in the README I might have skimmed

## Where I kept humans in the loop

- **Slug format decision** — AI suggested several options, I chose kebab + 4-char hex
  and justified the tradeoff (collision resistance vs readability)
- **Search approach** — AI offered fuzzy search; I decided LIKE was appropriate for
  this scale and said so explicitly
- **Token vs slug access** — AI suggested slugs could replace tokens; I rejected this
  because they serve different purposes (staff UX vs recipient privacy)
- **Migration tracking** — AI wrote a simple glob approach; I consciously accepted the
  known limitation and documented it rather than over-engineering

## Where I pushed back on AI suggestions

The most important moment: AI suggested extending `share.php` to accept slugs as an
alternative recipient entry point. I said no. Slugs are guessable by design — that's
what makes them human-readable. Tokens are opaque by design — that's what makes them
safe for recipients. Mixing the two would have been a security regression dressed up
as a feature.

This is the kind of call an AI can't make reliably without domain context. It requires
understanding *why* the token mechanism exists, not just *what* it does.

---

## Production gaps acknowledged

Things deliberately left out of scope and why:

| Gap | Production fix | Why skipped |
|-----|---------------|-------------|
| No migration tracking table | `schema_migrations` table, skip applied files | Over-engineering for take-home |
| `current_staff()` hardcodes id=1 | Real session auth | Out of scope |
| No CSRF protection | CSRF tokens on all POSTs | Out of scope |
| SQLite single-writer | Postgres | Out of scope |
| Full-table-scan search | SQLite FTS5 virtual table | Fine at this scale |
| Timezone not stored with publish_at | Store UTC, display in user tz | Acceptable for single-server |

Documenting gaps is more valuable than hiding them. A reviewer who finds an undocumented
gap loses trust. A reviewer who sees it documented gains it.