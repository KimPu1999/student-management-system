export function backendConnectionError(error: unknown, endpoint = '/api'): Error {
  if (error instanceof TypeError && /fetch|network/i.test(error.message)) {
    return new Error(`Unable to reach the EDUCORE backend for ${endpoint}. Confirm Laravel is running on port 8000 and PostgreSQL is ready.`);
  }
  return error instanceof Error ? error : new Error('The EDUCORE backend request failed.');
}

export function backendResponseError(status: number, body: unknown, endpoint = '/api'): Error {
  const record = body && typeof body === 'object' ? body as { message?: unknown } : {};
  const message = typeof record.message === 'string' ? record.message : '';
  if (status === 401) return new Error(message || 'Your session has expired. Please sign in again.');
  if (status === 403) return new Error(message || 'You are not authorized to perform this action.');
  if (status === 419) return new Error('The CSRF session expired. Refresh the page and try again.');
  if (status === 422) return new Error(message || 'Please correct the highlighted validation errors.');
  if (status === 500) return new Error('The EDUCORE backend failed while processing this request. Check Laravel logs.');
  if (status === 503) return new Error('The EDUCORE backend or database is temporarily unavailable. Try again shortly.');
  return new Error(message || `Request to ${endpoint} failed (HTTP ${status}).`);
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
