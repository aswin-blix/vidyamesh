<?php

namespace App\Modules\Students\Enums;

/** The 21 disabilities of the Rights of Persons with Disabilities Act 2016, as UDISE+ asks for a CWSN student. */
enum CwsnType: string
{
    case Blindness = 'blindness';
    case LowVision = 'low_vision';
    case LeprosyCured = 'leprosy_cured';
    case Hearing = 'hearing';
    case Locomotor = 'locomotor';
    case Dwarfism = 'dwarfism';
    case Intellectual = 'intellectual';
    case MentalIllness = 'mental_illness';
    case Autism = 'autism';
    case CerebralPalsy = 'cerebral_palsy';
    case MuscularDystrophy = 'muscular_dystrophy';
    case ChronicNeurological = 'chronic_neurological';
    case SpecificLearning = 'specific_learning';
    case MultipleSclerosis = 'multiple_sclerosis';
    case SpeechLanguage = 'speech_language';
    case Thalassemia = 'thalassemia';
    case Haemophilia = 'haemophilia';
    case SickleCell = 'sickle_cell';
    case Multiple = 'multiple';
    case AcidAttack = 'acid_attack';
    case Parkinsons = 'parkinsons';
}
