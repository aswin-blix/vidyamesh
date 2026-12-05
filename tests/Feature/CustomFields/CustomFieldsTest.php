<?php

use App\Platform\Audit\Models\AuditLog;
use App\Platform\CustomFields\CustomFieldEntity;
use App\Platform\CustomFields\CustomFields;
use App\Platform\CustomFields\FieldDefinitions;
use App\Platform\Identity\Enums\MemberType;
use App\Platform\Identity\Models\User;
use App\Platform\Tenancy\Models\School;
use App\Platform\Tenancy\Tenancy;
use App\Platform\Tenancy\TenantContext;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\Support\Browser;
use Tests\Support\CustomNote;

beforeEach(function () {
    $this->seedPeople();
    $this->giveRoles($this->priya, $this->chennai, ['school_admin']);

    $this->meena = $this->makeUser('Meena Venkatesh', '9840033333');
    $this->grant($this->meena, MemberType::Staff, school: $this->chennai);
    $this->giveRoles($this->meena, $this->chennai, ['vice_principal']);

    $this->senthil = $this->makeUser('Senthil Kumar', '9840022222');
    $this->grant($this->senthil, MemberType::Staff, school: $this->chennai);
    $this->giveRoles($this->senthil, $this->chennai, ['class_teacher']);

    // Stands in for students: seen with access.role.view, filled with access.role.manage,
    // sensitive values with audit.log.view (the School Admin has all three, the Vice Principal only the first).
    CustomFields::entity(new CustomFieldEntity('probe_note', CustomNote::class, 'custom_fields.test_entity', 'access.role.view', 'access.role.manage', 'audit.log.view'));
});

function inSchool(User $user, School $school, Closure $callback): mixed
{
    return app(Tenancy::class)->run(TenantContext::school($school->organization_id, $school->id)->withUser($user->id), $callback);
}

/** Add a field as the School Admin; returns its ID. */
function addField(Browser $admin, array $field): string
{
    return $admin->post('/api/v1/custom-fields/probe_note', $field)->assertCreated()->json('data.id');
}

function storedValues(int $noteId): array
{
    // Sorted by key: PostgreSQL keeps jsonb keys in its own order.
    $values = json_decode((string) DB::connection('owner')->table('probe_notes')->where('id', $noteId)->value('custom_fields'), true) ?? [];
    ksort($values);

    return $values;
}

it('lets the School Admin add fields that forms then read, and keeps others out', function () {
    $admin = $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example');

    $admin->post('/api/v1/custom-fields/probe_note', ['key' => 'house', 'label' => 'House', 'label_local' => 'இல்லம்', 'type' => 'choice',
        'options' => [['label' => 'Bharathi'], ['label' => 'Tagore'], ['label' => 'Tagore Junior']], 'show_in_list' => true])
        ->assertCreated()
        ->assertJsonPath('data.key', 'house')
        ->assertJsonPath('data.label_local', 'இல்லம்')
        ->assertJsonPath('data.options.0.value', 'bharathi')
        ->assertJsonPath('data.options.2.value', 'tagore_junior')
        ->assertJsonPath('data.in_use', false);
    addField($admin, ['key' => 'bus_stop', 'label' => 'Bus stop', 'type' => 'text', 'is_required' => true]);

    $admin->post('/api/v1/custom-fields/probe_note', ['key' => 'House', 'label' => 'x', 'type' => 'text'])->assertJsonValidationErrors(['key' => __('custom_fields.key_format')]);
    $admin->post('/api/v1/custom-fields/probe_note', ['key' => 'house', 'label' => 'x', 'type' => 'text'])->assertJsonValidationErrors(['key' => __('custom_fields.key_taken')]);
    $admin->post('/api/v1/custom-fields/probe_note', ['key' => 'colour', 'label' => 'x', 'type' => 'choice'])->assertJsonValidationErrors(['options']);
    $admin->post('/api/v1/custom-fields/nothing', ['key' => 'a', 'label' => 'x', 'type' => 'text'])->assertNotFound();

    $admin->get('/api/v1/custom-fields')->assertOk()->assertJsonFragment(['key' => 'probe_note', 'fields' => 2, 'limit' => 50]);

    // The Vice Principal sees the fields but cannot change them; a class teacher reaches neither.
    $meena = $this->signIn(self::HOST_CHENNAI, '9840033333');
    $meena->get('/api/v1/custom-fields/probe_note')->assertOk()->assertJsonCount(2, 'data')->assertJsonPath('data.1.is_required', true);
    $meena->post('/api/v1/custom-fields/probe_note', ['key' => 'blood', 'label' => 'x', 'type' => 'text'])->assertForbidden();
    $senthil = $this->signIn(self::HOST_CHENNAI, '9840022222');
    $senthil->get('/api/v1/custom-fields/probe_note')->assertForbidden();
    $senthil->get('/api/v1/custom-fields')->assertForbidden();

    expect(AuditLog::on('owner')->where('event', 'custom_field.created')->count())->toBe(2);
});

