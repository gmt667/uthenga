<?php
/** Settings of one event organiser. Unknown keys and wrong types are dropped. */
final class UthengaSettings
{
    /** Default value also defines the accepted type. */
    private const DEFAULTS = [
        'general' => ['business_name' => '', 'business_type' => 'Event Organizer', 'description' => '', 'phone' => '', 'email' => '', 'website' => '', 'address' => '', 'city' => '', 'country' => 'Malawi', 'currency' => 'MWK', 'timezone' => 'Africa/Blantyre', 'language' => 'en', 'date_format' => 'DD/MM/YYYY', 'time_format' => '24h', 'show_display_name' => true, 'show_logo' => true, 'show_description' => true, 'show_phone' => false, 'show_email' => false],
        'operations' => ['default_visibility' => 'Public', 'default_status' => 'Draft', 'default_duration_hours' => 4, 'require_description' => true, 'require_cover_image' => true, 'require_venue' => true, 'ticket_id_prefix' => 'UTH', 'ticket_id_format' => 'PREFIX-NUMBER', 'allow_ticket_transfers' => true, 'allow_cancellations' => true, 'enable_digital_tickets' => true, 'enable_printable_tickets' => true, 'checkin_duplicate_action' => 'reject', 'checkin_require_verification' => true, 'checkin_manual_lookup' => true, 'checkin_name_lookup' => true, 'checkin_offline_mode' => false],
        'communications' => ['cust_purchase_conf' => true, 'cust_reminder' => true, 'cust_event_changes' => true, 'cust_refund_conf' => true, 'staff_ticket_purchase' => true, 'staff_new_message' => true, 'staff_checkin_anomaly' => true],
        'financial' => ['settlement_schedule' => 'weekly', 'settlement_day' => 'Friday', 'allow_refunds' => true, 'refund_window_hours' => 48, 'refund_approval_mode' => 'manual'],
        'security' => ['session_timeout_minutes' => 60, 'mfa_mode' => 'optional', 'require_staff_invitation_approval' => true, 'allow_temporary_access' => false],
        'data_privacy' => ['doc_retention_years' => 5, 'show_cust_phone_to_staff' => false, 'show_cust_email_to_staff' => false],
    ];
    private const RANGES = ['default_duration_hours' => [1, 336], 'refund_window_hours' => [0, 2160], 'session_timeout_minutes' => [5, 1440], 'doc_retention_years' => [1, 20]];

    public function __construct(private PDO $db) {}

    public function getSettings(string $vendorId): array
    {
        $stmt = $this->db->prepare('SELECT settings FROM tie_events_vendor_settings WHERE vendor_id = ?');
        $stmt->execute([$vendorId]);
        $saved = json_decode((string) ($stmt->fetchColumn() ?: '{}'), true) ?: [];
        $settings = $this->merge(self::DEFAULTS, $saved);

        // Before the first save, start from what the organiser gave at sign-up.
        if (!$saved) {
            $profile = $this->db->prepare('SELECT u.name, u.email, u.phone, p.business_name, p.description, p.address, p.city FROM users u LEFT JOIN vendor_profiles p ON p.vendor_id = u.id WHERE u.id = ?');
            $profile->execute([$vendorId]);
            $row = $profile->fetch(PDO::FETCH_ASSOC) ?: [];
            foreach (['email', 'phone', 'description', 'address', 'city'] as $key) $settings['general'][$key] = (string) ($row[$key] ?? '');
            $settings['general']['business_name'] = (string) (($row['business_name'] ?? '') ?: ($row['name'] ?? ''));
        }
        $settings['integrations'] = ['paychangu' => ['connected' => UthengaTieConfig::string('TIE_PAYCHANGU_SECRET_KEY') !== '', 'managed_by' => 'Uthenga']];
        $settings['advanced'] = [];
        return $settings;
    }

    public function saveSettings(string $vendorId, array $input, string $actorId): array
    {
        $current = $this->getSettings($vendorId);
        $next = $this->merge(array_intersect_key($current, self::DEFAULTS), $input);
        $email = trim($next['general']['email']);
        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) throw UthengaTieErrors::validation(['email' => 'Enter a valid email address.']);
        $website = trim($next['general']['website']);
        if ($website !== '' && !preg_match('~^https?://~i', $website)) $next['general']['website'] = 'https://' . $website;
        if (trim($next['general']['business_name']) === '') throw UthengaTieErrors::validation(['business_name' => 'Enter your business name.']);

        $this->db->prepare('INSERT INTO tie_events_vendor_settings (vendor_id, settings, updated_by) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE settings = VALUES(settings), updated_by = VALUES(updated_by)')
            ->execute([$vendorId, json_encode($next, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), $actorId]);
        return $this->getSettings($vendorId);
    }

    private function merge(array $base, array $input): array
    {
        foreach ($base as $section => $values) {
            $given = is_array($input[$section] ?? null) ? $input[$section] : [];
            foreach (self::DEFAULTS[$section] as $key => $default) {
                if (!array_key_exists($key, $given) || !is_scalar($given[$key])) continue;
                $base[$section][$key] = match (true) {
                    is_bool($default) => filter_var($given[$key], FILTER_VALIDATE_BOOLEAN),
                    is_int($default) => max(self::RANGES[$key][0], min(self::RANGES[$key][1], (int) $given[$key])),
                    default => mb_substr(trim((string) $given[$key]), 0, $key === 'description' ? 2000 : 255),
                };
            }
            if ($section !== 'communications') continue;
            foreach ((array) ($given['templates'] ?? []) as $name => $template) {
                if (!preg_match('/^[a-z_]{1,40}$/', (string) $name) || !is_array($template)) continue;
                $base[$section]['templates'][$name] = ['subject' => mb_substr((string) ($template['subject'] ?? ''), 0, 200), 'body' => mb_substr((string) ($template['body'] ?? ''), 0, 5000)];
            }
        }
        return $base;
    }
}
