<?php

declare(strict_types=1);

$baseDomain = env('TENANCY_BASE_DOMAIN');
$defaultHosts = array_values(array_filter(array_map(
    'trim',
    explode(',', (string) env('TENANCY_DEFAULT_HOSTS', ''))
)));

return [
    'membership' => [
        'role_authority' => Thallo\Core\Content\Authorization\ThalloMembershipRoleAuthority::class,
    ],
    'role_matrix' => [
        'owner' => [
            'content.view', 'content.create', 'content.edit', 'content.publish',
            'content.delete', 'content.manage', 'content.routes', 'navigation.manage',
            'seo.manage', 'templates.manage', 'styles.manage', 'analytics.read', 'workflow.review',
            'workflow.bypass',
            'tenant.members.manage', 'tenant.domains.manage', 'tenant.roles.manage',
            'collections.manage', 'collections.schema.manage', 'collections.data.manage',
            'commerce.view', 'commerce.manage', 'commerce.costs.view', 'commerce.costs.edit',
            'billing.manage',
            'webhooks.view', 'webhooks.manage',
        ],
        'admin' => [
            'content.view', 'content.create', 'content.edit', 'content.publish',
            'content.delete', 'content.manage', 'content.routes', 'navigation.manage',
            'seo.manage', 'templates.manage', 'styles.manage', 'analytics.read', 'workflow.review',
            'workflow.bypass',
            'collections.manage', 'collections.schema.manage', 'collections.data.manage',
            'commerce.view', 'commerce.manage', 'commerce.costs.view', 'commerce.costs.edit',
            'webhooks.view', 'webhooks.manage',
        ],
        'member' => ['content.view', 'content.create', 'content.edit'],
        'viewer' => ['content.view'],
    ],
    // Tenant selection is distinct from lifecycle/management authority.
    'bypass_permissions' => ['tenancy.access_any'],
    'public_origin' => [
        'scheme' => env('TENANCY_PUBLIC_SCHEME', 'https'),
        'base_domain' => $baseDomain,
        'default_hosts' => $defaultHosts,
        'reserved_labels' => ['www', 'api', 'admin'],
    ],
];
