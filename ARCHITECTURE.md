# ARCHITECTURE.md

This document describes how the Visitor Photo Slideshow is designed: the stack and why it was chosen, the system diagram, the data model, the main flows and the slideshow protocol. Assumption IDs such as `S8` or `T1` refer to `ASSUMPTIONS.md`.

Status: design approved. Nothing here has been implemented or tested yet, and details may be adjusted during the build. Any change will be recorded here.

---

## 1. Overview

Visitors scan a QR code, register or sign in with a unique name and a 4-digit PIN, give consent and upload up to 5 photos. The photos appear on a slideshow display (a computer or a smart TV browser) shortly after the upload completes. Returning visitors sign in again and see, and can delete, their own earlier photos. An admin moderates photos, switches the slideshow mode and changes a few settings. Photos are deleted automatically after a retention period (7 days by default).

Three kinds of browser talk to one plain PHP application, which keeps all records in MySQL and the photo files in an uploads folder.

---

## 2. Stack and reasons

| Choice | Reason |
|---|---|
| PHP, no framework | Chosen for the project. Small enough to read and explain fully (E2). |
| MySQL with InnoDB | Real transactions, row locks and foreign keys are needed for simultaneous uploads (T1, T2). Targets MySQL 8. MariaDB 10.4 or later, as bundled with XAMPP, should also work and will be verified during testing. |
| HTML, CSS and vanilla JavaScript | No build step and no dependencies. The circular gallery effect is done with CSS 3D transforms and one JavaScript layout function (S2). |
| Polling every 5 seconds | Simpler than WebSockets, which PHP does not handle well, and enough for the intended delay of about 10 seconds (S8, S9). |
| PHP GD extension | Resizes photos, fixes rotation and removes hidden metadata such as GPS (P7). |
| One small bundled PHP QR library | The only third-party code. Creates the QR code on the server, so nothing leaves the machine (C7). |
| HMAC-signed tokens | Lets PHP check that an acknowledgement refers to an item it really issued, without storing every issued item. |
| Apache with PHP (for example XAMPP) | Local development and demo (E1, E3). |

---

## 3. System architecture

```mermaid
flowchart TB
    subgraph Browsers
        V["Visitor phone"]
        D["Slideshow display"]
        A["Admin browser"]
    end
    subgraph Server["Apache web server running plain PHP"]
        P["Pages: HTML, CSS, vanilla JS"]
        E["Endpoints: upload, playlist, delete, admin"]
        C["PHP code: rules, limits, playlist builder, cleanup"]
    end
    DB[("MySQL InnoDB: 7 tables")]
    F[["uploads folder: resized photo files"]]

    V --> P
    D --> P
    A --> P
    V --> E
    D --> E
    A --> E
    P --> C
    E --> C
    C --> DB
    C --> F
```

**Components**

- **Pages:** the landing page with register and sign-in, the upload page, "My photos", the slideshow page and the admin dashboard. They share one theme stylesheet. Only the slideshow loads the circular gallery code (S2).
- **Endpoints:** accept uploads, return the slideshow list, handle deletes and admin actions.
- **PHP code:** every rule lives here, including validation, limits, PIN checks, playlist order, priority handling and cleanup. JavaScript only animates and times.
- **MySQL:** all application records and all shared state (T2). Nothing is kept in data files.
- **uploads folder:** only the photo files. It is set up so PHP cannot run anything inside it (P8).

**Configuration**

- `.env` (never committed, with `.env.example` holding placeholders): database login, admin password, `APP_URL` for the QR code and `APP_KEY` for token signing (A1, E3).
- A PHP config file holds the fixed rules: 5 MB per file, 5 photos per upload, 15 per visitor, the 10-minute cooldown, 5 wrong tries then a 10-minute pause, the 5-second poll, the 1-second glide, a 0.25-second timing tolerance, a 5-minute upload lease, a 120-second PHP execution limit and a lookahead of 8 items.

---

## 4. Planned folder layout

