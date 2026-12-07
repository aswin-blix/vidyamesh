<?php

namespace App\Modules\Students\Http\Controllers;

use App\Modules\Students\Actions\PrintRegisters;
use App\Modules\Students\Http\Requests\PrintRegisterRequest;
use Illuminate\Http\Response;

/** The Admission and Withdrawal Register and the TC register, printed for a period (decision 109). */
class RegisterController
{
    public function __construct(private readonly PrintRegisters $registers) {}

    public function admissions(PrintRegisterRequest $request): Response
    {
        [$from, $to, $language] = $this->period($request);

        return $this->pdf($this->registers->admissions($from, $to, $language), "admission-register-{$from}-to-{$to}.pdf");
    }

    public function transferCertificates(PrintRegisterRequest $request): Response
    {
        [$from, $to, $language] = $this->period($request);

        return $this->pdf($this->registers->transferCertificates($from, $to, $language), "tc-register-{$from}-to-{$to}.pdf");
    }

    /** @return array{0: string, 1: string, 2: string} */
    private function period(PrintRegisterRequest $request): array
    {
        return [(string) $request->validated('from'), (string) $request->validated('to'), (string) $request->validated('language')];
    }

    private function pdf(string $pdf, string $name): Response
    {
        return new Response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$name.'"',
            'Cache-Control' => 'no-store',
        ]);
    }
}
