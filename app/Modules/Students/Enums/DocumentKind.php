<?php

namespace App\Modules\Students\Enums;

/** The certificates a school keeps a copy of (decision 95). An Aadhaar card copy is not one: it carries the full number. */
enum DocumentKind: string
{
    case BirthCertificate = 'birth_certificate';
    case TransferCertificate = 'transfer_certificate';
    case CommunityCertificate = 'community_certificate';
    case IncomeCertificate = 'income_certificate';
    case NativityCertificate = 'nativity_certificate';
    case MarksStatement = 'marks_statement';
    case MedicalCertificate = 'medical_certificate';
    case DisabilityCertificate = 'disability_certificate';
    case Other = 'other';
}