```
public/      web root: pages, slideshow, admin pages, endpoints, css, js, uploads/
src/         PHP code: auth, uploads, image handling, playlist builder,
             display protocol, deletion, cleanup
config/      fixed rules and the .env loader
sql/         schema.sql
tests/       automated tests and the manual test plan with results
docs/        extra notes if needed
```

---

## 5. Data model

```mermaid
erDiagram
    VISITORS ||--o{ UPLOADS : makes
    UPLOADS ||--|{ PHOTOS : contains
    VISITORS ||--o{ PHOTOS : owns
    DISPLAYS ||--o{ DISPLAY_PLAYS : records
    PHOTOS |o--o{ DISPLAY_PLAYS : photo_played
    VISITORS |o--o{ DISPLAY_PLAYS : card_shown
    VISITORS |o--o{ DISPLAYS : turn_state
    VISITORS {
        bigint id PK
        string name_key UK
        string display_name
        string pin_hash
        int failed_pin_attempts
        datetime locked_until
        datetime created_at
    }
    UPLOADS {
        bigint id PK
        bigint visitor_id FK
        bigint completion_seq UK
        datetime consented_at
        int photo_count
        datetime created_at
    }
    PHOTOS {
        bigint id PK
        bigint visitor_id FK
        bigint upload_id FK
        string file_name UK
        bool is_hidden
        datetime uploaded_at
    }
    DISPLAYS {
        char display_id PK
        bigint baseline_seq
        char mode
        int pass_number
        int shuffle_seed
        bigint turn_visitor_id FK
        string turn_kind
        bigint resume_visitor_id FK
        bigint play_seq
        int plan_ver
        int cur_slot
        int cur_ver
        json issued_plan
        datetime last_seen_at
        datetime created_at
    }
    DISPLAY_PLAYS {
        bigint id PK
        char display_id FK
        bigint photo_id FK
        bigint card_visitor_id FK
        int last_pass_number
        char last_mode
        datetime confirmed_at
    }
    PENDING_FILE_DELETIONS {
        bigint id PK
        string file_name UK
        string reason
        datetime delete_after
        int attempts
        string last_error
        datetime created_at
    }
    SETTINGS {
        string setting_key PK
        string setting_value
        datetime updated_at
    }
```

All times are stored in UTC (T5). Every table uses InnoDB and `utf8mb4`.

### Tables

| Table | Purpose | Primary key | Foreign keys |
|---|---|---|---|
| `visitors` | One row per registered visitor | `id` | none |
| `uploads` | One row per completed upload, with consent and completion order | `id` | `visitor_id` to `visitors` (cascade) |
| `photos` | One row per stored photo | `id` | `visitor_id` to `visitors` (cascade), `upload_id` to `uploads` (cascade) |
| `displays` | Playback state of each open slideshow page | `display_id` | `turn_visitor_id` and `resume_visitor_id` to `visitors` (set NULL) |
| `display_plays` | Latest confirmed play of each photo and name card per display (a marker table, not a log) | `id` | `display_id` to `displays` (cascade), `photo_id` to `photos` (cascade), `card_visitor_id` to `visitors` (cascade) |
| `pending_file_deletions` | Files that must still be deleted, and upload staging records | `id` | none, because it stores a file name |
| `settings` | Admin settings and a little system state | `setting_key` | none |

### Important columns

**`visitors`**
- `name_key` (unique): the sign-in name lowercased, trimmed and single-spaced, which enforces unique names (V2).
- `display_name`: the only name ever shown on screen (V4, V5).
- `pin_hash`: the hashed PIN (V7).
- `failed_pin_attempts`, `locked_until`: the wrong-attempt pause (V7).

**`uploads`**
- `completion_seq` (unique): a strictly increasing number that records upload completion order. It is assigned inside the upload transaction from a counter row in `settings`, so it has no ties and no gaps.
- `consented_at`: when consent was given for this upload (C1).

