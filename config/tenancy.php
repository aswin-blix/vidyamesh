<?php

return [

    /*
    | Schools are served at {slug}.{base_domain}. The Super Admin console is at
    | {admin_subdomain}.{base_domain}.
    */
    'base_domain' => env('TENANCY_BASE_DOMAIN', 'vidyamesh.localhost'),

    'admin_subdomain' => 'admin',

    /*
    | Slugs no organization or school may take, because they are (or may become)
    | addresses of the platform itself.
    */
    'reserved_slugs' => [
        'admin', 'api', 'www', 'app', 'mail', 'smtp', 'status', 'docs', 'help', 'support',
        'domains', 'cdn', 'assets', 'static', 'files', 'pay', 'verify', 'login', 'auth',
        'staging', 'demo', 'test', 'vidyamesh', 'blog', 'ws', 'reverb',
    ],

    // How long a host lookup is remembered. Status changes clear it at once.
    'domain_cache_seconds' => 300,

    // PostgreSQL role names, used when granting and revoking rights in migrations.
    'roles' => [
        'app' => env('DB_USERNAME', 'vidyamesh_app'),
        'platform' => env('DB_PLATFORM_USERNAME', 'vidyamesh_platform'),
    ],

];
