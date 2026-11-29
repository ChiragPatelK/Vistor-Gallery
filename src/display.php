<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/settings.php';
require_once __DIR__ . '/images.php';
require_once __DIR__ . '/deletion.php';

/**
 * The slideshow playback protocol (ARCHITECTURE.md section 7).
 * PHP decides the playlist, the priority queue, the turns and the timing bounds.
 * JavaScript only animates, times and reports what it played.
 *
 * Every poll runs in one transaction that locks the display's row in the displays table.
 */

// ---------------------------------------------------------------------------
// Signed tokens
// ---------------------------------------------------------------------------

function base64url_encode(string $data): string
{
    return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
}

function base64url_decode(string $data): string|false
{
    $padded = strtr($data, '-_', '+/');
    $padded .= str_repeat('=', (4 - strlen($padded) % 4) % 4);
    return base64_decode($padded, true);
}

/**
 * Signs a payload with APP_KEY. The browser only echoes tokens and cannot change what is inside.
 */
function issue_token(string $appKey, array $payload): string
{
    $body = base64url_encode((string) json_encode($payload, JSON_UNESCAPED_SLASHES));
    return $body . '.' . base64url_encode(hash_hmac('sha256', $body, $appKey, true));
}

/**
 * Checks the signature and the display id. Returns the payload or null.
 * Payload keys: d display id, k p or c (photo or name card), i id, p pass, m mode, t n or p (turn kind),
 * s slot, v plan version, e earliest start, h hold seconds.
 */
function verify_token(string $appKey, string $token, string $displayId): ?array
{
    if (strlen($token) > 700) {
        return null;
    }
    $parts = explode('.', $token);
    if (count($parts) !== 2) {
        return null;
    }

    [$body, $signature] = $parts;
    if (!hash_equals(base64url_encode(hash_hmac('sha256', $body, $appKey, true)), $signature)) {
        return null;
    }

    $json = base64url_decode($body);
    $payload = $json === false ? null : json_decode($json, true);
    if (!is_array($payload) || ($payload['d'] ?? null) !== $displayId) {
        return null;
    }
    foreach (['k', 'i', 'p', 'm', 't', 's', 'v', 'e', 'h'] as $field) {
        if (!array_key_exists($field, $payload)) {
            return null;
        }
    }

    return $payload;
}

/**
 * The plan version rule: after a replacement only the item that was on screen keeps its old version.
 */
function token_version_ok(array $payload, ?int $curSlot, ?int $curVer, int $planVer): bool
{
    if ($curSlot !== null && (int) $payload['s'] === $curSlot) {
        return (int) $payload['v'] === $curVer;
    }
    return (int) $payload['v'] === $planVer;
}

// ---------------------------------------------------------------------------
// Data loading
// ---------------------------------------------------------------------------

function slideshow_settings(PDO $pdo): array
{
    $defaults = settings_defaults();
    $limits = settings_limits();

    $mode = get_setting($pdo, 'slideshow_mode', $defaults['slideshow_mode']);
    if (!in_array($mode, $limits['slideshow_mode'], true)) {
        $mode = 'A';
    }
    $still = (int) get_setting($pdo, 'still_seconds', $defaults['still_seconds']);
    $still = max($limits['still_seconds']['min'], min($limits['still_seconds']['max'], $still));
    $effects = get_setting($pdo, 'effects_level', $defaults['effects_level']);
    if (!in_array($effects, $limits['effects_level'], true)) {
        $effects = 'auto';
    }

    return ['mode' => $mode, 'still' => (float) $still, 'effects' => $effects, 'retention' => retention_days($pdo)];
}

/**
 * Visible photos: not hidden and not expired, in completion order (completion_seq, then photo id).
 */
