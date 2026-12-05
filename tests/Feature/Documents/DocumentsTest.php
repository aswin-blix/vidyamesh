<?php

use App\Platform\Audit\Models\AuditLog;
use App\Platform\Documents\DataField;
use App\Platform\Documents\Documents;
use App\Platform\Documents\DocumentType;
use App\Platform\Documents\DocumentTypes;
use App\Platform\Documents\Models\GeneratedDocument;
use App\Platform\Documents\Paper;
use App\Platform\Documents\Rendering\AmountInWords;
use App\Platform\Documents\Rendering\DocumentFilters;
use App\Platform\Documents\Rendering\Gotenberg;
use App\Platform\Documents\Rendering\TemplateRenderer;
use App\Platform\Files\FileCategories;
use App\Platform\Files\FileCategory;
use App\Platform\Files\FileStorage;
use App\Platform\Identity\Enums\MemberType;
use App\Platform\Identity\Models\User;
use App\Platform\Tenancy\Models\School;
use App\Platform\Tenancy\Tenancy;
use App\Platform\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\Support\PdfFonts;
use Tests\Support\ProbeNote;
use Tests\Support\RecordingGotenberg;
use Twig\Error\Error;
use Twig\Error\RuntimeError;
use Twig\Error\SyntaxError;

beforeEach(function () {
    $this->seedPeople();
    $this->giveRoles($this->priya, $this->chennai, ['school_admin']);
    $this->travelTo(CarbonImmutable::parse('2026-12-07 10:00', 'Asia/Kolkata'));
    // The real PDF service (docker compose), keeping what it was asked to draw.
    $this->gotenberg = new RecordingGotenberg;
    app()->instance(Gotenberg::class, $this->gotenberg);

    DocumentTypes::define(new DocumentType(
        key: 'test.certificate',
        label: 'Fee certificate',
        fields: [
            new DataField('student.name', 'Student name', 'Kavya Murugan'),
            new DataField('student.class', 'Class', 'VIII-B'),
            new DataField('student.aadhaar', 'Aadhaar', '234567891234'),
            new DataField('fee.amount', 'Amount', '45250.00'),
            new DataField('fee.lines', 'Fee heads', [['head' => 'Tuition', 'amount' => '40000.00'], ['head' => 'Transport', 'amount' => '5250.00']]),
        ],
        templateDirectory: base_path('tests/Support/documents/test-certificate'),
        viewPermission: 'documents.template.view',
        issuePermission: 'documents.template.edit',
    ));
});

/** @param array<string, mixed> $data */
function issueCertificate(School $school, User $by, string $language = 'en', array $data = []): GeneratedDocument
{
    return app(Tenancy::class)->run(TenantContext::school($school->organization_id, $school->id)->withUser($by->id), function () use ($language, $data) {
        $note = ProbeNote::query()->create(['body' => 'Kavya Murugan']);

        return app(Documents::class)->generate('test.certificate', $note, $data + [
            'student' => ['name' => 'Kavya Murugan', 'class' => 'VIII-B', 'aadhaar' => '2345 6789 1234'],
            'fee' => ['amount' => '45250.00', 'lines' => [['head' => 'Tuition', 'amount' => '40000.00']]],
        ], 'FC/2026-27/0007', 'Kavya Murugan', $language);
    });
}

it('fills a template in the sandbox, escaping data and refusing anything beyond the listed tags and filters', function () {
    $renderer = new TemplateRenderer;

    expect($renderer->render('<b>{{ name }}</b>', ['name' => '<script>alert(1)</script>']))->toBe('<b>&lt;script&gt;alert(1)&lt;/script&gt;</b>')
        ->and($renderer->render('{% for l in lines %}{{ l.head|upper }};{% endfor %}', ['lines' => [['head' => 'tuition'], ['head' => 'bus']]]))->toBe('TUITION;BUS;');

    foreach ([
        '{{ range(1, 3)|join }}',                  // functions
        '{{ school.getName() }}',                    // methods
        '{% include "other" %}',                    // tags
        '{{ name|raw }}',                           // unlisted filter: would print unescaped
        '{{ name|map(v => v) }}',                   // arrow functions through filters
        '{% macro x() %}{% endmacro %}',
    ] as $template) {
        expect(fn () => $renderer->render($template, ['name' => 'x', 'school' => new stdClass]))->toThrow(Error::class);
    }

    expect(fn () => $renderer->render('{{ name|raw }}', ['name' => 'x']))->toThrow(Error::class, 'Filter "raw" is not allowed')
        ->and(fn () => $renderer->render('{{ missing }}', []))->toThrow(RuntimeError::class)
        ->and(fn () => $renderer->render('{% if %}', []))->toThrow(SyntaxError::class);
});

