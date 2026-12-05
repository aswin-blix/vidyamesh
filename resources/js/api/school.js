import client from './client';

/** The school's own profile and branding, with the boards and states to choose from (decision 78). */
export async function fetchSchoolProfile() {
    return (await client.get('/school/profile')).data;
}

export async function updateSchoolProfile(profile) {
    return (await client.put('/school/profile', profile)).data.data;
}

/** @param {{logo: ?string, letterhead: ?string, signature: ?string, stamp: ?string, accent: ?string}} branding file IDs */
export async function updateBranding(branding) {
    return (await client.put('/school/branding', branding)).data.data;
}
