# Visitor Photo Slideshow

A small PHP and MySQL web app for events. Visitors scan a QR code, enter their name and upload photos from their phone. The photos play on a TV or computer display as a cinematic circular-gallery slideshow, and returning visitors see their earlier photos again.

This is a college assignment (Assignment 1: Visitor Photo Slideshow). The design is documented before the code, so read `ASSUMPTIONS.md` and `ARCHITECTURE.md` first.

## What the app does

- **Visitors** register with a unique sign-in name, a display name and a 4-digit PIN, tick a consent box and upload photos. Upload limits: 5 MB per file, 5 photos per upload, 15 photos per visitor at any time, and 10 minutes between uploads. Photos are checked on the server, corrected for orientation, resized to about 1920 pixels, stripped of metadata and saved as JPEG under random names. A returning visitor signs in with name and PIN, sees their earlier photos, can delete any of them and can change their display name.
- **The slideshow** runs on a display. A new photo plays right after the current one finishes. Each photo stays still for 4 seconds by default (the admin can set 3 to 10 seconds), then takes about 1 second to glide into the centre of a curved gallery. The admin can switch between three modes: continuous, visitor by visitor, and mixed with names.
- **The admin** has a password-protected dashboard to hide or delete photos, delete visitors, switch the slideshow mode and change a few settings.
- **Privacy:** photos need consent, only the display name is ever shown, visitors can delete their own photos, and all photos are deleted automatically after a retention period (7 days by default).

## Tech stack

- PHP (plain, no framework) on Apache
- MySQL (InnoDB)
- HTML, CSS and vanilla JavaScript (CSS 3D transforms for the gallery effect, no React, no WebGL)
- PHP GD extension for resizing photos

The reasons for each choice are in `ARCHITECTURE.md`.

## Requirements