it('prints money, words, dates and Aadhaar numbers the Indian way', function () {
    expect(DocumentFilters::inr('1234567.5'))->toBe('₹12,34,567.50')
        ->and(DocumentFilters::inr('450'))->toBe('₹450.00')
        ->and(DocumentFilters::inr('-99999.999'))->toBe('-₹1,00,000.00')
        ->and(AmountInWords::rupees('45250.00'))->toBe('Rupees Forty Five Thousand Two Hundred Fifty Only')
        ->and(AmountInWords::rupees('12500075.50'))->toBe('Rupees One Crore Twenty Five Lakh Seventy Five and Fifty Paise Only')
        ->and(AmountInWords::rupees('45250.00', 'hi'))->toBe('रुपये पैंतालीस हज़ार दो सौ पचास मात्र')
        ->and(AmountInWords::rupees('0'))->toBe('Rupees Zero Only')
        ->and(DocumentFilters::date('2026-12-07'))->toBe('07/12/2026')
        ->and(DocumentFilters::date(CarbonImmutable::parse('2026-12-06 20:00', 'UTC')))->toBe('07/12/2026')
        ->and(DocumentFilters::maskAadhaar('2345 6789 1234'))->toBe('XXXX XXXX 1234')
        ->and(DocumentFilters::maskAadhaar('12345'))->toBe('XXXX XXXX XXXX')
        ->and(DocumentFilters::qr('https://sri-vidya-chennai.vidyamesh.localhost/verify/ABC', 80))->toStartWith('<img class="qr" src="data:image/svg+xml;base64,');
});

it('issues a Hindi document as a PDF, keeps it, and lets anyone check it at the school\'s address', function () {
    $document = issueCertificate($this->chennai, $this->priya, 'hi');

    expect($document->verification_code)->toMatch('/^[0-9A-HJKMNP-TV-Z]{16}$/')
        ->and($document->template_version)->toBe(0)
        ->and($document->file_id)->not->toBeNull()
        ->and($document->data_snapshot['document']['verification_url'])->toBe("http://sri-vidya-chennai.vidyamesh.localhost:8000/verify/{$document->verification_code}");

    $file = DB::connection('owner')->table('files')->where('id', $document->file_id)->first();
    expect($file->mime)->toBe('application/pdf')
        ->and($file->category)->toBe('documents.issued')
        ->and($file->scan_status)->toBe('clean')
        ->and($file->owner_type)->toBe(GeneratedDocument::class);

    // The page drawn is the Hindi template with the data; Aadhaar shows only its last four digits.
    expect($this->gotenberg->last())->toContain('क्रमांक FC/2026-27/0007 · दिनांक 07/12/2026')
        ->and($this->gotenberg->last())->toContain('Kavya Murugan, कक्षा VIII-B, से ₹45,250.00 (रुपये पैंतालीस हज़ार दो सौ पचास मात्र) प्राप्त हुए।')
        ->and($this->gotenberg->last())->toContain('XXXX XXXX 1234')
        ->and($this->gotenberg->last())->not->toContain('2345 6789');

    // The kept PDF is what is served, and its Hindi letters were drawn with a Devanagari font, not as boxes.
    $priya = $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example');
    $pdf = $priya->get("/api/v1/documents/{$document->ulid}/pdf")->assertOk()->assertHeader('Content-Type', 'application/pdf')->getContent();
    expect($this->gotenberg->bodies)->toHaveCount(1);
    $fonts = PdfFonts::read($pdf);
    expect($fonts)->toHaveKey('NotoSansDevanagari-Regular')
        ->and(mb_str_split('कमांरपयसहदौचलातप्'))->each(fn ($letter) => $letter->toBeIn(mb_str_split($fonts['NotoSansDevanagari-Regular'])));
    expect(implode('', $fonts))->toContain('₹');

    $this->browser(self::HOST_CHENNAI)->get('/api/v1/verify/'.strtolower($document->verification_code))->assertOk()
        ->assertExactJson(['data' => [
            'status' => 'genuine',
            'school' => 'Sri Vidya Matriculation School, Chennai',
            'type_name' => 'Fee certificate',
            'number' => 'FC/2026-27/0007',
            'holder_name' => 'Kavya Murugan',
            'issued_on' => '2026-12-07',
            'cancelled_on' => null,
        ]]);

    // Another school's address, the app's address and a made-up code know nothing of it.
    $this->browser(self::HOST_MADURAI)->get("/api/v1/verify/{$document->verification_code}")->assertNotFound();
    $this->browser(self::HOST_APP)->get("/api/v1/verify/{$document->verification_code}")->assertNotFound();
    $this->browser(self::HOST_CHENNAI)->get('/api/v1/verify/0000000000000000')->assertNotFound();
    $this->browser(self::HOST_CHENNAI)->get('/api/v1/verify/not-a-code')->assertNotFound();
});

