/** What the staff screens choose from (decision 100). Labels are under staff.* in the locales. */
export const GENDERS = ['male', 'female', 'transgender'];
export const TYPES = ['teaching', 'non_teaching'];
export const CLASSIFICATIONS = ['ntt', 'prt', 'tgt', 'pgt', 'other'];

/** +91 98400 12345 */
export function formatMobile(mobile) {
    return mobile ? `${mobile.slice(0, 3)} ${mobile.slice(3, 8)} ${mobile.slice(8)}` : '';
}

/** Decision 101. */
export const QUALIFICATION_KINDS = ['degree', 'teaching_eligibility', 'training'];
export const DOCUMENT_KINDS = ['appointment_letter', 'experience_certificate', 'relieving_letter', 'id_proof', 'address_proof', 'police_verification', 'medical_fitness', 'other'];
