-- EstateXchange Real Estate Platform — Database Schema
-- Engine: MySQL 8.0+ / MariaDB 10.5+  |  Charset: utf8mb4

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- =====================================================================
-- 1. IDENTITY & ACCESS
-- =====================================================================

CREATE TABLE users (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    role ENUM('super_admin','admin','operations_manager','verification_officer',
              'finance_officer','support_staff','agency_owner','agency_manager',
              'agent','developer','influencer','buyer') NOT NULL DEFAULT 'buyer',
    full_name VARCHAR(150) NOT NULL,
    email VARCHAR(190) NOT NULL,
    phone VARCHAR(20) DEFAULT NULL,
    whatsapp VARCHAR(20) DEFAULT NULL,
    password_hash VARCHAR(255) NOT NULL,
    profile_photo VARCHAR(255) DEFAULT NULL,
    status ENUM('active','suspended','deactivated','pending') NOT NULL DEFAULT 'active',
    email_verified TINYINT(1) NOT NULL DEFAULT 0,
    email_verify_token VARCHAR(64) DEFAULT NULL,
    remember_token VARCHAR(64) DEFAULT NULL,
    last_login_at DATETIME DEFAULT NULL,
    is_demo TINYINT(1) NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    deleted_at DATETIME DEFAULT NULL,
    UNIQUE KEY uq_users_email (email),
    KEY idx_users_role (role),
    KEY idx_users_status (status)
) ENGINE=InnoDB;

