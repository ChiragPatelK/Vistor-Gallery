# Architecture (MemoryWall Live v2)

## 1. Tech Stack & Rationale

- **PHP 8.1+ (Plain PHP, no frameworks)**: Single-responsibility classes in `src/` (`Db`, `Auth`, `Csrf`, `Events`, `Photos`, `Consent`, `Uploads`, `Slideshow`, `Storage`, `Logger`, `Qr`) with thin entrypoints in `public/` and templates in `views/`. Easy to explain line-by-line at a live demo.
- **MySQL / MariaDB (InnoDB, `utf8mb4`, UTC)**: Supports transactions, `SELECT ... FOR UPDATE` row locking for concurrent upload limits, and foreign keys.
- **GD + `finfo`**: Validates real image MIME types and re-encodes uploads to strip EXIF/GPS metadata.
- **Vanilla JS + CSS**: Zero build step, zero external CDNs, works on offline event Wi-Fi.

---

## 2. Database ER Diagram

```mermaid
erDiagram
    visitors ||--o{ photos : "owns"
    visitors ||--o{ upload_requests : "submits"
    events ||--|| event_settings : "has"
    events ||--o{ event_photos : "contains"
    photos ||--o{ event_photos : "linked_to"
    events ||--o{ upload_requests : "targets"

    visitors {
        bigint id PK
        varchar username UK
        varchar display_name
        varchar password_hash
        datetime created_at
        datetime last_login_at
    }
    admins {
        bigint id PK
        varchar username UK
        varchar password_hash
        datetime created_at
    }
    events {
        bigint id PK
        varchar title
        varchar slug UK
        char qr_token UK
        char display_key
        enum status
        tinyint uploads_enabled
        datetime starts_at
        datetime created_at
    }
    event_settings {
        bigint event_id PK,FK
        int seconds_per_photo
        tinyint show_names
        int max_photos_per_visitor
        int retention_days
    }
    photos {
        bigint id PK
        bigint visitor_id FK
        varchar stored_name UK
        varchar mime
        int width
        int height
        int size_bytes
        datetime created_at
        datetime deleted_at
        datetime deletion_requested_at
    }
    event_photos {
        bigint id PK
        bigint event_id FK
        bigint photo_id FK
        enum consent_status
        datetime consent_at
        datetime withdrawn_at
        datetime eligible_at
        enum admin_status
        datetime created_at
    }
    upload_requests {
        char request_id PK
        bigint visitor_id FK
        bigint event_id FK
        enum status
        json result_json
        datetime created_at
    }
    photo_action_logs {
        bigint id PK
        enum actor_type
        bigint actor_id
        bigint event_id
        bigint photo_id
        varchar action
        varchar note
        datetime created_at
    }
    login_attempts {
        bigint id PK
        enum scope
        varchar username
        varchar ip
        datetime created_at
    }
```

---

## 3. Upload & Consent Sequence

```mermaid
sequenceDiagram
    participant Phone as Visitor Phone
    participant UploadPHP as public/upload.php
    participant Uploads as src/Uploads.php
    participant Storage as Private Storage
    participant DB as MySQL (InnoDB)

    Phone->>UploadPHP: POST photos[] + csrf + request_id + consent=1
    UploadPHP->>Uploads: handleBatch()
    Uploads->>DB: INSERT IGNORE upload_requests (status=processing)
    alt Duplicate request_id
        DB-->>Uploads: 0 rows affected
        Uploads-->>Phone: Return saved result_json (no duplicates)
    end
    Uploads->>Uploads: Validate size, ext, finfo MIME, GD re-encode
    Uploads->>Storage: Write clean JPEG to temp/
    Uploads->>DB: BEGIN TRANSACTION + SELECT visitor FOR UPDATE
    Uploads->>DB: Check existing count + new <= max_photos_per_visitor
    Uploads->>Storage: Move temp/ -> photos/
    Uploads->>DB: INSERT photos + event_photos (eligible_at = UTC_TIMESTAMP(3))
    Uploads->>DB: UPDATE upload_requests (status=done) + COMMIT
    Uploads-->>Phone: Redirect to my-photos.php
```

---

## 4. Slideshow Polling & Queue Flow

```mermaid
sequenceDiagram
    participant TV as TV Browser (slideshow.js)
    participant Poll as public/display-poll.php
    participant Media as public/media.php
    participant DB as MySQL

    loop Every 4 seconds
        TV->>Poll: GET ?event=slug&key=display_key
        Poll->>DB: Verify event + key, select eligible items (max 200, newest-first)
        Poll-->>TV: JSON { event_status, seconds_per_photo, items[] }
        TV->>TV: New IDs -> front of pending (do not interrupt current)
        TV->>TV: Missing current ID -> stop immediately & advance
    end
    TV->>Media: GET ?ep=12&key=display_key
    Media->>DB: Verify eligible + key
    Media-->>TV: Image bytes (X-Content-Type-Options: nosniff)
```

```mermaid
flowchart LR
    Poll[Poll Server Items] --> CheckCurr{Current ID still eligible?}
    CheckCurr -- No --> Advance[Stop Current & Advance]
    CheckCurr -- Yes --> NewIDs[Prepend New IDs to pending]
    NewIDs --> Timer[Wait seconds_per_photo]
    Timer --> Next{pending empty?}
    Next -- No --> Shift[Pop first from pending]
    Next -- Yes --> Refill[pending = eligible minus current; shown = empty]
    Refill --> Shift
```

---

## 5. Security Controls

- **Prepared Statements Only**: PDO with `ATTR_EMULATE_PREPARES => false` and `ERRMODE_EXCEPTION`.
- **XSS Prevention**: All HTML output escaped via `e()` (`htmlspecialchars(..., ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')`) plus strict CSP (`style-src 'self'`, `script-src 'self'`).
- **CSRF Protection**: `Csrf::requireValid()` on every POST form and AJAX POST.
- **Session Isolation**: Separate session keys (`visitor_id` and `admin_id`), `session_regenerate_id(true)` on login, `HttpOnly`, `SameSite=Lax`, `use_strict_mode=1`.
- **Login Throttling**: `login_attempts` blocks after 5 failed attempts in 10 minutes.
- **Private Storage**: Photos live outside `htdocs`; `media.php` enforces display key, ownership, or admin auth and sends `X-Content-Type-Options: nosniff`.
- **Error Handling**: `display_errors = 0`; errors logged to `STORAGE_PATH/logs/php_errors.log` outside web root.
