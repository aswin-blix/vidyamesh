/** The choices of a guardian and a link, as the server accepts them (decision 94). Labels are under `guardians.` in the locales. */

export const RELATIONS = ['father', 'mother', 'guardian', 'other'];

export const INCOME_BANDS = ['below_1l', '1l_3l', '3l_5l', '5l_10l', 'above_10l'];

export const LANGUAGES = ['en', 'ta', 'hi'];

/** An empty guardian, for the form. */
export function blankGuardian(mobile = '') {
    return { full_name: '', name_local: '', mobile, alt_mobile: '', email: '', occupation: '', education: '', income_band: '', language: 'ta', address: { line: '', city: '', state: '', pin_code: '' } };
}

/** A guardian from the server, for the form. */
export function guardianForm(g) {
    const a = g.address ?? {};
    return {
        full_name: g.full_name, name_local: g.name_local ?? '', mobile: g.mobile ?? '', alt_mobile: g.alt_mobile ?? '', email: g.email ?? '',
        occupation: g.occupation ?? '', education: g.education ?? '', income_band: g.income_band ?? '', language: g.language,
        address: { line: a.line ?? '', city: a.city ?? '', state: a.state ?? '', pin_code: a.pin_code ?? '' },
    };
}

/** The form as the server takes it: empty fields as none. */
export function guardianBody(form) {
    const empty = (v) => (v === '' ? null : v);
    const address = Object.fromEntries(Object.entries(form.address).map(([k, v]) => [k, empty(v)]));
    return {
        ...Object.fromEntries(Object.entries(form).filter(([k]) => k !== 'address').map(([k, v]) => [k, empty(v)])),
        address: Object.values(address).some((v) => v !== null) ? address : null,
    };
}

/** A new link: the first guardian of a student becomes the primary contact on the server. */
export function blankLink(relation = '') {
    return { relation, is_primary_contact: false, is_fee_payer: false, lives_with: true, can_pickup: true, custody_restricted: false, restriction_note: '' };
}

/** A mobile number as people read it: +91 98400 12345. */
export function formatMobile(mobile) {
    return mobile ? `${mobile.slice(0, 3)} ${mobile.slice(3, 8)} ${mobile.slice(8)}` : '';
}