it('cancels a document, which then checks as cancelled, and is never edited otherwise', function () {
    $document = issueCertificate($this->chennai, $this->priya);
    $code = $document->verification_code;

    $teacher = $this->makeUser('Senthil Kumar', '9840022222');
    $this->grant($teacher, MemberType::Staff, school: $this->chennai);
    $this->giveRoles($teacher, $this->chennai, ['class_teacher']);
    $senthil = $this->signIn(self::HOST_CHENNAI, '9840022222');
    $senthil->get("/api/v1/documents/{$document->ulid}")->assertForbidden();
    $senthil->post("/api/v1/documents/{$document->ulid}/cancel", ['reason' => 'x'])->assertForbidden();

    $priya = $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example');
    $priya->post("/api/v1/documents/{$document->ulid}/cancel", [])->assertStatus(422)->assertJsonValidationErrors('reason');
    $priya->post("/api/v1/documents/{$document->ulid}/cancel", ['reason' => 'Issued in the wrong name'])->assertOk()
        ->assertJsonPath('data.status', 'cancelled')
        ->assertJsonPath('data.cancel_reason', 'Issued in the wrong name');
    $priya->post("/api/v1/documents/{$document->ulid}/cancel", ['reason' => 'Again'])->assertStatus(422);

    $this->browser(self::HOST_CHENNAI)->get("/api/v1/verify/{$code}")->assertOk()
        ->assertJsonPath('data.status', 'cancelled')
        ->assertJsonPath('data.cancelled_on', '2026-12-07');

    // The PDF stays available to those allowed; the record is in the log.
    $priya->get("/api/v1/documents/{$document->ulid}/pdf")->assertOk();
    expect(AuditLog::on('owner')->where('subject_type', 'generated_document')->pluck('event')->all())->toBe(['generated_document.created', 'generated_document.updated']);

    // The application cannot change what was printed, or delete the record.
    expect(fn () => app(Tenancy::class)->run(TenantContext::school($this->chennai->organization_id, $this->chennai->id), fn () => GeneratedDocument::query()->whereKey($document->id)->update(['holder_name' => 'Someone else'])))
        ->toThrow(QueryException::class);
    expect(fn () => app(Tenancy::class)->run(TenantContext::school($this->chennai->organization_id, $this->chennai->id), fn () => GeneratedDocument::query()->whereKey($document->id)->delete()))
        ->toThrow(QueryException::class);
});

it('draws a document again from its template version and data when its type keeps no file', function () {
    DocumentTypes::define(new DocumentType(
        key: 'test.slip',
        label: 'Gate pass',
        fields: [new DataField('student.name', 'Student name', 'Kavya Murugan')],
        templateDirectory: base_path('tests/Support/documents/test-certificate'),
        viewPermission: 'documents.template.view',
        issuePermission: 'documents.template.edit',
        keepFile: false,
    ));
    $context = TenantContext::school($this->chennai->organization_id, $this->chennai->id)->withUser($this->priya->id);

    $document = app(Tenancy::class)->run($context, function () {
        app(Documents::class)->publish(DocumentTypes::get('test.slip'), 'en', 'Gate pass', '<p>Gate pass {{ document.number }} for {{ student.name }}</p>', null, new Paper('A5'));

        return app(Documents::class)->generate('test.slip', ProbeNote::query()->create(['body' => 'x']), ['student' => ['name' => 'Arjun Pillai']], 'GP/0001', 'Arjun Pillai');
    });
    expect($document->file_id)->toBeNull()->and($document->template_version)->toBe(1);

    // A newer layout does not change a document already issued.
    app(Tenancy::class)->run($context, fn () => app(Documents::class)->publish(DocumentTypes::get('test.slip'), 'en', 'Gate pass', '<p>NEW {{ student.name }}</p>', null, new Paper));

    $this->gotenberg->bodies = [];
    $pdf = $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example')->get("/api/v1/documents/{$document->ulid}/pdf")->assertOk()->getContent();
    expect($pdf)->toStartWith('%PDF')
        ->and($this->gotenberg->bodies)->toBe(['<p>Gate pass GP/0001 for Arjun Pillai</p>']);
});

