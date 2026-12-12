ALTER TABLE shipments
    MODIFY carrier ENUM('ppl','dpd','gls','balikovna','zasilkovna','alza','in_store_pickup','martinus','ikea','vase-krmivo','luxor','penerini','datart') NOT NULL,
    MODIFY status ENUM('registered','preparing','shipped','in_transit','ready_for_pickup','delivered','cancelled') NOT NULL DEFAULT 'registered';
