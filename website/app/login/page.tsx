'use client';

import Link from 'next/link';
import { FormEvent, useState } from 'react';

const apiBase = process.env.NEXT_PUBLIC_API_URL || 'http://127.0.0.1:8000';

export default function AdminLogin() {
  const [error, setError] = useState('');
  const [busy, setBusy] = useState(false);

  async function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    setBusy(true);
    setError('');
    const form = new FormData(event.currentTarget);
    try {
      await fetch(apiBase + '/sanctum/csrf-cookie', { credentials: 'include' });
      const xsrf = decodeURIComponent(document.cookie.split('; ').find((cookie) => cookie.startsWith('XSRF-TOKEN='))?.split('=')[1] || '');
      const response = await fetch(apiBase + '/api/v1/auth/login', {
        method: 'POST',
        credentials: 'include',
        headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-XSRF-TOKEN': xsrf },
        body: JSON.stringify(Object.fromEntries(form)),
      });
      const body = await response.json();
      if (response.status === 202 && body.code === 'MFA_REQUIRED') { window.location.href = '/mfa?challenge=' + encodeURIComponent(body.data.challenge_id); return; }
      if (!response.ok) throw new Error(body.message || 'Unable to sign in.');
      window.location.href = process.env.NEXT_PUBLIC_ADMIN_APP_URL || 'http://localhost:5173/';
    } catch (reason) {
      setError(reason instanceof Error ? reason.message : 'Unable to connect to EDUCORE.');
    } finally {
      setBusy(false);
    }
  }

  return <main className="standalone-auth"><form onSubmit={submit}><p className="eyebrow">EDUCORE ADMINISTRATION</p><h1>Sign in</h1><p>Access the workspace assigned to your administrator account.</p><label>Email address<input name="email" type="email" required /></label><label>Password<input name="password" type="password" required /></label>{error && <div className="form-error">{error}</div>}<button className="button" disabled={busy}>{busy ? 'Signing in…' : 'Sign in'}</button><Link href="/forgot-password">Forgot password?</Link></form></main>;
}
