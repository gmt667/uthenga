<?php
/**
 * Dashboard Service — pulls live data for the organizer command centre.
 * Sources: tie_events_events, bookings, tie_event_ticket_types,
 *          tie_event_checkins, tie_event_messages, tie_event_reviews.
 */
final class UthengaDashboard
{
    public function __construct(private PDO $db) {}

    private function money(mixed $v): float { return round((float) $v, 2); }
    private function n(mixed $v): int       { return (int) $v; }
    private function fmt(float $v): string  { return number_format($v, 0, '.', ','); }

    private function listings(string $vendorId): string
    {
        $stmt = $this->db->prepare('SELECT listing_id FROM tie_events_events WHERE vendor_id=? AND listing_id IS NOT NULL');
        $stmt->execute([$vendorId]);
        $ids = $stmt->fetchAll(PDO::FETCH_COLUMN);
        if (!$ids) return "''";
        return implode(',', array_map(fn($id) => $this->db->quote((string)$id), $ids));
    }

    private function eventIds(string $vendorId): string
    {
        $stmt = $this->db->prepare('SELECT id FROM tie_events_events WHERE vendor_id=?');
        $stmt->execute([$vendorId]);
        $ids = $stmt->fetchAll(PDO::FETCH_COLUMN);
        if (!$ids) return "''";
        return implode(',', array_map(fn($id) => $this->db->quote((string)$id), $ids));
    }

    public function overview(string $vendorId): array
    {
        $listings = $this->listings($vendorId);
        $eventIds = $this->eventIds($vendorId);
        $today     = date('Y-m-d');
        $yesterday = date('Y-m-d', strtotime('-1 day'));

        $revToday     = $this->money($this->db->query("SELECT COALESCE(SUM(total_price),0) FROM bookings WHERE listing_id IN ($listings) AND payment_status='Paid' AND DATE(created_at)='$today'")->fetchColumn());
        $revYesterday = $this->money($this->db->query("SELECT COALESCE(SUM(total_price),0) FROM bookings WHERE listing_id IN ($listings) AND payment_status='Paid' AND DATE(created_at)='$yesterday'")->fetchColumn());
        $revPct = $revYesterday > 0 ? round(($revToday - $revYesterday) / $revYesterday * 100, 1) : ($revToday > 0 ? 100 : 0);

        $ticketsToday     = $this->n($this->db->query("SELECT COALESCE(SUM(quantity),0) FROM bookings WHERE listing_id IN ($listings) AND payment_status='Paid' AND DATE(created_at)='$today'")->fetchColumn());
        $ticketsYesterday = $this->n($this->db->query("SELECT COALESCE(SUM(quantity),0) FROM bookings WHERE listing_id IN ($listings) AND payment_status='Paid' AND DATE(created_at)='$yesterday'")->fetchColumn());
        $ticketsPct = $ticketsYesterday > 0 ? round(($ticketsToday - $ticketsYesterday) / $ticketsYesterday * 100, 1) : ($ticketsToday > 0 ? 100 : 0);

        $liveCount     = $this->n($this->db->query("SELECT COUNT(*) FROM tie_events_events WHERE vendor_id=" . $this->db->quote($vendorId) . " AND UPPER(status) IN ('LIVE','PUBLISHED') AND start_date <= CURDATE() AND COALESCE(end_date,start_date) >= CURDATE()")->fetchColumn());
        $upcomingCount = $this->n($this->db->query("SELECT COUNT(*) FROM tie_events_events WHERE vendor_id=" . $this->db->quote($vendorId) . " AND UPPER(status) IN ('PUBLISHED','UPCOMING') AND start_date > CURDATE()")->fetchColumn());

        $checkinsToday   = 0;
        $expectedCheckins = $this->n($this->db->query("SELECT COALESCE(SUM(quantity),0) FROM bookings WHERE listing_id IN ($listings) AND payment_status='Paid'")->fetchColumn());
        try {
            $checkinsToday = $this->n($this->db->query("SELECT COUNT(*) FROM event_tickets WHERE listing_id IN ($listings) AND DATE(checked_in_at)='$today'")->fetchColumn());
        } catch (Throwable) {}
        $checkinPct = $expectedCheckins > 0 ? round($checkinsToday / $expectedCheckins * 100, 1) : 0;

        $pendingMessages = 0;
        try {
            $pendingMessages = $this->n($this->db->query("SELECT COALESCE(SUM(unread_count),0) FROM tie_msg_conversations WHERE vendor_id=" . $this->db->quote($vendorId) . " AND status IN ('OPEN','PENDING')")->fetchColumn());
        } catch (Throwable) {}

        return [
            'revenue_today'     => $revToday,
            'revenue_today_fmt' => 'MK ' . $this->fmt($revToday),
            'revenue_pct'       => $revPct,
            'tickets_today'     => $ticketsToday,
            'tickets_pct'       => $ticketsPct,
            'active_events'     => $liveCount + $upcomingCount,
            'live_count'        => $liveCount,
            'upcoming_count'    => $upcomingCount,
            'checkins_today'    => $checkinsToday,
            'checkin_pct'       => $checkinPct,
            'pending_messages'  => $pendingMessages,
        ];
    }

