-- A single InnoDB statement rolls back in full on a duplicate canonical key.
UPDATE shipments
SET tracking_number = NULLIF(REGEXP_REPLACE(tracking_number, '(*UCP)[[:space:]]+', ''), ''),
    tracking_key = tracking_number
WHERE tracking_number IS NOT NULL;
