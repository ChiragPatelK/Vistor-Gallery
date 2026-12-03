# AI_LOG.md

This log records the key interactions with the AI assistant (Claude) used to plan and build this project. The assignment asks for 5 to 10 key prompts or interactions, including at least 2 cases where the AI was wrong, how I noticed, and how I fixed it.

Entries 1 to 8 come from the planning phase, before any code was written. Entries 9 and 10 come from the coding milestones. Entries where the AI was wrong are marked **AI was wrong**.

---

## 1. From the assignment to features and a user flow

**Prompt:** I gave the assignment text and asked the AI to act as a senior full-stack PHP developer. I asked for the main features split into visitor, admin, slideshow and backend, the full user flow, ways to identify a returning visitor, technical challenges and missing features. I told it not to write code and to ask me questions instead of guessing.

**AI output:** A structured plan with the four sides, the visitor and slideshow journeys, four ways to identify a returning visitor (cookie token, name only, name plus email or phone, name plus PIN) with pros and cons, technical challenges, and a list of questions.

**What I decided:** I chose name plus a 4-digit PIN, MySQL, automatic photo deletion, an admin dashboard, a QR code and three slideshow modes. I accepted the AI's list of things to leave out (WebSockets, video, face detection, cloud storage, frameworks).

---

## 2. Adapting the CircularGallery reference without React

**Prompt:** I supplied a React and OGL (WebGL) CircularGallery component with its README, `App.tsx` and `package.json`. I asked how to recreate the look with PHP, MySQL, HTML, CSS and vanilla JavaScript, without integrating the React code blindly.

**AI output:** An analysis of the reference: photos as planes placed on a circle, inertia scrolling, endless wrap-around. It proposed one JavaScript layout function that sets each card's position, tilt, scale, blur and brightness from its distance to the centre, with CSS 3D transforms, five cards and easing.

**What I decided:** I chose the layout-function approach, cards of the same size with `object-fit: contain` so faces are never cropped, and a blur effect with a lighter fallback. I also required that PHP, not JavaScript, decides what plays next.

---

## 3. AI was wrong: state kept in JSON and text files

**Prompt:** I asked how to keep each display's playback state and how to retry file deletions that fail.

**AI output:** Per-display JSON state files and a `pending_delete.txt` retry list.

**What was wrong:** This broke my approved assumption T2, which says all application records are in MySQL and no shared JSON or text files are used.

**How I noticed:** I reviewed the design against `ASSUMPTIONS.md` before approving it.

**Fix:** The state moved into MySQL tables (`displays`, `display_plays`) and a `pending_file_deletions` table. Only the photo files stay on disk. The design now has seven tables.

---

## 4. AI was wrong: a priority photo could be lost

**Prompt:** I asked how the slideshow tells new uploads from existing photos, and how it handles several displays, reloads and uploads close together.

**AI output:** A per-display cursor that moved forward as soon as PHP sent a list, with photos above the cursor treated as new.

**What was wrong:** If the response never reached the browser, the cursor had already moved. The new photo was no longer pending and could never get its priority play.

**How I noticed:** I asked what happens when a poll response is lost.

**Fix:** Sending a list now changes nothing. A photo stays pending until the display acknowledges that it played it. The browser buffers acknowledgements and resends them until PHP confirms them. Upload completion order comes from a `completion_seq` counter assigned under a database lock, so there are no ties.

---

## 5. AI was wrong: upload staging and cleanup could race

**Prompt:** I asked how cleanup is prevented from deleting a file while its upload is still in progress, and how a PHP crash cannot leave stray files.

**AI output:** Staging records for planned file names with a one-hour timeout.

**What was wrong:** A timeout alone is not safe. An upload that took longer than the timeout, or cleanup running at the wrong moment, could delete a file whose photo record was about to be saved.

**How I noticed:** I questioned whether the timeout alone was sufficient.

**Fix:** A short lease that the upload keeps extending, plus a claim-or-abort rule. Cleanup and the upload each make one atomic change to the same row, so exactly one of them wins. If cleanup wins, the upload aborts and the visitor retries. A PHP execution limit shorter than the lease also bounds the work.

---

## 6. AI was wrong: playback timing bounds (two errors)

**Prompt:** I asked how the server stops a browser from acknowledging an item that has not been displayed yet.

**AI output:** A signed `not_before` time for each item, then a clamp on the browser's reported `elapsed_ms` based on how old the item's token was.

**What was wrong:**
- The first formula gave a time before the item could even start. With photo A on screen at 12:00:00, a 4-second hold and a 1-second glide, it allowed photo B to be acknowledged at 12:00:04. B cannot start before about 12:00:05 and cannot finish before about 12:00:09.
- The clamp used the token's issue time. A token is issued seconds before its item can appear, so an inflated `elapsed_ms` was allowed and weakened the bounds of every later item.

**How I noticed:** I worked the example out by hand on a timeline and compared each formula with it.

**Fix:** Each item gets an `earliest_start` derived from the playback sequence, and its earliest end is that plus the hold. `elapsed_ms` is clamped against the time since the item's earliest start. With the corrected rule, B cannot be accepted before 12:00:08.75 and C not before 12:00:13.75.

---

## 7. Mode B: remembering an interrupted visitor

**Prompt:** I asked exactly how the server identifies and stores the visitor whose turn was interrupted when a priority turn begins, including when the current item is a name card, and when a priority turn finishes.

