<?php

use App\Platform\Console\Domains\DnsLookup;
use App\Platform\Console\Implementation\Models\ImplementationItem;
use App\Platform\Tenancy\Models\School;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\Support\FakeDns;

/*
| The implementation tracker: each school's go-live checklist (decision 75).
*/

beforeEach(function () {
    $this->seedPeople();
    app()->instance(DnsLookup::class, new FakeDns);
    // 10:00 in India on 1 June 2027.
    $this->travelTo(CarbonImmutable::parse('2027-06-01 10:00', 'Asia/Kolkata'));
});

/** A school still being set up, added in the console. */
function setupSchool(string $organization, $console): School
{
    $console->post("/api/v1/platform/organizations/{$organization}/schools", [
        'name' => 'Bharathi Vidya Mandir, Salem', 'slug' => 'bharathi-salem',
    ])->assertCreated();

    return School::on('platform')->where('slug', 'bharathi-salem')->firstOrFail();
}

it('gives every new school the whole checklist, in the order of document 16', function () {
    $meena = $this->signInToConsole($this->meena, ['super_admin']);
    $salem = setupSchool($this->trustB->ulid, $meena);

    $tracker = $meena->get("/api/v1/platform/schools/{$salem->ulid}/implementation")->assertOk();

    expect($tracker->json('data.items'))->toHaveCount(52)
        ->and($tracker->json('data.items.0'))->toMatchArray(['key' => 'signup_form', 'code' => 'A1', 'section' => 'A', 'owner_side' => 'school', 'blocks' => 'yes', 'status' => 'not_started'])
        ->and($tracker->json('data.items.51.code'))->toBe('H5')
        ->and($tracker->json('data.progress'))->toBe(['total' => 52, 'closed' => 0, 'blocking_open' => 20, 'overdue' => 0, 'next_due_on' => null])
        ->and(collect($tracker->json('data.staff'))->pluck('name')->all())->toBe(['Meena Iyer']);
});

it('adds the rows a school is missing when its tracker is opened', function () {
    $meena = $this->signInToConsole($this->meena, ['super_admin']);
    // A school from before the tracker, or items added to the checklist since.
    DB::connection('owner')->table('implementation_items')->where('school_id', $this->chennai->id)->whereIn('key', ['training', 'review_30_days'])->delete();

    $meena->get("/api/v1/platform/schools/{$this->chennai->ulid}/implementation")->assertOk()->assertJsonCount(52, 'data.items');
    expect(ImplementationItem::on('platform')->where('school_id', $this->chennai->id)->count())->toBe(52);
});

it('records who is responsible, the due date, notes, and the day an item was done, and audits each change', function () {
    $meena = $this->signInToConsole($this->meena, ['super_admin']);
    $salem = setupSchool($this->trustB->ulid, $meena);
    $url = "/api/v1/platform/schools/{$salem->ulid}/implementation/dlt_entity";

    $meena->put($url, ['status' => 'waiting', 'owner' => $this->meena->ulid, 'due_on' => '2027-06-10', 'notes' => "Submitted to Jio on 31/05.\nOperator asked for the PAN card again."])
        ->assertOk()
        ->assertJsonPath('data.status', 'waiting')
        ->assertJsonPath('data.owner.name', 'Meena Iyer')
        ->assertJsonPath('data.due_on', '2027-06-10')
        ->assertJsonPath('data.done_on', null);

    // Done gets today's date in India unless another is given.
    $meena->put($url, ['status' => 'done', 'owner' => $this->meena->ulid, 'due_on' => '2027-06-10'])
        ->assertOk()->assertJsonPath('data.done_on', '2027-06-01')->assertJsonPath('data.notes', null);
    $meena->put($url, ['status' => 'done', 'owner' => $this->meena->ulid, 'done_on' => '2027-05-30'])->assertOk()->assertJsonPath('data.done_on', '2027-05-30');
    // Opened again: no done date.
    $meena->put($url, ['status' => 'in_progress'])->assertOk()->assertJsonPath('data.done_on', null)->assertJsonPath('data.owner', null);

    $events = DB::connection('owner')->table('audit_logs')->where('event', 'implementation.updated')->orderBy('id')->get();
    expect($events)->toHaveCount(4)
        ->and(json_decode($events[0]->new_values, true))->toMatchArray(['item' => 'dlt_entity', 'status' => 'waiting', 'owner' => 'Meena Iyer', 'due_on' => '2027-06-10'])
        ->and($events[0]->subject_label)->toBe('Bharathi Vidya Mandir, Salem · B3')
        ->and(json_decode($events[3]->old_values, true))->toMatchArray(['status' => 'done', 'done_on' => '2027-05-30']);

    // Saving the same values again changes nothing and logs nothing.
    $meena->put($url, ['status' => 'in_progress'])->assertOk();
    expect(DB::connection('owner')->table('audit_logs')->where('event', 'implementation.updated')->count())->toBe(4);
});