it('checks and tidies each type of value when a record is saved', function () {
    $admin = $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example');
    addField($admin, ['key' => 'bus_stop', 'label' => 'Bus stop', 'type' => 'text']);
    addField($admin, ['key' => 'remarks', 'label' => 'Remarks', 'type' => 'long_text']);
    addField($admin, ['key' => 'distance_km', 'label' => 'Distance (km)', 'type' => 'number']);
    addField($admin, ['key' => 'baptism_on', 'label' => 'Date of baptism', 'type' => 'date']);
    addField($admin, ['key' => 'uses_bus', 'label' => 'Uses school bus', 'type' => 'yes_no']);
    addField($admin, ['key' => 'house', 'label' => 'House', 'type' => 'choice', 'options' => [['label' => 'Bharathi'], ['label' => 'Tagore']]]);
    addField($admin, ['key' => 'clubs', 'label' => 'Clubs', 'type' => 'multi_choice', 'options' => [['label' => 'Eco'], ['label' => 'Chess'], ['label' => 'Robotics']]]);

    $note = inSchool($this->priya, $this->chennai, fn () => CustomNote::query()->create(['body' => 'Kavya Murugan', 'custom_fields' => [
        'bus_stop' => '  Anna Nagar West  ',
        'remarks' => "Joined in Class 3.\nPrefers Tamil.",
        'distance_km' => '12.50',
        'baptism_on' => '2016-04-03',
        'uses_bus' => true,
        'house' => 'tagore',
        'clubs' => ['robotics', 'eco', 'eco'],
        'empty_one' => null,
    ]]));

    expect(storedValues($note->id))->toBe([
        'baptism_on' => '2016-04-03',
        'bus_stop' => 'Anna Nagar West',
        'clubs' => ['eco', 'robotics'],
        'distance_km' => '12.5',
        'house' => 'tagore',
        'remarks' => "Joined in Class 3.\nPrefers Tamil.",
        'uses_bus' => true,
    ]);

    $failures = [
        ['bus_stop', "Two\nlines", __('custom_fields.invalid.one_line', ['field' => 'Bus stop'])],
        ['distance_km', 12.5, __('custom_fields.invalid.number', ['field' => 'Distance (km)'])],
        ['distance_km', '1.23456', __('custom_fields.invalid.number_range', ['field' => 'Distance (km)'])],
        ['baptism_on', '2016-02-30', __('custom_fields.invalid.date', ['field' => 'Date of baptism'])],
        ['baptism_on', '03/04/2016', __('custom_fields.invalid.date', ['field' => 'Date of baptism'])],
        ['uses_bus', 'yes', __('custom_fields.invalid.yes_no', ['field' => 'Uses school bus'])],
        ['house', 'shivaji', __('custom_fields.invalid.choice', ['field' => 'House'])],
        ['clubs', 'eco', __('custom_fields.invalid.choice', ['field' => 'Clubs'])],
        ['blood_group', 'B+', __('custom_fields.unknown_field')],
    ];

    foreach ($failures as [$key, $value, $message]) {
        $error = null;
        try {
            inSchool($this->priya, $this->chennai, fn () => CustomNote::query()->findOrFail($note->id)->fillCustomFields([$key => $value], withSensitive: true)->save());
        } catch (ValidationException $exception) {
            $error = $exception->errors();
        }
        expect($error)->toBe(["custom_fields.{$key}" => [$message]]);
    }

    // Filters match by type.
    inSchool($this->priya, $this->chennai, function () {
        expect(CustomNote::query()->whereCustomField('clubs', 'robotics')->count())->toBe(1)
            ->and(CustomNote::query()->whereCustomField('clubs', 'chess')->count())->toBe(0)
            ->and(CustomNote::query()->whereCustomField('uses_bus', true)->count())->toBe(1)
            ->and(CustomNote::query()->whereCustomField('house', 'bharathi')->count())->toBe(0);
    });
});

