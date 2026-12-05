<?php

use App\Platform\Approvals\Approvals;
use App\Platform\Approvals\StepDefinition;
use App\Platform\Approvals\WorkflowDefinition;
use App\Platform\Console\Implementation\GoLiveChecks;
use App\Platform\Console\Subscriptions\FeatureOverrides;
use App\Platform\CustomFields\CustomFieldEntity;
use App\Platform\CustomFields\CustomFields;
use App\Platform\Documents\DataField;
use App\Platform\Documents\DocumentType;
use App\Platform\Documents\DocumentTypes;
use App\Platform\Files\FileCategories;
use App\Platform\Files\FileCategory;
use App\Platform\Identity\Enums\MemberType;
use App\Platform\Messaging\Enums\Channel;
use App\Platform\Messaging\Enums\MessageCategory;
use App\Platform\Messaging\Jobs\DeliverMessage;
use App\Platform\Messaging\MessageTemplates;
use App\Platform\Messaging\Messaging;
use App\Platform\Messaging\Models\Message;
use App\Platform\Messaging\Pipeline;
use App\Platform\Messaging\TemplateDefinition;
use App\Platform\Modules\Exceptions\ModuleOff;
use App\Platform\Modules\Exceptions\ModuleSwitchRefused;
use App\Platform\Modules\Ownership;
use App\Platform\Sequences\SequenceFormat;
use App\Platform\Sequences\Sequences;
use App\Platform\Sequences\SeriesDefinition;
use App\Platform\Tenancy\Models\School;
use App\Platform\Tenancy\Tenancy;
use App\Platform\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Tests\Support\CustomNote;
use Tests\Support\NoteApprovalHandler;
use Tests\Support\ProbeGoLiveCheck;
use Tests\Support\ProbeNote;

/*
| What a module defines in the platform's engines belongs to it, and is left out and refused
| where the module is off (decision 80; docs/architecture/11, Section 14.5).
*/

/** Everything the test module defines: the registry's class, its static list, and the keys. */
const PROBE_DEFINITIONS = [
    [DocumentTypes::class, 'types', DocumentTypes::KIND, ['probe.certificate']],
    [MessageTemplates::class, 'definitions', MessageTemplates::KIND, ['probe.reminder']],
    [Approvals::class, 'definitions', Approvals::KIND, ['probe.refund']],
    [CustomFields::class, 'entities', CustomFields::KIND, ['probe_note']],
    [FileCategories::class, 'categories', FileCategories::KIND, ['probe.photo', 'custom_fields.probe_note']],
    [Sequences::class, 'series', Sequences::KIND, ['probe_receipt']],
    [GoLiveChecks::class, 'checks', GoLiveChecks::KIND, ['probe_ready']],
];

beforeEach(function () {
    $this->useProbeModules();
    $this->seedPeople();
    $this->giveRoles($this->priya, $this->chennai, ['school_admin']);
    $this->travelTo(CarbonImmutable::parse('2026-12-07 10:00', 'Asia/Kolkata'));

    // As the module's provider would declare them.
    Ownership::declaring('probe', function () {
        DocumentTypes::define(new DocumentType('probe.certificate', 'Bonafide certificate', [new DataField('student.name', 'Student name', 'Kavya Murugan')],
            base_path('tests/Support/documents/probe'), 'audit.log.view', 'audit.log.view'));
        MessageTemplates::define(new TemplateDefinition('probe.reminder', MessageCategory::Service, ['title'], [Channel::InApp]));
        Approvals::define(new WorkflowDefinition('probe.refund', 'Refund', NoteApprovalHandler::class, [new StepDefinition('accountant')]));
        CustomFields::entity(new CustomFieldEntity('probe_note', CustomNote::class, 'custom_fields.test_entity', 'access.role.view', 'access.role.manage', 'audit.log.view'));
        FileCategories::define(new FileCategory('probe.photo', ['image/png' => ['png']], 1_000_000));
        Sequences::define(new SeriesDefinition('probe_receipt', 'Receipt numbers', new SequenceFormat('RC', 4)));
        GoLiveChecks::define('probe_ready', ProbeGoLiveCheck::class);
    });
});

