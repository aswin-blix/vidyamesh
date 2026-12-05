import { createHmac } from 'node:crypto';
import { readFileSync, existsSync } from 'node:fs';
import { expect } from '@playwright/test';
import { LOG_FILE, PASSWORD, schoolUrl } from './env.js';

export async function signInWithPassword(page, slug, login, password = PASSWORD) {
    await page.goto(schoolUrl(slug, '/sign-in'));
    await page.getByLabel('Mobile number or email').fill(login);
    await page.getByLabel('Password', { exact: true }).fill(password);
    await page.getByRole('button', { name: 'Sign in' }).click();
}

/** The last sign-in code texted to this number, read from the e2e server's log. */
export async function lastOtp(mobileEnding) {
    let code = null;
    await expect.poll(() => {
        if (!existsSync(LOG_FILE)) return null;
        const lines = readFileSync(LOG_FILE, 'utf8').split('\n').filter((l) => l.includes(mobileEnding));
        code = lines.at(-1)?.match(/(\d{6}) is your Vidyamesh sign-in code/)?.[1] ?? null;
        return code;
    }, { timeout: 10_000 }).not.toBeNull();
    return code;
}

/** The last sign-up code texted to this number (decision 74). */
export async function lastSignUpCode(mobileEnding) {
    let code = null;
    await expect.poll(() => {
        if (!existsSync(LOG_FILE)) return null;
        const lines = readFileSync(LOG_FILE, 'utf8').split('\n').filter((l) => l.includes(mobileEnding));
        code = lines.at(-1)?.match(/(\d{6}) is your code to confirm this number/)?.[1] ?? null;
        return code;
    }, { timeout: 10_000 }).not.toBeNull();
    return code;
}

/**
 * The last link matching the pattern in an email the e2e server wrote to its log. Plain-text
 * bodies are searched as they are; a body sent as quoted-printable only after undoing its soft
 * line breaks and =XX escapes (undoing them on plain text would break a token such as "=30…").
 */
export async function lastMailLink(pattern) {
    let link = null;
    const last = (text) => [...text.matchAll(new RegExp(pattern.source, 'g'))].at(-1)?.[0] ?? null;
    await expect.poll(() => {
        if (!existsSync(LOG_FILE)) return null;
        const raw = readFileSync(LOG_FILE, 'utf8');
        link = last(raw) ?? last(raw.replace(/=\r?\n/g, '').replace(/=([0-9A-F]{2})/g, (_, hex) => String.fromCharCode(parseInt(hex, 16))));
        return link;
    }, { timeout: 10_000 }).not.toBeNull();
    return link;
}

function base32Decode(text) {
    const alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    let bits = '';
    for (const char of text.replace(/=+$/, '').toUpperCase()) {
        bits += alphabet.indexOf(char).toString(2).padStart(5, '0');
    }
    const bytes = [];
    for (let i = 0; i + 8 <= bits.length; i += 8) bytes.push(parseInt(bits.slice(i, i + 8), 2));
    return Buffer.from(bytes);
}

/** A six-digit authenticator code (RFC 6238, SHA-1, 30-second steps). */
export function totp(secret, time = Date.now()) {
    const counter = Buffer.alloc(8);
    counter.writeBigUInt64BE(BigInt(Math.floor(time / 1000 / 30)));
    const hmac = createHmac('sha1', base32Decode(secret)).update(counter).digest();
    const offset = hmac[hmac.length - 1] & 0x0f;
    const value = (hmac.readUInt32BE(offset) & 0x7fffffff) % 1_000_000;
    return String(value).padStart(6, '0');
}

export async function signOut(page) {
    await page.getByRole('button', { name: 'Your account and settings' }).click();
    await page.locator('.dropdown-menu').getByRole('button', { name: 'Sign out' }).click();
    // The screen moves to the sign-in page once the server has ended the session.
    await expect(page).toHaveURL(/\/sign-in/);
}
