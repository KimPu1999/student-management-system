export function backendConnectionError(error: unknown, endpoint = '/api'): Error {
  if (error instanceof TypeError && /fetch|network/i.test(error.message)) {
    return new Error(`Unable to reach the EDUCORE backend for ${endpoint}. Confirm Laravel is running on port 8000 and PostgreSQL is ready.`);
  }
  return error instanceof Error ? error : new Error('The EDUCORE backend request failed.');
}

export async function fetchBackend(input: RequestInfo | URL, init?: RequestInit): Promise<Response> {
  try {
    return await fetch(input, init);
  } catch (error) {
    throw backendConnectionError(error, typeof input === 'string' ? input : '/api');
  }
}

export async function ensureCsrf(headers: Headers): Promise<void> {
  await fetchBackend('/sanctum/csrf-cookie', { credentials: 'include' });
  const token = decodeURIComponent(document.cookie.split('; ').find((cookie) => cookie.startsWith('XSRF-TOKEN='))?.split('=')[1] || '');
  if (!token) throw new Error('The EDUCORE CSRF cookie was not received. Use the same localhost or 127.0.0.1 hostname for the frontend and API.');
  headers.set('X-XSRF-TOKEN', token);
}
