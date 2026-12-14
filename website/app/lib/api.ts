const configuredApiBase = process.env.NEXT_PUBLIC_API_URL || 'http://127.0.0.1:8000';

function resolvedApiBase(): string {
  if (typeof window === 'undefined') return configuredApiBase;
  try {
    const url = new URL(configuredApiBase);
    if ((url.hostname === 'localhost' || url.hostname === '127.0.0.1') && (window.location.hostname === 'localhost' || window.location.hostname === '127.0.0.1')) {
      url.hostname = window.location.hostname;
    }
    return url.toString().replace(/\/$/, '');
  } catch {
    return configuredApiBase;
  }
}

function backendError(error: unknown, path: string): Error {
  if (error instanceof TypeError && /fetch|network/i.test(error.message)) {
    return new Error(`Unable to reach the EDUCORE backend at ${resolvedApiBase()}${path}. Confirm Laravel is running on port 8000 and PostgreSQL is ready.`);
  }
  return error instanceof Error ? error : new Error('The EDUCORE backend request failed.');
}

export function backendResponseError(status: number, body: unknown, path: string): Error {
  const record = body && typeof body === 'object' ? body as { message?: unknown } : {};
  const message = typeof record.message === 'string' ? record.message : '';
  if (status === 401) return new Error(message || 'Your session has expired. Please sign in again.');
  if (status === 403) return new Error(message || 'You are not authorized to perform this action.');
  if (status === 419) return new Error('The CSRF session expired. Refresh the page and try again.');
  if (status === 422) return new Error(message || 'Please correct the submitted information.');
  if (status === 500) return new Error('The EDUCORE backend failed while processing this request.');
  if (status === 503) return new Error('The EDUCORE backend or database is temporarily unavailable.');
  return new Error(message || `Request to ${path} failed (HTTP ${status}).`);
}

function xsrfCookie(): string {
  return decodeURIComponent(document.cookie.split('; ').find((cookie) => cookie.startsWith('XSRF-TOKEN='))?.split('=')[1] || '');
}

/** Use the same stateful Sanctum contract for every browser mutation. */
export async function apiFetch(path: string, options: RequestInit = {}): Promise<Response> {
  const headers = new Headers(options.headers || {});
  const apiBase = resolvedApiBase();
  try {
    if (options.method && !['GET', 'HEAD', 'OPTIONS'].includes(options.method.toUpperCase())) {
      await fetch(apiBase + '/sanctum/csrf-cookie', { credentials: 'include' });
      const token = xsrfCookie();
      if (!token) throw new Error('The EDUCORE CSRF cookie was not received. Use the same localhost or 127.0.0.1 hostname for the website and API.');
      headers.set('X-XSRF-TOKEN', token);
    }
    return await fetch(apiBase + path, { ...options, credentials: 'include', headers });
  } catch (error) {
    throw backendError(error, path);
  }
}

export async function apiJson<T = Record<string, unknown>>(path: string, options: RequestInit = {}): Promise<T> {
  const response = await apiFetch(path, options);
  const body = await response.json().catch(() => ({}));
  if (!response.ok) throw backendResponseError(response.status, body, path);
  return body as T;
}

export { configuredApiBase as apiBase };
