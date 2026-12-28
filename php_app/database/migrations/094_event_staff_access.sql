-- Staff may work at every event, or only at the ones they are assigned to.
ALTER TABLE tie_staff ADD COLUMN IF NOT EXISTS all_events TINYINT(1) NOT NULL DEFAULT 0;
ALTER TABLE tie_staff_invitations ADD COLUMN IF NOT EXISTS access_start_at DATETIME NULL;
ALTER TABLE tie_staff_invitations ADD COLUMN IF NOT EXISTS access_end_at DATETIME NULL;