    public function liveEvent(string $vendorId): ?array
    {
        $stmt = $this->db->prepare(
            "SELECT e.id, e.title, e.status, e.listing_id, e.start_date, e.start_time,
                    COALESCE(v.name, l.location, '') AS venue_name,
                    COALESCE(v.city, '') AS city,
                    COALESCE((SELECT SUM(tt.total_quantity) FROM ticket_types tt WHERE tt.listing_id=e.listing_id AND tt.is_active=1), l.venue_capacity, 0) AS capacity,
                    COALESCE(e.cover_image_url, l.image, '') AS cover_image_url,
                    COALESCE(SUM(CASE WHEN b.payment_status='Paid' THEN b.total_price ELSE 0 END),0) AS revenue,
                    COALESCE(SUM(b.quantity),0) AS tickets_sold
             FROM tie_events_events e
             LEFT JOIN listings l ON l.id=e.listing_id
             LEFT JOIN tie_venues v ON v.id=e.venue_id
             LEFT JOIN bookings b ON b.listing_id=e.listing_id AND b.payment_status='Paid'
             WHERE e.vendor_id=? AND UPPER(e.status) IN ('LIVE','PUBLISHED') AND e.start_date <= CURDATE() AND COALESCE(e.end_date, e.start_date) >= CURDATE()
             GROUP BY e.id ORDER BY e.start_date ASC LIMIT 1"
        );
        $stmt->execute([$vendorId]);
        $ev = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$ev) return null;

        $checkins = 0;
        try {
            $checkins = $this->n($this->db->query("SELECT COUNT(*) FROM event_tickets WHERE checked_in_at IS NOT NULL AND listing_id=" . $this->db->quote((string) $ev['listing_id']))->fetchColumn());
        } catch (Throwable) {}
        $cap = max(1, $this->n($ev['capacity']));