it('lets a school publish its own layout as a new version, preview it, and go back to the default', function () {
    $priya = $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example');

    $types = collect($priya->get('/api/v1/document-templates')->assertOk()->json('data'));
    expect($types->firstWhere('key', 'test.certificate')['languages'])->toBe([
        ['language' => 'en', 'customised' => false, 'version' => null, 'has_default' => true],
        ['language' => 'ta', 'customised' => false, 'version' => null, 'has_default' => false],
        ['language' => 'hi', 'customised' => false, 'version' => null, 'has_default' => true],
    ]);

    $shown = $priya->get('/api/v1/document-templates/test.certificate/en')->assertOk()
        ->assertJsonPath('data.customised', false)
        ->assertJsonPath('data.paper', ['size' => 'A4', 'orientation' => 'portrait', 'margin_mm' => 15])
        ->json('data');
    expect($shown['html'])->toContain('{{ school.name }}')
        ->and(collect($shown['fields'])->pluck('path')->all())->toContain('student.name', 'fee.lines', 'school.name', 'document.verification_url')
        ->and(collect($shown['fields'])->firstWhere('path', 'school.name')['sample'])->toBe('Sri Vidya Matriculation School, Chennai');

    $layout = ['name' => 'Fee certificate (2026)', 'html' => '<h2>{{ school.name }}</h2><p>{{ student.name }}: {{ fee.amount|inr }}</p>', 'css' => 'h2 { color: #123; }', 'paper' => ['size' => 'A5', 'orientation' => 'landscape', 'margin_mm' => 10]];

    // A mistake is shown with its line, and nothing is published.
    $priya->post('/api/v1/document-templates/test.certificate/en', [...$layout, 'html' => "<p>ok</p>\n<p>{{ student.nmae }}</p>"])
        ->assertStatus(422)->assertJsonPath('errors.html.0', fn ($m) => str_starts_with($m, 'The template has a mistake on line 2:'));
    $priya->post('/api/v1/document-templates/test.certificate/en', [...$layout, 'html' => '{{ range(1,2) }}'])->assertStatus(422)->assertJsonValidationErrors('html');
    $priya->post('/api/v1/document-templates/test.certificate/en', [...$layout, 'paper' => ['size' => 'B5', 'orientation' => 'portrait', 'margin_mm' => 99]])
        ->assertStatus(422)->assertJsonValidationErrors(['paper.size', 'paper.margin_mm']);

    $priya->post('/api/v1/document-templates/test.certificate/en', $layout)->assertOk()
        ->assertJsonPath('data.customised', true)->assertJsonPath('data.version', 1)->assertJsonPath('data.paper.size', 'A5');
    $priya->post('/api/v1/document-templates/test.certificate/en', [...$layout, 'html' => '<h2>{{ school.name }}</h2>'])->assertOk()
        ->assertJsonPath('data.version', 2)
        ->assertJsonPath('data.history.0', fn ($h) => $h['version'] === 2 && $h['active'] === true)
        ->assertJsonPath('data.history.1', fn ($h) => $h['version'] === 1 && $h['active'] === false);

    // Only this school's rows were written.
    expect(DB::connection('owner')->table('document_templates')->where('school_id', $this->chennai->id)->count())->toBe(2);

    $priya->post('/api/v1/document-templates/test.certificate/en/reset')->assertOk()->assertJsonPath('data.customised', false);
    $priya->post('/api/v1/document-templates/test.certificate/ta/reset')->assertStatus(422);
    expect(DB::connection('owner')->table('document_templates')->where('is_active', true)->count())->toBe(0)
        ->and(AuditLog::on('owner')->where('subject_type', 'document_template')->count())->toBeGreaterThanOrEqual(3);

    $priya->get('/api/v1/document-templates/nothing.here/en')->assertNotFound();
    $priya->get('/api/v1/document-templates/test.certificate/fr')->assertNotFound();
});