function load_visible_photos(PDO $pdo, int $retentionDays): array
{
    $statement = $pdo->query(
        'SELECT p.id, p.visitor_id, p.file_name, u.completion_seq AS seq, v.display_name '
        . 'FROM photos p JOIN uploads u ON u.id = p.upload_id JOIN visitors v ON v.id = p.visitor_id '
        . 'WHERE p.is_hidden = 0 AND p.uploaded_at > NOW() - INTERVAL ' . $retentionDays . ' DAY '
        . 'ORDER BY u.completion_seq ASC, p.id ASC'
    );

    $photos = [];
    foreach ($statement->fetchAll() as $row) {
        $photos[] = [
            'id' => (int) $row['id'],
            'visitor_id' => (int) $row['visitor_id'],
            'file_name' => (string) $row['file_name'],
            'seq' => (int) $row['seq'],
            'name' => (string) $row['display_name'],
        ];
    }
    return $photos;
}

function group_by_visitor(array $photos): array
{
    $groups = [];
    foreach ($photos as $photo) {
        $groups[$photo['visitor_id']][] = $photo;
    }
    return $groups;
}

/**
 * The play markers of one display: ['photos' => [photo id => last pass], 'cards' => [visitor id => last pass]].
 */
function load_play_markers(PDO $pdo, string $displayId): array
{
    $statement = $pdo->prepare('SELECT photo_id, card_visitor_id, last_pass_number FROM display_plays WHERE display_id = ?');
    $statement->execute([$displayId]);

    $markers = ['photos' => [], 'cards' => []];
    foreach ($statement->fetchAll() as $row) {
        if ($row['photo_id'] !== null) {
            $markers['photos'][(int) $row['photo_id']] = (int) $row['last_pass_number'];
        } elseif ($row['card_visitor_id'] !== null) {
            $markers['cards'][(int) $row['card_visitor_id']] = (int) $row['last_pass_number'];
        }
    }
    return $markers;
}

/**
 * Records that an item played, keeping only the highest pass (the marker rule in ARCHITECTURE.md section 5).
 * PHP guarantees that exactly one of photo_id and card_visitor_id is set: the database has no CHECK for it.
 * Returns true when the marker row was created or moved to a newer pass.
 */
function record_play(PDO $pdo, string $displayId, bool $isCard, int $id, int $pass, string $mode): bool
{
    $column = $isCard ? 'card_visitor_id' : 'photo_id';
    $select = $pdo->prepare("SELECT id, last_pass_number FROM display_plays WHERE display_id = ? AND $column = ?");
    $select->execute([$displayId, $id]);
    $row = $select->fetch();

    if ($row === false) {
        $insert = $isCard
            ? $pdo->prepare('INSERT INTO display_plays (display_id, photo_id, card_visitor_id, last_pass_number, last_mode) VALUES (?, NULL, ?, ?, ?)')
            : $pdo->prepare('INSERT INTO display_plays (display_id, photo_id, card_visitor_id, last_pass_number, last_mode) VALUES (?, ?, NULL, ?, ?)');
        $insert->execute([$displayId, $id, $pass, $mode]);
        return true;
    }

    if ((int) $row['last_pass_number'] < $pass) {
        $pdo->prepare('UPDATE display_plays SET last_pass_number = ?, last_mode = ?, confirmed_at = NOW() WHERE id = ?')
            ->execute([$pass, $mode, $row['id']]);
        return true;
    }

    return false;
}

function photo_owner(PDO $pdo, int $photoId): ?int
{
    $statement = $pdo->prepare('SELECT visitor_id FROM photos WHERE id = ?');
    $statement->execute([$photoId]);
    $owner = $statement->fetchColumn();
    return $owner === false ? null : (int) $owner;
}

function visitor_exists(PDO $pdo, int $visitorId): bool
{
    $statement = $pdo->prepare('SELECT COUNT(*) FROM visitors WHERE id = ?');
    $statement->execute([$visitorId]);
    return (int) $statement->fetchColumn() > 0;
}

// ---------------------------------------------------------------------------
// Mode B turn state
// ---------------------------------------------------------------------------

/**
 * Photos of a visitor that have not been shown in $pass.
 */
