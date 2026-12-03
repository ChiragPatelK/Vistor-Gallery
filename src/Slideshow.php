<?php
declare(strict_types=1);

/**
 * Slideshow queue builder derived directly from the database.
 */
final class Slideshow
{
    /**
     * Returns up to MAX_SLIDESHOW_ITEMS (200) eligible photos for a live event, newest-first.
     */
    public static function getEligibleItems(PDO $pdo, array $event): array
    {
        if ($event['status'] !== 'live') {
            return [];
        }

        $stmt = $pdo->prepare(
            'SELECT ep.id AS id, ep.eligible_at, v.display_name
             FROM event_photos ep
             JOIN photos p ON p.id = ep.photo_id
             JOIN visitors v ON v.id = p.visitor_id
             WHERE ep.event_id = :eid
               AND ep.consent_status = "granted"
               AND ep.admin_status = "visible"
               AND p.deleted_at IS NULL
               AND p.deletion_requested_at IS NULL
             ORDER BY ep.eligible_at DESC, ep.id DESC
             LIMIT ' . MAX_SLIDESHOW_ITEMS
        );
        $stmt->execute([':eid' => (int) $event['id']]);
        $rows = $stmt->fetchAll();

        $showNames = (int) $event['show_names'] === 1;
        $key = $event['display_key'];
        $items = [];

        foreach ($rows as $row) {
            $items[] = [
                'id' => (int) $row['id'],
                'eligible_at' => $row['eligible_at'],
                'display_name' => $showNames ? $row['display_name'] : '',
                'url' => 'media.php?ep=' . (int) $row['id'] . '&key=' . $key,
            ];
        }

        return $items;
    }
}