**`photos`**
- `file_name` (unique): the random name of the resized file (P8).
- `is_hidden`: the admin's hide switch (A7).
- `uploaded_at`: used only for retention and never for ordering.

**`displays`**
- `baseline_seq`: the highest `completion_seq` when the display opened. Photos above it are new to this display.
- `mode`, `pass_number`, `shuffle_seed`: the current mode and pass. Any mode change or finished pass starts a new pass.
- `turn_visitor_id`, `turn_kind`, `resume_visitor_id`: mode B turn state (see section 7.5).
- `play_seq`: how many items this display has consumed, which only goes up.
- `plan_ver`, `cur_slot`, `cur_ver`, `issued_plan`: used to reject stale queued items after a plan replacement (see section 7.4).
- `last_seen_at`: used to remove idle displays.

**`display_plays`**
- One row per display and photo, or per display and name card. PHP enforces that exactly one of `photo_id` and `card_visitor_id` is set (see the index notes below). It is a marker table, not a log: it keeps only the latest pass in which each item played.
- `last_pass_number` and `last_mode` record the highest pass in which the item actually played, and the mode of that pass. They are always written together in one statement.
- **Write rule:** only an acknowledgement with outcome `played` writes to this table. A `failed` outcome consumes its slot but never creates or updates a marker, so it does not count as a play and does not end pending-priority status. A `played` acknowledgement for pass P is recorded with one conditional upsert. If no row exists, one is created with P and its mode. If the row's pass is lower than P, the row moves up to P and that pass's mode. If the row's pass is equal to or higher than P, the row is left unchanged. An older-pass acknowledgement can therefore never overwrite a newer pass marker, and a repeated acknowledgement changes nothing.
- **What reads it:** an item counts as shown in the current pass only when its `last_pass_number` equals the display's current pass. The existence of a photo row, whatever its pass, means the photo has already played on this display, which ends its pending-priority status. A name card row for the current pass means the card has already appeared in this pass. Nothing reads per-pass history, so no history table is needed. A full play log, if ever required, would need a separate log table and is out of scope.

**`pending_file_deletions`**
- `reason`: `upload_staging`, `deleted_photo` or `abandoned_upload`.
- `delete_after`: for staging rows this is a lease that the upload keeps extending. For the other reasons it means "ready now".

**`settings` keys**
- Editable by the admin: `slideshow_mode`, `still_seconds` (default 4, range 3 to 10), `retention_days` (default 7, range 1 to 30), `effects_level` (auto, full or light).
- System state: `upload_seq` (the counter), `last_cleanup_at`, `admin_failed_attempts`, `admin_locked_until`.

### Indexes

- `visitors`: unique `name_key`.
- `uploads`: unique `completion_seq`, plus `(visitor_id, created_at)`.
- `photos`: unique `file_name`, plus `(visitor_id, uploaded_at)` and `(uploaded_at)`.
- `displays`: `(last_seen_at)`.
- `display_plays`: unique `(display_id, photo_id)`, unique `(display_id, card_visitor_id)`, plus `(photo_id)`. PHP enforces that exactly one of the two ID columns is set on every insert. No database CHECK constraint is used for this, because MySQL does not allow a CHECK constraint on columns that are used by cascading foreign keys. The foreign keys and their delete actions stay as listed in the table above.
- `pending_file_deletions`: unique `file_name`, plus `(delete_after)`.

---

## 6. Key flows

### 6.1 Registration and sign-in

- **New visitor:** the sign-in name is turned into `name_key`. The database's unique rule stops two people registering the same name at the same moment. The PIN is hashed. A session is created.
- **Returning visitor:** look up `name_key`, check `locked_until`, verify the PIN against `pin_hash`. After 5 wrong tries in a row, sign-in is paused for 10 minutes. The message never says whether the name or the PIN was wrong (V7).
- **Access control (V12):** the session stores the visitor's ID. "My photos", upload and delete always use that ID inside the query, so a photo ID sent by the browser can never reach another visitor's photo.

### 6.2 Upload

