<?php

/*
| Calls that could get around tenant isolation are allowed only in a short,
| named list of files. Adding a file to a list needs an entry in docs/DECISIONS.md.
*/

/**
 * @param  list<string>  $allowed  path prefixes, relative to the project root
 * @return list<string> "file:line" of each use outside the allowed paths
 */
function usesOutside(string $directory, string $pattern, array $allowed): array
{
    $root = dirname(__DIR__, 2);
    $found = [];

    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator("{$root}/{$directory}", FilesystemIterator::SKIP_DOTS));

    foreach ($files as $file) {
        if ($file->getExtension() !== 'php') {
            continue;
        }

        $relative = substr($file->getPathname(), strlen($root) + 1);

        foreach ($allowed as $prefix) {
            if (str_starts_with($relative, $prefix)) {
                continue 2;
            }
        }

        foreach (file($file->getPathname()) ?: [] as $number => $line) {
            if (preg_match($pattern, $line) === 1) {
                $found[] = $relative.':'.($number + 1);
            }
        }
    }

    return $found;
}

it('never removes the tenant scope from a query', function () {
    expect(usesOutside('app', '/withoutGlobalScopes?\(/', []))->toBe([]);
});

// docs/DECISIONS.md, decisions 32 and 37.
const PLATFORM_CONNECTION_ALLOWED = [
    'app/Platform/Console/',
    'app/Platform/Identity/Store/',
    'app/Platform/Tenancy/DomainResolver.php',
    'app/Platform/Tenancy/Queue/SchoolFanOut.php',
];

it('uses the cross-tenant platform connection only in the console, the identity store, and two named classes', function () {
    $call = '/(->on|::on|connection|setConnection)\(\s*[\'"]platform[\'"]/';
    $property = '/\$connection\s*=\s*[\'"]platform[\'"]/';

    expect(usesOutside('app', $call, PLATFORM_CONNECTION_ALLOWED))->toBe([]);
    expect(usesOutside('app', $property, PLATFORM_CONNECTION_ALLOWED))->toBe([]);
});

it('never uses the owner connection in application code', function () {
    expect(usesOutside('app', '/(->on|::on|connection|setConnection)\(\s*[\'"]owner[\'"]/', []))->toBe([]);
});

it('writes raw SQL only in the tenancy database layer', function () {
    $pattern = '/DB::(table|select|selectOne|statement|unprepared|raw|insert|update|delete)\(|(where|select|orderBy|having|groupBy|from)Raw\(/';

    expect(usesOutside('app', $pattern, [
        'app/Platform/Tenancy/Database/',
    ]))->toBe([]);
});

it('keeps business modules away from the shared cache', function () {
    // Modules use TenantCache, which prefixes every key with the organization and school.
    if (! is_dir(dirname(__DIR__, 2).'/app/Modules')) {
        expect(true)->toBeTrue();

        return;
    }

    expect(usesOutside('app/Modules', '/Cache::|[^a-zA-Z_>]cache\(/', []))->toBe([]);
});

it('creates tables only through the tenancy schema helper', function () {
    // The framework's queue tables, the two tables that are their own tenant boundary,
    // memberships, which has its own policies (docs/architecture/03, section 5.4), and the role
    // tables, whose rows span the platform, organization and school scopes (decision 43).
    expect(usesOutside('database/migrations', '/Schema::create\(/', [
        'database/migrations/0001_01_01_000001_platform_create_jobs_tables.php',
        'database/migrations/2026_12_05_000000_tenancy_create_organizations_and_schools_tables.php',
        'database/migrations/2026_12_05_100000_identity_create_users_and_memberships_tables.php',
        'database/migrations/2026_12_05_200000_access_create_roles_and_permissions_tables.php',
    ]))->toBe([]);
});

it('makes every model that uses a tenancy trait declare the tenant contract', function () {
    $missing = [];

    foreach (usesOutside('app', '/^\s*use (BelongsToSchool|BelongsToOrganization|TenantOwned);/', ['app/Platform/Tenancy/Concerns/']) as $location) {
        $file = dirname(__DIR__, 2).'/'.explode(':', $location)[0];

        if (! preg_match('/implements[^{]*\bTenantOwnedModel\b/', (string) file_get_contents($file))) {
            $missing[] = $location;
        }
    }

    expect($missing)->toBe([]);
});

// docs/DECISIONS.md, decision 60: paths come from the tenant context, so nothing else may reach the bucket.
it('reaches stored files only through FileStorage', function () {
    $disk = '/Storage::disk\(|Storage::(put|get|delete|exists|readStream|temporaryUrl|temporaryUploadUrl)\(|FileStorage::DISK/';

    expect(usesOutside('app', $disk, ['app/Platform/Files/FileStorage.php']))->toBe([]);
});
