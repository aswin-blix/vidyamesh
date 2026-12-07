/** What the staff screens choose from (decision 100). Labels are under staff.* in the locales. */
export const GENDERS = ['male', 'female', 'transgender'];
export const TYPES = ['teaching', 'non_teaching'];
export const CLASSIFICATIONS = ['ntt', 'prt', 'tgt', 'pgt', 'other'];

/** +91 98400 12345 */
export function formatMobile(mobile) {
    return mobile ? `${mobile.slice(0, 3)} ${mobile.slice(3, 8)} ${mobile.slice(8)}` : '';
}