        return [
            'id'          => $ev['id'],
            'title'       => $ev['title'],
            'status'      => strtolower((string)$ev['status']),
            'venue'       => trim(($ev['venue_name'] ?? '') . ($ev['city'] ? ' · ' . $ev['city'] : '')),
            'date'        => $ev['start_date'] ?? '',
            'time'        => $ev['start_time'] ?? '',
            'capacity'    => $cap,
            'tickets_sold'=> $this->n($ev['tickets_sold']),
            'checkins'    => $checkins,
            'checkin_pct' => round($checkins / $cap * 100, 1),
            'revenue'     => $this->money($ev['revenue']),
            'revenue_fmt' => 'MK ' . $this->fmt($this->money($ev['revenue'])),
            'cover'       => $ev['cover_image_url'] ?: '',
        ];
    }

    public function upcomingEvents(string $vendorId, int $limit = 3): array
    {
        $stmt = $this->db->prepare(
            "SELECT e.id, e.title, e.status, e.start_date, e.end_date,
                    COALESCE(v.name, l.location, '') AS venue_name,
                    COALESCE(v.city, '') AS city,
                    COALESCE(e.cover_image_url, l.image, '') AS cover_image_url,
                    COALESCE(SUM(b.quantity),0) AS tickets_sold,
                    COALESCE((SELECT SUM(tt.total_quantity) FROM ticket_types tt WHERE tt.listing_id=e.listing_id AND tt.is_active=1), l.venue_capacity, 0) AS capacity
             FROM tie_events_events e
             LEFT JOIN listings l ON l.id=e.listing_id
             LEFT JOIN tie_venues v ON v.id=e.venue_id
             LEFT JOIN bookings b ON b.listing_id=e.listing_id AND b.payment_status='Paid'
             WHERE e.vendor_id=? AND UPPER(e.status) IN ('PUBLISHED','UPCOMING','LIVE') AND e.start_date >= CURDATE()
             GROUP BY e.id ORDER BY e.start_date ASC LIMIT ?"
        );
        $stmt->execute([$vendorId, $limit]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $now = new DateTime();
        return array_map(function($ev) use ($now) {
            $start = new DateTime($ev['start_date'] ?? date('Y-m-d'));
            $diff  = $now->diff($start);
            $days  = (int) $diff->format('%r%a');
            $label = match(true) {
                $days === 0  => 'Today',
                $days === 1  => 'Tomorrow',
                $days < 0   => abs($days) . 'd ago',
                default      => 'Starts in ' . $days . ' days',
            };
            return [
                'id'          => $ev['id'],
                'title'       => $ev['title'],
                'venue'       => trim(($ev['venue_name'] ?? '') . ($ev['city'] ? ' · ' . $ev['city'] : '')),
                'start_date'  => $ev['start_date'],
                'end_date'    => $ev['end_date'] ?? $ev['start_date'],
                'cover'       => $ev['cover_image_url'] ?: '',
                'tickets_sold'=> (int)$ev['tickets_sold'],
                'capacity'    => (int)$ev['capacity'],
                'days_label'  => $label,
                'days'        => $days,
            ];
        }, $rows);
    }

    public function todaysSchedule(string $vendorId, int $limit = 5): array
    {
        $stmt = $this->db->prepare(
            "SELECT CONCAT(e.title, IF(COALESCE(o.label,'')='','',CONCAT(': ',o.label))) AS title, o.start_time, COALESCE(v.name, l.location, '') AS location,
                    CASE WHEN o.end_time IS NOT NULL AND o.end_time < CURTIME() THEN 'completed' WHEN o.start_time <= CURTIME() THEN 'live' ELSE 'upcoming' END AS status, e.id AS event_id
             FROM tie_events_schedule_occurrences o
             INNER JOIN tie_events_events e ON e.id = o.event_id
             LEFT JOIN tie_venues v ON v.id = e.venue_id
             LEFT JOIN listings l ON l.id = e.listing_id
             WHERE e.vendor_id = ? AND o.occurrence_date = CURDATE() AND UPPER(e.status) IN ('PUBLISHED','LIVE')
             ORDER BY o.start_time ASC LIMIT ?"
        );
        $stmt->execute([$vendorId, $limit]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        return array_map(fn($r) => [
            'title'      => $r['title'],
            'start_time' => substr($r['start_time'] ?? '00:00', 0, 5),
            'location'   => $r['location'] ?? '',
            'status'     => $r['status'] ?? 'upcoming',
            'event_id'   => $r['event_id'] ?? '',
        ], $rows);
    }

    public function recentBookings(string $vendorId, int $limit = 6): array
    {
        $listings = $this->listings($vendorId);
        $rows = [];
        try {
            $stmt = $this->db->query(
                "SELECT b.id, b.customer_name, b.payment_status, b.total_price, b.created_at,
                        b.listing_title AS event_title,
                        COALESCE(tt.name, JSON_UNQUOTE(JSON_EXTRACT(b.details, '$.ticket_type')), '') AS ticket_type
                 FROM bookings b LEFT JOIN ticket_types tt ON tt.id = b.ticket_type_id
                 WHERE b.listing_id IN ($listings)
                 ORDER BY b.created_at DESC LIMIT $limit"
            );
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (Throwable) {}

        return array_map(fn($r) => [
            'id'          => $r['id'],
            'customer'    => $r['customer_name'] ?: 'Guest',
            'event'       => $r['event_title'] ?: '—',
            'ticket_type' => $r['ticket_type'] ?? 'Standard',
            'amount_fmt'  => 'MK ' . $this->fmt($this->money($r['total_price'])),
            'status'      => $r['payment_status'],
            'created_at'  => $r['created_at'],
        ], $rows);
    }

    public function weekOverview(string $vendorId): array
    {
        $listings = $this->listings($vendorId);
        $eventIds = $this->eventIds($vendorId);
        $weekAgo  = date('Y-m-d', strtotime('-7 days'));
        $prevStart = date('Y-m-d', strtotime('-14 days'));
        $vq = $this->db->quote($vendorId);

        $revYTD   = $this->money($this->db->query("SELECT COALESCE(SUM(total_price),0) FROM bookings WHERE listing_id IN ($listings) AND payment_status='Paid'")->fetchColumn());
        $revWeek  = $this->money($this->db->query("SELECT COALESCE(SUM(total_price),0) FROM bookings WHERE listing_id IN ($listings) AND payment_status='Paid' AND created_at>='$weekAgo'")->fetchColumn());
        $revPrev  = $this->money($this->db->query("SELECT COALESCE(SUM(total_price),0) FROM bookings WHERE listing_id IN ($listings) AND payment_status='Paid' AND created_at>='$prevStart' AND created_at<'$weekAgo'")->fetchColumn());
        $revPct   = $revPrev > 0 ? round(($revWeek - $revPrev) / $revPrev * 100, 1) : ($revWeek > 0 ? 100 : 0);

        $tickYTD  = $this->n($this->db->query("SELECT COALESCE(SUM(quantity),0) FROM bookings WHERE listing_id IN ($listings) AND payment_status='Paid'")->fetchColumn());
        $tickWeek = $this->n($this->db->query("SELECT COALESCE(SUM(quantity),0) FROM bookings WHERE listing_id IN ($listings) AND payment_status='Paid' AND created_at>='$weekAgo'")->fetchColumn());
        $tickPrev = $this->n($this->db->query("SELECT COALESCE(SUM(quantity),0) FROM bookings WHERE listing_id IN ($listings) AND payment_status='Paid' AND created_at>='$prevStart' AND created_at<'$weekAgo'")->fetchColumn());
        $tickPct  = $tickPrev > 0 ? round(($tickWeek - $tickPrev) / $tickPrev * 100, 1) : ($tickWeek > 0 ? 100 : 0);

        $evMonth  = $this->n($this->db->query("SELECT COUNT(*) FROM tie_events_events WHERE vendor_id=$vq AND MONTH(start_date)=MONTH(NOW()) AND YEAR(start_date)=YEAR(NOW())")->fetchColumn());
        $evPrev   = $this->n($this->db->query("SELECT COUNT(*) FROM tie_events_events WHERE vendor_id=$vq AND MONTH(start_date)=MONTH(DATE_SUB(NOW(),INTERVAL 1 MONTH)) AND YEAR(start_date)=YEAR(DATE_SUB(NOW(),INTERVAL 1 MONTH))")->fetchColumn());

        $totalCI  = 0;
        $ciRate   = 0.0;
        try {
            $totalCI = $this->n($this->db->query("SELECT COUNT(*) FROM event_tickets WHERE listing_id IN ($listings) AND checked_in_at IS NOT NULL")->fetchColumn());
            $ciRate  = $tickYTD > 0 ? round($totalCI / $tickYTD * 100, 1) : 0;
        } catch (Throwable) {}

        $avgRating = 0.0;
        try {
            $r = $this->db->query("SELECT AVG(rating) FROM tie_reviews_reviews WHERE vendor_id=$vq AND status='PUBLISHED'")->fetchColumn();
            $avgRating = round((float)($r ?? 0), 1);
        } catch (Throwable) {}

        return [
            'revenue_ytd_fmt' => 'MK ' . $this->fmt($revYTD),
            'revenue_pct'     => $revPct,
            'tickets_ytd'     => $tickYTD,
            'tickets_pct'     => $tickPct,
            'events_month'    => $evMonth,
            'events_prev'     => $evPrev,
            'attendees_ytd'   => $tickYTD,
            'attendees_pct'   => $tickPct,
            'checkin_rate'    => $ciRate,
            'avg_rating'      => $avgRating,
        ];
    }

    public function insights(string $vendorId): array
    {
        $listings = $this->listings($vendorId);
        $eventIds = $this->eventIds($vendorId);
        $alerts   = [];
        $vq       = $this->db->quote($vendorId);

        $low = $this->db->query(
            "SELECT tt.name, tt.remaining_quantity AS rem, e.title FROM ticket_types tt
             INNER JOIN tie_events_events e ON e.listing_id = tt.listing_id
             WHERE e.vendor_id=$vq AND tt.is_active=1 AND UPPER(e.status) IN ('LIVE','PUBLISHED') AND COALESCE(e.end_date,e.start_date) >= CURDATE()
               AND tt.total_quantity > 0 AND tt.remaining_quantity <= tt.total_quantity * 0.1 ORDER BY tt.remaining_quantity ASC LIMIT 2"
        )->fetchAll(PDO::FETCH_ASSOC);
        foreach ($low as $row) {
            $alerts[] = ['type' => 'urgent', 'title' => (int) $row['rem'] === 0 ? "{$row['name']} is sold out" : "{$row['name']} is nearly sold out", 'body' => (int) $row['rem'] . " left for {$row['title']}.", 'action' => 'Review tickets', 'action_mod' => 'tickets'];
        }

        // Sales velocity
        $today = date('Y-m-d');
        $weekAgo = date('Y-m-d', strtotime('-7 days'));
        $t0 = $this->n($this->db->query("SELECT COALESCE(SUM(quantity),0) FROM bookings WHERE listing_id IN ($listings) AND payment_status='Paid' AND DATE(created_at)='$today'")->fetchColumn());
        $t7 = $this->n($this->db->query("SELECT COALESCE(SUM(quantity),0) FROM bookings WHERE listing_id IN ($listings) AND payment_status='Paid' AND created_at>='$weekAgo'")->fetchColumn());
        $avg = $t7 / 7;
        if ($avg > 0 && $t0 > $avg * 1.3) {
            $pct = round(($t0 - $avg) / $avg * 100);
            $alerts[] = ['type'=>'good','icon'=>'trending','title'=>'Sales velocity increased','body'=>"Ticket sales are {$pct}% higher than last week.",'action'=>'View Insights','action_mod'=>'analytics'];
        }

        // Pending messages
        $pm = 0;
        try { $pm = $this->n($this->db->query("SELECT COALESCE(SUM(unread_count),0) FROM tie_msg_conversations WHERE vendor_id=" . $this->db->quote($vendorId) . " AND status IN ('OPEN','PENDING')")->fetchColumn()); } catch (Throwable) {}
        if ($pm > 3) {
            $alerts[] = ['type'=>'warn','icon'=>'mail','title'=>"{$pm} unread customer messages",'body'=>'Customers are waiting. Response time affects your reviews.','action'=>'Open Inbox','action_mod'=>'messages'];
        }

        return $alerts;
    }

    public function sparkData(string $vendorId): array
    {
        $listings = $this->listings($vendorId);
        $pts = [];
        for ($i = 6; $i >= 0; $i--) {
            $d = date('Y-m-d', strtotime("-{$i} days"));
            $pts[] = $this->money($this->db->query("SELECT COALESCE(SUM(total_price),0) FROM bookings WHERE listing_id IN ($listings) AND payment_status='Paid' AND DATE(created_at)='$d'")->fetchColumn());
        }
        return $pts;
    }
}
