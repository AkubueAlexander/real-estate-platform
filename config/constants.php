<?php
declare(strict_types=1);

// Roles (hierarchy, highest number = most privilege among staff; buyer/agent/etc are separate tracks)
const ROLE_SUPER_ADMIN        = 'super_admin';
const ROLE_ADMIN              = 'admin';
const ROLE_OPS_MANAGER        = 'operations_manager';
const ROLE_VERIFICATION_OFFICER = 'verification_officer';
const ROLE_FINANCE_OFFICER    = 'finance_officer';
const ROLE_SUPPORT_STAFF      = 'support_staff';
const ROLE_AGENCY_OWNER       = 'agency_owner';
const ROLE_AGENCY_MANAGER     = 'agency_manager';
const ROLE_AGENT              = 'agent';
const ROLE_DEVELOPER          = 'developer';
const ROLE_INFLUENCER         = 'influencer';
const ROLE_BUYER              = 'buyer';

const STAFF_ROLES = [
    ROLE_SUPER_ADMIN, ROLE_ADMIN, ROLE_OPS_MANAGER,
    ROLE_VERIFICATION_OFFICER, ROLE_FINANCE_OFFICER, ROLE_SUPPORT_STAFF,
];

// Property lifecycle
const PROPERTY_STATUS_DRAFT     = 'draft';
const PROPERTY_STATUS_PENDING   = 'pending_review';
const PROPERTY_STATUS_VERIFIED  = 'verified';
const PROPERTY_STATUS_PUBLISHED = 'published';
const PROPERTY_STATUS_RESERVED  = 'reserved';
const PROPERTY_STATUS_SOLD      = 'sold';
const PROPERTY_STATUS_RENTED    = 'rented';
const PROPERTY_STATUS_ARCHIVED  = 'archived';
const PROPERTY_STATUS_REJECTED  = 'rejected';

// Agent verification levels
const AGENT_LEVEL_REGISTERED = 'registered';
const AGENT_LEVEL_VERIFIED   = 'verified';
const AGENT_LEVEL_TRUSTED    = 'trusted';

// Property verification levels
const VERIFY_LEVEL_NONE       = 'none';
const VERIFY_LEVEL_AGENT      = 'agent_verified';
const VERIFY_LEVEL_VISITED    = 'property_visited';
const VERIFY_LEVEL_DOCS       = 'documents_reviewed';
const VERIFY_LEVEL_FULL       = 'fully_verified';

// Lead pipeline
const LEAD_STATUS_NEW           = 'new';
const LEAD_STATUS_CONTACTED     = 'contacted';
const LEAD_STATUS_INSPECTION    = 'inspection_scheduled';
const LEAD_STATUS_NEGOTIATING   = 'negotiating';
const LEAD_STATUS_CLOSED        = 'closed';
const LEAD_STATUS_LOST          = 'lost';

// Inspection status
const INSPECTION_STATUS_REQUESTED  = 'requested';
const INSPECTION_STATUS_ACCEPTED   = 'accepted';
const INSPECTION_STATUS_REJECTED   = 'rejected';
const INSPECTION_STATUS_RESCHEDULED = 'rescheduled';
const INSPECTION_STATUS_COMPLETED  = 'completed';
const INSPECTION_STATUS_CANCELLED  = 'cancelled';

// Upload limits
const MAX_UPLOAD_IMAGE_BYTES = 5 * 1024 * 1024;
const MAX_UPLOAD_DOC_BYTES   = 10 * 1024 * 1024;
const MAX_UPLOAD_VIDEO_BYTES = 100 * 1024 * 1024;
const ALLOWED_IMAGE_MIME = ['image/jpeg', 'image/png', 'image/webp'];
const ALLOWED_DOC_MIME   = ['application/pdf', 'image/jpeg', 'image/png'];
const ALLOWED_VIDEO_MIME = ['video/mp4', 'video/quicktime'];

const DEFAULT_CURRENCY = 'NGN';
const DEFAULT_PLATFORM_COMMISSION_PCT = 5.0;
