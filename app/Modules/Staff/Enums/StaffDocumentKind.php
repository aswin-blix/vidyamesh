<?php

namespace App\Modules\Staff\Enums;

/** The documents a school keeps for a member of staff (decision 101). Aadhaar and PAN card copies are not kinds: they carry the full numbers. */
enum StaffDocumentKind: string
{
    case AppointmentLetter = 'appointment_letter';
    case ExperienceCertificate = 'experience_certificate';
    case RelievingLetter = 'relieving_letter';
    case IdProof = 'id_proof';
    case AddressProof = 'address_proof';
    case PoliceVerification = 'police_verification';
    case MedicalFitness = 'medical_fitness';
    case Other = 'other';
}
