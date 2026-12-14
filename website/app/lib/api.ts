const apiBase = process.env.NEXT_PUBLIC_API_URL || 'http://localhost:8000';

function xsrfCookie(): string {
  return decodeURIComponent(document.cookie.split('; ').find((cookie) => cookie.startsWith('XSRF-TOKEN='))?.split('=')[1] || '');
}

/** Use the same stateful Sanctum contract for every browser mutation. */
export async function apiFetch(path: string, options: RequestInit = {}): Promise<Response> {
  const headers = new Headers(options.headers || {});
  if (options.method && !['GET', 'HEAD', 'OPTIONS'].includes(options.method.toUpperCase())) {
    await fetch(apiBase + '/sanctum/csrf-cookie', { credentials: 'include' });
    const token = xsrfCookie();
    if (token) headers.set('X-XSRF-TOKEN', token);
  }
  return fetch(apiBase + path, { ...options, credentials: 'include', headers });
}

export { apiBase };