it('requires a required field on new records, never blocks older ones, and stops it being cleared', function () {
    $admin = $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example');
    $old = inSchool($this->priya, $this->chennai, fn () => CustomNote::query()->create(['body' => 'Arjun Iyer']));
    addField($admin, ['key' => 'bus_stop', 'label' => 'Bus stop', 'type' => 'text', 'is_required' => true]);

    inSchool($this->priya, $this->chennai, function () use ($old) {
        expect(fn () => CustomNote::query()->create(['body' => 'Kavya Murugan']))
            ->toThrow(ValidationException::class, __('custom_fields.required', ['field' => 'Bus stop']));

        // Arjun's record predates the field and can still be saved without it.
        $arjun = CustomNote::query()->findOrFail($old->id);
        $arjun->forceFill(['body' => 'Arjun S. Iyer', 'custom_fields' => ['house' => null]])->save();
        $arjun->fillCustomFields(['bus_stop' => 'Adyar'], withSensitive: true)->save();

        expect(fn () => $arjun->fillCustomFields(['bus_stop' => ''], withSensitive: true)->save())
            ->toThrow(ValidationException::class, __('custom_fields.required', ['field' => 'Bus stop']));
    });

    expect(storedValues($old->id))->toBe(['bus_stop' => 'Adyar']);
});

it('fixes key, type and used choices once records hold values, but lets labels and new choices change', function () {
    $admin = $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example');
    $house = addField($admin, ['key' => 'house', 'label' => 'House', 'type' => 'choice', 'options' => [['label' => 'Bharathi'], ['label' => 'Tagore'], ['label' => 'Kalam']]]);

    // Unused, anything may change.
    $admin->put("/api/v1/custom-fields/probe_note/{$house}", ['key' => 'school_house', 'label' => 'House', 'type' => 'choice',
        'options' => [['value' => 'bharathi', 'label' => 'Bharathi'], ['value' => 'tagore', 'label' => 'Tagore'], ['value' => 'kalam', 'label' => 'Kalam']]])
        ->assertOk()->assertJsonPath('data.key', 'school_house');

    inSchool($this->priya, $this->chennai, fn () => CustomNote::query()->create(['body' => 'Kavya Murugan', 'custom_fields' => ['school_house' => 'tagore']]));

    $options = [['value' => 'bharathi', 'label' => 'Bharathi'], ['value' => 'tagore', 'label' => 'Tagore (Blue)'], ['value' => 'kalam', 'label' => 'Kalam'], ['label' => 'Raman']];
    $admin->put("/api/v1/custom-fields/probe_note/{$house}", ['key' => 'house', 'label' => 'House', 'type' => 'choice', 'options' => $options])
        ->assertJsonValidationErrors(['key' => __('custom_fields.fixed_once_used')]);
    $admin->put("/api/v1/custom-fields/probe_note/{$house}", ['key' => 'school_house', 'label' => 'House', 'type' => 'text'])
        ->assertJsonValidationErrors(['type' => __('custom_fields.fixed_once_used')]);
    $admin->put("/api/v1/custom-fields/probe_note/{$house}", ['key' => 'school_house', 'label' => 'House', 'type' => 'choice', 'options' => [['value' => 'bharathi', 'label' => 'Bharathi']]])
        ->assertJsonValidationErrors(['options' => __('custom_fields.option_in_use', ['option' => 'Tagore'])]);

    // Kalam is unused, so it may go; Tagore is relabelled; Raman is new.
    unset($options[2]);
    $admin->put("/api/v1/custom-fields/probe_note/{$house}", ['key' => 'school_house', 'label' => 'School house', 'label_local' => 'பள்ளி இல்லம்', 'type' => 'choice', 'options' => array_values($options)])
        ->assertOk()
        ->assertJsonPath('data.label', 'School house')
        ->assertJsonPath('data.options.1.label', 'Tagore (Blue)')
        ->assertJsonPath('data.options.2.value', 'raman')
        ->assertJsonPath('data.in_use', true);

    $entry = AuditLog::on('owner')->where('event', 'custom_field.updated')->latest('id')->firstOrFail();
    expect($entry->old_values['label'])->toBe('House')->and($entry->new_values['label'])->toBe('School house');
});