function remaining_photos(int $visitorId, array $byVisitor, array $photoMarkers, int $pass): int
{
    $count = 0;
    foreach ($byVisitor[$visitorId] ?? [] as $photo) {
        if (($photoMarkers[$photo['id']] ?? null) !== $pass) {
            $count++;
        }
    }
    return $count;
}

/**
 * Applies one confirmed item to the turn state (ARCHITECTURE.md section 7.5).
 * $state is ['T' => ?int, 'K' => ?string, 'R' => ?int]. The item's photo marker must already be recorded.
 * $item: kind (photo or card), visitor_id and turn_kind (normal or priority).
 */
function apply_turn_transition(array $state, array $item, int $pass, array $byVisitor, array $photoMarkers): array
{
    $visitorId = $item['visitor_id'];
    $remaining = remaining_photos($visitorId, $byVisitor, $photoMarkers, $pass);

    if ($remaining === 0) {
        if ($item['kind'] === 'photo') {
            if ($state['T'] === $visitorId) {
                $state['T'] = null;
                $state['K'] = null;
            }
            if ($state['R'] === $visitorId) {
                $state['R'] = null;
            }
        }
        return $state;
    }

    $open = $state['T'];
    if ($open !== null && $open !== $visitorId && $state['K'] === 'normal' && $item['turn_kind'] === 'priority'
        && $state['R'] === null && remaining_photos($open, $byVisitor, $photoMarkers, $pass) > 0) {
        $state['R'] = $open;
    }
    if ($state['R'] === $visitorId) {
        $state['R'] = null;
    }
    $state['T'] = $visitorId;
    $state['K'] = $item['turn_kind'];

    return $state;
}

// ---------------------------------------------------------------------------
// Playlist building
// ---------------------------------------------------------------------------

function make_photo_item(array $photo, string $turnKind, bool $highlight, bool $caption): array
{
    return [
        'kind' => 'photo',
        'id' => $photo['id'],
        'visitor_id' => $photo['visitor_id'],
        'file_name' => $photo['file_name'],
        'name' => $photo['name'],
        'turn_kind' => $turnKind,
        'highlight' => $highlight,
        'caption' => $caption,
    ];
}

function make_card_item(int $visitorId, string $name, string $turnKind): array
{
    return [
        'kind' => 'card',
        'id' => $visitorId,
        'visitor_id' => $visitorId,
        'file_name' => null,
        'name' => $name,
        'turn_kind' => $turnKind,
        'highlight' => false,
        'caption' => false,
    ];
}

/**
 * A stable shuffle for mode C. The same seed always gives the same order,
 * and photos of one visitor are spread out where possible.
 */
function shuffle_order(array $photos, int $seed): array
{
    usort($photos, static function (array $a, array $b) use ($seed): int {
        return crc32($seed . ':' . $a['id']) <=> crc32($seed . ':' . $b['id']);
    });

    $result = [];
    $lastVisitor = null;
    while ($photos !== []) {
        $picked = null;
        foreach ($photos as $index => $photo) {
            if ($photo['visitor_id'] !== $lastVisitor) {
                $picked = $index;
                break;
            }
        }
        if ($picked === null) {
            $picked = array_key_first($photos);
        }
        $result[] = $photos[$picked];
        $lastVisitor = $photos[$picked]['visitor_id'];
        unset($photos[$picked]);
    }

    return $result;
}

/**
 * Modes A and C: new photos first in completion order (priority), then the rest of the pass.
 * $ordered is the full pass order: completion order for A, shuffled for C.
 */
function build_items_flat(array $ordered, array $ctx, bool $caption): array
{
    $pending = [];
    $rest = [];
    foreach ($ordered as $photo) {
        if ($photo['id'] === $ctx['exclude']) {
            continue;
        }
        $marker = $ctx['markers']['photos'][$photo['id']] ?? null;
        if ($marker === null && $photo['seq'] > $ctx['baseline']) {
            $pending[] = $photo;
        } elseif ($marker !== $ctx['pass']) {
            $rest[] = $photo;
        }
    }

    // Priority photos are always in completion order, whatever the mode.
    usort($pending, static fn (array $a, array $b): int => [$a['seq'], $a['id']] <=> [$b['seq'], $b['id']]);

    $items = [];
    foreach ($pending as $photo) {
        $items[] = make_photo_item($photo, 'normal', true, $caption);
    }
    foreach ($rest as $photo) {
        $items[] = make_photo_item($photo, 'normal', false, $caption);
    }
    return $items;
}

