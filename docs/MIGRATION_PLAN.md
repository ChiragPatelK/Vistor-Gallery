# Migration Plan: Visitor Photo Slideshow v1 -> v2 ("MemoryWall Live")

This document is the Phase 0 audit and migration plan for rebuilding the Visitor Photo Slideshow into **MemoryWall Live** (v2). It maps every existing file in the repository to **Keep / Port**, **Replace**, or **Delete**, and defines the clean v2 file list.

---

## 1. Audit Summary of Current Repo (v1)

The current repository has several structural and security issues:
1. **Two architectures side-by-side**: an older procedural `src/` layer (`src/bootstrap.php`, `src/visitors.php`, `src/uploads.php`, `src/display.php`, etc.) and a newer `app/` MVC layer (`app/Controllers/*`, `app/Core/*`, `app/Services/*`, `app/Views/*`) that `public/*.php` currently boots into.
2. **No event isolation**: photos belong to one global pool; QR codes go straight to upload without event-scoped tokens or per-event consent.
3. **Weak visitor auth**: returning visitors use name + 4-digit PIN instead of username + password (`password_hash` / `password_verify`).
4. **Public photo storage**: photos are stored in `public/uploads/` (including a sample `.jpg` currently committed/present there) instead of private storage outside `htdocs` served via `media.php`.
5. **Over-engineered slideshow**: `src/display.php` (~860 lines) and `public/assets/js/slideshow.js` (~449 lines) implement HMAC-signed tokens, `play_seq`, `plan_ver`, `issued_plan`, and Mode A/B/C turn state.
6. **Repo hygiene & security**:
   - `Downloads - Shortcut.lnk` is present in the project root.
   - `.env` is present in the workspace (must remain untracked, never committed, and `APP_KEY` should be regenerated).
   - CSRF and output escaping need consistent enforcement across all POST forms and AJAX endpoints.
   - `display_errors` must be off in production with error logging outside web root.

---

## 2. What to Keep / Port

| Current Path | Action | Notes |
|---|---|---|
| `src/qrcode.php` | **Port -> `src/Qr.php`** | Self-contained SVG QR encoder (no external service). Keep and wrap cleanly. |
| `src/images.php` | **Port -> `src/Uploads.php` / `src/Storage.php`** | Keep `finfo` MIME check, `getimagesize`, GD re-encode (strips EXIF/GPS, fixes orientation, resizes to max 1920px), and random filenames. Change storage path from `public/uploads/` to private `STORAGE_PATH`. |
| `src/sql_tools.php` | **Port -> `src/helpers.php` or `bin/install.php`** | Statement splitter for `sql/schema.sql` and `sql/seed_demo.sql`. |
| `app/Core/Security.php` | **Port -> `src/helpers.php` / `src/Csrf.php`** | Security headers (`X-Content-Type-Options`, `X-Frame-Options`, `Referrer-Policy`, `CSP`) and `e()` `htmlspecialchars` helper. |
| `app/Core/Session.php` | **Port -> `src/Auth.php` & `src/Csrf.php`** | Strict mode, `HttpOnly`, `SameSite=Lax`, `session_regenerate_id(true)`, flash messages, and separate visitor/admin session keys (`visitor_id` vs `admin_id`). |
| `src/db.php` | **Port -> `src/Db.php`** | PDO connection with `ERRMODE_EXCEPTION`, `ATTR_EMULATE_PREPARES => false`, `SET time_zone = '+00:00'`, and `STRICT_ALL_TABLES`. |
| `config/env.php` & `config/config.php` | **Refactor -> `config/config.php` & `config/constants.php`** | Simplify rules (remove PIN, cooldown, Mode A/B/C; add `STORAGE_PATH`, `LOG_PATH`, event/upload constants). |
| `bin/install.php` | **Keep & Update** | Update to install `sql/schema.sql` and optionally seed demo data / initial admin from `.env`. |
| `.env.example`, `.gitignore` | **Keep & Update** | Add `STORAGE_PATH`, private logs, and remove `public/uploads/*` rules once `public/uploads/` is deleted. |
| `AI_LOG.md` | **Keep & Append** | Preserve all existing v1 entries; add a `## Entries from this v2 rebuild` section. |
| `README.md`, `ASSUMPTIONS.md`, `ARCHITECTURE.md` | **Keep & Rewrite for v2** | Update to reflect v2 architecture, ER diagram, sequence diagrams, and v1->v2 changes. |

---

## 3. What to Delete

### Root / Hygiene
- `Downloads - Shortcut.lnk` (stray Windows shortcut)
- Regenerate `APP_KEY` in `.env` (never commit `.env`)

### Duplicate `app/` MVC Layer (all files)
- `app/autoload.php`
- `app/Controllers/*` (`AdminController.php`, `DisplayController.php`, `UploadController.php`, `VisitorController.php`)
- `app/Core/*` (`App.php`, `Database.php`, `Request.php`, `Response.php`, `Security.php`, `Session.php`)
- `app/Services/*` (`AdminService.php`, `QrService.php`, `SlideshowService.php`, `UploadService.php`, `VisitorService.php`)
- `app/Views/*` (`admin/*`, `display/*`, `layouts/*`, `visitor/*`)

