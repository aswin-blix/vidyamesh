import client from './client';

/**
 * The school's students (decision 90). A list is of one academic year: without `year`, the
 * current one. Filters: `class`, `section`, `search` (name, name in the regional language, or the
 * exact admission number), `page`.
 */
export async function fetchStudents(params = {}) {
    return (await client.get('/students', { params })).data;
}

/** The years with their sections (for filters and admission), and the states for the address. */
export async function fetchStudentChoices() {
    return (await client.get('/students/choices')).data.data;
}

export async function fetchStudent(id) {
    return (await client.get(`/students/${id}`)).data.data;
}

/** Admits a student into `section`; leave `admission_no` empty for the next number of the series. */
export async function admitStudent(student) {
    return (await client.post('/students', student)).data.data;
}

export async function updateStudent(id, student) {
    return (await client.put(`/students/${id}`, student)).data.data;
}