```mermaid
sequenceDiagram
    participant B as Visitor browser
    participant P as PHP
    participant M as MySQL
    participant F as uploads folder
    B->>P: photos and consent
    P->>P: validate type, size, count, consent
    P->>M: insert staging rows with a 5 minute lease
    P->>F: resize and save files, extending the lease
    P->>M: begin transaction and lock the visitor row
    P->>M: check cooldown and the 15 photo limit
    P->>M: delete staging rows, which must all exist
    P->>M: take the next completion number
    P->>M: insert uploads row and photos rows
    P->>M: commit
    P->>B: upload complete
```

1. **Validate:** real file type, 5 MB and 5-photo limits and the consent box. An upload is all or nothing (P5).
2. **Stage:** record the planned file names as `upload_staging` rows with a lease 5 minutes ahead. The lease is extended before each file is processed, and PHP's execution limit (120 seconds) is shorter than the lease.
3. **Save:** resize, rotate and re-save each file under a random name (P7).
4. **Transaction:** lock the visitor row, check the 10-minute cooldown (latest `uploads.created_at`) and the 15-photo limit (all non-expired photos including hidden ones, P3), delete the staging rows, take the next `completion_seq` and insert the `uploads` and `photos` rows. The locks are always taken in the same order, visitor, then staging rows, then counter, so uploads can't deadlock.
5. **Failure:** roll back and delete the saved files. If the staging rows were claimed by cleanup, the upload aborts with "please try again".

Two requests from the same visitor queue at the visitor lock. Uploads from different visitors only queue briefly at the counter step.

### 6.3 Deleting photos and visitors

Database cascades remove rows but not files, so one routine handles all deletions (visitor delete, admin delete, cleanup, self-healing of missing files):

1. Start a transaction. For a visitor delete, lock the visitor row first.
2. Select the target file names and insert them into `pending_file_deletions`.
3. Delete the rows, which cascades for a visitor, and commit.
4. After the commit, delete each file. Success, or an already-missing file, removes its pending row. A failure leaves the row and adds 1 to `attempts`.

The photo row and the pending record change in the same commit, so a PHP crash after the commit can't leave an untracked file. Cleanup retries pending rows.

### 6.4 Cleanup

Cleanup runs when a slideshow poll arrives, at most once an hour. The run is claimed by an atomic update of `last_cleanup_at`, so only one request runs it. The admin can also press "Run cleanup now". It does the following:

- Deletes photos older than `retention_days` through the deletion routine (R1 to R4).
- Removes empty `uploads` rows and visitors with no photos once they are over an hour old (V10).
- Processes pending file deletions in small batches. For an expired staging row, cleanup runs one update that changes `upload_staging` to `abandoned_upload`, only if the lease has passed. If exactly one row changed, cleanup owns the file and deletes it. The upload's own delete of its staging rows works on the same rows, so exactly one of them wins. Cleanup also skips any file name that already exists in `photos`.
- Removes displays idle for over an hour.

The admin dashboard shows the number of pending file deletions, so a stuck deletion is visible (A6).

---

## 7. Slideshow

### 7.1 Responsibilities

| PHP decides | JavaScript does |
|---|---|
| Which photo or name card plays next, in every mode | Animates the glide and applies blur and effects levels |
| Priority for new uploads and the no-repeat rule | Times each item using the hold PHP sends |
| Shuffle order, visitor turns, name card decisions | Preloads the next two images |
| Which photos are new, hidden, expired or deleted | Reports what it played, and images that failed to load |
| The "just uploaded" flag | Shows the QR code, the Start button and the placeholder |

JavaScript never reorders, inserts or skips items. The one exception is an image that fails to load, which it skips and reports.

### 7.2 Modes

| Mode | Order | Names |
|---|---|---|
| A, Continuous | `completion_seq`, then photo ID, oldest to newest, then loops | Not shown |
| B, Visitor by visitor | A name card, then that visitor's photos, then the next visitor | Name card once per pass, caption under every photo |
| C, Mixed with names | Shuffled by PHP using the display's seed, avoiding long runs from one visitor | Caption under every photo |