/**
 * Mode B: finish an open priority turn, then pending uploaders in completion order, then the interrupted
 * visitor (no second name card), then the normal rotation.
 */
function build_items_visitors(array $ctx, array $state): array
{
    $pass = $ctx['pass'];
    $exclude = $ctx['exclude'];
    $baseline = $ctx['baseline'];
    $markers = $ctx['markers'];
    $byVisitor = $ctx['byVisitor'];

    $isPending = static function (array $photo) use ($exclude, $markers, $baseline): bool {
        return $photo['id'] !== $exclude && !isset($markers['photos'][$photo['id']]) && $photo['seq'] > $baseline;
    };
    $isUnshown = static function (array $photo) use ($exclude, $markers, $pass): bool {
        return $photo['id'] !== $exclude && (($markers['photos'][$photo['id']] ?? null) !== $pass);
    };
    $turnPhotos = static function (int $visitorId) use ($byVisitor, $isPending, $isUnshown): array {
        $pending = [];
        $others = [];
        foreach ($byVisitor[$visitorId] ?? [] as $photo) {
            if ($isPending($photo)) {
                $pending[] = $photo;
            } elseif ($isUnshown($photo)) {
                $others[] = $photo;
            }
        }
        return array_merge($pending, $others);
    };

    $items = [];
    $emitted = [];
    $emit = static function (int $visitorId, string $turnKind) use (&$items, &$emitted, $turnPhotos, $isPending, $markers, $pass, $byVisitor): void {
        $photos = $turnPhotos($visitorId);
        if ($photos === []) {
            return;
        }
        if (($markers['cards'][$visitorId] ?? null) !== $pass) {
            $items[] = make_card_item($visitorId, $byVisitor[$visitorId][0]['name'], $turnKind);
        }
        foreach ($photos as $photo) {
            $items[] = make_photo_item($photo, $turnKind, $isPending($photo), true);
        }
        $emitted[$visitorId] = true;
    };

    if ($state['T'] !== null && $state['K'] === 'priority') {
        $emit($state['T'], 'priority');
    }

    $pendingVisitors = [];
    foreach ($byVisitor as $visitorId => $photos) {
        if (isset($emitted[$visitorId])) {
            continue;
        }
        $lowest = null;
        foreach ($photos as $photo) {
            if ($isPending($photo)) {
                $lowest = $lowest === null ? $photo['seq'] : min($lowest, $photo['seq']);
            }
        }
        if ($lowest !== null) {
            $pendingVisitors[$visitorId] = $lowest;
        }
    }
    asort($pendingVisitors);
    foreach (array_keys($pendingVisitors) as $visitorId) {
        $emit($visitorId, 'priority');
    }

    foreach ([$state['R'], $state['K'] === 'normal' ? $state['T'] : null] as $visitorId) {
        if ($visitorId !== null && !isset($emitted[$visitorId])) {
            $emit($visitorId, 'normal');
        }
    }

    $rotation = [];
    foreach ($byVisitor as $visitorId => $photos) {
        $rotation[$visitorId] = $photos[0]['seq'];
    }
    asort($rotation);
    $order = array_keys($rotation);
    $last = $ctx['last_visitor'];
    if ($last !== null && count($order) > 1 && in_array($last, $order, true)) {
        $order = array_values(array_diff($order, [$last]));
        $order[] = $last;
    }
    foreach ($order as $visitorId) {
        if (!isset($emitted[$visitorId])) {
            $emit($visitorId, 'normal');
        }
    }

    return $items;
}

