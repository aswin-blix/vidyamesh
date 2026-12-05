<?php

/*
| Layer one: the application's own scoping, through Eloquent models.
*/

use App\Platform\Tenancy\Exceptions\MissingTenantContext;
use App\Platform\Tenancy\Exceptions\TenantBoundaryViolation;
use App\Platform\Tenancy\Models\Organization;
use App\Platform\Tenancy\Models\School;
use App\Platform\Tenancy\Tenancy;
use App\Platform\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Tests\Support\ProbeContact;
use Tests\Support\ProbeNote;

beforeEach(function () {
    $this->trustA = $this->makeOrganization('sri-vidya-trust');
    $this->schoolA1 = $this->makeSchool($this->trustA, 'sri-vidya-chennai');
    $this->schoolA2 = $this->makeSchool($this->trustA, 'sri-vidya-madurai');
    $this->trustB = $this->makeOrganization('bharathi-society', 'Bharathi Educational Society');
    $this->schoolB1 = $this->makeSchool($this->trustB, 'bharathi-coimbatore', 'Bharathi Vidyalaya');

    $this->noteA1 = $this->inSchool($this->schoolA1, fn () => ProbeNote::create(['body' => 'A1 note']));
    $this->noteB1 = $this->inSchool($this->schoolB1, fn () => ProbeNote::create(['body' => 'B1 note']));
});

it('throws instead of answering when a tenant model is used with no context', function () {
    expect(fn () => ProbeNote::count())->toThrow(MissingTenantContext::class);
    expect(fn () => ProbeNote::create(['body' => 'x']))->toThrow(MissingTenantContext::class);
    expect(fn () => School::count())->toThrow(MissingTenantContext::class);
    expect(fn () => Organization::count())->toThrow(MissingTenantContext::class);
});

it('fills the tenant columns from the context and ignores what the caller passes', function () {
    $note = $this->inSchool($this->schoolB1, function () {
        $note = new ProbeNote(['body' => 'mine', 'school_id' => $this->schoolA1->id, 'organization_id' => $this->trustA->id]);
        $note->school_id = $this->schoolA1->id;
        $note->organization_id = $this->trustA->id;
        $note->save();

        return $note;
    });

    expect($note->organization_id)->toBe($this->trustB->id);
    expect($note->school_id)->toBe($this->schoolB1->id);
    expect($note->ulid)->toHaveLength(26);
});

it('cannot find, update, or delete another school\'s record', function () {
    $this->inSchool($this->schoolB1, function () {
        expect(ProbeNote::pluck('body')->all())->toBe(['B1 note']);
        expect(ProbeNote::find($this->noteA1->id))->toBeNull();
        expect(ProbeNote::where('ulid', $this->noteA1->ulid)->first())->toBeNull();
        expect(fn () => ProbeNote::findOrFail($this->noteA1->id))->toThrow(ModelNotFoundException::class);
        expect(ProbeNote::whereKey($this->noteA1->id)->update(['body' => 'hacked']))->toBe(0);
        expect(ProbeNote::whereKey($this->noteA1->id)->delete())->toBe(0);

        // Route model binding uses the same query, so the API answers 404.
        expect((new ProbeNote)->resolveRouteBinding($this->noteA1->ulid))->toBeNull();
        expect((new ProbeNote)->resolveRouteBinding($this->noteB1->ulid)?->body)->toBe('B1 note');
    });

    $this->inSchool($this->schoolA1, fn () => expect(ProbeNote::sole()->body)->toBe('A1 note'));
});

it('never lets a record change school or organization', function () {
    $this->inSchool($this->schoolA1, function () {
        $note = ProbeNote::sole();
        $note->school_id = $this->schoolA2->id;

        expect(fn () => $note->save())->toThrow(TenantBoundaryViolation::class);
    });
});

it('shares organization-scoped records between the schools of one organization only', function () {
    $this->inSchool($this->schoolA1, fn () => ProbeContact::create(['name' => 'Lakshmi Narayanan']));

    $this->inSchool($this->schoolA2, fn () => expect(ProbeContact::pluck('name')->all())->toBe(['Lakshmi Narayanan']));
    $this->inSchool($this->schoolB1, fn () => expect(ProbeContact::count())->toBe(0));
});

it('requires an explicit school when writing school data from organization scope', function () {
    $this->inOrganization($this->trustA, function () {
        expect(ProbeNote::count())->toBe(1);
        expect(fn () => ProbeNote::create(['body' => 'no school']))->toThrow(TenantBoundaryViolation::class);

        $note = new ProbeNote(['body' => 'for Madurai']);
        $note->school_id = $this->schoolA2->id;
        $note->save();
        expect($note->organization_id)->toBe($this->trustA->id);

        // Another organization's school is refused by the database: the pair
        // (organization, school) must exist in the schools table.
        $foreign = new ProbeNote(['body' => 'for Coimbatore']);
        $foreign->school_id = $this->schoolB1->id;
        expect(fn () => $foreign->save())->toThrow(QueryException::class, 'foreign key');
    });
});

it('sees only its own school and organization rows', function () {
    $this->inSchool($this->schoolA1, function () {
        expect(School::pluck('slug')->all())->toBe(['sri-vidya-chennai']);
        expect(Organization::pluck('slug')->all())->toBe(['sri-vidya-trust']);
        expect(School::sole()->organization->name)->toBe('Sri Vidya Educational Trust');
    });

    $this->inOrganization($this->trustA, fn () => expect(Organization::sole()->schools()->count())->toBe(2));
});

it('creates organizations and schools only through the platform console', function () {
    $this->inSchool($this->schoolA1, function () {
        expect(fn () => (new School)->forceFill(['name' => 'Rogue', 'slug' => 'rogue-school'])->save())
            ->toThrow(TenantBoundaryViolation::class);
        expect(fn () => (new Organization)->forceFill(['name' => 'Rogue', 'slug' => 'rogue-trust', 'type' => 'trust'])->save())
            ->toThrow(TenantBoundaryViolation::class);
    });
});

it('refuses tenant models in platform scope on the tenant connection', function () {
    app(Tenancy::class)->run(TenantContext::platform(), function () {
        expect(fn () => ProbeNote::count())->toThrow(TenantBoundaryViolation::class);
    });
});

it('returns to the previous context after a nested one, and to nothing at the end', function () {
    $tenancy = app(Tenancy::class);

    $this->inSchool($this->schoolA1, function () use ($tenancy) {
        $this->inSchool($this->schoolB1, fn () => expect(ProbeNote::sole()->body)->toBe('B1 note'));

        expect($tenancy->current()->schoolId)->toBe($this->schoolA1->id);
        expect($this->sessionSettings()['school_id'])->toBe((string) $this->schoolA1->id);
        expect(ProbeNote::sole()->body)->toBe('A1 note');
    });

    expect($tenancy->current())->toBeNull();
    expect($this->sessionSettings())->toBe(['scope' => '', 'organization_id' => '', 'school_id' => '', 'user_id' => '']);
});

it('returns to the previous context even when the work inside fails', function () {
    $tenancy = app(Tenancy::class);

    try {
        $this->inSchool($this->schoolA1, fn () => throw new RuntimeException('boom'));
    } catch (RuntimeException) {
        // expected
    }

    expect($tenancy->current())->toBeNull();
    expect($this->sessionSettings()['organization_id'])->toBe('');
});
