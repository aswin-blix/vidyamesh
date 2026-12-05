<?php

namespace Tests\Support;

use App\Platform\Access\PermissionResolver;
use App\Platform\Console\Actions\AssignRoles;
use App\Platform\Identity\Enums\MemberType;
use App\Platform\Identity\Models\Membership;
use App\Platform\Identity\Models\User;
use App\Platform\Tenancy\Models\Organization;
use App\Platform\Tenancy\Models\School;
use Illuminate\Support\Facades\DB;
use PragmaRX\Google2FA\Google2FA;

/**
 * Two trusts and the people in them, for the identity tests.
 *
 * Sri Vidya Educational Trust: Chennai and Madurai campuses
 *   Priya Raghavan    staff at Chennai             9876543210 / priya@srividya.example
 *   Ramesh Kumar      guardian at Chennai          9123456780, no password (code only)
 *   Lakshmi Narayanan organization admin           lakshmi@srividya.example
 * Bharathi Educational Society: Coimbatore campus
 *   Arun Prakash      staff at Coimbatore          9988776655
 * Platform
 *   Meena Iyer        platform staff               meena@vidyamesh.example
 */
trait IdentityFixtures
{
    public const PASSWORD = 'Correct-Horse-42';

    public const HOST_CHENNAI = 'sri-vidya-chennai.vidyamesh.localhost';

    public const HOST_MADURAI = 'sri-vidya-madurai.vidyamesh.localhost';

    public const HOST_COIMBATORE = 'bharathi-coimbatore.vidyamesh.localhost';

    public const HOST_APP = 'app.vidyamesh.localhost';

    public const HOST_ADMIN = 'admin.vidyamesh.localhost';

    protected Organization $trustA;

    protected Organization $trustB;

    protected School $chennai;

    protected School $madurai;

    protected School $coimbatore;

    protected User $priya;

    protected User $ramesh;

    protected User $lakshmi;

    protected User $arun;

    protected User $meena;

    protected function seedPeople(): void
    {
        $this->trustA = $this->makeOrganization('sri-vidya-trust');
        $this->chennai = $this->makeSchool($this->trustA, 'sri-vidya-chennai', 'Sri Vidya Matriculation School, Chennai');
        $this->madurai = $this->makeSchool($this->trustA, 'sri-vidya-madurai', 'Sri Vidya Matriculation School, Madurai');
        $this->trustB = $this->makeOrganization('bharathi-society', 'Bharathi Educational Society');
        $this->coimbatore = $this->makeSchool($this->trustB, 'bharathi-coimbatore', 'Bharathi Vidyalaya');

        $this->priya = $this->makeUser('Priya Raghavan', '9876543210', 'priya@srividya.example');
        $this->grant($this->priya, MemberType::Staff, school: $this->chennai);

        $this->ramesh = $this->makeUser('Ramesh Kumar', '9123456780', password: null);
        $this->grant($this->ramesh, MemberType::Guardian, school: $this->chennai);

        $this->lakshmi = $this->makeUser('Lakshmi Narayanan', email: 'lakshmi@srividya.example');
        $this->grant($this->lakshmi, MemberType::Organization, organization: $this->trustA);

        $this->arun = $this->makeUser('Arun Prakash', '9988776655');
        $this->grant($this->arun, MemberType::Staff, school: $this->coimbatore);

        $this->meena = $this->makeUser('Meena Iyer', email: 'meena@vidyamesh.example');
        $this->grant($this->meena, MemberType::Platform);
    }

    /** The person's membership at a school, at an organization, or on the platform. */
    protected function membershipOf(User $user, School|Organization|null $place = null, ?MemberType $type = null): Membership
    {
        $query = Membership::on('platform')->where('user_id', $user->id);

        if ($place instanceof School) {
            $query->where('school_id', $place->id);
        } elseif ($place instanceof Organization) {
            $query->where('organization_id', $place->id)->whereNull('school_id');
        } else {
            $query->whereNull('organization_id');
        }

        if ($type !== null) {
            $query->where('member_type', $type->value);
        }

        return $query->firstOrFail();
    }

    /** @param  list<string>  $templateKeys */
    protected function giveRoles(User $user, School|Organization|null $place, array $templateKeys): Membership
    {
        $membership = $this->membershipOf($user, $place, $place instanceof School ? MemberType::Staff : null);
        app(AssignRoles::class)->handle($membership, $templateKeys);

        return $membership;
    }

    protected function signIn(string $host, string $login, string $password = self::PASSWORD): Browser
    {
        $browser = $this->browser($host);
        $browser->post('/api/v1/auth/login', ['login' => $login, 'password' => $password])->assertOk();

        return $browser;
    }

    /**
     * Signs a platform person in on the admin address, with two-step sign-in on and the given
     * platform roles.
     *
     * @param  list<string>  $roles
     */
    protected function signInToConsole(User $person, array $roles): Browser
    {
        $secret = $this->giveTwoFactor($person);
        app(AssignRoles::class)->handle($this->membershipOf($person), $roles);

        $browser = $this->browser(self::HOST_ADMIN);
        $challenge = $browser->post('/api/v1/auth/login', ['login' => $person->email, 'password' => self::PASSWORD])->json('challenge');
        $browser->post('/api/v1/auth/two-factor', ['challenge' => $challenge, 'code' => $this->totp($secret)])->assertOk();

        return $browser;
    }

    /** Takes the person's platform roles away and gives them this one. */
    protected function switchConsoleRole(Membership $membership, string $role): void
    {
        DB::connection('owner')->table('role_assignments')->where('membership_id', $membership->id)->delete();
        app(AssignRoles::class)->handle($membership, [$role]);
        // The test client shares one application between requests; a real request starts afresh.
        app()->forgetInstance(PermissionResolver::class);
    }

    /** Turns on two-step sign-in directly. Returns the secret, for making codes. */
    protected function giveTwoFactor(User $user): string
    {
        $secret = (new Google2FA)->generateSecretKey(32);
        $user->forceFill([
            'two_factor_secret' => $secret,
            'two_factor_confirmed_at' => now(),
            'two_factor_recovery_codes' => ['aaaaa-bbbbb', 'ccccc-ddddd'],
        ])->save();

        return $secret;
    }

    protected function totp(string $secret, int $offsetSteps = 0): string
    {
        $engine = new Google2FA;

        return $engine->oathTotp($secret, $engine->getTimestamp() + $offsetSteps);
    }
}