/**
 * Builds the upcoming items for one mode. Returns ['items' => [...], 'pass' => int, 'seed' => int, 'rolled' => bool].
 * When everything has played in this pass, a new pass starts (the pass rolls over).
 */
function build_playlist(string $mode, array $ctx, array $state): array
{
    $rolled = false;

    for ($attempt = 0; $attempt < 2; $attempt++) {
        if ($mode === 'B') {
            $items = build_items_visitors($ctx, $state);
        } elseif ($mode === 'C') {
            $items = build_items_flat(shuffle_order($ctx['visible'], $ctx['seed']), $ctx, true);
        } else {
            $items = build_items_flat($ctx['visible'], $ctx, false);
        }

        if ($items !== [] || $ctx['visible'] === [] || $attempt === 1) {
            break;
        }

        // Everything played in this pass: start the next one. The photo on screen goes last.
        $rolled = true;
        $ctx['pass']++;
        $ctx['seed'] = random_int(1, 2000000000);
        $ctx['last_visitor'] = $ctx['on_screen_visitor'];
        $ctx['exclude'] = null;
        $state = ['T' => null, 'K' => null, 'R' => null];
    }

    // Never show the photo that is on screen again straight away.
    if (count($items) > 1 && $items[0]['kind'] === 'photo' && $items[0]['id'] === $ctx['on_screen_photo']) {
        $first = array_shift($items);
        $items[] = $first;
    }

    return ['items' => $items, 'pass' => $ctx['pass'], 'seed' => $ctx['seed'], 'rolled' => $rolled];
}

// ---------------------------------------------------------------------------
// The poll
// ---------------------------------------------------------------------------

/**
 * Answers one poll from a slideshow page. $request is the decoded JSON body:
 * display_id, now (token and elapsed_ms of the item on screen) and acks (token, outcome, shown_ms).
 */