it('archives a field without losing its data, and takes no new values for it', function () {
    $admin = $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example');
    $stop = addField($admin, ['key' => 'bus_stop', 'label' => 'Bus stop', 'type' => 'text']);
    addField($admin, ['key' => 'house', 'label' => 'House', 'type' => 'text']);
    $note = inSchool($this->priya, $this->chennai, fn () => CustomNote::query()->create(['body' => 'Kavya Murugan', 'custom_fields' => ['bus_stop' => 'Adyar', 'house' => 'Tagore']]));

    $admin->post("/api/v1/custom-fields/probe_note/{$stop}/archive")->assertOk()->assertJsonPath('data.archived', true);
    $admin->get('/api/v1/custom-fields/probe_note')->assertJsonCount(1, 'data');
    $admin->get('/api/v1/custom-fields/probe_note?archived=1')->assertJsonCount(2, 'data')->assertJsonPath('data.0.archived', true);

    inSchool($this->priya, $this->chennai, function () use ($note) {
        // A form that no longer shows the field leaves its value alone.
        $record = CustomNote::query()->findOrFail($note->id);
        $record->forceFill(['custom_fields' => ['house' => 'Bharathi']])->save();

        expect(fn () => CustomNote::query()->findOrFail($note->id)->fillCustomFields(['bus_stop' => 'Velachery'], withSensitive: true)->save())
            ->toThrow(ValidationException::class, __('custom_fields.field_removed', ['field' => 'Bus stop']));
    });

    expect(storedValues($note->id))->toBe(['bus_stop' => 'Adyar', 'house' => 'Bharathi']);

    $admin->post("/api/v1/custom-fields/probe_note/{$stop}/restore")->assertOk()->assertJsonPath('data.archived', false);
    expect(AuditLog::on('owner')->where('event', 'custom_field.updated')->count())->toBe(2);

    // The database refuses to delete a definition.
    expect(fn () => inSchool($this->priya, $this->chennai, fn () => DB::connection('tenant')->table('custom_field_definitions')->delete()))
        ->toThrow(QueryException::class);
});

it('hides sensitive values from people without the permission, keeps them on their saves, and masks them in the audit log', function () {
    $admin = $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example');
    addField($admin, ['key' => 'house', 'label' => 'House', 'type' => 'text']);
    addField($admin, ['key' => 'disability_note', 'label' => 'Disability note', 'type' => 'long_text', 'is_sensitive' => true]);

    $note = inSchool($this->priya, $this->chennai, fn () => CustomNote::query()->create(['body' => 'Kavya Murugan', 'custom_fields' => ['house' => 'Tagore', 'disability_note' => 'Low vision; sits in front']]));

    inSchool($this->meena, $this->chennai, function () use ($note) {
        $record = CustomNote::query()->findOrFail($note->id);
        expect($record->customFieldValues(withSensitive: false))->toBe(['house' => 'Tagore'])
            ->and($record->customFieldValues(withSensitive: true))->toBe(['house' => 'Tagore', 'disability_note' => 'Low vision; sits in front']);

        // Her form never had the sensitive field; what she sends for it is ignored.
        $record->fillCustomFields(['house' => 'Bharathi', 'disability_note' => null], withSensitive: false)->save();
    });

    expect(storedValues($note->id))->toBe(['disability_note' => 'Low vision; sits in front', 'house' => 'Bharathi']);

    $created = AuditLog::on('owner')->where('event', 'probe_note.created')->firstOrFail();
    $updated = AuditLog::on('owner')->where('event', 'probe_note.updated')->firstOrFail();
    expect($created->new_values)->toMatchArray(['custom_fields.house' => 'Tagore', 'custom_fields.disability_note' => '[hidden]'])
        ->and($updated->old_values)->toBe(['custom_fields.house' => 'Tagore'])
        ->and($updated->new_values)->toBe(['custom_fields.house' => 'Bharathi']);
});

