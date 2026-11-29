# ASSUMPTIONS.md

The assignment leaves several gaps. This file lists every gap I filled and why I chose that option. Each assumption has an ID so it can be referred to from tests, `AI_LOG.md` and `ARCHITECTURE.md`.

---

## Coverage of the assignment requirements

| Assignment requirement | Where it is covered |
|---|---|
| Each visitor is asked for their name and photos | V1 to V6, P1 to P5 |
| A photo plays on a TV or computer display as soon as its upload completes, for a specific duration | S1, S4, S8 to S8d, S9, S12 |
| A returning visitor's previous photos also play | V1, V12, R6, S5 to S8d |
| How a returning visitor is identified | V1 to V3, V7 to V9, V12 |
| Privacy and consent, since photos are shown publicly | C1 to C7, V5, V12, R1 to R5 |
| File validation and upload size limits | P1 to P8 |
| Several people uploading at once | T1, T2, P8, S8 |
| Smart TV or computer display | E5, S12, F1 to F4 |
| Every gap is documented | This whole file |

---

## 1. Environment and scope

| ID | Assumption | Why |
|---|---|---|
| E1 | The app runs locally on one computer (PHP + MySQL, for example XAMPP). It is not deployed online for now. | Keeps setup simple and manageable for a college project. A deployed link is optional in the assignment. |
| E2 | The stack is PHP (backend), MySQL (database) and HTML, CSS and vanilla JavaScript (frontend). No React, no WebGL library, no PHP framework. | I must be able to explain every part. Plain tools keep the code small and understandable. |
| E3 | **Local network access is a development and demo assumption.** Visitors' phones open the app through the host computer's address on the same Wi-Fi or local network. The address is set once in `.env`, and the QR code points to it. A real deployment would use a public server address with HTTPS instead, which is out of scope. | The app runs locally for this project, so phones can only reach it over the local network. |
| E4 | There is one shared gallery for one event or place. There are no separate events or rooms. | The assignment describes one slideshow for one display. |
| E5 | Modern browsers are used on visitors' phones and on the display (recent Chrome, Edge, Firefox or Safari). The display is a computer, a smart TV with a modern browser, or a computer connected to a TV. | The slideshow uses CSS 3D transforms and current JavaScript features. |
| E6 | The interface is in English only. | Keeps the scope small. |
| E7 | The slideshow page can be open on more than one display. All displays follow the same mode and settings. | The settings are stored once in the database, so this needs no extra work. |

---

## 2. Visitors and identification

| ID | Assumption | Why |
|---|---|---|
| V1 | A returning visitor is identified by a **unique sign-in name plus a 4-digit PIN**. No email, phone number or social login is used. | The assignment asks how returning visitors are identified. This works from any device and collects very little personal data. |
| V2 | Sign-in names are unique. Capital letters and extra spaces are ignored when comparing, so "Aisha" and " aisha " are the same name. If a name is taken, the visitor is asked to try another one. PINs do not need to be unique. | Prevents two people sharing one profile and prevents silent mix-ups. |
| V3 | The first screen has two buttons: **I'm new** and **I've been here before**. | A mistyped name can then never silently create a second profile. |
| V4 | Each visitor also gives a **display name**. It is pre-filled with the sign-in name and can be changed to a nickname. Display names do not need to be unique. | Lets visitors choose what appears on a public screen without exposing the name they sign in with. |
| V5 | Only the display name is shown on the slideshow. The sign-in name and PIN are never displayed. | Privacy, since the screen is public. |
| V6 | Sign-in name and display name are each 2 to 30 characters. The PIN is exactly 4 digits. | Simple limits that avoid empty or very long names breaking the layout. |
| V7 | PINs are stored hashed, never as plain text. After 5 wrong tries in a row, sign-in for that name is paused for 10 minutes. The message does not say whether the name or the PIN was wrong. | A 4-digit PIN has only 10,000 combinations, so guessing must be slowed down. |
| V8 | After signing in or registering, a temporary PHP session keeps the visitor signed in during that visit. Nothing that identifies the visitor is kept in the browser between visits. | The visitor should not retype the PIN for every page. The session is not how returning visitors are recognised. |
| V9 | A visitor who forgets their PIN cannot sign in again and there is no PIN reset. Their photos keep playing until they expire. The admin can remove them on request. | A reset would need email or phone, which I chose not to collect. |
| V10 | A name stays reserved while the visitor has photos. A visitor with no photos left is removed at the next cleanup, and the name becomes free again. A new profile with no photos is only removed once it is more than one hour old, so a failed first upload can be retried. | Keeps the database tidy and frees names without surprising someone mid-registration. |
| V11 | The display name is chosen at registration, and a signed-in visitor can edit their own display name on the My photos page. The sign-in name cannot be changed. If a display name is inappropriate, the admin can hide the photos or delete the visitor. | Lets visitors fix a typo or pick a nickname, while moderation stays possible. |
| V12 | A visitor can only see and manage their own photos, and only after PIN verification. The session is created only after a correct PIN (or right after registering). Every "My photos", upload and delete request is checked on the server against the signed-in visitor's ID, so changing a photo ID in a request cannot reach someone else's photo. Uploads are always attached to the signed-in visitor. The public slideshow shows photos but has no management controls, and only the admin can manage everyone's photos. A "Sign out" button ends the session, and it also ends when the browser closes. | Stops one visitor from viewing or deleting another visitor's photos, which matters because the PIN is the only proof of identity. |

