<?php

namespace App\Modules\Students\Actions;

use App\Modules\Students\StudentsServiceProvider;
use App\Modules\Students\Support\AdmissionRegisterData;
use App\Modules\Students\Support\TcRegisterData;
use App\Platform\Documents\Documents;

/**
 * The statutory registers on paper (decision 109): the Admission and Withdrawal Register and the
 * TC register for a period, drawn from the school's own templates in the language asked for.
 * Nothing is kept; each printing is in the audit log.
 */
final class PrintRegisters
{
    public function __construct(
        private readonly Documents $documents,
        private readonly AdmissionRegisterData $admissions,
        private readonly TcRegisterData $certificates,
    ) {}

    /** @return string the PDF */
    public function admissions(string $from, string $to, string $language): string
    {
        $this->documents->assertPrintable($this->admissions->students($from, $to)->count());
        $data = $this->admissions->build($from, $to, $language);

        return $this->documents->print(StudentsServiceProvider::ADMISSION_REGISTER, $data, $language, count($data['entries']), ['from' => $from, 'to' => $to]);
    }

    /** @return string the PDF */
    public function transferCertificates(string $from, string $to, string $language): string
    {
        $this->documents->assertPrintable($this->certificates->certificates($from, $to)->count());
        $data = $this->certificates->build($from, $to, $language);

        return $this->documents->print(StudentsServiceProvider::TC_REGISTER, $data, $language, count($data['tcs']), ['from' => $from, 'to' => $to]);
    }
}
