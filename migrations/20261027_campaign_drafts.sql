-- AutoMessage draft campaigns. Run once after backup; CREATE only, no CRM rows changed.
-- MySQL/MariaDB, utf8mb4, InnoDB. Timestamps are UTC.
CREATE TABLE IF NOT EXISTS cusc_am_campaign (
    id CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL PRIMARY KEY,
    created_by INT NOT NULL,
    name VARCHAR(150) NOT NULL,
    channel VARCHAR(20) NOT NULL,
    template_id VARCHAR(64) NOT NULL,
    filter_json LONGTEXT NOT NULL,
    status VARCHAR(30) NOT NULL DEFAULT 'DRAFT',
    total_selected INT NOT NULL,
    total_ready INT NOT NULL,
    total_duplicate INT NOT NULL,
    total_ineligible INT NOT NULL,
    created_at DATETIME(6) NOT NULL,
    updated_at DATETIME(6) NOT NULL,
    KEY idx_cusc_am_campaign_created (created_at),
    KEY idx_cusc_am_campaign_owner (created_by, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS cusc_am_recipient (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    campaign_id CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    contact_id INT NOT NULL,
    contact_name VARCHAR(150) NOT NULL,
    crm_status VARCHAR(200) NOT NULL DEFAULT '',
    phone_original VARCHAR(50) NOT NULL DEFAULT '',
    normalized_phone VARCHAR(15) NOT NULL DEFAULT '',
    dedupe_key CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NULL,
    template_data LONGTEXT NULL,
    status VARCHAR(30) NOT NULL,
    reason VARCHAR(100) NOT NULL DEFAULT '',
    tracking_id VARCHAR(64) NULL,
    message_id VARCHAR(128) NULL,
    error_code VARCHAR(30) NULL,
    requested_at DATETIME(6) NULL,
    responded_at DATETIME(6) NULL,
    created_at DATETIME(6) NOT NULL,
    CONSTRAINT fk_cusc_am_recipient_campaign FOREIGN KEY (campaign_id)
        REFERENCES cusc_am_campaign(id) ON DELETE RESTRICT,
    UNIQUE KEY uq_cusc_am_contact (campaign_id, contact_id),
    UNIQUE KEY uq_cusc_am_destination (campaign_id, dedupe_key),
    KEY idx_cusc_am_recipient_status (campaign_id, status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS cusc_am_event (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    campaign_id CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    recipient_id BIGINT UNSIGNED NULL,
    contact_id INT NULL,
    actor_user_id INT NULL,
    event_type VARCHAR(40) NOT NULL,
    detail_json LONGTEXT NULL,
    occurred_at DATETIME(6) NOT NULL,
    CONSTRAINT fk_cusc_am_event_campaign FOREIGN KEY (campaign_id)
        REFERENCES cusc_am_campaign(id) ON DELETE RESTRICT,
    CONSTRAINT fk_cusc_am_event_recipient FOREIGN KEY (recipient_id)
        REFERENCES cusc_am_recipient(id) ON DELETE RESTRICT,
    KEY idx_cusc_am_event_contact (contact_id, occurred_at),
    KEY idx_cusc_am_event_campaign (campaign_id, occurred_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