it('stops at 50 fields, orders them, and keeps each school to its own', function () {
    $admin = $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example');
    inSchool($this->priya, $this->chennai, function () {
        foreach (range(1, 49) as $n) {
            app(FieldDefinitions::class)->create('probe_note', ['key' => "field_{$n}", 'label' => "Field {$n}", 'type' => 'text']);
        }
    });
    $last = addField($admin, ['key' => 'house', 'label' => 'House', 'type' => 'text']);
    $admin->post('/api/v1/custom-fields/probe_note', ['key' => 'one_more', 'label' => 'One more', 'type' => 'text'])
        ->assertJsonValidationErrors(['entity' => __('custom_fields.limit', ['limit' => 50])]);

    $ids = collect($admin->get('/api/v1/custom-fields/probe_note')->json('data'))->pluck('id');
    $reordered = $ids->reverse()->values()->all();
    $admin->put('/api/v1/custom-fields/probe_note/order', ['fields' => $reordered])->assertNoContent();
    $admin->get('/api/v1/custom-fields/probe_note')->assertJsonPath('data.0.key', 'house');
    $admin->put('/api/v1/custom-fields/probe_note/order', ['fields' => array_slice($reordered, 1)])
        ->assertJsonValidationErrors(['fields' => __('custom_fields.order_mismatch')]);

    // Archiving makes room; restoring past the limit is refused.
    $admin->post("/api/v1/custom-fields/probe_note/{$last}/archive")->assertOk();
    addField($admin, ['key' => 'one_more', 'label' => 'One more', 'type' => 'text']);
    $admin->post("/api/v1/custom-fields/probe_note/{$last}/restore")->assertJsonValidationErrors(['entity']);

    // Madurai has none of Chennai's fields and cannot reach them.
    $this->grant($this->priya, MemberType::Staff, school: $this->madurai);
    $this->giveRoles($this->priya, $this->madurai, ['school_admin']);
    $madurai = $this->signIn(self::HOST_MADURAI, 'priya@srividya.example');
    $madurai->get('/api/v1/custom-fields/probe_note')->assertOk()->assertJsonCount(0, 'data');
    $madurai->post("/api/v1/custom-fields/probe_note/{$last}/restore")->assertNotFound();
});

it('attaches a file the person uploaded for the field, and refuses anyone else\'s', function () {
    $client = Storage::disk('files')->getClient();
    $bucket = config('filesystems.disks.files.bucket');
    if (! $client->doesBucketExistV2($bucket)) {
        $client->createBucket(['Bucket' => $bucket]);
    }

    $admin = $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example');
    addField($admin, ['key' => 'birth_certificate', 'label' => 'Birth certificate', 'type' => 'file']);

    $pdf = "%PDF-1.4\n1 0 obj << /Type /Catalog >> endobj\ntrailer << /Root 1 0 R >>\n%%EOF\n";
    $start = $admin->post('/api/v1/files', ['category' => 'custom_fields.probe_note', 'name' => 'birth-certificate.pdf', 'size' => strlen($pdf), 'type' => 'application/pdf'])->assertCreated();
    Http::withHeaders($start->json('upload.headers'))->withBody($pdf, 'application/pdf')->put($start->json('upload.url'))->throw();
    $fileId = $start->json('data.id');
    $admin->post("/api/v1/files/{$fileId}/confirm")->assertOk();

    // A class teacher may not upload for these records.
    $this->signIn(self::HOST_CHENNAI, '9840022222')
        ->post('/api/v1/files', ['category' => 'custom_fields.probe_note', 'name' => 'x.pdf', 'size' => 10, 'type' => 'application/pdf'])->assertForbidden();

    // Someone else cannot claim Priya's file.
    $this->giveRoles($this->meena, $this->chennai, ['school_admin']);
    expect(fn () => inSchool($this->meena, $this->chennai, fn () => CustomNote::query()->create(['body' => 'Arjun Iyer', 'custom_fields' => ['birth_certificate' => $fileId]])))
        ->toThrow(ValidationException::class, __('custom_fields.invalid.file', ['field' => 'Birth certificate']));

    $note = inSchool($this->priya, $this->chennai, fn () => CustomNote::query()->create(['body' => 'Kavya Murugan', 'custom_fields' => ['birth_certificate' => $fileId]]));

    $file = DB::connection('owner')->table('files')->where('ulid', $fileId)->first();
    expect($file->owner_id)->toBe($note->id)
        ->and($file->owner_type)->toBe((new CustomNote)->getMorphClass())
        ->and(storedValues($note->id))->toBe(['birth_certificate' => $fileId]);

    // Saving the same record again keeps the attached file.
    inSchool($this->priya, $this->chennai, fn () => CustomNote::query()->findOrFail($note->id)->forceFill(['body' => 'Kavya M.'])->save());
    expect(storedValues($note->id))->toBe(['birth_certificate' => $fileId]);
});