New uploads are queued with priority after the item on screen finishes, in completion order, and a photo is not repeated in the same pass (S8 to S8d). Switching mode starts a new pass.

### 7.3 Poll protocol

```mermaid
sequenceDiagram
    participant J as Slideshow JavaScript
    participant P as PHP endpoint
    participant M as MySQL
    J->>P: poll with display id, on-screen token, elapsed time, buffered acknowledgements
    P->>M: lock the display row
    P->>P: verify tokens and apply acknowledgements in slot order
    P->>M: record plays and turn state
    P->>P: reconcile turns, check mode and pass, build the list
    P->>M: save plan state
    P-->>J: acknowledged, held and dropped items, next 8 items, settings
    J->>J: replace queue after the current item and keep playing
```

Each item PHP issues carries a signed token with the display ID, item type and ID, pass, mode, turn kind, slot, plan version, `earliest_start` and `hold`. The key is `APP_KEY`. JavaScript echoes tokens and never supplies those values itself. Each poll sends the on-screen item's token with `elapsed_ms`. Each acknowledgement carries the token, an outcome (`played` or `failed`) and `shown_ms`. JavaScript buffers acknowledgements and resends them until PHP confirms them.

### 7.4 Keeping the sequence honest

- **Sequence:** an acknowledgement is accepted only if its slot is `play_seq + 1`. A lower slot is a duplicate, which is confirmed and ignored. A higher slot is a gap, which triggers a resync: the browser clears its queue and buffer and takes a fresh list. Unconfirmed photos replay, so nothing is lost or falsely confirmed.
- **Plan versions:** the server compares each new list with `issued_plan`. If any slot after the on-screen item changed or disappeared, `plan_ver` goes up and `cur_slot` and `cur_ver` record the on-screen item. After that, only that on-screen item may keep its old version. Old queued tokens are dropped.
- **Chained lists:** JavaScript applies a new list only if its `after_slot` matches the item on screen. Otherwise it discards the response, and the next poll chains from the new on-screen item.
- **Timing:** each item's token carries `earliest_start` (`S`), the earliest moment it can be fully in place, derived from the sequence.
  - Empty start: `S_1 = T0`.
  - First upcoming item with one on screen: `S_1 = E_cur + G`, where `E_cur = T + H_cur − elapsed` and `elapsed` is clamped to at most `min(H_cur, T − S_cur)`.
  - Every later item: `S_j = E_(j−1) + G`.
  - `E = S + H` for each item. An acknowledgement is accepted only if the server clock is at or after `E − 0.25 s` and `shown_ms` is at least `H − 0.25 s`. Otherwise it is held.
  - After a resync with an untrusted on-screen item, `S_1 = T + G`.
- **Acknowledgement recording:** only `played` outcomes are recorded. A `failed` outcome only consumes its slot and triggers the file check described in section 9. A play is recorded under the pass and mode in the token, never under whichever pass is current on arrival, using the write rule in section 5. An acknowledgement from an older pass can create a row or raise an older marker, but it never overwrites a newer pass marker, does not count toward the current pass and does not change mode B turn state. It still means the photo has played on this display, so it is no longer a pending priority photo.
- **Reloads:** a page load gets a new `display_id` and a fresh row with a new baseline, so old photos are never treated as new priority uploads.

### 7.5 Mode B turn state

- **Name card shown:** a card row in `display_plays` whose `last_pass_number` equals the current pass.
- **`turn_visitor_id` and `turn_kind`:** the visitor whose turn is open, and whether it is `normal` or `priority`. A priority turn is never interrupted by another priority turn.
- **`resume_visitor_id`:** the normal-turn visitor who was interrupted, written only when empty.
- **Writes:** only when an acknowledgement for the current pass actually changes its row. Duplicates therefore can't fire a rule twice. An item opens or switches a turn only if its visitor still has eligible photos afterwards.
- **Each poll:** after applying acknowledgements, a turn or resume visitor with no eligible photos left (hidden, deleted or expired) is cleared without waiting for another acknowledgement.
- **List order:** finish an open priority turn, then pending priority visitors by lowest `completion_seq` (name card only if none was shown this pass, new photos first, then their other photos not yet shown this pass), then resume the interrupted visitor with no second name card, then the normal rotation.

