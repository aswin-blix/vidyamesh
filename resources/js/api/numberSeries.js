import client from './client';

/** The school's number series, such as admission numbers, each with an example of the next number. */
export async function fetchNumberSeries() {
    return (await client.get('/number-series')).data.data;
}

/** { prefix, suffix, padding, reset_rule, next_value? }: the next number only moves forward. */
export async function updateNumberSeries(key, series) {
    return (await client.put(`/number-series/${key}`, series)).data.data;
}
