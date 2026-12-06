import client from './client';

/*
| Guardians (decision 94): the school's guardians, matching by mobile number, a guardian's family
| view, and a student's guardians and brothers and sisters.
*/

/** Guardians with a child at this school; `search`: a name or a mobile number; `page`. */
export async function fetchGuardians(params = {}) {
    return (await client.get('/guardians', { params })).data;
}

/** The organization's guardians with this mobile number, each with their children at this school. */
export async function findGuardiansByMobile(mobile) {
    return (await client.get('/guardians/matches', { params: { mobile } })).data;
}

/** The family view: the guardian, their children here and the children's other guardians. */
export async function fetchGuardian(id) {
    return (await client.get(`/guardians/${id}`)).data.data;
}

/** Changing the mobile number also needs `mobile_reason`. */
export async function updateGuardian(id, details) {
    return (await client.put(`/guardians/${id}`, details)).data.data;
}

/** A student's guardians, past guardians, and brothers and sisters. */
export async function fetchStudentFamily(studentId) {
    return (await client.get(`/guardians/students/${studentId}`)).data.data;
}

/** Links `guardian` (an existing one's ID) or `new` (a new guardian's details), with the link's fields. */
export async function addGuardian(studentId, body) {
    return (await client.post(`/guardians/students/${studentId}`, body)).data.data;
}

export async function updateGuardianLink(linkId, link) {
    return (await client.put(`/guardians/links/${linkId}`, link)).data.data;
}

export async function endGuardianLink(linkId, reason) {
    return (await client.post(`/guardians/links/${linkId}/end`, { reason })).data.data;
}

/** A pickup person: `name`, `relation`, `mobile`, `valid_until`, `photo` (a file uploaded into `guardians.pickup_photo`). */
export async function addPickupPerson(studentId, person) {
    return (await client.post(`/guardians/students/${studentId}/pickup`, person)).data.data;
}

export async function updatePickupPerson(personId, person) {
    return (await client.put(`/guardians/pickup/${personId}`, person)).data.data;
}

export async function removePickupPerson(personId, reason) {
    return (await client.post(`/guardians/pickup/${personId}/remove`, { reason })).data.data;
}