afterEach(function () {
    // The registries live for the whole test run: take these out again, so no later test sees them.
    foreach (PROBE_DEFINITIONS as [$class, $property, $kind, $keys]) {
        $list = new ReflectionProperty($class, $property);
        $list->setValue(null, array_diff_key($list->getValue(), array_flip($keys)));

        foreach ($keys as $key) {
            Ownership::record($kind, $key);
        }
    }
});

/** What each engine lists in a school. */
function listedIn(School $school): array
{
    return app(Tenancy::class)->run(TenantContext::school($school->organization_id, $school->id), fn () => [
        'document' => DocumentTypes::has('probe.certificate') && isset(DocumentTypes::all()['probe.certificate']),
        'message' => MessageTemplates::has('probe.reminder') && isset(MessageTemplates::definitions()['probe.reminder']),
        'workflow' => Approvals::has('probe.refund') && isset(Approvals::definitions()['probe.refund']),
        'entity' => CustomFields::has('probe_note') && isset(CustomFields::entities()['probe_note']),
        'files' => FileCategories::has('probe.photo') && in_array('custom_fields.probe_note', FileCategories::keys(), true),
        'series' => isset(Sequences::definitions()['probe_receipt']),
        'go_live' => in_array('probe_ready', array_column(app(GoLiveChecks::class)->results($school), 'key'), true),
    ]);
}

it('records what a module declares as the module\'s, and what the platform declares as nobody\'s', function () {
    expect(Ownership::of(DocumentTypes::KIND, 'probe.certificate'))->toBe('probe')
        ->and(Ownership::of(FileCategories::KIND, 'custom_fields.probe_note'))->toBe('probe')
        ->and(Ownership::of(MessageTemplates::KIND, 'approvals.waiting'))->toBeNull()
        ->and(Ownership::of(FileCategories::KIND, 'school.branding'))->toBe('school_setup');
});

it('leaves a switched-off module out of every engine\'s lists, and brings it back when switched on', function () {
    $everything = ['document' => true, 'message' => true, 'workflow' => true, 'entity' => true, 'files' => true, 'series' => true, 'go_live' => true];
    $nothing = array_map(fn () => false, $everything);

    expect(listedIn($this->chennai))->toBe($nothing);

    $this->switchModule($this->chennai, 'probe');
    expect(listedIn($this->chennai))->toBe($everything)
        ->and(listedIn($this->madurai))->toBe($nothing);

    $this->switchModule($this->chennai, 'probe', false);
    expect(listedIn($this->chennai))->toBe($nothing);
});

it('refuses to use what belongs to a switched-off module', function () {
    $this->inSchool($this->chennai, function () {
        expect(fn () => DocumentTypes::get('probe.certificate'))->toThrow(ModuleOff::class)
            ->and(fn () => MessageTemplates::definition('probe.reminder'))->toThrow(ModuleOff::class)
            ->and(fn () => Approvals::definition('probe.refund'))->toThrow(ModuleOff::class)
            ->and(fn () => CustomFields::entityDefinition('probe_note'))->toThrow(ModuleOff::class)
            ->and(fn () => FileCategories::get('probe.photo'))->toThrow(ModuleOff::class)
            ->and(fn () => DB::transaction(fn () => app(Sequences::class)->next('probe_receipt')))->toThrow(ModuleOff::class)
            ->and(fn () => app(Messaging::class)->toUsers([$this->priya->id])->template('probe.reminder', ['title' => 'Bus late'])->send())->toThrow(ModuleOff::class);
    });

    // Refused at the door too: an upload for one of its categories.
    $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example')
        ->post('/api/v1/files', ['category' => 'probe.photo', 'name' => 'bus.png', 'size' => 1000, 'type' => 'image/png'])
        ->assertStatus(422)->assertJsonValidationErrors('category');

    $this->switchModule($this->chennai, 'probe');
    expect($this->inSchool($this->chennai, fn () => DB::transaction(fn () => app(Sequences::class)->next('probe_receipt'))))->toBe('RC0001');
});