**AI output:** Explicit turn state in the `displays` table (`turn_visitor_id`, `turn_kind`, `resume_visitor_id`), written only when an acknowledgement changes a row, so repeated polls cannot corrupt it. Every poll also clears a turn whose photos were hidden, deleted or expired.

**What I decided:** I approved the rules that a priority turn plays new photos first, a name card appears only once per pass, and the interrupted visitor resumes without a second name card.

---

## 8. AI was wrong: the architecture document contradicted itself

**Prompt:** I reviewed the generated `ARCHITECTURE.md` and asked the AI to resolve any inconsistency before implementation.

**AI output:** The document said `display_plays` keeps one row per display and photo with the latest pass, but also said older-pass acknowledgements are recorded as history.

**What was wrong:** An older acknowledgement arriving after a newer play could overwrite the newer pass marker.

**How I noticed:** I compared the table definition in section 5 with the protocol in section 7.4.

**Fix:** `display_plays` is now defined as a marker table, not a log. An older-pass acknowledgement can never overwrite a newer marker, and only a `played` outcome writes a marker. A `failed` outcome does not count as a play.

---

## 9. Wiring the finished playlist protocol to an actual screen

**Prompt:** I handed the AI the project so far (the full `src/` and `public/` code, `ASSUMPTIONS.md`, `ARCHITECTURE.md`) and asked it to find anything unfinished and complete it.

**AI output:** The AI found that `src/display.php` (`process_display_poll()`, the signed tokens, the whole mode A/B/C and priority logic from entries 3 to 8) was fully written and already covered by `src/bootstrap.php`'s `SKIP_SESSION` flag, but that no page under `public/` actually served it: there was a complete protocol with nothing on screen to run it. It built `public/display.php` (the page plus the JSON poll endpoint in one file, following the request and response shapes already fixed in `ARCHITECTURE.md` section 7.3), `public/assets/css/slideshow.css` (the circular gallery in CSS 3D transforms, the three effects levels, the name card, the empty state with a QR code) and `public/assets/js/slideshow.js` (the browser half: a per-browser display id kept in `localStorage`, a poll loop, local playback timing against each item's `hold`, buffered acknowledgements that are resent until the server confirms them, a frame-rate check that only ever steps the effects level down).

**What I decided:** I had it install a local MySQL database inside its own sandbox, install the schema, and run the new page against real data (two visitors, two photos) with `curl`, confirming the playlist order, an acknowledgement sent too early being held, and the same acknowledgement being accepted once the photo's still time had actually passed, before I accepted the code.

---

## 10. AI was wrong (two small mistakes), caught while writing `tests/test_display.php`

**Prompt:** I asked for automated tests of `process_display_poll()` matching the style of `tests/test_schema.php` and `tests/test_uploads_db.php`.

**What was wrong (first mistake):** The first version of the timing test set `still_seconds` to `1` to make the test run quickly, waited about a second, and then asserted the acknowledgement would be accepted. It was not: the test reported the token as still `held`.

**How I noticed:** The returned token's own payload showed `"h":3`, not `1`. `settings_limits()` fixes a minimum of 3 seconds for `still_seconds`; the setting had been silently clamped up, so the test was not waiting long enough.

**Fix:** The test now reads `settings_limits()['still_seconds']['min']` itself and waits a little past that, instead of assuming any value it writes to the setting takes effect unclamped.

**What was wrong (second mistake):** A token round-trip test built a payload with a field set to the float `100.0` and asserted the decoded payload was identical to the original with PHP's strict `===`. It failed: the field came back as the int `100`.

**How I noticed:** The test's own diff output showed `100.0` expected against `100` actual, for a value that had only gone through `issue_token()` and `verify_token()` (which encode and decode as JSON).

**Fix:** This is not a bug in `issue_token()` or `verify_token()`: JSON has one number type, so a whole-number float and an int are indistinguishable after a round trip, and PHP's `json_decode()` reasonably returns an int for a whole number. The test field was changed to a fractional value (`100.5`), which does round-trip exactly, instead of weakening the token code to preserve a distinction JSON itself does not keep.

---

## Entries from this v2 rebuild

### 11. Phased migration plan (v1 -> v2 "MemoryWall Live")

**Prompt:** Asked the AI to audit the existing repository, write `docs/MIGRATION_PLAN.md` without modifying code, and clarify ambiguities before starting Phase 1.

**AI output:** Audited the duplicate `app/` MVC and procedural `src/` layers, identified security/hygiene issues (`public/uploads/`, weak PIN auth, ~860-line `src/display.php`, `Downloads - Shortcut.lnk`), and produced `docs/MIGRATION_PLAN.md` with 5 clarifying questions.

---

### 12. AI was wrong: mismatched demo password hash comment in `sql/seed_demo.sql`

**Prompt:** Phase 1 foundation setup including `sql/seed_demo.sql` with 2 demo visitors.

**What was wrong:** The AI wrote a bcrypt hash (`$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi`) in `sql/seed_demo.sql` while writing a header comment claiming the demo password was `DemoPass123!`.

**How I noticed:** The AI caught the mismatch during self-review of the standard Laravel test hash, which hashes the string `password`, not `DemoPass123!`.

**Fix:** Updated the header comment in `sql/seed_demo.sql` (and `README.md`) to state the actual password (`password`) so demo login instructions are accurate.

---

### 13. Environment note: PHP CLI outside sandbox

**Observation:** Running `C:\xampp\php\php.exe` from the AI's sandboxed terminal returned `Access is denied`, so automated CLI tests (`tests/run_all.php`, `bin/install.php`) and browser checks were documented for local execution on XAMPP rather than falsely reported as executed.
