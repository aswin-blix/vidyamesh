import client from './client';

/**
 * Search across the school (decision 99): what each kind of record finds for `q`, grouped as
 * `[{ source, hits: [{ id, title, subtitle, route: { name, params } }] }]`. Only the kinds this
 * person may see (`me.search`); at least two letters.
 */
export async function searchSchool(q) {
    return (await client.get('/search', { params: { q } })).data.data;
}