- PHP 8.1 or later with these extensions: `gd`, `pdo_mysql`, `mbstring`, `fileinfo`
- MySQL 8, or MariaDB 10.4 or later (as bundled with XAMPP)
- Apache 2.4 with `.htaccess` overrides enabled (`AllowOverride All`, which XAMPP's default configuration allows), because the uploads folder is protected by `public/uploads/.htaccess`
- PHP settings: `upload_max_filesize` 5M or more, `post_max_size` 30M or more, `max_file_uploads` 5 or more, `max_execution_time` 120, `memory_limit` 256M or more recommended (large phone photos are decoded in memory)
- A recent browser (Chrome, Edge, Firefox or Safari) on phones and on the display

## Setup and run

The app runs locally for development and demos. It is not deployed online, so there is no deployed link.

Steps that apply now:

1. Clone this repository into your web server folder (for example `htdocs` in XAMPP).
2. Copy `.env.example` to `.env` and replace every value. Never commit `.env`.
3. Generate a signing key and put it in `APP_KEY`:

   ```
   php -r "echo bin2hex(random_bytes(32)), PHP_EOL;"
   ```

4. Set `APP_URL` to your computer's address on the local network, so phones can reach it through the QR code.
5. Create the database. Use phpMyAdmin or the MySQL client, and use the same name as `DB_NAME`:

   ```sql
   CREATE DATABASE visitor_photo_slideshow CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
   ```

   With XAMPP you can use `root` and an empty password for local development (`DB_USER=root`, `DB_PASS=`), or create a dedicated user.
6. Install the tables from the project folder. It is safe to run again:

   ```
   php bin/install.php
   ```

   If `php` is not on your path, use XAMPP's copy, for example `C:\xampp\php\php.exe bin\install.php`.

7. Make sure `public/uploads/` is writable by the web server (it already is on a normal XAMPP setup on Windows).
8. Open the site in a browser, for example `http://localhost/visitor-photo-slideshow/public/` on your computer, or the `APP_URL` address on a phone on the same Wi-Fi.
9. Register, upload a photo and look at the My photos page.
10. Open `public/display.php` on the device that acts as the slideshow (a browser window on a computer, or a browser on a smart TV). It needs no sign-in: it is the public screen. Your photo should appear within a few seconds. Tap or click once to switch it to fullscreen (S12).
11. Open `public/admin.php`, sign in with `ADMIN_PASSWORD` from `.env`, and use it to change the slideshow mode, the still time, the effects level and the retention period, hide or delete photos, delete visitors and run cleanup on demand.

## Status

| # | Milestone | Status |
|---|---|---|
| 1 | Repository setup | Done |
| 2 | Database schema | Done |
| 3 | Shared look | Done |
| 4 | Register and sign in | Done |
| 5 | Upload validation and images | Done |
| 6 | Upload transaction | Done |
| 7 | My photos and deletion | Done (visitor side) |
| 8 | Admin dashboard | Done |
| 9 | Cleanup | Done |
| 10 | Playlist builder | Done |
| 11 | Basic slideshow endpoint | Done |
| 12 | Display state and acknowledgements | Done |
| 13 | Plan versions and priority | Done |
| 14 | Mode B turn state | Done |
| 15 | Timing bounds | Done |
| 16 | Circular gallery | Done |
| 17 | Effects levels | Done |
| 18 | QR code | Done |
| 19 | Polish | Partial (tested in desktop Chrome and Firefox windows; not yet tried on an actual smart TV browser or over a real phone-to-computer Wi-Fi connection) |
| 20 | Tests and docs | Partial (automated tests cover every milestone; the manual test plan with results below still needs a real multi-device run) |

## Project layout so far

| Path | Contents |
|---|---|
| `sql/schema.sql` | The seven tables and the settings seed |
| `config/` | `.env` loader and the validated configuration with the fixed rules |
| `src/` | Database connection, visitors, uploads, images, deletion, settings, cleanup, the QR code, the slideshow playlist protocol and the page layout |
| `bin/install.php` | Command line script that installs the schema |
| `public/` | The visitor pages (landing, register, sign in, upload, My photos), the admin dashboard, the QR code image and the slideshow display |
| `public/display.php` | The slideshow page and its JSON poll endpoint in one file (GET renders the page, POST is the poll) |
| `public/assets/` | The shared theme (`css/theme.css`), the slideshow look (`css/slideshow.css`) and the scripts (`js/app.js`, `js/upload.js`, `js/slideshow.js`) |
| `public/uploads/` | Photo files only, protected by `.htaccess` |
| `tests/` | Plain PHP test scripts |

## Documentation

| File | Contents |
|---|---|
| `ASSUMPTIONS.md` | Every gap in the assignment that was filled, and why |
| `ARCHITECTURE.md` | Stack reasons, data model, diagrams, upload and slideshow protocol |
| `AI_LOG.md` | Key AI interactions, including where the AI was wrong and how it was fixed |
| `.env.example` | Placeholder settings. Real values go in `.env`, which is never committed |
| `public/uploads/.htaccess` | Stops PHP from running in the uploads folder and serves only image files |

## Testing

Automated tests are plain PHP scripts in `tests/` (no extra dependencies), added with the code they check. Run them from the project folder:

```
php tests/test_config.php
php tests/test_visitors.php
php tests/test_images.php
php tests/test_schema.php
php tests/test_uploads_db.php
php tests/test_display.php
```

- `tests/test_config.php` checks the `.env` parser, the configuration checks, the fixed rules and the SQL splitter. It needs no database.
- `tests/test_visitors.php` checks the name and PIN rules and the helper functions. It needs no database.
- `tests/test_images.php` checks image validation, resizing, EXIF orientation and metadata removal. It needs the `gd` and `fileinfo` extensions but no database.
- `tests/test_schema.php` checks the installed tables, keys, foreign keys, the settings seed and the cascade rules against your database. Run `php bin/install.php` first. It rolls back everything it inserts.
- `tests/test_uploads_db.php` checks registration, sign-in and lockout, uploads, the cooldown and photo limits, ownership and deletion against your database. It writes real files to `public/uploads/` and removes its test data at the end.
- `tests/test_display.php` checks the signed tokens, the mode A playlist order, the acknowledgement timing rule (an ack sent before a photo's still time is over is held, not accepted), hidden and expired photos being left out, and mode B's name card, against your database. `process_display_poll()` opens its own transaction, so this script cannot run inside one rolled-back transaction like `test_schema.php`; instead it creates its own visitors and photos with a random suffix and deletes everything it added, settings it changed included, even if an assertion fails partway through.

Each script prints PASS or FAIL lines and exits with code 1 if anything failed. All six currently pass (293 checks). A manual multi-device test plan (a phone uploading while a second browser window plays the slideshow) is still to be run and recorded; the automated tests above exercise the same protocol through direct calls instead.

## Commit history

Each milestone is committed separately, so the history shows how the project grew.
