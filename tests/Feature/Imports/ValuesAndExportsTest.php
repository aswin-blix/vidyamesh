<?php

use App\Platform\Access\ActiveMembership;
use App\Platform\Identity\Enums\MemberType;
use App\Platform\Imports\Enums\ColumnType;
use App\Platform\Imports\Exports;
use App\Platform\Imports\Files\Spreadsheets;
use App\Platform\Imports\ImportColumn;
use App\Platform\Imports\Values;
use App\Platform\Tenancy\Tenancy;
use App\Platform\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

/*
| How the import engine reads values (decision 84), and the export service.
*/

function read(ColumnType $type, mixed $raw, array $options = []): mixed
{
    return Values::read(new ImportColumn('x', 'X', $type, options: $options), $raw);
}

it('reads dates in Indian forms and as Excel serial numbers, never month first', function () {
    expect(read(ColumnType::Date, '05/06/2026'))->toBe('2026-06-05')
        ->and(read(ColumnType::Date, '5-6-2026'))->toBe('2026-06-05')
        ->and(read(ColumnType::Date, '05.06.26'))->toBe('2026-06-05')
        ->and(read(ColumnType::Date, '12-08-98'))->toBe('1998-08-12')
        ->and(read(ColumnType::Date, '2026-06-05'))->toBe('2026-06-05')
        ->and(read(ColumnType::Date, 46178))->toBe('2026-06-05')
        ->and(read(ColumnType::Date, '46178'))->toBe('2026-06-05')
        ->and(read(ColumnType::Date, '  '))->toBeNull();

    expect(fn () => read(ColumnType::Date, '06/31/2026'))->toThrow(InvalidArgumentException::class, __('imports.value.date'))
        ->and(fn () => read(ColumnType::Date, 'June 5'))->toThrow(InvalidArgumentException::class);
});

it('cleans mobile numbers to ten digits and reads amounts as decimal strings', function () {
    expect(read(ColumnType::Mobile, '+91 98400 12345'))->toBe('9840012345')
        ->and(read(ColumnType::Mobile, '09840012345'))->toBe('9840012345')
        ->and(read(ColumnType::Mobile, 9840012345.0))->toBe('9840012345');
    expect(fn () => read(ColumnType::Mobile, '1234567890'))->toThrow(InvalidArgumentException::class, __('imports.value.mobile'));

    expect(read(ColumnType::Decimal, '₹ 12,500'))->toBe('12500.00')
        ->and(read(ColumnType::Decimal, 7250.5))->toBe('7250.50')
        ->and(read(ColumnType::Decimal, '0.1'))->toBe('0.10');
    expect(fn () => read(ColumnType::Decimal, '10.005'))->toThrow(InvalidArgumentException::class, __('imports.value.decimal_places'))
        ->and(fn () => read(ColumnType::Integer, '2.5'))->toThrow(InvalidArgumentException::class);
    expect(read(ColumnType::Integer, '1,200'))->toBe(1200)
        ->and(read(ColumnType::YesNo, 'Y'))->toBeTrue()
        ->and(read(ColumnType::YesNo, 'இல்லை'))->toBeFalse()
        ->and(read(ColumnType::Email, 'Kavya.M@Example.com'))->toBe('kavya.m@example.com')
        ->and(read(ColumnType::Text, 9840012345.0))->toBe('9840012345');
});

it('matches choices forgivingly: "VI", "6" and "Class 6" are one', function () {
    $classes = ['6' => ['Six'], '7' => [], 'lkg' => ['Lower KG', 'L.K.G.']];

    foreach (['VI', '6', 'Class 6', 'std vi', 'Six', ' CLASS  VI '] as $written) {
        expect(read(ColumnType::Choice, $written, $classes))->toBe('6');
    }
    expect(read(ColumnType::Choice, 'l.k.g', $classes))->toBe('lkg')
        ->and(Values::comparable('Std. VII-B'))->toBe('7 b');
    expect(fn () => read(ColumnType::Choice, 'Class 9', $classes))->toThrow(InvalidArgumentException::class, __('imports.value.choice', ['choices' => '6, 7, lkg']));
});

it('exports a list to Excel or CSV, needs the permission for personal data, logs it, and stops above 1,000 rows', function () {
    $this->seedPeople();
    $this->giveRoles($this->priya, $this->chennai, ['school_admin']);
    $this->giveRoles($this->arun, $this->coimbatore, ['class_teacher']);
    $context = TenantContext::school($this->chennai->organization_id, $this->chennai->id)->withUser($this->priya->id);
    $columns = ['name' => 'Name', 'mobile' => 'Mobile', 'joined' => 'Joined on'];
    $rows = [['name' => 'Kavya Murugan', 'mobile' => '9840012345', 'joined' => new DateTimeImmutable('2026-06-05')]];

    // As the membership middleware leaves it for a request.
    $this->actingAs($this->priya);
    app(ActiveMembership::class)->set($this->membershipOf($this->priya, $this->chennai, MemberType::Staff));
    $response = app(Tenancy::class)->run($context, fn () => app(Exports::class)->download('Students of 6-A', $columns, $rows, filter: ['section' => '6-A'], personal: true));
    expect($response->headers->get('Content-Disposition'))->toStartWith('attachment; filename="students-of-6-a-');
    $sheet = app(Spreadsheets::class)->read((string) $response->getContent(), 'xlsx');
    expect($sheet['headers'])->toBe(['Name', 'Mobile', 'Joined on'])
        ->and(array_values($sheet['rows'])[0])->toBe(['Kavya Murugan', '9840012345', '05/06/2026']);

    $csv = app(Tenancy::class)->run($context, fn () => app(Exports::class)->download('Students', $columns, $rows, 'csv'));
    expect((string) $csv->getContent())->toContain('"Kavya Murugan","9840012345","05/06/2026"');

    $audit = DB::connection('owner')->table('audit_logs')->where('event', 'data.exported')->orderBy('id')->first();
    expect(json_decode($audit->new_values, true))->toMatchArray(['list' => 'Students of 6-A', 'rows' => 1, 'personal' => 'yes', 'filter' => '{"section":"6-A"}'])
        ->and($audit->user_id)->toBe($this->priya->id);

    $tooMany = array_fill(0, Exports::MAX_ROWS + 1, $rows[0]);
    expect(fn () => app(Tenancy::class)->run($context, fn () => app(Exports::class)->download('Students', $columns, $tooMany)))
        ->toThrow(ValidationException::class);

    // A class teacher holds no data.export.personal.
    $this->actingAs($this->arun);
    app(ActiveMembership::class)->set($this->membershipOf($this->arun, $this->coimbatore, MemberType::Staff));
    $teacher = TenantContext::school($this->coimbatore->organization_id, $this->coimbatore->id)->withUser($this->arun->id);
    expect(fn () => app(Tenancy::class)->run($teacher, fn () => app(Exports::class)->download('Students', $columns, $rows, personal: true)))
        ->toThrow(HttpException::class);
});