it('previews an unpublished layout as a PDF with the sample data', function () {
    $pdf = $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example')
        ->post('/api/v1/document-templates/test.certificate/en/preview', [
            'html' => '<p>{{ student.name }} paid {{ fee.amount|inr }} — {{ document.number }}</p>',
            'paper' => ['size' => 'A4', 'orientation' => 'portrait', 'margin_mm' => 15],
        ])->assertOk()->assertHeader('Content-Type', 'application/pdf')->getContent();

    expect($pdf)->toStartWith('%PDF')
        ->and($this->gotenberg->last())->toBe('<p>Kavya Murugan paid ₹45,250.00 — SAMPLE/0001</p>');
    expect(DB::connection('owner')->table('document_templates')->count())->toBe(0)
        ->and(DB::connection('owner')->table('generated_documents')->count())->toBe(0);
});

it('keeps templates to those allowed to see and change them', function () {
    $teacher = $this->makeUser('Senthil Kumar', '9840022222');
    $this->grant($teacher, MemberType::Staff, school: $this->chennai);
    $this->giveRoles($teacher, $this->chennai, ['class_teacher']);
    $vice = $this->makeUser('Meena Sundaram', '9840033333');
    $this->grant($vice, MemberType::Staff, school: $this->chennai);
    $this->giveRoles($vice, $this->chennai, ['vice_principal']);

    $this->signIn(self::HOST_CHENNAI, '9840022222')->get('/api/v1/document-templates')->assertForbidden();
    $meena = $this->signIn(self::HOST_CHENNAI, '9840033333');
    $meena->get('/api/v1/document-templates/test.certificate/en')->assertOk();
    $meena->post('/api/v1/document-templates/test.certificate/en', ['name' => 'x', 'html' => 'x', 'paper' => ['size' => 'A4', 'orientation' => 'portrait', 'margin_mm' => 15]])->assertForbidden();
    $meena->post('/api/v1/document-templates/test.certificate/en/preview', ['html' => 'x', 'paper' => ['size' => 'A4', 'orientation' => 'portrait', 'margin_mm' => 15]])->assertForbidden();
});

it('refuses browser uploads of issued documents, and puts only this school\'s clean pictures into a page', function () {
    $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example')
        ->post('/api/v1/files', ['category' => 'documents.issued', 'name' => 'receipt.pdf', 'size' => 1000, 'mime' => 'application/pdf'])
        ->assertForbidden();

    FileCategories::define(new FileCategory('test.logo', ['image/png' => ['png']], 1_000_000));
    $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==');
    $chennai = TenantContext::school($this->chennai->organization_id, $this->chennai->id)->withUser($this->priya->id);

    $logo = app(Tenancy::class)->run($chennai, fn () => app(FileStorage::class)->storeGenerated(FileCategories::get('test.logo'), 'logo.png', $png, 'image/png', $this->priya->id));

    expect(app(Tenancy::class)->run($chennai, fn () => app(FileStorage::class)->inlineImage($logo->ulid)))->toBe('data:image/png;base64,'.base64_encode($png))
        ->and(app(Tenancy::class)->run($chennai, fn () => (new TemplateRenderer)->render('{{ logo|image(60) }}', ['logo' => $logo->ulid])))->toContain('<img src="data:image/png;base64,')
        ->and(app(Tenancy::class)->run(TenantContext::school($this->madurai->organization_id, $this->madurai->id), fn () => app(FileStorage::class)->inlineImage($logo->ulid)))->toBeNull();

    // Nor a picture still waiting for its scan.
    DB::connection('owner')->table('files')->where('id', $logo->id)->update(['scan_status' => 'pending']);
    expect(app(Tenancy::class)->run($chennai, fn () => app(FileStorage::class)->inlineImage($logo->ulid)))->toBeNull();

    // The server refuses what the category does not take.
    expect(fn () => app(Tenancy::class)->run($chennai, fn () => app(FileStorage::class)->storeGenerated(FileCategories::get('test.logo'), 'x.pdf', '%PDF-1.4', 'application/pdf', $this->priya->id)))
        ->toThrow(LogicException::class);
});

it('refuses a document type that declares a built-in name', function () {
    DocumentTypes::define(new DocumentType('test.bad', 'Bad', [new DataField('school.name', 'School', 'x')], base_path('tests'), 'a', 'b'));
})->throws(InvalidArgumentException::class);
