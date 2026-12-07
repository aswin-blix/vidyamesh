<?php

namespace Database\Seeders\Demo;

use App\Platform\Console\Actions\AddOrganizationHost;
use App\Platform\Console\Actions\AssignRoles;
use App\Platform\Console\Actions\ProvisionOrganization;
use App\Platform\Console\Actions\ProvisionSchool;
use App\Platform\Console\Actions\SyncAccessCatalog;
use App\Platform\Identity\Enums\MemberType;
use App\Platform\Identity\Store\UserDirectory;
use App\Platform\Tenancy\Enums\OrganizationType;
use App\Platform\Tenancy\Models\Organization;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * Two trusts, three schools, and people to sign in as, for local development.
 * Every account's password is "Vidyamesh-Demo-2027". Never runs in production.
 *
 * Addresses (port 8000 with `php artisan serve`):
 *   sri-vidya-chennai.vidyamesh.localhost   sri-vidya-madurai.vidyamesh.localhost
 *   bharathi-coimbatore.vidyamesh.localhost sri-vidya-trust.vidyamesh.localhost (organization view)
 *   admin.vidyamesh.localhost               app.vidyamesh.localhost (mobile app API)
 */
class DemoIdentitySeeder extends Seeder
{
    public const PASSWORD = 'Vidyamesh-Demo-2027';

    public function run(ProvisionOrganization $organizations, ProvisionSchool $schools, AddOrganizationHost $hosts, UserDirectory $users, SyncAccessCatalog $catalog, AssignRoles $roleAssigner): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('The demo data must never be loaded in production.');
        }

        if (Organization::on('platform')->where('slug', 'sri-vidya-trust')->exists()) {
            $this->command?->info('Demo data is already loaded.');

            return;
        }

        // The permission catalogue and the platform's roles, as a deploy leaves them.
        $catalog->handle();

        $trust = $organizations->handle('Sri Vidya Educational Trust', 'sri-vidya-trust', OrganizationType::Trust);
        $chennai = $schools->handle($trust, 'Sri Vidya Matriculation Higher Secondary School', 'sri-vidya-chennai', [
            'name_local' => 'ஸ்ரீ வித்யா மெட்ரிகுலேஷன் மேல்நிலைப் பள்ளி',
            'address' => '14, Gandhi Road, Velachery, Chennai',
            'pin_code' => '600042',
            'medium' => 'english',
        ]);
        $madurai = $schools->handle($trust, 'Sri Vidya Matriculation School, Madurai', 'sri-vidya-madurai', [
            'address' => '22, Bypass Road, Madurai',
            'pin_code' => '625010',
        ]);
        $hosts->handle($trust);

        $society = $organizations->handle('Bharathi Educational Society', 'bharathi-society', OrganizationType::Society);
        $coimbatore = $schools->handle($society, 'Bharathi Vidyalaya', 'bharathi-coimbatore', [
            'address' => '5, Avinashi Road, Peelamedu, Coimbatore',
            'pin_code' => '641004',
        ]);

        // [name, mobile, email, [[type, organization, school, roles], ...]]
        $people = [
            ['Priya Raghavan', '9876543210', 'priya@srividya.example', [
                [MemberType::Staff, $trust, $chennai, ['school_admin']],
                [MemberType::Staff, $trust, $madurai, ['class_teacher']],
            ]],
            ['Divya Krishnan', '9840011111', 'divya@srividya.example', [[MemberType::Staff, $trust, $chennai, ['class_teacher']]]],
            ['Karthik Subramanian', '9840012345', 'karthik@srividya.example', [[MemberType::Staff, $trust, $chennai, ['accountant']]]],
            ['Meenakshi Sundaram', '9840066666', 'meenakshi@srividya.example', [[MemberType::Staff, $trust, $chennai, ['principal']]]],
            // The basic view of students with medical details (decision 97).
            ['Mary Joseph', '9840088888', 'mary@srividya.example', [[MemberType::Staff, $trust, $chennai, ['nurse']]]],
            ['Ramesh Kumar', '9123456780', null, [[MemberType::Guardian, $trust, $chennai, []]]],
            ['Lakshmi Narayanan', '9444455555', 'lakshmi@srividya.example', [[MemberType::Organization, $trust, null, ['group_admin']]]],
            ['Arun Prakash', '9988776655', 'arun@bharathi.example', [[MemberType::Staff, $society, $coimbatore, ['principal']]]],
            ['Meena Iyer', null, 'meena@vidyamesh.example', [[MemberType::Platform, null, null, ['super_admin']]]],
        ];

        foreach ($people as [$name, $mobile, $email, $grants]) {
            $user = $users->create($name, $mobile, $email, self::PASSWORD);

            foreach ($grants as [$type, $organization, $school, $roles]) {
                $roleAssigner->handle($users->grant($user, $type, $organization, $school), $roles);
            }
        }

        $this->command?->info('Demo data loaded. Password for every account: '.self::PASSWORD);
    }
}
