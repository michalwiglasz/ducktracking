ALTER TABLE shipments ADD COLUMN IF NOT EXISTS status_before_delivery VARCHAR(32) NULL;

-- Older manual confirmations removed the PIN but the previous phase survives in history.
UPDATE shipments s
SET status_before_delivery = COALESCE((
    SELECT e.status FROM shipment_events e WHERE e.shipment_id=s.id AND e.status <> 'delivered'
    ORDER BY e.id DESC LIMIT 1
), 'registered')
WHERE s.status='delivered' AND s.status_before_delivery IS NULL AND
    (SELECT e.source FROM shipment_events e WHERE e.shipment_id=s.id AND e.status IS NOT NULL
     ORDER BY e.id DESC LIMIT 1)='manual';
