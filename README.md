# MemoryWall Live (Visitor Photo Slideshow v2)

An event-first photo wall built with **plain PHP 8.1+**, **MySQL (InnoDB)**, **GD**, and **vanilla JavaScript**. Visitors scan an event QR code on their phone, sign in, upload photos (or reuse earlier ones) with explicit per-event consent, and watch them appear on the live TV slideshow.

---

## Features

- **Event-First Design**: Admins create separate events (`draft`, `live`, `closed`), each with its own QR token, private TV display link, and settings (`seconds_per_photo`, `show_names`, `max_photos_per_visitor`, `retention_days`).
- **3-Step Visitor Flow**: Scan QR → Register or Sign In (username + password) → Upload New or Reuse Earlier Photos with event-specific consent.
- **Privacy & Consent**: Per-event, withdrawable consent; EXIF/GPS metadata stripped via GD re-encoding; private storage outside `htdocs` served by `media.php`; visitor delete and retention cleanup.
- **Live TV Slideshow**: Dark cinematic display with blurred backdrop, Ken Burns fade, optional display name caption, 4-second polling, and a QR waiting screen when empty.
- **Admin Dashboard**: Sidebar layout for Events, Photo Moderation (hide/remove/restore), Visitors, Audit Log, and Retention Cleanup.

---

## Tech Stack

- **Backend**: Plain PHP 8.1+ (PDO, GD, `fileinfo`), zero frameworks or Composer dependencies
- **Database**: MySQL / MariaDB (InnoDB, `utf8mb4`, UTC)
- **Frontend**: HTML5, CSS3 (custom properties, mobile-first), vanilla JavaScript

---

## XAMPP Setup

1. **Copy project** into `C:\xampp\htdocs\Vistor Gallery` (or rename to `vistorgallery`).
2. **Start Apache and MySQL** in the XAMPP Control Panel.
3. **Create the database** in phpMyAdmin (`http://localhost/phpmyadmin`):
   ```sql
   CREATE DATABASE visitor_photo_slideshow CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
   ```
   > **Upgrading from v1?** Drop the old database first: `DROP DATABASE IF EXISTS visitor_photo_slideshow;` before running the `CREATE DATABASE` above.
4. **Configure `.env`**:
   - Copy `.env.example` to `.env`.
   - Generate a fresh `APP_KEY`:
     ```powershell
     C:\xampp\php\php.exe -r "echo bin2hex(random_bytes(32)), PHP_EOL;"
     ```
   - Set `DB_USER`, `DB_PASS`, `ADMIN_USERNAME`, `ADMIN_PASSWORD`, and `STORAGE_PATH=C:/xampp/storage_private/vistorgallery`.
5. **Check PHP upload limits** in `C:\xampp\php\php.ini` (recommended for 5 × 5 MB uploads):
   - `upload_max_filesize = 8M`
   - `post_max_size = 32M`
   - `extension=gd` and `extension=fileinfo` enabled (default in XAMPP).
6. **Install schema & demo data**:
   ```powershell
   C:\xampp\php\php.exe bin\install.php --demo
   ```
   *(Or import `sql/schema.sql` and `sql/seed_demo.sql` in phpMyAdmin, then create your admin user via `bin/install.php`.)*

---

## Demo Accounts

- **Admin**: Username and password set in your `.env` (`ADMIN_USERNAME` / `ADMIN_PASSWORD`). Change the default password after first login.
- **Demo Visitors** (if `--demo` was used):
  - Username: `riya` | Password: `password`
  - Username: `arjun` | Password: `password`
- **Demo Event**: `College Tech Fest 2026` (listed on `public/index.php` when live).

---

## Using the QR Code on a Phone (Same Wi-Fi)

1. Find your PC's local IPv4 address using `ipconfig` (e.g. `192.168.1.42`).
2. Set `APP_URL` in `.env` to use that IP instead of `localhost`:
   ```env
   APP_URL=http://192.168.1.42/Vistor%20Gallery/public
   ```
3. Ensure Windows Firewall allows Apache (`httpd.exe`) on your private Wi-Fi network.
4. Open the Admin Event page (`admin/event.php?id=1`) or TV Slideshow (`display.php?event=...&key=...`) and scan the QR code with your phone camera.

---

## Running Tests

```powershell
C:\xampp\php\php.exe tests\run_all.php
```
See [tests/MANUAL_TESTING.md](tests/MANUAL_TESTING.md) for the browser & mobile verification checklist.

---

## Screenshots

- *(Add screenshots of the mobile 3-step upload flow, admin QR/event page, and 1920×1080 TV slideshow here before your final demo.)*