---

## 3. Photos, upload limits and validation

| ID | Assumption | Why |
|---|---|---|
| P1 | Allowed formats are JPG, PNG and WebP. HEIC and other formats are rejected with a friendly message. | These work in every browser and in PHP's image tools. |
| P2 | The server checks the real file content, not just the file extension or what the browser claims. | Browsers and users can send wrong or fake types. |
| P3 | The limits are **5 MB per file**, **5 photos per upload** and **15 photos per visitor** at any time. All of the visitor's photos that have not expired or been deleted count toward the 15, including hidden ones. | Limits come from the project decisions. Counting hidden photos stops the cap being avoided. |
| P4 | After a completed upload the visitor must wait **10 minutes** before uploading again. This is a fixed rule, not an admin setting. The wait is counted per visitor from the last completed upload, and the message shows the time left. A rejected upload does not start the wait. | Stops one person filling the screen. |
| P5 | An upload is all or nothing. If any file in it is invalid, none are saved and the visitor is told which file failed and why. | Avoids half-saved uploads and confusion about the wait and the 15-photo limit. |
| P6 | Every limit is checked on the server. The browser checks only give quick feedback. | The browser can never be trusted. |
| P7 | Each photo is re-saved by the server as one resized copy with its longest side at about 1920 px, rotated to the correct way up. The original file is not kept. Re-saving also removes hidden data such as GPS location. | Keeps the slideshow smooth, fixes sideways phone photos and protects visitors' privacy. |
| P8 | Files are stored with random names in an uploads folder where PHP cannot run uploaded files as code. The original file name is never used. | Prevents overwrites and a common upload attack. |
| P9 | Photos are not checked automatically for their content. There is no duplicate detection and no face detection. Moderation is done by the admin. | Out of scope for this project. |

---

## 4. Privacy and consent

| ID | Assumption | Why |
|---|---|---|
| C1 | Photos are shown on a public screen, so a **consent checkbox is required for every upload**. The time of consent is recorded. | The assignment asks for privacy and consent to be addressed. |
| C2 | A short privacy notice appears before registration. It says photos are shown publicly, when they are deleted, and that visitors should only upload photos they are happy to show and have the right to share. | Visitors should know what happens before they upload. |
| C3 | Only a sign-in name, a display name and a PIN are collected. No email, phone number, location, analytics or outside tracking service is used. | Less data collected means less data to protect. |
| C4 | A visitor can delete any of their own photos at any time from the "My photos" page after PIN verification (see V12). | Gives visitors control over their own photos. |
| C5 | The admin can hide or delete any photo, and delete a visitor with all their photos. | Needed to remove unwanted or inappropriate photos quickly. |
| C6 | Deleting a photo removes both the file and its database record. There are no backups. | A deleted photo should really be gone. |
| C7 | The QR code is created on the server and does not use an outside online service. | Avoids sending the app's address to a third party and works offline. |

---

## 5. Photo retention

| ID | Assumption | Why |
|---|---|---|
| R1 | Photos are automatically deleted **7 days after upload** by default. | Long enough for a visitor to come back within a week, short enough to limit how long public photos are kept. |
| R2 | The admin can change the retention period in the dashboard. I assume a range of 1 to 30 days. | The period should be adjustable for different events. |
| R3 | The retention period counts from the upload time and applies to all photos, including those of returning visitors. If the admin shortens it, older photos go at the next cleanup. | One simple rule for every photo. |
| R4 | Cleanup runs when the slideshow page checks for updates, at most once an hour. The admin can also press "Run cleanup now". | PHP has no built-in timer, and this needs no extra setup on a local machine. |
| R5 | Expired photos are left out of the slideshow even before cleanup deletes them. | Photos should never play past their retention period. |
| R6 | "Previous photos" means a visitor's photos that have not expired or been deleted. Once a photo has expired it is gone for good and cannot be restored. | Keeps the meaning of "previous photos" clear and matches the retention rule. |

