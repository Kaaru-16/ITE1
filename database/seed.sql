-- Teyvat Travel Services: sample data for a fresh database.
-- Load schema.sql first. Rows that already exist are skipped, so running it twice is safe.

USE teyvat_travel;

INSERT IGNORE INTO nations (nation_id, nation_name) VALUES
    (1, 'Mondstadt'),
    (2, 'Liyue'),
    (3, 'Inazuma'),
    (4, 'Sumeru'),
    (5, 'Fontaine'),
    (6, 'Natlan'),
    (7, 'Snezhnaya');

-- One active package per nation. package_price is the per-person rate.
INSERT IGNORE INTO packages (package_id, package_name, package_price, nation_id, description, is_active) VALUES
    (1, 'Mondstadt', 12500.00, 1, '', 1),
    (2, 'Liyue', 15000.00, 2, '', 1),
    (3, 'Inazuma', 18000.00, 3, '', 1),
    (4, 'Sumeru', 14000.00, 4, '', 1),
    (5, 'Fontaine', 20000.00, 5, '', 1),
    (6, 'Natlan', 14800.00, 6, '', 1),
    (7, 'Snezhnaya', 22000.00, 7, '', 1);

-- Published departures with 12 seats each.
INSERT IGNORE INTO departures (package_id, tour_code, itinerary, start_date, end_date, departure_city, destination_city,
    category, carrier, price, downpayment, commission, capacity, published) VALUES
    (1, 'MON-20261218', 'Mondstadt highlights tour', '2026-12-18', '2026-12-21', 'Springvale', 'Mondstadt City', 'Adventure', 'Teyvat Air', 12500.00, 2500.00, 625.00, 12, 1),
    (1, 'MON-20270108', 'Mondstadt highlights tour', '2027-01-08', '2027-01-11', 'Springvale', 'Mondstadt City', 'Adventure', 'Teyvat Air', 12500.00, 2500.00, 625.00, 12, 1),
    (2, 'LIY-20270111', 'Liyue highlights tour', '2027-01-11', '2027-01-14', 'Stone Gate', 'Liyue City', 'Culture', 'Teyvat Air', 15000.00, 3000.00, 750.00, 12, 1),
    (3, 'INA-20261224', 'Inazuma highlights tour', '2026-12-24', '2026-12-27', 'Ritou', 'Inazuma City', 'Adventure', 'Teyvat Air', 18000.00, 3600.00, 900.00, 12, 1),
    (3, 'INA-20270114', 'Inazuma highlights tour', '2027-01-14', '2027-01-17', 'Ritou', 'Inazuma City', 'Adventure', 'Teyvat Air', 18000.00, 3600.00, 900.00, 12, 1),
    (4, 'SUM-20261227', 'Sumeru highlights tour', '2026-12-27', '2026-12-30', 'Port Ormos', 'Sumeru City', 'Culture', 'Teyvat Air', 14000.00, 2800.00, 700.00, 12, 1),
    (4, 'SUM-20270117', 'Sumeru highlights tour', '2027-01-17', '2027-01-20', 'Port Ormos', 'Sumeru City', 'Culture', 'Teyvat Air', 14000.00, 2800.00, 700.00, 12, 1),
    (5, 'FON-20261230', 'Fontaine highlights tour', '2026-12-30', '2027-01-02', 'Romaritime Harbor', 'Fontaine City', 'Adventure', 'Teyvat Air', 20000.00, 4000.00, 1000.00, 12, 1),
    (5, 'FON-20270120', 'Fontaine highlights tour', '2027-01-20', '2027-01-23', 'Romaritime Harbor', 'Fontaine City', 'Adventure', 'Teyvat Air', 20000.00, 4000.00, 1000.00, 12, 1),
    (6, 'NAT-20270102', 'Natlan highlights tour', '2027-01-02', '2027-01-05', 'Toyac Springs', 'Natlan City', 'Culture', 'Teyvat Air', 14800.00, 2960.00, 740.00, 12, 1),
    (6, 'NAT-20270123', 'Natlan highlights tour', '2027-01-23', '2027-01-26', 'Toyac Springs', 'Natlan City', 'Culture', 'Teyvat Air', 14800.00, 2960.00, 740.00, 12, 1),
    (7, 'SNE-20270105', 'Snezhnaya highlights tour', '2027-01-05', '2027-01-08', 'Dragonspine', 'Snezhnaya City', 'Adventure', 'Teyvat Air', 22000.00, 4400.00, 1100.00, 12, 1);

