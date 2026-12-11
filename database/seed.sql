-- EstateXchange — Development Seed Data
-- Demo accounts are flagged is_demo = 1. Default demo password for ALL seeded users: Password123!
-- (hash below corresponds to that password)

SET NAMES utf8mb4;

INSERT INTO states (name, slug) VALUES
('Lagos','lagos'), ('Enugu','enugu'), ('Abuja','abuja'), ('Rivers','rivers'), ('Delta','delta'), ('Anambra','anambra');

INSERT INTO lgas (state_id, name, slug) VALUES
(1,'Eti-Osa','eti-osa'), (1,'Ikeja','ikeja'), (1,'Lekki','lekki'),
(2,'Enugu East','enugu-east'), (2,'Enugu North','enugu-north'),
(3,'Abuja Municipal','abuja-municipal'), (3,'Gwarinpa','gwarinpa'),
(4,'Port Harcourt','port-harcourt'), (5,'Asaba','asaba'), (6,'Awka','awka');

INSERT INTO areas (lga_id, name, slug) VALUES
(3,'Lekki Phase 1','lekki-phase-1'), (3,'Chevron Drive','chevron-drive'),
(1,'Victoria Island','victoria-island'), (1,'Ikoyi','ikoyi'),
(2,'Wuse 2','wuse-2'), (7,'Gwarinpa Estate','gwarinpa-estate'),
(4,'Independence Layout','independence-layout'),
(8,'GRA','gra'), (9,'Asaba Central','asaba-central'), (10,'Awka South','awka-south');

INSERT INTO property_types (name, slug) VALUES
('House','house'), ('Apartment','apartment'), ('Duplex','duplex'), ('Land','land'),
('Office','office'), ('Shop','shop'), ('Warehouse','warehouse'), ('Estate','estate'), ('Short-let','short-let');

INSERT INTO features (name, slug, category) VALUES
('Furnished','furnished','general'), ('Serviced','serviced','general'), ('Newly Built','newly-built','general'),
('Gated Estate','gated-estate','security'), ('Parking','parking','general'), ('Swimming Pool','swimming-pool','amenity'),
('Generator','generator','utility'), ('Borehole','borehole','utility'), ('Security','security','security'),
('Internet','internet','utility'), ('Solar','solar','utility'), ('Waterfront','waterfront','general');

-- Demo password hash for "Password123!" (bcrypt)
-- Generate at runtime instead in production; provided here for immediate demo login.
SET @demo_hash = '$2y$10$dLjTJd7qg9mtnTwIpTjOSejstOZeBTlU2EjMYiQX.fbNVjPPOORKq';

INSERT INTO users (role, full_name, email, phone, password_hash, status, email_verified, is_demo) VALUES
('super_admin','Platform Super Admin','superadmin@estatexchange.test','+2348010000001',@demo_hash,'active',1,1),
('admin','Admin User','admin@estatexchange.test','+2348010000002',@demo_hash,'active',1,1),
('verification_officer','Verification Officer','verify@estatexchange.test','+2348010000003',@demo_hash,'active',1,1),
('finance_officer','Finance Officer','finance@estatexchange.test','+2348010000004',@demo_hash,'active',1,1),
('agency_owner','Chinedu Okafor','chinedu@abcproperties.test','+2348020000001',@demo_hash,'active',1,1),
('agent','Amaka Eze','amaka@estatexchange.test','+2348020000002',@demo_hash,'active',1,1),
('agent','Tunde Bakare','tunde@estatexchange.test','+2348020000003',@demo_hash,'active',1,1),
('developer','Femi Adeyemi','femi@primedevelopers.test','+2348030000001',@demo_hash,'active',1,1),
('influencer','Blessing Nnamdi','blessing@influence.test','+2348040000001',@demo_hash,'active',1,1),
('buyer','John Doe','john@example.test','+2348050000001',@demo_hash,'active',1,1);

INSERT INTO agencies (owner_user_id, name, slug, office_address, cac_number, status)
VALUES (5, 'ABC Properties', 'abc-properties', '12 Marina Road, Lagos', 'RC1234567', 'active');

INSERT INTO agency_members (agency_id, user_id, member_role) VALUES (1,5,'manager'), (1,6,'agent');

INSERT INTO agent_profiles (user_id, agency_id, company_name, years_experience, areas_covered, verification_level, verified_at, rating_avg, rating_count) VALUES
(6, 1, 'ABC Properties', 6, 'Lekki, Ikoyi, Victoria Island', 'trusted', NOW(), 4.80, 126),
(7, NULL, 'Independent Agent', 3, 'Enugu, Abuja', 'verified', NOW(), 4.50, 42);

