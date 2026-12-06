import client from './client';

/**
 * The school calendar of a year (decision 89): its entries by date, with the school's years, the
 * weekly offs and the working days in `meta`. Without a year: the current year, else the newest.
 * With a class, the working days are that class's.
 */
export async function fetchCalendar(year = null, classId = '') {
    const params = { ...(year ? { year } : {}), ...(classId ? { class: classId } : {}) };
    return (await client.get('/calendar', { params })).data;
}

/** { days: [1 … 7], saturdays: [1 … 5] }: weekdays off every week, and which Saturdays of a month. */
export async function saveWeeklyOffs(year, offs) {
    return (await client.put(`/academic-years/${year}/weekly-offs`, offs)).data.data;
}

/** { kind, title, starts_on, ends_on, classes }: no ends_on for one day, no classes for the whole school. */
export async function addCalendarEntry(year, entry) {
    return (await client.post(`/academic-years/${year}/calendar`, entry)).data.data;
}

export async function updateCalendarEntry(id, entry) {
    return (await client.put(`/calendar/${id}`, entry)).data.data;
}

export async function cancelCalendarEntry(id) {
    return (await client.post(`/calendar/${id}/cancel`)).data.data;
}

/** Adds the usual holidays of the year the school ticked (decision 91), by key; answers those added. */
export async function addUsualHolidays(year, keys) {
    return (await client.post(`/academic-years/${year}/calendar/usual-holidays`, { keys })).data.data;
}
