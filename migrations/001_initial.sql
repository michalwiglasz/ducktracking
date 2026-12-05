CREATE TABLE users (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 username VARCHAR(80) NOT NULL UNIQUE,
 password_hash VARCHAR(255) NOT NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE shipments (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 user_id BIGINT UNSIGNED NOT NULL,
 carrier ENUM('ppl','dpd','gls','balikovna','zasilkovna','alza') NOT NULL,
 tracking_number VARCHAR(100),
 tracking_key VARBINARY(400),
 order_reference VARCHAR(100),
 label VARCHAR(255),
 sender VARCHAR(255),
 tracking_url TEXT,
 destination_postcode VARCHAR(16),
 source ENUM('manual','email') NOT NULL DEFAULT 'manual',
 status ENUM('registered','preparing','shipped','in_transit','ready_for_pickup','delivered') NOT NULL DEFAULT 'registered',
 status_before_delivery VARCHAR(32),
 status_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 last_notice_at DATETIME,
 estimated_delivery_at DATETIME,
 delivery_window_start_at DATETIME,
 delivery_window_end_at DATETIME,
 pickup_name VARCHAR(255),
 pickup_address VARCHAR(255),
 pickup_until DATETIME,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
 UNIQUE(user_id,carrier,tracking_key),
 INDEX(user_id,carrier,order_reference),
 INDEX shipment_status_time(user_id,status,status_at,id),
 CHECK (tracking_number IS NOT NULL OR order_reference IS NOT NULL),
 CHECK ((delivery_window_start_at IS NULL AND delivery_window_end_at IS NULL) OR
        (delivery_window_start_at IS NOT NULL AND delivery_window_end_at IS NOT NULL AND delivery_window_end_at > delivery_window_start_at))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE shipment_pickup_credentials (
 shipment_id BIGINT UNSIGNED PRIMARY KEY,
 ciphertext BLOB NOT NULL,
 display_mask VARCHAR(128) CHARACTER SET ascii NOT NULL,
 nonce BINARY(24) NOT NULL,
 key_version SMALLINT UNSIGNED NOT NULL DEFAULT 1,
 source ENUM('manual','email') NOT NULL,
 effective_at DATETIME NOT NULL,
 updated_at DATETIME NOT NULL,
 expires_at DATETIME,
 INDEX(expires_at),
 FOREIGN KEY (shipment_id) REFERENCES shipments(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE shipment_events (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 shipment_id BIGINT UNSIGNED NOT NULL,
 source ENUM('manual','email') NOT NULL,
 event_kind VARCHAR(32) NOT NULL,
 event_key BINARY(32) NOT NULL,
 occurred_at DATETIME,
 received_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 status VARCHAR(32),
 estimated_delivery_at DATETIME,
 delivery_window_start_at DATETIME,
 delivery_window_end_at DATETIME,
 pickup_until DATETIME,
 location VARCHAR(255),
 UNIQUE(shipment_id,source,event_key),
 event_at DATETIME AS (COALESCE(occurred_at,received_at)) PERSISTENT,
 INDEX shipment_event_time(shipment_id,event_at,id),
 FOREIGN KEY (shipment_id) REFERENCES shipments(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE login_limits (
 scope VARCHAR(16) NOT NULL,
 key_hash BINARY(32) NOT NULL,
 attempts INT UNSIGNED NOT NULL,
 expires_at DATETIME NOT NULL,
 PRIMARY KEY(scope,key_hash),
 INDEX(expires_at)
) ENGINE=InnoDB;

CREATE TABLE allowed_forwarders (
 user_id BIGINT UNSIGNED NOT NULL,
 address VARBINARY(254) NOT NULL,
 PRIMARY KEY(user_id,address),
 FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE import_messages (
 user_id BIGINT UNSIGNED NOT NULL,
 delivery_key BINARY(32) NOT NULL,
 mailbox_id BIGINT UNSIGNED NULL,
 shipment_id BIGINT UNSIGNED NULL,
 FOREIGN KEY (shipment_id) REFERENCES shipments(id) ON DELETE SET NULL,
 subject VARCHAR(512) CHARACTER SET utf8mb4,
 from_addresses VARCHAR(1024) CHARACTER SET utf8mb4,
 to_addresses VARCHAR(1024) CHARACTER SET utf8mb4,
 source VARCHAR(64) CHARACTER SET ascii NOT NULL,
 outcome ENUM('created','updated','duplicate','sender_denied','too_large','needs_review') NOT NULL,
 received_at DATETIME NULL,
 processed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 PRIMARY KEY(user_id,delivery_key),
 INDEX import_messages_history(user_id,processed_at,delivery_key),
 FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE mailboxes (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 user_id BIGINT UNSIGNED NOT NULL,
 mailbox_key BINARY(32) NOT NULL,
 enabled BOOLEAN NOT NULL DEFAULT TRUE,
 nonce BINARY(24) NOT NULL,
 ciphertext BLOB NOT NULL,
 uidvalidity INT UNSIGNED NULL,
 last_uid INT UNSIGNED NOT NULL DEFAULT 0,
 last_attempt_at DATETIME,
 last_success_at DATETIME,
 last_error_code VARCHAR(40),
 UNIQUE(user_id, mailbox_key),
 FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;
