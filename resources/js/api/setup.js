import client from './client';

/** The setup wizard's steps, each with its required and recommended parts (decision 82). */
export async function fetchSetup() {
    return (await client.get('/setup')).data.data;
}

/** Marks a step done once its required parts are in; the school's checklist item moves forward. */
export async function completeSetupStep(key) {
    return (await client.post(`/setup/steps/${key}/complete`)).data.data;
}
