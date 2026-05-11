# CLAUDE.md — Agent Context for Folio

This file tells AI agents (Claude, Cursor, Copilot, etc.) how to work in this repo correctly.
Read this before touching any file.

---

## What this app is

Folio is a small internal PHP/SQLite app. Staff create documents and share them with recipients
via one-time tokens. There is no frontend framework — it's plain PHP, SQLite, and vanilla CSS.

---

## Stack

| Layer      | Technology                        |
|------------|-----------------------------------|
| Language   | PHP 8.x                           |
| Database   | SQLite (file: `db.sqlite`)        |
| Server     | PHP built-in (`php -S`)           |
| Container  | Docker + Compose                  |
| Tests      | Plain PHP (`tests/test.php`)      |

---

## Project layout

```
lib/
  bootstrap.php   — DB connection, audit_log(), h(), random_token(), current_staff()
  layout.php      — render_header(), render_footer()
public/
  admin.php       — Staff UI: create docs, search, schedule, list
  share.php       — Staff UI: generate share token for a recipient
  view.php        — Recipient UI: view a document via token
  assets/         — CSS only
migrations/
  001_scheduled_publishing.sql
  002_readable_ids.sql
tests/
  test.php        — All tests live here, follow existing pattern
schema.sql        — Base schema, DO NOT EDIT directly
seed.php          — Drops and recreates db.sqlite, runs migrations, inserts fixtures
db.sqlite         — Generated, gitignored
```

---

## Hard rules — never break these

1. **Never edit `schema.sql` directly.** All schema changes go in `migrations/` as numbered SQL files.
2. **Always run migrations in `seed.php`.** The glob pattern is already there — just add a new file.
3. **Every user-facing string goes through `h()`** (htmlspecialchars wrapper). No exceptions.
4. **Every write action must call `audit_log()`** — see pattern below.
5. **Tests must pass after every change.** Run: `docker compose exec app php tests/test.php`
6. **`docker compose up` from a fresh clone must work.** Don't assume any local state.

---

## Key functions in `lib/bootstrap.php`

```php
db()                          // Returns singleton PDO (SQLite)
current_staff()               // Returns staff row for id=1 (hardcoded, no real auth)
audit_log($action, $entity_type, $entity_id, $details = [])  // Logs to audit_log table
random_token($bytes = 16)     // Returns hex string for share tokens
h($string)                    // htmlspecialchars — use on ALL output
```

---

## Audit log pattern — follow exactly

```php
audit_log('create', 'document', $docId, ['title' => $title]);
audit_log('create', 'share', $shareId, ['document_id' => $docId, 'recipient_email' => $email]);
audit_log('schedule', 'document', $docId, ['publish_at' => $publish_at]);
```

Action verbs in use: `create`, `schedule`. Add new verbs as needed, keep them past-tense-friendly.

---

## Database schema (current, post-migrations)

```sql
CREATE TABLE staff (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    email TEXT NOT NULL UNIQUE,
    name TEXT NOT NULL
);

CREATE TABLE documents (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    title TEXT NOT NULL,
    body TEXT NOT NULL,
    created_by INTEGER NOT NULL,
    created_at TEXT NOT NULL DEFAULT (datetime('now')),
    publish_at TEXT DEFAULT NULL,        -- NULL = publish immediately
    slug TEXT DEFAULT NULL,              -- human-readable ID e.g. welcome-packet-k7x2
    FOREIGN KEY (created_by) REFERENCES staff(id)
);

CREATE TABLE shares (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    document_id INTEGER NOT NULL,
    token TEXT NOT NULL UNIQUE,          -- opaque hex, recipient access only
    recipient_email TEXT NOT NULL,
    created_at TEXT NOT NULL DEFAULT (datetime('now')),
    FOREIGN KEY (document_id) REFERENCES documents(id)
);

CREATE TABLE audit_log (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    staff_id INTEGER,
    action TEXT NOT NULL,
    entity_type TEXT,
    entity_id INTEGER,
    details TEXT,                        -- JSON blob
    created_at TEXT NOT NULL DEFAULT (datetime('now'))
);
```

---

## Slug format

Slugs follow the pattern: `{kebab-title}-{4-char-hex}` e.g. `welcome-packet-k7x2`

- Generated on document creation, never changed after
- Used for staff identification only — NOT for recipient access
- Tokens remain the only recipient entry point (privacy boundary)
- Unique index enforced at DB level

---

## Scheduled publishing

- `publish_at` is stored as `TEXT` in SQLite datetime format: `YYYY-MM-DD HH:MM:SS`
- Timezone is `America/Chicago` (set in bootstrap.php) — all comparisons use `date('Y-m-d H:i:s')`
- Check happens in `view.php` — if `publish_at > now()`, return 403 with friendly message
- Staff can always see scheduling status in admin.php

---

## Search

- Implemented as `WHERE title LIKE '%term%'` in admin.php
- Substring match, case-insensitive in SQLite default collation
- Justified for internal staff tool with small dataset — no fuzzy matching needed
- If dataset grows, add FTS5 virtual table (SQLite supports it natively)

---

## Migration system

No migration framework. Files in `migrations/` are named `NNN_description.sql` and run
in glob order inside `seed.php`:

```php
foreach (glob(__DIR__ . '/migrations/*.sql') as $file) {
    $pdo->exec(file_get_contents($file));
}
```

**Known limitation:** No tracking table — re-running migrations on an existing DB will crash
on `ALTER TABLE` if the column already exists. This is acceptable for the take-home scope.
Production fix: add a `schema_migrations` table and skip already-applied files.

---

## Adding a new feature — checklist

- [ ] New schema change? → add `migrations/NNN_description.sql`
- [ ] Updated `seed.php` fixtures if needed
- [ ] Called `audit_log()` for every write action
- [ ] Used `h()` on all output
- [ ] Added at least one test in `tests/test.php`
- [ ] Verified `docker compose up` + tests pass from scratch

---

## What NOT to do

- Don't add composer dependencies — no package manager in this container
- Don't add JavaScript frameworks — vanilla only
- Don't store passwords or secrets in code
- Don't bypass the token mechanism for recipient access
- Don't edit `schema.sql` — migrations only
- Don't assume `current_staff()` is real auth — it returns id=1 always

---

## Running locally

```bash
docker compose up                                    # starts app on :8000, re-seeds DB
docker compose exec app php tests/test.php           # run tests
docker compose exec app php -r "require 'lib/bootstrap.php'; var_dump(db()->query('SELECT * FROM documents')->fetchAll());"  # quick DB check
```