INSERT INTO developer_profiles (user_id, company_name, slug, verification_level) VALUES
(8, 'Prime Developers Ltd', 'prime-developers-ltd', 'trusted');

INSERT INTO influencer_profiles (user_id, username, niche, audience_location, follower_count, verification_level) VALUES
(9, 'blessing_realty', 'Lifestyle & Real Estate', 'Lagos, Nigeria', 85000, 'verified');

INSERT INTO properties (owner_user_id, agency_id, property_type_id, title, slug, listing_purpose, price, price_negotiable,
  state_id, lga_id, area_id, address_line, bedrooms, bathrooms, toilets, parking_spaces, property_size_sqm, description,
  status, verification_level, verified_at, verified_by, is_featured, views_count, favorites_count, published_at)
VALUES
(6,1,3,'Luxury 4-Bedroom Duplex with Pool in Chevron Drive','luxury-4-bedroom-duplex-pool-chevron-drive-lekki','sale',85000000,1,
  1,3,2,'Chevron Drive, Lekki, Lagos',4,5,5,4,350,'A stunning 4-bedroom duplex featuring a private pool, modern finishes, and 24-hour security in a serene gated estate.',
  'published','fully_verified',NOW(),3,1,4820,186,NOW()),
(6,1,2,'3 Bedroom Apartment For Rent in Ikoyi','3-bedroom-apartment-for-rent-ikoyi','rent',2500000,0,
  1,1,4,'Bourdillon Road, Ikoyi, Lagos',3,3,3,3,200,'Elegant serviced 3-bedroom apartment with 24/7 power and water in the heart of Ikoyi.',
  'published','agent_verified',NOW(),3,0,1240,54,NOW()),
(7,NULL,4,'2 Plots of Land in Independence Layout, Enugu','2-plots-land-independence-layout-enugu','sale',28000000,1,
  2,4,7,'Independence Layout, Enugu',NULL,NULL,NULL,NULL,1000,'Dry, fenced land suitable for residential development, C of O available.',
  'published','documents_reviewed',NOW(),3,0,610,22,NOW());

INSERT INTO property_features (property_id, feature_id) VALUES
(1,4),(1,5),(1,6),(1,7),(1,9),(2,1),(2,2),(2,9),(2,10),(3,4);

INSERT INTO subscription_plans (name, audience, price, billing_cycle, listing_limit, features, is_active) VALUES
('Free','agent',0,'monthly',3,'["Basic dashboard","Basic enquiries"]',0),
('Professional','agent',15000,'monthly',20,'["Featured listings","Analytics","Lead management"]',0),
('Premium Agency','agency',75000,'monthly',NULL,'["Unlimited listings","Multiple staff","Advanced analytics","Priority verification","Promotional credits"]',1);

-- Agent points/tier plans (agents.docx pricing chart) — supersedes the legacy Free/Professional rows above
INSERT INTO subscription_plans (name, audience, price, billing_cycle, listing_limit, points, featured_quota, boost_quota, sort_order, is_active) VALUES
('Free Plan',  'agent',      0, 'monthly', 2,    10,    0,   0,   0, 1),
('Tier 1',     'agent',   4000, 'monthly', 10,   50,    0,   0,   1, 1),
('Tier 2',     'agent',  14000, 'monthly', 60,  600,   15,   7,   2, 1),
('Tier 3',     'agent',  18000, 'monthly', 120, 1200,  30,  15,   3, 1),
('Tier 4',     'agent',  22000, 'monthly', 180, 1800,  45,  22,   4, 1),
('Tier 5',     'agent',  26000, 'monthly', 240, 2400,  60,  30,   5, 1),
('Tier 6',     'agent',  30000, 'monthly', 300, 3000,  75,  37,   6, 1),
('Tier 7',     'agent',  34000, 'monthly', 360, 3600,  90,  45,   7, 1),
('Tier 8',     'agent',  38000, 'monthly', 420, 4200, 105,  52,   8, 1),
('Tier 9',     'agent',  42000, 'monthly', 480, 4800, 120,  60,   9, 1),
('Tier 10',    'agent',  46000, 'monthly', 540, 5400, 135,  67,  10, 1),
('Tier 11',    'agent',  50000, 'monthly', 600, 6000, 150,  75,  11, 1),
('Super Pack', 'agent', 100000, 'monthly', 1200, 12000, 420, 210, 12, 1),
('Power Pack', 'agent', 180000, 'monthly', 1500, 15000, 675, 510, 13, 1);

INSERT INTO settings (setting_key, setting_value) VALUES
('site_name','EstateXchange'),
('site_currency','NGN'),
('platform_commission_pct','5.0'),
('contact_email','support@estatexchange.test'),
('contact_phone','+2349000000000');
