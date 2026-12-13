CREATE TABLE notification_preferences (
    user_id BIGINT UNSIGNED PRIMARY KEY,
    new_shipment TINYINT(1) NOT NULL DEFAULT 0,
    ready_for_pickup TINYINT(1) NOT NULL DEFAULT 0,
    disabled_carriers JSON NOT NULL DEFAULT '[]',
    updated_at DATETIME NOT NULL DEFAULT (UTC_TIMESTAMP()),
    CONSTRAINT notification_preferences_user_fk FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE web_push_subscriptions (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id BIGINT UNSIGNED NOT NULL,
    browser_key BINARY(32) NOT NULL,
    subscription_key BINARY(32) NOT NULL,
    nonce BINARY(24) NOT NULL,
    ciphertext BLOB NOT NULL,
    key_version SMALLINT UNSIGNED NOT NULL DEFAULT 1,
    created_at DATETIME NOT NULL DEFAULT (UTC_TIMESTAMP()),
    updated_at DATETIME NOT NULL DEFAULT (UTC_TIMESTAMP()),
    CONSTRAINT web_push_subscriptions_user_fk FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    UNIQUE KEY web_push_subscriptions_browser (browser_key),
    UNIQUE KEY web_push_subscriptions_endpoint (subscription_key),
    KEY web_push_subscriptions_owner (user_id, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE notification_deliveries (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id BIGINT UNSIGNED NOT NULL,
    shipment_id BIGINT UNSIGNED NOT NULL,
    subscription_id BIGINT UNSIGNED NOT NULL,
    kind VARCHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    test_run_id VARCHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT '',
    state VARCHAR(16) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    attempts INT UNSIGNED NOT NULL DEFAULT 0,
    available_at DATETIME NOT NULL,
    expires_at DATETIME NOT NULL,
    lease_token BINARY(16) NULL,
    lease_until DATETIME NULL,
    finished_at DATETIME NULL,
    last_error_code VARCHAR(32) CHARACTER SET ascii COLLATE ascii_bin NULL,
    created_at DATETIME NOT NULL DEFAULT (UTC_TIMESTAMP()),
    CONSTRAINT notification_deliveries_user_fk FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT notification_deliveries_shipment_fk FOREIGN KEY (shipment_id) REFERENCES shipments(id) ON DELETE CASCADE,
    CONSTRAINT notification_deliveries_subscription_fk FOREIGN KEY (subscription_id) REFERENCES web_push_subscriptions(id) ON DELETE CASCADE,
    UNIQUE KEY notification_deliveries_event (user_id, shipment_id, kind, subscription_id, test_run_id),
    KEY notification_deliveries_shipment (shipment_id),
    KEY notification_deliveries_subscription (subscription_id),
    KEY notification_deliveries_available (state, available_at, id),
    KEY notification_deliveries_expiration (expires_at),
    KEY notification_deliveries_cleanup (finished_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