it('refuses someone outside the Vidyamesh team, a done date in the future, and an item that does not exist', function () {
    $meena = $this->signInToConsole($this->meena, ['super_admin']);
    $url = "/api/v1/platform/schools/{$this->chennai->ulid}/implementation";

    $meena->put("{$url}/training", ['status' => 'in_progress', 'owner' => $this->priya->ulid])->assertStatus(422)->assertJsonValidationErrors('owner');
    $meena->put("{$url}/training", ['status' => 'done', 'done_on' => '2027-06-02'])->assertStatus(422)->assertJsonValidationErrors('done_on');
    $meena->put("{$url}/training", ['status' => 'finished'])->assertStatus(422)->assertJsonValidationErrors('status');
    $meena->put("{$url}/payroll_ready", ['status' => 'done'])->assertNotFound();
});

it('lists schools not yet live with their progress, blocking items, overdue items and next due date', function () {
    $meena = $this->signInToConsole($this->meena, ['super_admin']);
    $salem = setupSchool($this->trustB->ulid, $meena);
    $url = "/api/v1/platform/schools/{$salem->ulid}/implementation";

    $meena->put("{$url}/terms_accepted", ['status' => 'done'])->assertOk();
    $meena->put("{$url}/custom_fields", ['status' => 'not_needed'])->assertOk();
    $meena->put("{$url}/gateway_application", ['status' => 'waiting', 'due_on' => '2027-05-28'])->assertOk();
    $meena->put("{$url}/dlt_entity", ['status' => 'in_progress', 'due_on' => '2027-06-05'])->assertOk();
    // A finished item's date is no longer due.
    $meena->put("{$url}/data_collected", ['status' => 'done', 'due_on' => '2027-05-20'])->assertOk();

    $list = $meena->get('/api/v1/platform/implementation')->assertOk();
    // Only Salem is being set up; the demo schools are already live.
    expect($list->json('data'))->toHaveCount(1)
        ->and($list->json('data.0.name'))->toBe('Bharathi Vidya Mandir, Salem')
        ->and($list->json('data.0.organization.name'))->toBe('Bharathi Educational Society')
        ->and($list->json('data.0.progress'))->toBe(['total' => 52, 'closed' => 3, 'blocking_open' => 18, 'overdue' => 1, 'next_due_on' => '2027-05-28']);

    expect($meena->get('/api/v1/platform/implementation?stage=all')->json('meta.total'))->toBe(4);
    expect($meena->get('/api/v1/platform/implementation?stage=all&search=salem')->json('data.0.id'))->toBe($salem->ulid);
});

it('lets Platform Finance read the checklist but not change it, and keeps it out of school addresses', function () {
    $finance = $this->signInToConsole($this->meena, ['platform_finance']);
    $url = "/api/v1/platform/schools/{$this->chennai->ulid}/implementation";

    $finance->get($url)->assertOk()->assertJsonPath('data.staff', []);
    $finance->put("{$url}/training", ['status' => 'done'])->assertForbidden();

    $this->switchConsoleRole($this->membershipOf($this->meena), 'channel_partner');
    $finance->get('/api/v1/platform/implementation')->assertForbidden();

    // A school administrator holds no platform permission.
    $priya = $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example');
    $priya->get('/api/v1/platform/implementation')->assertForbidden();
});

it('lets a school read only its own checklist, and never change it', function () {
    $own = $this->inSchool($this->chennai, fn () => ImplementationItem::query()->pluck('school_id')->unique()->all());
    expect($own)->toBe([$this->chennai->id]);

    expect(fn () => $this->inSchool($this->chennai, fn () => ImplementationItem::query()->where('key', 'training')->update(['status' => 'done'])))
        ->toThrow(QueryException::class);
});
