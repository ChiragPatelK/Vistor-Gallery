# Assumptions & Design Decisions (MemoryWall Live v2)

## 1. Key Changes from v1

| Area | v1 Behaviour | v2 Behaviour & Reason |
|---|---|---|
| **Visitor authentication** | Name + 4-digit PIN | **Username + password** (`password_hash()` / `password_verify()`). A 4-digit PIN is easy to brute-force; passwords provide real account security without requiring email OTP. |
| **Scope / Multi-event** | Single global photo pool | **Event-first design** (`events`, `event_settings`, `event_photos`). Each event has its own unguessable `qr_token`, `display_key`, settings, and consent records. |
| **Photo storage** | `public/uploads/` inside `htdocs` | **Private storage outside `htdocs`** (`STORAGE_PATH`), served exclusively through `public/media.php` after permission checks. |
| **Consent model** | One global checkbox at registration | **Per-photo, per-event, withdrawable** consent in `event_photos`. Reusing a photo in another event requires fresh consent and never leaks consent from Event A to Event B. |
| **Slideshow modes** | Mode A / B / C with priority turns | **One newest-first queue** (`eligible_at DESC, id DESC`) with optional `show_names` caption. Simpler to reason about, explain at a live demo, and debug. |
| **Playback protocol** | Signed HMAC tokens, `play_seq`, `plan_ver`, `issued_plan` (~860 lines) | **Stateless DB-derived polling** (`display-poll.php` + `slideshow.js` with `current`, `pending`, `shown`). Removes fragile state synchronization. |
| **Upload abuse control** | 10-minute upload cooldown | **Per-visitor event limit** (`max_photos_per_visitor`, default 15, locked via `SELECT ... FOR UPDATE`) + **`request_id` idempotency** (`upload_requests`). |

---

## 2. Functional & Technical Assumptions

1. **No external services or CDNs**: Event Wi-Fi may be offline or restricted. QR codes are generated locally in PHP (`src/Qr.php`), and all CSS/JS/fonts use local assets and system font stacks.
2. **No routine admin pre-approval**: Granting consent makes a photo eligible immediately so it appears on screen within seconds. Admins retain full moderation power (`hidden` / `removed`) and removed photos leave the screen at the next poll.
3. **Image sanitization via GD**: All uploaded JPG/PNG/WebP files are re-encoded to JPEG (`max 1920px`, quality 85) after fixing EXIF orientation. This strips GPS and camera metadata automatically.
4. **UTC everywhere**: MySQL session time zone is set to `+00:00` on every PDO connection so timestamps, throttle windows, and `eligible_at` comparisons are consistent.
5. **Retention & deletion**: Visitors can withdraw consent (keeps file for potential reuse or re-consent) or delete a photo. Physical files are deleted when the visitor deletes a photo with no remaining event links, or when `bin/cleanup.php` / admin cleanup runs after `retention_days` (default 7).
6. **Excluded features**: No AI, no face recognition, no duplicate-photo detection, no captions, no email OTP, no Composer/frameworks, and no WebSockets.