function process_display_poll(PDO $pdo, array $config, array $request): array
{
    $rules = $config['rules'];
    $appKey = $config['app_key'];
    $displayId = input_string($request, 'display_id');
    if (preg_match('/^[a-f0-9]{32}$/', $displayId) !== 1) {
        return ['ok' => false, 'error' => 'Bad display id.'];
    }

    $nowTime = microtime(true);
    $tolerance = (float) $rules['timing_tolerance_seconds'];
    $glide = (float) $rules['glide_seconds'];
    $settings = slideshow_settings($pdo);
    $hold = $settings['still'];

    $acks = [];
    if (isset($request['acks']) && is_array($request['acks'])) {
        foreach (array_slice($request['acks'], 0, 40) as $ack) {
            if (is_array($ack) && is_string($ack['token'] ?? null)) {
                $acks[] = [
                    'token' => $ack['token'],
                    'outcome' => ($ack['outcome'] ?? '') === 'failed' ? 'failed' : 'played',
                    'shown_ms' => is_numeric($ack['shown_ms'] ?? null) ? (float) $ack['shown_ms'] : 0.0,
                ];
            }
        }
    }

    $nowToken = null;
    $elapsedMs = 0.0;
    if (isset($request['now']) && is_array($request['now']) && is_string($request['now']['token'] ?? null)) {
        $nowToken = $request['now']['token'];
        $elapsedMs = is_numeric($request['now']['elapsed_ms'] ?? null) ? (float) $request['now']['elapsed_ms'] : 0.0;
    }

    $healIds = [];
    $acked = [];
    $held = [];
    $dropped = [];
    $resync = false;

    $pdo->beginTransaction();
    try {
        $baseline = (int) $pdo->query('SELECT COALESCE(MAX(completion_seq), 0) FROM uploads')->fetchColumn();
        $pdo->prepare('INSERT IGNORE INTO displays (display_id, baseline_seq, `mode`, pass_number, shuffle_seed) VALUES (?, ?, ?, 1, ?)')
            ->execute([$displayId, $baseline, $settings['mode'], random_int(1, 2000000000)]);
        $select = $pdo->prepare('SELECT * FROM displays WHERE display_id = ? FOR UPDATE');
        $select->execute([$displayId]);
        $display = $select->fetch();
        if ($display === false) {
            throw new RuntimeException('The display row could not be created.');
        }

        $pass = (int) $display['pass_number'];
        $mode = (string) $display['mode'];
        $seed = (int) $display['shuffle_seed'];
        $playSeq = (int) $display['play_seq'];
        $planVer = (int) $display['plan_ver'];
        $curSlot = $display['cur_slot'] === null ? null : (int) $display['cur_slot'];
        $curVer = $display['cur_ver'] === null ? null : (int) $display['cur_ver'];
        $state = [
            'T' => $display['turn_visitor_id'] === null ? null : (int) $display['turn_visitor_id'],
            'K' => $display['turn_kind'],
            'R' => $display['resume_visitor_id'] === null ? null : (int) $display['resume_visitor_id'],
        ];
        $oldPlan = $display['issued_plan'] === null ? null : json_decode((string) $display['issued_plan'], true);
        if (!is_array($oldPlan)) {
            $oldPlan = null;
        }

        $visible = load_visible_photos($pdo, $settings['retention']);
        $byVisitor = group_by_visitor($visible);
        $markers = load_play_markers($pdo, $displayId);

        // 1. Acknowledgements, strictly in slot order.
        foreach ($acks as $ack) {
            $payload = verify_token($appKey, $ack['token'], $displayId);
            if ($payload === null) {
                $dropped[] = $ack['token'];
                continue;
            }

            $slot = (int) $payload['s'];
            if ($slot <= $playSeq) {
                $acked[] = $ack['token'];
                continue;
            }
            if ($slot > $playSeq + 1) {
                $resync = true;
                break;
            }
            if (!token_version_ok($payload, $curSlot, $curVer, $planVer)) {
                $dropped[] = $ack['token'];
                continue;
            }

            $isFailure = $ack['outcome'] === 'failed';
            if (!$isFailure) {
                $earliestEnd = (float) $payload['e'] + (float) $payload['h'];
                $shownEnough = $ack['shown_ms'] >= ((float) $payload['h'] - $tolerance) * 1000;
                if ($nowTime < $earliestEnd - $tolerance || !$shownEnough) {
                    $held[] = $ack['token'];
                    break;
                }
            }

            $playSeq = $slot;
            $acked[] = $ack['token'];
            $isCard = $payload['k'] === 'c';
            $id = (int) $payload['i'];

            if ($isFailure) {
                if (!$isCard) {
                    $healIds[] = $id;
                }
                continue;
            }

            $tokenPass = (int) $payload['p'];
            $tokenMode = (string) $payload['m'];
            $owner = $isCard ? ($state !== null && visitor_exists($pdo, $id) ? $id : null) : photo_owner($pdo, $id);
            if ($tokenPass > $pass || $owner === null || !in_array($tokenMode, ['A', 'B', 'C'], true)) {
                continue;
            }

            $changed = record_play($pdo, $displayId, $isCard, $id, $tokenPass, $tokenMode);
            if ($isCard) {
                $markers['cards'][$id] = max($markers['cards'][$id] ?? 0, $tokenPass);
            } else {
                $markers['photos'][$id] = max($markers['photos'][$id] ?? 0, $tokenPass);
            }

            if ($changed && $tokenPass === $pass && $tokenMode === 'B') {
                $state = apply_turn_transition(
                    $state,
                    ['kind' => $isCard ? 'card' : 'photo', 'visitor_id' => $owner, 'turn_kind' => $payload['t'] === 'p' ? 'priority' : 'normal'],
                    $pass,
                    $byVisitor,
                    $markers['photos']
                );
            }
        }

        // 2. The item on screen.
        $onScreen = null;
        if ($nowToken !== null && !$resync && $held === []) {
            $onScreen = verify_token($appKey, $nowToken, $displayId);
            if ($onScreen === null || (int) $onScreen['s'] !== $playSeq + 1 || !token_version_ok($onScreen, $curSlot, $curVer, $planVer)) {
                $resync = true;
                $onScreen = null;
            }
        }

        $response = [
            'ok' => true,
            'ack' => $acked,
            'held' => $held,
            'dropped' => $dropped,
            'resync' => $resync,
            'expect' => $playSeq + 1,
            'after_slot' => null,
            'mode' => $settings['mode'],
            'effects' => $settings['effects'],
            'glide' => $glide,
            'poll' => (int) $rules['poll_seconds'],
            'items' => [],
            'list' => false,
            'empty' => $visible === [],
        ];

        if ($held !== []) {
            // An acknowledgement came too early. Keep everything as it is and let the browser retry.
            $pdo->prepare('UPDATE displays SET play_seq = ?, turn_visitor_id = ?, turn_kind = ?, resume_visitor_id = ?, last_seen_at = NOW() WHERE display_id = ?')
                ->execute([$playSeq, $state['T'], $state['K'], $state['R'], $displayId]);
            $pdo->commit();
            return $response;
        }

        // 3. A mode change starts a new pass.
        if ($mode !== $settings['mode']) {
            $mode = $settings['mode'];
            $pass++;
            $seed = random_int(1, 2000000000);
            $state = ['T' => null, 'K' => null, 'R' => null];
        }

        // 4. Clear a turn or resume visitor that has no photos left (hidden, deleted or expired).
        if ($mode === 'B') {
            if ($state['T'] !== null && remaining_photos($state['T'], $byVisitor, $markers['photos'], $pass) === 0) {
                $state['T'] = null;
                $state['K'] = null;
            }
            if ($state['R'] !== null && remaining_photos($state['R'], $byVisitor, $markers['photos'], $pass) === 0) {
                $state['R'] = null;
            }
        }

        // 5. Virtually apply the item on screen, so it is not queued again.
        $virtualMarkers = $markers;
        $virtualState = $state;
        $excludePhoto = null;
        $onScreenPhoto = null;
        $onScreenVisitor = null;
        if ($onScreen !== null) {
            $onId = (int) $onScreen['i'];
            $isCard = $onScreen['k'] === 'c';
            $onScreenVisitor = $isCard ? $onId : photo_owner($pdo, $onId);
            if (!$isCard) {
                $onScreenPhoto = $onId;
            }
            if ((int) $onScreen['p'] === $pass) {
                if ($isCard) {
                    $virtualMarkers['cards'][$onId] = $pass;
                } else {
                    $virtualMarkers['photos'][$onId] = $pass;
                    $excludePhoto = $onId;
                }
                if ($mode === 'B' && $onScreenVisitor !== null) {
                    $virtualState = apply_turn_transition(
                        $state,
                        ['kind' => $isCard ? 'card' : 'photo', 'visitor_id' => $onScreenVisitor, 'turn_kind' => $onScreen['t'] === 'p' ? 'priority' : 'normal'],
                        $pass,
                        $byVisitor,
                        $virtualMarkers['photos']
                    );
                }
            }
        }

        // 6. Build the upcoming items.
        $names = [];
        foreach ($visible as $photo) {
            $names[$photo['visitor_id']] = $photo['name'];
        }
        $ctx = [
            'visible' => $visible,
            'byVisitor' => $byVisitor,
            'markers' => $virtualMarkers,
            'pass' => $pass,
            'seed' => $seed,
            'baseline' => (int) $display['baseline_seq'],
            'exclude' => $excludePhoto,
            'on_screen_photo' => $onScreenPhoto,
            'on_screen_visitor' => $onScreenVisitor,
            'last_visitor' => null,
        ];
        $built = build_playlist($mode, $ctx, $virtualState);
        $items = array_slice($built['items'], 0, (int) $rules['lookahead_items']);
        if ($built['rolled']) {
            $pass = $built['pass'];
            $seed = $built['seed'];
            $state = ['T' => null, 'K' => null, 'R' => null];
        }

        // 7. Slots and timing (earliest start of each item, derived from the playback sequence).
        $boundary = $onScreen !== null ? (int) $onScreen['s'] : $playSeq;
        if ($onScreen !== null) {
            $elapsed = max(0.0, min($elapsedMs / 1000, (float) $onScreen['h'], max(0.0, $nowTime - (float) $onScreen['e'])));
            $start = $nowTime + (float) $onScreen['h'] - $elapsed + $glide;
        } elseif ($resync) {
            $start = $nowTime + $glide;
        } else {
            $start = $nowTime;
        }

        $planned = [];
        $slot = $boundary;
        foreach ($items as $item) {
            $slot++;
            $planned[] = ['slot' => $slot, 'item' => $item, 'start' => $start];
            $start = $start + $hold + $glide;
        }

        // 8. Detect a replaced plan: a queued slot now holds something else.
        $replaced = $resync;
        if (!$replaced && $oldPlan !== null) {
            $newBySlot = [];
            foreach ($planned as $entry) {
                $newBySlot[$entry['slot']] = $entry;
            }
            foreach ($oldPlan as $old) {
                if ((int) ($old['s'] ?? 0) <= $boundary) {
                    continue;
                }
                $entry = $newBySlot[(int) $old['s']] ?? null;
                if ($entry === null
                    || ($entry['item']['kind'] === 'card' ? 'c' : 'p') !== ($old['k'] ?? '')
                    || $entry['item']['id'] !== (int) ($old['i'] ?? 0)
                    || ($entry['item']['turn_kind'] === 'priority' ? 'p' : 'n') !== ($old['t'] ?? '')
                    || $pass !== (int) ($old['p'] ?? 0)
                    || $mode !== ($old['m'] ?? '')) {
                    $replaced = true;
                    break;
                }
            }
        }
        if ($replaced) {
            $planVer++;
            $curSlot = $onScreen !== null ? (int) $onScreen['s'] : null;
            $curVer = $onScreen !== null ? (int) $onScreen['v'] : null;
        }

        // 9. Issue the tokens.
        $newPlan = [];
        foreach ($planned as $entry) {
            $item = $entry['item'];
            $payload = [
                'd' => $displayId,
                'k' => $item['kind'] === 'card' ? 'c' : 'p',
                'i' => $item['id'],
                'p' => $pass,
                'm' => $mode,
                't' => $item['turn_kind'] === 'priority' ? 'p' : 'n',
                's' => $entry['slot'],
                'v' => $planVer,
                'e' => round($entry['start'], 3),
                'h' => $hold,
            ];
            $newPlan[] = ['s' => $entry['slot'], 'k' => $payload['k'], 'i' => $item['id'], 't' => $payload['t'], 'p' => $pass, 'm' => $mode];
            $response['items'][] = [
                'token' => issue_token($appKey, $payload),
                'kind' => $item['kind'],
                'url' => $item['kind'] === 'photo' ? 'uploads/' . $item['file_name'] : null,
                'name' => $item['name'],
                'caption' => $item['caption'],
                'highlight' => $item['highlight'],
                'hold' => $hold,
                'slot' => $entry['slot'],
                'group' => $item['visitor_id'],
            ];
        }

        $response['after_slot'] = $onScreen !== null ? (int) $onScreen['s'] : null;
        $response['list'] = true;

        $pdo->prepare(
            'UPDATE displays SET `mode` = ?, pass_number = ?, shuffle_seed = ?, turn_visitor_id = ?, turn_kind = ?, resume_visitor_id = ?, '
            . 'play_seq = ?, plan_ver = ?, cur_slot = ?, cur_ver = ?, issued_plan = ?, last_seen_at = NOW() WHERE display_id = ?'
        )->execute([
            $mode, $pass, $seed, $state['T'], $state['K'], $state['R'],
            $playSeq, $planVer, $curSlot, $curVer, json_encode($newPlan), $displayId,
        ]);
        $pdo->commit();
    } catch (Throwable $error) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $error;
    }

    foreach (array_unique($healIds) as $photoId) {
        heal_broken_photo($pdo, $photoId);
    }

    return $response;
}