---

## 6. Slideshow

| ID | Assumption | Why |
|---|---|---|
| S1 | The slideshow page is public and needs no login. It only shows photos that are not hidden, not deleted and not expired. | It runs unattended on a display. |
| S2 | The look is a circular gallery: one large sharp photo in the centre and a smaller, blurred photo on each side along a curve, with the next photo gliding into the centre. It is built with CSS 3D transforms and JavaScript, not WebGL. This look is used only on the slideshow page. | A design decision. It is lightweight and I can explain it fully. |
| S3 | Five photo cards exist at any time and are reused as the show advances. All cards are the same size. Photos are shown whole with `object-fit: contain`, never cropped. A subtle dark background, a softly blurred copy of the same photo, fills the empty space. | Shows portrait and landscape photos without cutting off faces. |
| S4 | Each photo stays still for **3 to 4 seconds**, then takes about **1 second** to glide into the centre. The default still time is 4 seconds. The admin can change it within 3 to 10 seconds. | Matches the agreed timing. The range is my assumption. |
| S5 | **Mode A, Continuous:** all photos, oldest to newest, then loop, with no names shown. | Agreed slideshow mode. |
| S6 | **Mode B, Visitor by visitor:** a name card showing the display name for the same time as a photo, then all of that visitor's photos, then the next visitor. Side cards show only that visitor's own photos. | Agreed slideshow mode. |
| S7 | **Mode C, Mixed with names:** all photos shuffled, avoiding long runs from one visitor, with the display name shown under the centre photo. | Agreed slideshow mode. |
| S8 | **New uploads get priority in every mode, without interrupting the photo on screen.** A new photo does not wait for the whole playlist. The page picks it up at its next 5-second check and plays it right after the current photo has finished its still time and its glide. The current photo is never cut short. About 10 seconds is the intended maximum delay with the default settings: up to 5 seconds until the next check, plus up to 5 seconds for the current photo (4-second still time and 1-second glide). A longer still time set by the admin makes the delay longer. Several new photos play one after another in the order their uploads completed, then the normal playlist carries on from where it was. After its priority play, a photo is marked as already shown in the current pass through the playlist, so the normal playlist skips it and does not repeat it straight away. It takes its normal place again from the next pass. A "just uploaded" highlight appears briefly. | The assignment says a photo plays as soon as its upload completes. The current photo is never cut short, so the animation stays smooth, and a photo is not shown twice in a row for no reason. |
| S8a | **Mode B, the uploader is not the visitor on screen** (a new visitor or a returning visitor): after the current photo finishes, the show jumps to the uploader's turn. It shows their name card, then their new photos, then, for a returning visitor, their earlier photos. Afterwards it goes back to the interrupted visitor and continues from the photo that would have come next, without showing their name card again. The uploader's turn counts as their turn for this round, so they move to the back of the rotation. | Keeps the "plays as soon as the upload completes" rule, lets a returning visitor's previous photos play, and never cuts a photo short. |
| S8b | **Mode B, the uploader is the visitor on screen now:** the new photos play next within the current turn, with no new name card. The turn then continues with the visitor's remaining photos. | They are already being shown, so a second name card would be repetitive. |
| S8c | **Mode B, several uploads at once:** each uploader's turn is queued in the order their uploads completed and plays after the current photo. The interrupted visitor resumes after all of them. | One simple first-come, first-served rule. |
| S8d | In modes A and C, a returning visitor's earlier photos are not pulled forward. They are already in the playlist and play in their normal place, together with the new ones. | Keeps the playlist rules simple and the same for every visitor. |
| S9 | The page asks the server for changes every 5 seconds (polling). New photos, removed photos, mode changes and setting changes show up within a few seconds. | Simple and easy to explain. WebSockets are not needed. |
| S10 | With no photos a placeholder with the QR code is shown. With one photo it sits alone in the centre. With two photos the other photo shows on one side only. | Every case needs something sensible on screen. |
| S11 | A QR code to the upload page stays in a corner of the screen. | Lets new visitors join easily. |
| S12 | Browsers do not allow fullscreen without a user action, so the slideshow has a "Start" button (or the user presses F11) once per browser session. | A browser rule that cannot be avoided. |

### Blur and effects levels

