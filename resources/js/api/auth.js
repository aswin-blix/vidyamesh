import client from './client';

/**
 * @typedef {Object} Membership
 * @property {string} id
 * @property {'platform'|'organization'|'staff'|'guardian'|'student'} type
 * @property {{id: string, name: string}|null} organization
 * @property {{id: string, name: string, name_local: string|null}|null} school
 * @property {string|null} host the address this membership is used at
 */

/**
 * @typedef {Object} Me
 * @property {string} id
 * @property {string} name
 * @property {string|null} mobile
 * @property {string|null} email
 * @property {string} locale
 * @property {boolean} two_factor_enabled
 * @property {string|null} active_membership
 * @property {string[]} permissions what the active membership allows here
 * @property {boolean} two_factor_required
 * @property {Object<string, boolean>} features what is switched on (config/features.php)
 * @property {Membership[]} memberships
 */

/**
 * @typedef {Object} SignInResult
 * @property {Me} [data] present when signed in
 * @property {boolean} [two_factor] present when an authenticator code is needed
 * @property {string} [challenge]
 */

/** @returns {Promise<{scope: string, organization: object|null, school: object|null}>} */
export async function fetchWorkspace() {
    return (await client.get('/workspace')).data.data;
}

/** @returns {Promise<SignInResult>} */
export async function signInWithPassword(login, password) {
    return (await client.post('/auth/login', { login, password })).data;
}

export async function requestCode(mobile) {
    return (await client.post('/auth/otp/request', { mobile })).data;
}

/** @returns {Promise<SignInResult>} */
export async function signInWithCode(mobile, code) {
    return (await client.post('/auth/otp/verify', { mobile, code })).data;
}

/** @returns {Promise<SignInResult>} */
export async function completeTwoFactor(challenge, { code = null, recoveryCode = null }) {
    return (await client.post('/auth/two-factor', { challenge, code, recovery_code: recoveryCode })).data;
}

/** @returns {Promise<Me>} */
export async function fetchMe() {
    return (await client.get('/me')).data.data;
}

export async function signOut() {
    await client.post('/auth/logout');
}

/** @returns {Promise<Me>} */
export async function switchMembership(membershipId) {
    return (await client.post('/auth/switch', { membership: membershipId })).data.data;
}

/** @returns {Promise<string>} the address to go to */
export async function startHandoff(membershipId) {
    return (await client.post('/auth/handoff', { membership: membershipId })).data.url;
}

/** @returns {Promise<SignInResult>} the target school may still ask for a two-step code */
export async function redeemHandoff(token) {
    return (await client.post('/auth/handoff/redeem', { token })).data;
}

/** Arriving from the console's "Sign in as" link (decision 76). @returns {Promise<SignInResult>} */
export async function redeemImpersonation(token) {
    return (await client.post('/auth/impersonation/redeem', { token })).data;
}

/** Ends the support session here. @returns {Promise<string>} the console's address to go back to */
export async function exitImpersonation() {
    return (await client.post('/auth/impersonation/exit')).data.url;
}

export async function forgotPassword(login) {
    return (await client.post('/auth/password/forgot', { login })).data;
}

export async function resetPassword(token, password, passwordConfirmation) {
    return (await client.post('/auth/password/reset', { token, password, password_confirmation: passwordConfirmation })).data;
}

export async function fetchDevices() {
    return (await client.get('/auth/devices')).data.data;
}

export async function signOutDevice(deviceId) {
    await client.delete(`/auth/devices/${deviceId}`);
}

export async function signOutOtherDevices() {
    return (await client.delete('/auth/devices/others')).data;
}

/** Step 1: returns the secret to put in an authenticator app. */
export async function startTwoFactor(password) {
    return (await client.post('/auth/2fa/enable', { password })).data;
}

/** Step 2: a code from the app turns it on. Returns recovery codes, shown once. */
export async function confirmTwoFactor(code) {
    return (await client.post('/auth/2fa/confirm', { code })).data.recovery_codes;
}

export async function disableTwoFactor(password) {
    await client.post('/auth/2fa/disable', { password });
}

export async function newRecoveryCodes(password) {
    return (await client.post('/auth/2fa/recovery-codes', { password })).data.recovery_codes;
}