it('does not send a message that was waiting when its module went off', function () {
    $this->switchModule($this->chennai, 'probe');
    Queue::fake();
    $this->inSchool($this->chennai, fn () => app(Messaging::class)->toUsers([$this->priya->id])->template('probe.reminder', ['title' => 'Bus late'])->send());

    $job = null;
    Queue::assertPushed(DeliverMessage::class, function (DeliverMessage $pushed) use (&$job) {
        $job = $pushed;

        return true;
    });

    $this->switchModule($this->chennai, 'probe', false);
    $this->inSchool($this->chennai, function () use ($job) {
        $job->handle(app(Pipeline::class));

        expect(Message::query()->get(['channel', 'status', 'skip_reason'])->map(fn (Message $m) => [$m->channel->value, $m->status->value, $m->skip_reason])->all())
            ->toBe([['in_app', 'skipped', 'module_off']]);
    });
});

it('freezes a module\'s waiting approvals while it is off, and lets them go on when it is back', function () {
    $karthik = $this->makeUser('Karthik Subramanian', '9840012345');
    $this->grant($karthik, MemberType::Staff, school: $this->chennai);
    $this->giveRoles($karthik, $this->chennai, ['accountant']);
    $this->subscribe($this->trustA, $this->makePlan('complete', ['probe' => ['enabled' => true]]));
    $this->switchModule($this->chennai, 'probe');

    $id = app(Tenancy::class)->run(TenantContext::school($this->chennai->organization_id, $this->chennai->id)->withUser($this->priya->id), function () {
        $note = ProbeNote::query()->create(['body' => 'Refund for Kavya Murugan']);

        return app(Approvals::class)->request('probe.refund', $note, 'Refund ₹4650.00 to Kavya Murugan', [], '4650.00')->ulid;
    });

    $accountant = $this->signIn(self::HOST_CHENNAI, '9840012345');
    $accountant->get('/api/v1/approvals')->assertJsonCount(1, 'data');

    // The school cannot switch it off with the request waiting...
    expect(fn () => $this->switchModule($this->chennai, 'probe', false))->toThrow(ModuleSwitchRefused::class);

    // ...but the plan can take it away: off at once, with the request still waiting.
    app(FeatureOverrides::class)->set($this->trustA, 'probe', $this->chennai, false, 'Add-on not renewed');
    $accountant->get('/api/v1/approvals')->assertJsonCount(0, 'data');
    $accountant->post("/api/v1/approvals/{$id}/approve")->assertForbidden()->assertJsonPath('code', 'module_off');
    expect($this->inSchool($this->chennai, fn () => app(Approvals::class)->escalateOverdue(CarbonImmutable::now()->addWeek())))->toBe(0);

    app(FeatureOverrides::class)->remove($this->trustA, 'probe', $this->chennai, 'Renewed');
    $accountant->get('/api/v1/approvals')->assertJsonCount(1, 'data');
    $accountant->post("/api/v1/approvals/{$id}/approve")->assertOk();
});

it('holds nothing back outside a school, where the question has no answer', function () {
    expect(DocumentTypes::has('probe.certificate'))->toBeTrue()
        ->and(MessageTemplates::definitions())->toHaveKey('probe.reminder')
        ->and(Sequences::definitions())->toHaveKey('probe_receipt');
});

it('still names an issued document\'s type on the public check after its module went off', function () {
    expect(DocumentTypes::declared('probe.certificate')?->label)->toBe('Bonafide certificate')
        ->and($this->inSchool($this->chennai, fn () => DocumentTypes::declared('probe.certificate')?->label))->toBe('Bonafide certificate');
});
