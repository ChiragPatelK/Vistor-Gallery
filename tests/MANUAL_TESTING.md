# Manual Testing Checklist (MemoryWall Live v2)

Fill in **Actual Result** and **Environment** during your live verification on XAMPP.

**Environment:**
- OS: Windows (XAMPP)
- PHP Version: _(e.g. 8.2.x)_
- MySQL Version: _(e.g. MariaDB 10.4.x / MySQL 8.x)_
- Browser(s): _(e.g. Chrome Desktop 1920x1080, Mobile Chrome 360px)_

| # | Test Case | Steps | Expected Result | Actual Result |
|---|---|---|---|---|
| 1 | Fresh install & storage probe | Run `php bin/install.php --demo` | 9 tables + `login_attempts` created; `Private storage OK` printed | |
| 2 | Visitor registration & duplicate check | Register `riya2` on `register.php`; retry same username | First succeeds; second shows duplicate username error | |
| 3 | Login throttle | Enter wrong password 5 times on `login.php` | 6th attempt blocked for 10 minutes | |
| 4 | Separate admin & visitor sessions | Sign in as visitor in tab 1 and admin in tab 2 | Both sessions work independently | |
| 5 | Bad QR token & closed event | Open `event.php?t=bad`; set event `closed` and open valid token | 404 on bad token; closed message with no upload option | |
| 6 | File validation | Upload >5 MB file, 6 files, and `.txt` renamed to `.jpg` | All rejected with clear error messages | |
| 7 | Valid upload & private storage | Upload 2 JPGs with consent ticked | Stored in `STORAGE_PATH/photos/`; `my-photos.php` shows `On screen queue` | |
| 8 | Idempotent double-submit | Resubmit same `request_id` | No duplicate rows created; returns saved result | |
| 9 | Reuse earlier photos | Switch to Tab B on Event B, select photo from Event A, tick consent | Photo added to Event B with fresh `eligible_at`; withdrawing in A leaves B active | |
| 10 | Ownership check on reuse | Tamper `photo_ids[]` to another visitor's ID | Rejected with ownership error | |
| 11 | TV slideshow & waiting screen | Open `display.php?event=...&key=...` with 0 photos, then upload | Waiting screen with QR shown first; new photo queues without interrupting current | |
| 12 | Withdraw / Admin remove live | Withdraw or admin-remove currently playing photo | Stops playing at next poll (~4s) and advances | |
| 13 | Retention & visitor delete | Visitor deletes photo; admin runs cleanup | File deleted from `STORAGE_PATH/photos/` and `deleted_at` set | |
