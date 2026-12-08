USE charity_fundraising;

INSERT INTO users (username, email, password_hash, role)
VALUES
    ('admin', 'admin@example.org', '$2y$10$PjBG4fAqeutfhP0fRbPqBu6up2.E9uLwYL/i36CzlxI5.45OPg09a', 'admin'),
    ('amina', 'amina@example.org', '$2y$10$PjBG4fAqeutfhP0fRbPqBu6up2.E9uLwYL/i36CzlxI5.45OPg09a', 'donor')
ON DUPLICATE KEY UPDATE username = VALUES(username);

INSERT INTO charities (name, registration_no, contact_email)
VALUES
    ('Green Roots Collective', 'GRC-2024-018', 'hello@greenroots.example'),
    ('Bright Steps Foundation', 'BSF-2023-041', 'care@brightsteps.example'),
    ('Open Hands Community', 'OHC-2025-006', 'team@openhands.example')
ON DUPLICATE KEY UPDATE name = VALUES(name);

INSERT INTO campaigns (charity_id, title, target_amount, end_date)
SELECT ch.charity_id, 'A classroom for every child', 12000.00, '2027-06-30'
FROM charities ch
WHERE ch.registration_no = 'BSF-2023-041'
AND NOT EXISTS (
    SELECT campaign_id FROM campaigns c
    WHERE c.charity_id = ch.charity_id AND c.title = 'A classroom for every child'
);

INSERT INTO campaigns (charity_id, title, target_amount, end_date)
SELECT ch.charity_id, 'Restore the neighborhood garden', 8000.00, '2027-08-15'
FROM charities ch
WHERE ch.registration_no = 'GRC-2024-018'
AND NOT EXISTS (
    SELECT campaign_id FROM campaigns c
    WHERE c.charity_id = ch.charity_id AND c.title = 'Restore the neighborhood garden'
);

INSERT INTO campaigns (charity_id, title, target_amount, end_date)
SELECT ch.charity_id, 'A warm meal, a hopeful day', 5000.00, '2027-04-25'
FROM charities ch
WHERE ch.registration_no = 'OHC-2025-006'
AND NOT EXISTS (
    SELECT campaign_id FROM campaigns c
    WHERE c.charity_id = ch.charity_id AND c.title = 'A warm meal, a hopeful day'
);

INSERT INTO donations (campaign_id, donor_name, amount)
SELECT campaign_id, 'amina', 125.00 FROM campaigns
WHERE title = 'A classroom for every child'
AND NOT EXISTS (
    SELECT donation_id FROM donations
    WHERE donor_name = 'amina' AND amount = 125.00
);

INSERT INTO donations (campaign_id, donor_name, amount)
SELECT campaign_id, 'Kindred community', 350.00 FROM campaigns
WHERE title = 'Restore the neighborhood garden'
AND NOT EXISTS (
    SELECT donation_id FROM donations
    WHERE donor_name = 'Kindred community' AND amount = 350.00
);