### 7.6 Visual design

The slideshow shows five cards: one large sharp centre photo, a smaller blurred photo on each side along a curve, and two waiting cards. One layout function takes each card's distance from the centre and returns its position, tilt, scale, blur, brightness and opacity. Photos use `object-fit: contain` on a soft blurred background (S3). Each photo stays still for 3 to 4 seconds and then glides for about 1 second (S4). Effects level Auto steps down from Full to Reduced to Light if animation falls below roughly 40 frames per second. The admin can force Full or Light, which turns the check off (F1 to F4). The upload page and admin dashboard share the theme but not the gallery effect.

---

## 8. Security and privacy

- PINs are hashed. The admin password and `APP_KEY` live in `.env`.
- All database queries use prepared statements. Names are escaped on output.
- Sessions are created only after a correct PIN, and state-changing forms carry a CSRF token.
- Upload validation checks real file content. Files get random names and live where PHP cannot run them.
- Re-saving through GD removes embedded metadata such as GPS.
- Consent is required for every upload, and its time is recorded.
- Only a sign-in name, a display name and a PIN are collected. Only the display name is shown on screen.
- Visitors can delete their own photos. The admin can hide or delete any photo or visitor.

---

## 9. Concurrency and failure handling

| Situation | Handling |
|---|---|
| Two people register the same name | The unique `name_key` rejects the second |
| Two uploads from one visitor | The visitor row lock makes the second wait, then see the updated count and cooldown |
| Uploads from different visitors | Unique file names; they queue briefly at the counter row, which gives an exact completion order |
| Upload fails or PHP crashes mid-upload | Staging rows survive; cleanup removes stray files after the lease expires |
| Cleanup runs during an upload | The lease protects it, and the claim-or-abort update decides a race |
| PHP crashes after a delete commit | The pending deletion row is already committed, so cleanup retries it |
| File missing or delete fails | A missing file counts as success. A failure stays pending, retried each cleanup, and is counted on the dashboard |
| Poll request or response lost | The server writes nothing when sending a list. Acknowledgements stay buffered and are resent |
| An image fails to load | JavaScript skips it and reports `failed`. PHP checks the file. If it is missing, unreadable or not a valid image, the photo is removed through the deletion routine. Otherwise nothing is recorded and the photo, still unplayed, is issued again later |
| Browser reload | New display row and baseline. Old tokens are rejected |
| Mode, pass or priority change | New pass or plan version. A late acknowledgement never overwrites a newer pass marker, or is dropped if its item was only queued |

---

## 10. Limitations

- PHP cannot verify what actually appeared on screen. The protocol gives server-verifiable ordering and timing bounds, not proof of display. A browser that deliberately lies within those bounds cannot be caught.
- A 4-digit PIN is a convenience, not strong security (V7).
- The app runs locally without HTTPS, so PINs and the admin password cross the local network unencrypted (E3).
- Older smart TV browsers may struggle with the 3D effect. The effects levels and a laptop connected to the TV are the fallbacks.
- A lost poll response at the moment of a plan change can cause a photo to replay.

---

## 11. Traceability

| Area | Assumptions |
|---|---|
| Identification and access | V1 to V12 |
| Uploads, limits and files | P1 to P9, T1, T3, T4 |
| Privacy | C1 to C7 |
| Retention and cleanup | R1 to R6 |
| Slideshow, priority and modes | S1 to S12, S8a to S8d |
| Effects levels | F1 to F4 |
| Admin | A1 to A7 |
| Shared state and concurrency | T1, T2, T5, T6 |