| ID | Assumption | Why |
|---|---|---|
| F1 | There are three effects levels. **Full:** blurred side cards and a blurred photo background. **Reduced:** smaller blur and a plain dark background. **Light:** no blur, side cards only dimmed and smaller. | Weak displays may struggle with moving blurred images, so there must be a lighter option. |
| F2 | The admin chooses **Auto**, **Full** or **Light** in settings. The default is Auto. | The admin always has the final say. |
| F3 | The automatic frame-rate check is only a helper and the slideshow never depends on it. It runs only in Auto mode, only while cards are moving, and is a quick frame count. If it cannot run or fails, the slideshow keeps playing at the current level. | It must never make the slideshow harder to run. |
| F4 | In Auto mode the level steps down from Full to Reduced to Light when smoothness falls below roughly 40 frames per second. It does not step back up until the page is reloaded. Choosing Full or Light turns the check off completely. | Avoids flickering between levels. The 40 figure is a starting point to tune during testing. |

---

## 7. Admin

| ID | Assumption | Why |
|---|---|---|
| A1 | There is a single admin. The password is kept in `.env` and is never committed to the repository. Only `.env.example` with placeholder values is committed. | The assignment forbids committing secrets. Multiple admins are not needed. |
| A2 | The admin page is behind a password login. After 5 wrong tries in a row, login is paused for 10 minutes. There is no password reset; the password is changed in `.env`. | Protects moderation controls without extra features. |
| A3 | The admin can hide or show a photo, delete a photo, delete a visitor with all their photos, and run cleanup on demand. | Needed for moderation and privacy. |
| A4 | The admin can switch the slideshow mode between A, B and C at any time. | Agreed requirement. |
| A5 | The admin can change settings: seconds each photo stays still, retention days and effects level (Auto, Full, Light). The upload cooldown is fixed at 10 minutes and is not a setting (see P4). Settings are saved in the database. | Agreed requirement. |
| A6 | The dashboard shows simple counts: visitors, photos, hidden photos and pending file deletions (a number that stays above zero shows a file that could not be deleted). | Gives a quick overview without a complex dashboard. |
| A7 | **Hide** keeps a photo but removes it from the screen, and a hidden photo is still deleted when it expires. **Delete** removes it for good. | Hiding is a reversible way to moderate. |

---

## 8. Technical assumptions

| ID | Assumption | Why |
|---|---|---|
| T1 | Several people can upload at the same time. Each file gets a random unique name, so two uploads can never overwrite each other. **Simultaneous uploads from the same visitor** (for example two tabs or a double tap) cannot bypass the limits. Quick checks run before the files are saved to avoid wasted work, but the final checks of the 15-photo limit and the 10-minute cooldown are made on the server while the visitor's database record is locked, in the same database transaction that saves the photo records and the new upload time. A second request waits for the first to finish, then sees the updated count and time and is rejected if it is over a limit. The file is saved first and the database record added after, so the screen never shows a half-uploaded photo. If the database record cannot be saved, or the checks fail, the uploaded file is deleted straight away so no orphan files are left behind. | The checks and the save must happen together, otherwise two requests could both pass the checks before either one is saved. Deleting files that have no record keeps the uploads folder clean. |
| T2 | MySQL is used for all records. No shared text or JSON file is used for data. | A real database handles simultaneous writes safely. |
| T3 | PHP's upload settings are raised to allow a full upload of 5 photos of 5 MB (about 25 MB, so at least 30 MB for the whole request). | PHP's default limits are smaller and would reject valid uploads. |
| T4 | PHP's GD extension is enabled, since it is used to resize and rotate photos. | Needed for the resizing described in P7. |
| T5 | All times are stored in UTC. | Avoids time zone mistakes when calculating cooldown and retention. |
| T6 | The server decides the playlist order for all three modes. The slideshow script only animates what it receives. | Keeps the JavaScript simple. |

---

## 9. Out of scope

- Full accounts, email login or social login
- WebSockets (polling is used instead)
- Video support
- Face detection or automatic content moderation
- Cloud storage
- React, WebGL libraries and PHP frameworks
- HTTPS, since the app runs locally

---

## 10. Known limitations

- **PIN strength:** a 4-digit PIN is a convenience, not strong security. Hashing and the 10-minute pause reduce the risk. It only protects photo management.
- **No HTTPS locally:** PINs and the admin password travel unencrypted over the local network. This is acceptable for a local demo but not for a real deployment.
- **Forgotten PIN:** there is no reset. The admin can remove the photos.
- **Local network only (development and demo assumption):** phones must be on the same network as the host computer. A real deployment would need a public address with HTTPS.
- **Weak displays:** an older smart TV browser may struggle with the 3D effect. The effects levels and a laptop connected to the TV are the fallbacks.
- **No automatic moderation:** inappropriate photos or names are only removed when the admin notices them.
