-- Phase 5: Agent points/tier subscription system (Flutterwave)
-- Apply once against the estatexchange database.

ALTER TABLE subscription_plans
    ADD COLUMN points INT UNSIGNED NOT NULL DEFAULT 0 AFTER price,
    ADD COLUMN featured_quota INT DEFAULT NULL AFTER listing_limit,
    ADD COLUMN boost_quota INT DEFAULT NULL AFTER featured_quota,
    ADD COLUMN sort_order TINYINT UNSIGNED NOT NULL DEFAULT 0 AFTER boost_quota;

ALTER TABLE properties
    ADD COLUMN is_boosted TINYINT(1) NOT NULL DEFAULT 0 AFTER is_featured,
    ADD COLUMN boosted_until DATETIME DEFAULT NULL AFTER featured_until;

CREATE TABLE IF NOT EXISTS point_wallets (
    user_id INT UNSIGNED PRIMARY KEY,
    balance INT UNSIGNED NOT NULL DEFAULT 0,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_wallet_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS point_transactions (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL,
    type ENUM('credit_purchase','debit_upload','debit_featured','debit_boost','admin_adjustment') NOT NULL,
    points INT NOT NULL,
    balance_after INT UNSIGNED NOT NULL,
    related_type VARCHAR(50) DEFAULT NULL,
    related_id INT UNSIGNED DEFAULT NULL,
    payment_id INT UNSIGNED DEFAULT NULL,
    description VARCHAR(255) DEFAULT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_pt_user (user_id, created_at),
    CONSTRAINT fk_pt_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_pt_payment FOREIGN KEY (payment_id) REFERENCES payments(id) ON DELETE SET NULL
) ENGINE=InnoDB;

INSERT INTO subscription_plans (name, audience, price, billing_cycle, listing_limit, points, featured_quota, boost_quota, sort_order, is_active) VALUES
('Free Plan',  'agent',      0,      'monthly', 2,    10,    0,   0,   0, 1),
('Tier 1',     'agent',   4000,      'monthly', 10,   50,    0,   0,   1, 1),
('Tier 2',     'agent',  14000,      'monthly', 60,  600,   15,   7,   2, 1),
('Tier 3',     'agent',  18000,      'monthly', 120, 1200,  30,  15,   3, 1),
('Tier 4',     'agent',  22000,      'monthly', 180, 1800,  45,  22,   4, 1),
('Tier 5',     'agent',  26000,      'monthly', 240, 2400,  60,  30,   5, 1),
('Tier 6',     'agent',  30000,      'monthly', 300, 3000,  75,  37,   6, 1),
('Tier 7',     'agent',  34000,      'monthly', 360, 3600,  90,  45,   7, 1),
('Tier 8',     'agent',  38000,      'monthly', 420, 4200, 105,  52,   8, 1),
('Tier 9',     'agent',  42000,      'monthly', 480, 4800, 120,  60,   9, 1),
('Tier 10',    'agent',  46000,      'monthly', 540, 5400, 135,  67,  10, 1),
('Tier 11',    'agent',  50000,      'monthly', 600, 6000, 150,  75,  11, 1),
('Super Pack', 'agent', 100000,      'monthly', 1200, 12000, 420, 210, 12, 1),
('Power Pack', 'agent', 180000,      'monthly', 1500, 15000, 675, 510, 13, 1);
