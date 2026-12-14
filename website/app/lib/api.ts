const configuredApiBase = process.env.NEXT_PUBLIC_API_URL || 'http://localhost:8000';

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
  if (!response.ok) throw new Error(body.message || `Request failed (${response.status})`);
  return body as T;
}

export { configuredApiBase as apiBase };
