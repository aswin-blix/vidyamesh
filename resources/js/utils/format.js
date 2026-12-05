/**
 * Formatting for India (specification, Section 5.5): INR with lakh and crore
 * grouping, dates as DD/MM/YYYY, times shown in IST.
 */

const IST = 'Asia/Kolkata';

/** ₹1,23,456.00 — money arrives from the API as a decimal string, never a float. */
export function formatInr(amount, { paise = true } = {}) {
    if (amount === null || amount === undefined || amount === '') return '';
    const [rupees, fraction = ''] = String(amount).split('.');
    const negative = rupees.startsWith('-');
    const digits = rupees.replace('-', '');
    const grouped = digits.length > 3
        ? `${digits.slice(0, -3).replace(/\B(?=(\d{2})+(?!\d))/g, ',')},${digits.slice(-3)}`
        : digits;
    const decimals = paise ? `.${(fraction + '00').slice(0, 2)}` : '';

    return `${negative ? '-' : ''}₹${grouped}${decimals}`;
}

/** 1,23,456 */
export function formatNumber(value, locale = 'en-IN') {
    return new Intl.NumberFormat(locale).format(value);
}

/** '2026-12-05' → '05/12/2026'. Date-only values are never shifted by time zone. */
export function formatDate(isoDate) {
    if (!isoDate) return '';
    const [year, month, day] = String(isoDate).slice(0, 10).split('-');

    return `${day}/${month}/${year}`;
}

/** An instant (UTC from the API) shown in IST: '05/12/2026, 9:04 am'. */
export function formatDateTime(isoInstant, locale = 'en-IN') {
    if (!isoInstant) return '';

    return new Intl.DateTimeFormat(locale, {
        day: '2-digit',
        month: '2-digit',
        year: 'numeric',
        hour: 'numeric',
        minute: '2-digit',
        timeZone: IST,
    }).format(new Date(isoInstant));
}

/** Today's date in IST as 'YYYY-MM-DD'. */
export function todayIso() {
    return new Intl.DateTimeFormat('en-CA', { timeZone: IST }).format(new Date());
}

/**
 * '05/12/2026' (also 5/12/2026, 05-12-2026, 05.12.2026) → '2026-12-05', or null if it is not a real date.
 */
export function parseDate(text) {
    const match = String(text ?? '').trim().match(/^(\d{1,2})[/.-](\d{1,2})[/.-](\d{4})$/);
    if (!match) return null;

    const [, d, m, y] = match.map(Number);
    const date = new Date(Date.UTC(y, m - 1, d));
    if (date.getUTCFullYear() !== y || date.getUTCMonth() !== m - 1 || date.getUTCDate() !== d) return null;

    return `${y}-${String(m).padStart(2, '0')}-${String(d).padStart(2, '0')}`;
}

/** '12345.5' or '12,345.50' → '12345.50', or null. Kept as a string; never a float. */
export function parseInr(text) {
    const cleaned = String(text ?? '').replace(/[₹,\s]/g, '');
    if (!/^\d{1,12}(\.\d{0,2})?$/.test(cleaned)) return null;
    const [rupees, paise = ''] = cleaned.split('.');

    return `${String(Number(rupees))}.${(paise + '00').slice(0, 2)}`;
}

/** 2048 → '2 KB' */
export function formatBytes(bytes) {
    if (bytes < 1024) return `${bytes} B`;
    if (bytes < 1024 * 1024) return `${Math.round(bytes / 1024)} KB`;

    return `${(bytes / 1024 / 1024).toFixed(1)} MB`;
}
