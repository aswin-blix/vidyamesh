import client from './client';

/** The school's academic years with their terms, newest first (decision 81). */
export async function fetchAcademicYears() {
    return (await client.get('/academic-years')).data;
}

/** Terms travel with their year: a known term carries its id, one left out is removed. */
export async function createAcademicYear(year) {
    return (await client.post('/academic-years', year)).data.data;
}

export async function updateAcademicYear(id, year) {
    return (await client.put(`/academic-years/${id}`, year)).data.data;
}

export async function activateAcademicYear(id) {
    return (await client.post(`/academic-years/${id}/activate`)).data.data;
}

export async function makeAcademicYearCurrent(id) {
    return (await client.post(`/academic-years/${id}/make-current`)).data.data;
}

export async function closeAcademicYear(id) {
    return (await client.post(`/academic-years/${id}/close`)).data.data;
}