CREATE TABLE password_resets (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL,
    token VARCHAR(64) NOT NULL,
    expires_at DATETIME NOT NULL,
    used_at DATETIME DEFAULT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_pr_user (user_id),
    UNIQUE KEY uq_pr_token (token),
    CONSTRAINT fk_pr_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE login_attempts (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    attempt_key VARCHAR(190) NOT NULL,
    ip_address VARCHAR(45) DEFAULT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_la_key_time (attempt_key, created_at)
) ENGINE=InnoDB;

-- =====================================================================
-- 2. LOCATIONS
-- =====================================================================

CREATE TABLE states (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    slug VARCHAR(100) NOT NULL,
    UNIQUE KEY uq_states_slug (slug)
) ENGINE=InnoDB;

CREATE TABLE lgas (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    state_id INT UNSIGNED NOT NULL,
    name VARCHAR(100) NOT NULL,
    slug VARCHAR(100) NOT NULL,
    KEY idx_lgas_state (state_id),
    CONSTRAINT fk_lgas_state FOREIGN KEY (state_id) REFERENCES states(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE areas (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    lga_id INT UNSIGNED NOT NULL,
    name VARCHAR(120) NOT NULL,
    slug VARCHAR(120) NOT NULL,
    latitude DECIMAL(10,7) DEFAULT NULL,
    longitude DECIMAL(10,7) DEFAULT NULL,
    KEY idx_areas_lga (lga_id),
    CONSTRAINT fk_areas_lga FOREIGN KEY (lga_id) REFERENCES lgas(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- =====================================================================
-- 3. AGENCIES, AGENTS, DEVELOPERS, INFLUENCERS
-- =====================================================================

CREATE TABLE agencies (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    owner_user_id INT UNSIGNED NOT NULL,
    name VARCHAR(150) NOT NULL,
    slug VARCHAR(170) NOT NULL,
    logo VARCHAR(255) DEFAULT NULL,
    office_address VARCHAR(255) DEFAULT NULL,
    cac_number VARCHAR(50) DEFAULT NULL,
    description TEXT,
    status ENUM('active','suspended') NOT NULL DEFAULT 'active',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_agencies_slug (slug),
    CONSTRAINT fk_agencies_owner FOREIGN KEY (owner_user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE agency_members (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    agency_id INT UNSIGNED NOT NULL,
    user_id INT UNSIGNED NOT NULL,
    member_role ENUM('manager','agent') NOT NULL DEFAULT 'agent',
    joined_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_agency_user (agency_id, user_id),
    CONSTRAINT fk_am_agency FOREIGN KEY (agency_id) REFERENCES agencies(id) ON DELETE CASCADE,
    CONSTRAINT fk_am_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE agent_profiles (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL,
    agency_id INT UNSIGNED DEFAULT NULL,
    company_name VARCHAR(150) DEFAULT NULL,
    office_address VARCHAR(255) DEFAULT NULL,
    years_experience SMALLINT UNSIGNED DEFAULT 0,
    areas_covered VARCHAR(255) DEFAULT NULL,
    specializations VARCHAR(255) DEFAULT NULL,
    bio TEXT,
    social_links JSON DEFAULT NULL,
    cac_number VARCHAR(50) DEFAULT NULL,
    id_document VARCHAR(255) DEFAULT NULL,
    bank_account_name VARCHAR(150) DEFAULT NULL,
    bank_account_number VARCHAR(20) DEFAULT NULL,
    bank_name VARCHAR(100) DEFAULT NULL,
    verification_level ENUM('registered','verified','trusted') NOT NULL DEFAULT 'registered',
    verified_at DATETIME DEFAULT NULL,
    avg_response_minutes INT UNSIGNED DEFAULT NULL,
    rating_avg DECIMAL(3,2) NOT NULL DEFAULT 0.00,
    rating_count INT UNSIGNED NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_agent_user (user_id),
    KEY idx_agent_agency (agency_id),
    KEY idx_agent_level (verification_level),
    CONSTRAINT fk_agent_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_agent_agency FOREIGN KEY (agency_id) REFERENCES agencies(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE developer_profiles (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL,
    company_name VARCHAR(150) NOT NULL,
    slug VARCHAR(170) NOT NULL,
    logo VARCHAR(255) DEFAULT NULL,
    description TEXT,
    cac_number VARCHAR(50) DEFAULT NULL,
    verification_level ENUM('registered','verified','trusted') NOT NULL DEFAULT 'registered',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_dev_user (user_id),
    UNIQUE KEY uq_dev_slug (slug),
    CONSTRAINT fk_dev_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE influencer_profiles (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL,
    username VARCHAR(60) NOT NULL,
    niche VARCHAR(100) DEFAULT NULL,
    audience_location VARCHAR(150) DEFAULT NULL,
    follower_count INT UNSIGNED DEFAULT 0,
    social_links JSON DEFAULT NULL,
    verification_level ENUM('registered','verified','trusted') NOT NULL DEFAULT 'registered',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_inf_user (user_id),
    UNIQUE KEY uq_inf_username (username),
    CONSTRAINT fk_inf_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- =====================================================================
-- 4. PROPERTIES
-- =====================================================================

CREATE TABLE property_types (
    id TINYINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(50) NOT NULL,
    slug VARCHAR(50) NOT NULL,
    UNIQUE KEY uq_ptype_slug (slug)
) ENGINE=InnoDB;

CREATE TABLE estates (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    developer_id INT UNSIGNED DEFAULT NULL,
    name VARCHAR(150) NOT NULL,
    slug VARCHAR(180) NOT NULL,
    state_id INT UNSIGNED DEFAULT NULL,
    lga_id INT UNSIGNED DEFAULT NULL,
    area_id INT UNSIGNED DEFAULT NULL,
    description TEXT,
    amenities JSON DEFAULT NULL,
    cover_image VARCHAR(255) DEFAULT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_estates_slug (slug),
    CONSTRAINT fk_estates_developer FOREIGN KEY (developer_id) REFERENCES developer_profiles(id) ON DELETE SET NULL,
    CONSTRAINT fk_estates_state FOREIGN KEY (state_id) REFERENCES states(id) ON DELETE SET NULL,
    CONSTRAINT fk_estates_lga FOREIGN KEY (lga_id) REFERENCES lgas(id) ON DELETE SET NULL,
    CONSTRAINT fk_estates_area FOREIGN KEY (area_id) REFERENCES areas(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE properties (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    owner_user_id INT UNSIGNED NOT NULL,
    agency_id INT UNSIGNED DEFAULT NULL,
    estate_id INT UNSIGNED DEFAULT NULL,
    property_type_id TINYINT UNSIGNED NOT NULL,
    title VARCHAR(200) NOT NULL,
    slug VARCHAR(230) NOT NULL,
    listing_purpose ENUM('sale','rent','lease','shortlet') NOT NULL,
    price DECIMAL(15,2) NOT NULL,
    price_negotiable TINYINT(1) NOT NULL DEFAULT 0,
    price_period ENUM('one_time','per_year','per_month','per_night') NOT NULL DEFAULT 'one_time',
    state_id INT UNSIGNED NOT NULL,
    lga_id INT UNSIGNED NOT NULL,
    area_id INT UNSIGNED DEFAULT NULL,
    address_line VARCHAR(255) DEFAULT NULL,
    latitude DECIMAL(10,7) DEFAULT NULL,
    longitude DECIMAL(10,7) DEFAULT NULL,
    bedrooms TINYINT UNSIGNED DEFAULT NULL,
    bathrooms TINYINT UNSIGNED DEFAULT NULL,
    toilets TINYINT UNSIGNED DEFAULT NULL,
    parking_spaces TINYINT UNSIGNED DEFAULT NULL,
    property_size_sqm DECIMAL(10,2) DEFAULT NULL,
    land_size_sqm DECIMAL(10,2) DEFAULT NULL,
    description TEXT,
    youtube_url VARCHAR(255) DEFAULT NULL,
    virtual_tour_url VARCHAR(255) DEFAULT NULL,
    status ENUM('draft','pending_review','verified','published','reserved','sold','rented','archived','rejected')
        NOT NULL DEFAULT 'draft',
    rejection_reason VARCHAR(255) DEFAULT NULL,
    verification_level ENUM('none','agent_verified','property_visited','documents_reviewed','fully_verified')
        NOT NULL DEFAULT 'none',
    verified_at DATETIME DEFAULT NULL,
    verified_by INT UNSIGNED DEFAULT NULL,
    is_featured TINYINT(1) NOT NULL DEFAULT 0,
    featured_until DATETIME DEFAULT NULL,
    is_boosted TINYINT(1) NOT NULL DEFAULT 0,
    boosted_until DATETIME DEFAULT NULL,
    views_count INT UNSIGNED NOT NULL DEFAULT 0,
    whatsapp_clicks INT UNSIGNED NOT NULL DEFAULT 0,
    call_clicks INT UNSIGNED NOT NULL DEFAULT 0,
    favorites_count INT UNSIGNED NOT NULL DEFAULT 0,
    seo_title VARCHAR(200) DEFAULT NULL,
    seo_description VARCHAR(300) DEFAULT NULL,
    published_at DATETIME DEFAULT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    deleted_at DATETIME DEFAULT NULL,
    UNIQUE KEY uq_properties_slug (slug),
    KEY idx_prop_status (status),
    KEY idx_prop_purpose (listing_purpose),
    KEY idx_prop_location (state_id, lga_id, area_id),
    KEY idx_prop_price (price),
    KEY idx_prop_owner (owner_user_id),
    KEY idx_prop_featured (is_featured, featured_until),
    FULLTEXT KEY ft_prop_search (title, description, address_line),
    CONSTRAINT fk_prop_owner FOREIGN KEY (owner_user_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_prop_agency FOREIGN KEY (agency_id) REFERENCES agencies(id) ON DELETE SET NULL,
    CONSTRAINT fk_prop_estate FOREIGN KEY (estate_id) REFERENCES estates(id) ON DELETE SET NULL,
    CONSTRAINT fk_prop_type FOREIGN KEY (property_type_id) REFERENCES property_types(id),
    CONSTRAINT fk_prop_state FOREIGN KEY (state_id) REFERENCES states(id),
    CONSTRAINT fk_prop_lga FOREIGN KEY (lga_id) REFERENCES lgas(id),
    CONSTRAINT fk_prop_area FOREIGN KEY (area_id) REFERENCES areas(id) ON DELETE SET NULL,
    CONSTRAINT fk_prop_verifier FOREIGN KEY (verified_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE property_media (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    property_id INT UNSIGNED NOT NULL,
    media_type ENUM('image','video','floor_plan','tour_360') NOT NULL DEFAULT 'image',
    file_path VARCHAR(255) NOT NULL,
    thumbnail_path VARCHAR(255) DEFAULT NULL,
    is_primary TINYINT(1) NOT NULL DEFAULT 0,
    sort_order SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    checksum CHAR(64) DEFAULT NULL COMMENT 'sha256 for duplicate detection',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_media_property (property_id),
    KEY idx_media_checksum (checksum),
    CONSTRAINT fk_media_property FOREIGN KEY (property_id) REFERENCES properties(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE property_documents (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    property_id INT UNSIGNED NOT NULL,
    document_type ENUM('survey_plan','deed','allocation','building_approval','other') NOT NULL,
    file_path VARCHAR(255) NOT NULL,
    is_private TINYINT(1) NOT NULL DEFAULT 1,
    reviewed_by INT UNSIGNED DEFAULT NULL,
    reviewed_at DATETIME DEFAULT NULL,
    review_status ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_docs_property (property_id),
    CONSTRAINT fk_docs_property FOREIGN KEY (property_id) REFERENCES properties(id) ON DELETE CASCADE,
    CONSTRAINT fk_docs_reviewer FOREIGN KEY (reviewed_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE features (
    id SMALLINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(60) NOT NULL,
    slug VARCHAR(60) NOT NULL,
    icon VARCHAR(60) DEFAULT NULL,
    category ENUM('amenity','utility','security','general') NOT NULL DEFAULT 'general',
    UNIQUE KEY uq_features_slug (slug)
) ENGINE=InnoDB;

CREATE TABLE property_features (
    property_id INT UNSIGNED NOT NULL,
    feature_id SMALLINT UNSIGNED NOT NULL,
    PRIMARY KEY (property_id, feature_id),
    CONSTRAINT fk_pf_property FOREIGN KEY (property_id) REFERENCES properties(id) ON DELETE CASCADE,
    CONSTRAINT fk_pf_feature FOREIGN KEY (feature_id) REFERENCES features(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE nearby_places (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    property_id INT UNSIGNED NOT NULL,
    category ENUM('school','hospital','church','mosque','shopping_centre','bank','restaurant','petrol_station','transport_hub','major_road') NOT NULL,
    name VARCHAR(150) NOT NULL,
    distance_km DECIMAL(5,2) DEFAULT NULL,
    KEY idx_nearby_property (property_id),
    CONSTRAINT fk_nearby_property FOREIGN KEY (property_id) REFERENCES properties(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- =====================================================================
-- 5. ENGAGEMENT: FAVORITES, SAVED SEARCHES, RECENTLY VIEWED
-- =====================================================================

CREATE TABLE favorites (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL,
    property_id INT UNSIGNED NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_fav_user_property (user_id, property_id),
    CONSTRAINT fk_fav_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_fav_property FOREIGN KEY (property_id) REFERENCES properties(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE saved_searches (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL,
    label VARCHAR(150) DEFAULT NULL,
    filters JSON NOT NULL,
    last_notified_at DATETIME DEFAULT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_ss_user (user_id),
    CONSTRAINT fk_ss_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE recently_viewed (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL,
    property_id INT UNSIGNED NOT NULL,
    viewed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_rv_user (user_id, viewed_at),
    CONSTRAINT fk_rv_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_rv_property FOREIGN KEY (property_id) REFERENCES properties(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- =====================================================================
-- 6. LEADS, MESSAGING, INSPECTIONS
-- =====================================================================

CREATE TABLE leads (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    property_id INT UNSIGNED NOT NULL,
    agent_user_id INT UNSIGNED NOT NULL,
    buyer_user_id INT UNSIGNED DEFAULT NULL,
    guest_name VARCHAR(150) DEFAULT NULL,
    guest_phone VARCHAR(20) DEFAULT NULL,
    guest_email VARCHAR(190) DEFAULT NULL,
    message TEXT,
    source ENUM('direct','influencer','search','whatsapp','call') NOT NULL DEFAULT 'direct',
    influencer_link_id INT UNSIGNED DEFAULT NULL,
    status ENUM('new','contacted','inspection_scheduled','negotiating','closed','lost') NOT NULL DEFAULT 'new',
    assigned_to INT UNSIGNED DEFAULT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_leads_property (property_id),
    KEY idx_leads_agent (agent_user_id),
    KEY idx_leads_status (status),
    CONSTRAINT fk_leads_property FOREIGN KEY (property_id) REFERENCES properties(id) ON DELETE CASCADE,
    CONSTRAINT fk_leads_agent FOREIGN KEY (agent_user_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_leads_buyer FOREIGN KEY (buyer_user_id) REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT fk_leads_assigned FOREIGN KEY (assigned_to) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE conversations (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    property_id INT UNSIGNED DEFAULT NULL,
    buyer_user_id INT UNSIGNED NOT NULL,
    agent_user_id INT UNSIGNED NOT NULL,
    last_message_at DATETIME DEFAULT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_conv (property_id, buyer_user_id, agent_user_id),
    CONSTRAINT fk_conv_property FOREIGN KEY (property_id) REFERENCES properties(id) ON DELETE SET NULL,
    CONSTRAINT fk_conv_buyer FOREIGN KEY (buyer_user_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_conv_agent FOREIGN KEY (agent_user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE messages (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    conversation_id INT UNSIGNED NOT NULL,
    sender_user_id INT UNSIGNED NOT NULL,
    body TEXT,
    attachment_path VARCHAR(255) DEFAULT NULL,
    is_read TINYINT(1) NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_msg_conversation (conversation_id, created_at),
    CONSTRAINT fk_msg_conversation FOREIGN KEY (conversation_id) REFERENCES conversations(id) ON DELETE CASCADE,
    CONSTRAINT fk_msg_sender FOREIGN KEY (sender_user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE inspections (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    property_id INT UNSIGNED NOT NULL,
    lead_id INT UNSIGNED DEFAULT NULL,
    buyer_user_id INT UNSIGNED DEFAULT NULL,
    guest_name VARCHAR(150) DEFAULT NULL,
    guest_phone VARCHAR(20) DEFAULT NULL,
    agent_user_id INT UNSIGNED NOT NULL,
    scheduled_date DATE NOT NULL,
    scheduled_time TIME NOT NULL,
    attendee_count TINYINT UNSIGNED NOT NULL DEFAULT 1,
    status ENUM('requested','accepted','rejected','rescheduled','completed','cancelled') NOT NULL DEFAULT 'requested',
    agent_notes VARCHAR(255) DEFAULT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_insp_property (property_id),
    KEY idx_insp_agent_date (agent_user_id, scheduled_date),
    CONSTRAINT fk_insp_property FOREIGN KEY (property_id) REFERENCES properties(id) ON DELETE CASCADE,
    CONSTRAINT fk_insp_lead FOREIGN KEY (lead_id) REFERENCES leads(id) ON DELETE SET NULL,
    CONSTRAINT fk_insp_buyer FOREIGN KEY (buyer_user_id) REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT fk_insp_agent FOREIGN KEY (agent_user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- =====================================================================
-- 7. VERIFICATION & TRUST
-- =====================================================================

CREATE TABLE property_reports (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    property_id INT UNSIGNED NOT NULL,
    reported_by INT UNSIGNED DEFAULT NULL,
    reason ENUM('fake_property','wrong_location','wrong_price','already_sold','agent_fraud',
                'duplicate_listing','misleading_images','suspicious_documents','other') NOT NULL,
    details TEXT,
    status ENUM('open','reviewing','resolved','dismissed') NOT NULL DEFAULT 'open',
    resolved_by INT UNSIGNED DEFAULT NULL,
    resolved_at DATETIME DEFAULT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_reports_property (property_id),
    KEY idx_reports_status (status),
    CONSTRAINT fk_reports_property FOREIGN KEY (property_id) REFERENCES properties(id) ON DELETE CASCADE,
    CONSTRAINT fk_reports_user FOREIGN KEY (reported_by) REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT fk_reports_resolver FOREIGN KEY (resolved_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE reviews (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    agent_user_id INT UNSIGNED NOT NULL,
    reviewer_user_id INT UNSIGNED NOT NULL,
    property_id INT UNSIGNED DEFAULT NULL,
    inspection_id INT UNSIGNED DEFAULT NULL,
    rating_communication TINYINT UNSIGNED NOT NULL,
    rating_professionalism TINYINT UNSIGNED NOT NULL,
    rating_accuracy TINYINT UNSIGNED NOT NULL,
    rating_response_time TINYINT UNSIGNED NOT NULL,
    comment TEXT,
    status ENUM('visible','hidden') NOT NULL DEFAULT 'visible',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_review_once (agent_user_id, reviewer_user_id, property_id),
    CONSTRAINT fk_review_agent FOREIGN KEY (agent_user_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_review_reviewer FOREIGN KEY (reviewer_user_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_review_property FOREIGN KEY (property_id) REFERENCES properties(id) ON DELETE SET NULL,
    CONSTRAINT fk_review_inspection FOREIGN KEY (inspection_id) REFERENCES inspections(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- =====================================================================
-- 8. INFLUENCER AFFILIATE SYSTEM
-- =====================================================================

CREATE TABLE influencer_links (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    influencer_id INT UNSIGNED NOT NULL,
    property_id INT UNSIGNED DEFAULT NULL,
    ref_code VARCHAR(40) NOT NULL,
    target_url VARCHAR(255) NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_ref_code (ref_code),
    KEY idx_il_influencer (influencer_id),
    CONSTRAINT fk_il_influencer FOREIGN KEY (influencer_id) REFERENCES influencer_profiles(id) ON DELETE CASCADE,
    CONSTRAINT fk_il_property FOREIGN KEY (property_id) REFERENCES properties(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE influencer_link_events (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    influencer_link_id INT UNSIGNED NOT NULL,
    event_type ENUM('click','property_view','enquiry','inspection','transaction') NOT NULL,
    lead_id INT UNSIGNED DEFAULT NULL,
    ip_address VARCHAR(45) DEFAULT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_ile_link (influencer_link_id, event_type),
    CONSTRAINT fk_ile_link FOREIGN KEY (influencer_link_id) REFERENCES influencer_links(id) ON DELETE CASCADE,
    CONSTRAINT fk_ile_lead FOREIGN KEY (lead_id) REFERENCES leads(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE campaigns (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    property_id INT UNSIGNED NOT NULL,
    created_by INT UNSIGNED NOT NULL,
    title VARCHAR(150) NOT NULL,
    payout_per_lead DECIMAL(12,2) DEFAULT NULL,
    payout_per_transaction DECIMAL(12,2) DEFAULT NULL,
    payout_pct_of_commission DECIMAL(5,2) DEFAULT NULL,
    status ENUM('active','paused','ended') NOT NULL DEFAULT 'active',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_campaign_property FOREIGN KEY (property_id) REFERENCES properties(id) ON DELETE CASCADE,
    CONSTRAINT fk_campaign_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- =====================================================================
-- 9. TRANSACTIONS, COMMISSIONS, PAYMENTS
-- =====================================================================

CREATE TABLE transactions (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    property_id INT UNSIGNED NOT NULL,
    buyer_user_id INT UNSIGNED DEFAULT NULL,
    agent_user_id INT UNSIGNED NOT NULL,
    influencer_id INT UNSIGNED DEFAULT NULL,
    transaction_type ENUM('sale','rental','lease') NOT NULL,
    value DECIMAL(15,2) NOT NULL,
    status ENUM('pending','completed','cancelled','disputed') NOT NULL DEFAULT 'pending',
    completed_at DATETIME DEFAULT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_txn_property (property_id),
    KEY idx_txn_agent (agent_user_id),
    CONSTRAINT fk_txn_property FOREIGN KEY (property_id) REFERENCES properties(id) ON DELETE CASCADE,
    CONSTRAINT fk_txn_buyer FOREIGN KEY (buyer_user_id) REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT fk_txn_agent FOREIGN KEY (agent_user_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_txn_influencer FOREIGN KEY (influencer_id) REFERENCES influencer_profiles(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE commissions (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    transaction_id INT UNSIGNED NOT NULL,
    beneficiary_user_id INT UNSIGNED NOT NULL,
    beneficiary_type ENUM('platform','agent','agency','influencer') NOT NULL,
    amount DECIMAL(15,2) NOT NULL,
    percentage DECIMAL(5,2) DEFAULT NULL,
    status ENUM('pending','approved','paid','reversed') NOT NULL DEFAULT 'pending',
    approved_by INT UNSIGNED DEFAULT NULL,
    approved_at DATETIME DEFAULT NULL,
    paid_at DATETIME DEFAULT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_comm_transaction (transaction_id),
    KEY idx_comm_beneficiary (beneficiary_user_id, status),
    CONSTRAINT fk_comm_transaction FOREIGN KEY (transaction_id) REFERENCES transactions(id) ON DELETE CASCADE,
    CONSTRAINT fk_comm_beneficiary FOREIGN KEY (beneficiary_user_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_comm_approver FOREIGN KEY (approved_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE payments (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL,
    reference VARCHAR(64) NOT NULL,
    purpose ENUM('subscription','listing_fee','featured_promotion','verification_fee',
                 'campaign_funding','other') NOT NULL,
    related_type VARCHAR(50) DEFAULT NULL COMMENT 'e.g. subscription, promotion, property',
    related_id INT UNSIGNED DEFAULT NULL,
    amount DECIMAL(15,2) NOT NULL,
    currency VARCHAR(3) NOT NULL DEFAULT 'NGN',
    gateway ENUM('paystack','flutterwave','manual','wallet') NOT NULL,
    gateway_reference VARCHAR(100) DEFAULT NULL,
    status ENUM('pending','successful','failed','refunded') NOT NULL DEFAULT 'pending',
    metadata JSON DEFAULT NULL,
    verified_at DATETIME DEFAULT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_payments_reference (reference),
    KEY idx_payments_user (user_id),
    KEY idx_payments_status (status),
    CONSTRAINT fk_payments_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE withdrawals (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL,
    amount DECIMAL(15,2) NOT NULL,
    bank_name VARCHAR(100) DEFAULT NULL,
    account_number VARCHAR(20) DEFAULT NULL,
    account_name VARCHAR(150) DEFAULT NULL,
    status ENUM('requested','approved','paid','rejected') NOT NULL DEFAULT 'requested',
    processed_by INT UNSIGNED DEFAULT NULL,
    processed_at DATETIME DEFAULT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_wd_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_wd_processor FOREIGN KEY (processed_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- =====================================================================
-- 10. SUBSCRIPTIONS & PROMOTIONS
-- =====================================================================

CREATE TABLE subscription_plans (
    id TINYINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(60) NOT NULL,
    audience ENUM('agent','agency') NOT NULL DEFAULT 'agent',
    price DECIMAL(12,2) NOT NULL DEFAULT 0,
    points INT UNSIGNED NOT NULL DEFAULT 0,
    billing_cycle ENUM('monthly','yearly') NOT NULL DEFAULT 'monthly',
    listing_limit INT DEFAULT NULL COMMENT 'NULL = unlimited',
    featured_quota INT DEFAULT NULL,
    boost_quota INT DEFAULT NULL,
    sort_order TINYINT UNSIGNED NOT NULL DEFAULT 0,
    features JSON DEFAULT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB;

CREATE TABLE subscriptions (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL,
    plan_id TINYINT UNSIGNED NOT NULL,
    starts_at DATETIME NOT NULL,
    ends_at DATETIME NOT NULL,
    status ENUM('active','expired','cancelled') NOT NULL DEFAULT 'active',
    payment_id INT UNSIGNED DEFAULT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_sub_user (user_id, status),
    CONSTRAINT fk_sub_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_sub_plan FOREIGN KEY (plan_id) REFERENCES subscription_plans(id),
    CONSTRAINT fk_sub_payment FOREIGN KEY (payment_id) REFERENCES payments(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE promotions (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    property_id INT UNSIGNED NOT NULL,
    promotion_type ENUM('featured','homepage_featured','top_of_search','social_promotion','influencer_campaign') NOT NULL,
    starts_at DATETIME NOT NULL,
    ends_at DATETIME NOT NULL,
    price_paid DECIMAL(12,2) DEFAULT NULL,
    payment_id INT UNSIGNED DEFAULT NULL,
    status ENUM('active','expired','cancelled') NOT NULL DEFAULT 'active',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_promo_property (property_id),
    KEY idx_promo_active (status, ends_at),
    CONSTRAINT fk_promo_property FOREIGN KEY (property_id) REFERENCES properties(id) ON DELETE CASCADE,
    CONSTRAINT fk_promo_payment FOREIGN KEY (payment_id) REFERENCES payments(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE point_wallets (
    user_id INT UNSIGNED PRIMARY KEY,
    balance INT UNSIGNED NOT NULL DEFAULT 0,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_wallet_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE point_transactions (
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

-- =====================================================================
-- 11. NOTIFICATIONS
-- =====================================================================

CREATE TABLE notifications (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL,
    type VARCHAR(60) NOT NULL,
    title VARCHAR(150) NOT NULL,
    body VARCHAR(255) DEFAULT NULL,
    link VARCHAR(255) DEFAULT NULL,
    is_read TINYINT(1) NOT NULL DEFAULT 0,
    channel_inapp TINYINT(1) NOT NULL DEFAULT 1,
    channel_email TINYINT(1) NOT NULL DEFAULT 0,
    channel_sms TINYINT(1) NOT NULL DEFAULT 0,
    channel_whatsapp TINYINT(1) NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_notif_user (user_id, is_read),
    CONSTRAINT fk_notif_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- =====================================================================
-- 12. CONTENT HUB (BLOG/SEO)
-- =====================================================================

CREATE TABLE blog_categories (
    id SMALLINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(80) NOT NULL,
    slug VARCHAR(90) NOT NULL,
    UNIQUE KEY uq_blogcat_slug (slug)
) ENGINE=InnoDB;

CREATE TABLE blog_posts (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    author_id INT UNSIGNED NOT NULL,
    category_id SMALLINT UNSIGNED DEFAULT NULL,
    title VARCHAR(200) NOT NULL,
    slug VARCHAR(220) NOT NULL,
    excerpt VARCHAR(300) DEFAULT NULL,
    body LONGTEXT NOT NULL,
    cover_image VARCHAR(255) DEFAULT NULL,
    seo_title VARCHAR(200) DEFAULT NULL,
    seo_description VARCHAR(300) DEFAULT NULL,
    status ENUM('draft','published') NOT NULL DEFAULT 'draft',
    published_at DATETIME DEFAULT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_blog_slug (slug),
    CONSTRAINT fk_blog_author FOREIGN KEY (author_id) REFERENCES users(id),
    CONSTRAINT fk_blog_category FOREIGN KEY (category_id) REFERENCES blog_categories(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE contact_messages (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED DEFAULT NULL,
    name VARCHAR(150) NOT NULL,
    email VARCHAR(190) NOT NULL,
    phone VARCHAR(20) DEFAULT NULL,
    message TEXT NOT NULL,
    status ENUM('new','read','replied') NOT NULL DEFAULT 'new',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_contact_messages_status (status),
    CONSTRAINT fk_contact_messages_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- =====================================================================
-- 13. SYSTEM: SETTINGS, AUDIT LOGS, PERMISSIONS OVERRIDES
-- =====================================================================

CREATE TABLE settings (
    setting_key VARCHAR(100) NOT NULL PRIMARY KEY,
    setting_value TEXT,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE audit_logs (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED DEFAULT NULL,
    action VARCHAR(100) NOT NULL,
    module VARCHAR(60) NOT NULL,
    record_type VARCHAR(60) DEFAULT NULL,
    record_id INT UNSIGNED DEFAULT NULL,
    ip_address VARCHAR(45) DEFAULT NULL,
    old_value JSON DEFAULT NULL,
    new_value JSON DEFAULT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_audit_user (user_id),
    KEY idx_audit_module (module, record_type, record_id),
    CONSTRAINT fk_audit_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

SET FOREIGN_KEY_CHECKS = 1;