### Old Procedural `src/` Files (replaced by single-responsibility `src/*.php`)
- `src/admin.php`, `src/admin_layout.php`, `src/bootstrap.php`, `src/cleanup.php`, `src/db.php`, `src/deletion.php`, `src/display.php` (~860 lines HMAC/play_seq logic), `src/helpers.php`, `src/images.php`, `src/layout.php`, `src/qrcode.php` (after porting to `src/Qr.php`), `src/settings.php`, `src/sql_tools.php`, `src/uploads.php`, `src/visitors.php`

### Old `public/` Entrypoints, Uploads, and Assets
- `public/admin-login.php`, `public/admin-logout.php`, `public/admin.php`, `public/qr.php`, `public/signin.php`, `public/signout.php` (replaced by `public/login.php`, `public/logout.php`, `public/admin/*`)
- `public/uploads/` (entire directory including `.htaccess`, `.gitkeep`, and `8933db262090165373496e09239ff25e.jpg`)
- `public/assets/css/admin.css`, `public/assets/css/theme.css`, `public/assets/css/slideshow.css` (replaced by unified `public/assets/css/app.css` + slideshow styles)
- `public/assets/js/app.js`, `public/assets/js/slideshow.js`, `public/assets/js/upload.js` (rewritten cleanly for v2)

### Old `tests/`
- `tests/helpers.php`, `tests/run_all.php`, `tests/test_*.php` (replaced by v2 test suite in Phase 9)

---

## 4. Target v2 File List

```text
vistorgallery/
  .env.example
  .gitignore
  README.md
  ASSUMPTIONS.md
  ARCHITECTURE.md
  AI_LOG.md
  bin/
    install.php               # Installs sql/schema.sql and seeds admin/demo data
    cleanup.php               # CLI retention & pending-deletion cleanup
  config/
    config.php                # Reads .env, validates required keys & STORAGE_PATH
    constants.php             # Fixed app constants (limits, MIME types, throttle)
  docs/
    MIGRATION_PLAN.md         # This file
  public/                     # Web root target
    index.php                 # Landing / active event entry or helpful instructions
    event.php                 # Visitor Step 1: validates ?t=<qr_token> & event status
    register.php              # Visitor Step 2a: username + display_name + password
    login.php                 # Visitor Step 2b: username + password + throttle
    logout.php                # Visitor logout (POST + CSRF)
    upload.php                # Visitor Step 3: Tab A (Upload new) & Tab B (My earlier photos)
    my-photos.php             # Visitor's photos at this event (withdraw / show again / delete)
    media.php                 # Private photo delivery with permission check
    display.php               # TV slideshow page (?event=<slug>&key=<display_key>)
    display-poll.php          # JSON polling endpoint for TV slideshow
    admin/
      login.php               # Admin login + throttle
      logout.php              # Admin logout (POST + CSRF)
      index.php               # Admin dashboard overview
      events.php              # List & create events (transactional)
      event.php               # Single event: QR, TV link, settings, status toggle
      photos.php              # Event photo moderation grid (hide/remove/restore)
      visitors.php            # Visitors list & photo counts
      log.php                 # Audit log (photo_action_logs) & retention cleanup trigger
    assets/
      css/
        app.css               # Unified light-theme design tokens + dark TV slideshow styles
      js/
        app.js                # Shared UI helpers (copy link, confirm dialogs, tabs)
        upload.js             # Drag-and-drop, previews, client validation, XHR progress
        slideshow.js          # Simple queue (current, pending, shown), 3-4s polling, Ken Burns
      img/
  sql/
    schema.sql                # 10 tables (9 core + login_attempts), InnoDB, utf8mb4, UTC
    seed_demo.sql             # 1 demo event, 2 demo visitors (admin seeded from .env)
  src/
    Db.php                    # PDO connection (UTC, exceptions, no emulated prepares)
    Auth.php                  # Visitor & Admin auth, separate session keys, login throttle
    Csrf.php                  # CSRF token generation and verification
    Events.php                # Events CRUD, transactional create, settings, token/key lookup
    Photos.php                # Photo queries, ownership checks, admin moderation, delete
    Consent.php               # Per-event consent grant/withdraw, reuse, eligible_at updates
    Uploads.php               # Validation, GD re-encode, idempotent upload_requests, transaction
    Slideshow.php             # Eligible queue query (max 200) & display key verification
    Storage.php               # Private storage path, write-and-delete probe, safe file delete
    Logger.php                # Audit logging to photo_action_logs + app error log
    Qr.php                    # Self-contained SVG QR code generator
    helpers.php               # Escaping e(), redirects, flash messages, URL builders
  views/
    partials/
      header.php              # Shared visitor/public header
      footer.php              # Shared footer
      admin_header.php        # Admin sidebar layout header
      admin_footer.php        # Admin sidebar layout footer
      flash.php               # Flash message renderer
    visitor/                  # Templates for event, register, login, upload, my-photos
    admin/                    # Templates for admin pages
    display/                  # Template for TV slideshow stage & waiting screen
  tests/
    MANUAL_TESTING.md         # Structured manual test checklist
    run_all.php               # Plain PHP CLI test runner
    test_*.php                # Unit/integration tests per phase
```

---

## 5. Verification Plan (Per Phase)

- **Phase 1**: Run `php bin/install.php` (or import `sql/schema.sql`), verify all 10 tables exist, and verify `Storage::probe()` succeeds on `STORAGE_PATH`.
- **Phase 2–8**: Verify each endpoint in the browser on XAMPP (`http://localhost/vistorgallery/public/...`) and run targeted PHP CLI checks where applicable.
- **Phase 9**: Run `php tests/run_all.php` and complete `tests/MANUAL_TESTING.md`.
