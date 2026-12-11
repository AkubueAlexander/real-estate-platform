<?php
declare(strict_types=1);

// Permission map: role => list of permission keys.
// '*' grants everything. Checked via Auth::can().
return [
    ROLE_SUPER_ADMIN => ['*'],

    ROLE_ADMIN => [
        'users.manage', 'agents.manage', 'agencies.manage', 'influencers.manage',
        'developers.manage', 'properties.manage', 'properties.verify', 'properties.feature',
        'reports.view', 'reports.resolve', 'payments.view', 'commissions.manage',
        'subscriptions.manage', 'promotions.manage', 'content.manage', 'notifications.manage',
        'analytics.view', 'settings.manage', 'audit.view',
    ],

    ROLE_OPS_MANAGER => [
        'properties.manage', 'properties.feature', 'reports.view', 'reports.resolve',
        'analytics.view', 'content.manage', 'notifications.manage',
    ],

    ROLE_VERIFICATION_OFFICER => [
        'properties.verify', 'agents.verify', 'reports.view', 'documents.review',
    ],

    ROLE_FINANCE_OFFICER => [
        'payments.view', 'payments.manage', 'commissions.manage', 'subscriptions.manage',
        'withdrawals.manage', 'audit.view',
    ],

    ROLE_SUPPORT_STAFF => [
        'reports.view', 'messages.moderate', 'users.view',
    ],

    ROLE_AGENCY_OWNER => [
        'agency.manage', 'agency.agents.manage', 'agency.properties.manage',
        'agency.leads.manage', 'agency.finance.view', 'properties.create', 'properties.edit.own',
    ],

    ROLE_AGENCY_MANAGER => [
        'agency.agents.view', 'agency.properties.manage', 'agency.leads.manage',
        'properties.create', 'properties.edit.own',
    ],

    ROLE_AGENT => [
        'properties.create', 'properties.edit.own', 'properties.delete.own',
        'leads.manage.own', 'inspections.manage.own', 'messages.own', 'promotions.buy',
        'subscriptions.own',
    ],

    ROLE_DEVELOPER => [
        'projects.manage.own', 'units.manage.own', 'leads.manage.own', 'analytics.view.own',
    ],

    ROLE_INFLUENCER => [
        'campaigns.view.own', 'links.manage.own', 'earnings.view.own',
    ],

    ROLE_BUYER => [
        'properties.save', 'searches.save', 'enquiries.create', 'inspections.request',
        'messages.own', 'reviews.create',
    ],
];
