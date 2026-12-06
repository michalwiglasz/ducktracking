ALTER TABLE shipment_events MODIFY source ENUM('manual','email','tracking') NOT NULL;

CREATE TABLE shipment_tracking_checks (
    shipment_id BIGINT UNSIGNED PRIMARY KEY,
    next_check_at DATETIME NULL,
    last_attempt_at DATETIME NULL,
    last_success_at DATETIME NULL,
    failures INT UNSIGNED NOT NULL DEFAULT 0,
    last_error VARCHAR(40) NULL,
    snapshot_hash BINARY(32) NULL,
    revision BIGINT UNSIGNED NOT NULL DEFAULT 0,
    INDEX tracking_due(next_check_at, shipment_id),
    FOREIGN KEY (shipment_id) REFERENCES shipments(id) ON DELETE CASCADE
) ENGINE=InnoDB;

INSERT INTO shipment_tracking_checks (shipment_id, next_check_at)
SELECT id, TIMESTAMPADD(SECOND, MOD(CRC32(CAST(id AS CHAR)), 14400), UTC_TIMESTAMP())
FROM shipments
WHERE carrier IN ('ppl', 'zasilkovna', 'balikovna') AND status <> 'delivered'
    AND tracking_key IS NOT NULL AND LENGTH(tracking_key) > 0;
