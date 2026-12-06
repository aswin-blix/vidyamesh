/** The choices of a student's profile, as the server accepts them (decision 90). Labels are under `students.` in the locales. */

export const GENDERS = ['male', 'female', 'transgender'];

export const BLOOD_GROUPS = ['A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-'];

export const CATEGORIES = ['general', 'obc', 'sc', 'st', 'ews'];

export const RELIGIONS = ['hindu', 'muslim', 'christian', 'sikh', 'buddhist', 'jain', 'parsi', 'other'];

/** The 21 disabilities of the RPwD Act 2016, as UDISE+ asks. */
export const CWSN = [
    'blindness', 'low_vision', 'leprosy_cured', 'hearing', 'locomotor', 'dwarfism', 'intellectual', 'mental_illness', 'autism',
    'cerebral_palsy', 'muscular_dystrophy', 'chronic_neurological', 'specific_learning', 'multiple_sclerosis', 'speech_language',
    'thalassemia', 'haemophilia', 'sickle_cell', 'multiple', 'acid_attack', 'parkinsons',
];

/** Yes-or-no facts UDISE+ asks about. */
export const FLAGS = ['is_rte', 'is_minority', 'is_bpl', 'is_single_girl_child'];

/** The certificates a school keeps a copy of (decision 95). */
export const DOCUMENT_KINDS = [
    'birth_certificate', 'transfer_certificate', 'community_certificate', 'income_certificate', 'nativity_certificate',
    'marks_statement', 'medical_certificate', 'disability_certificate', 'other',
];
