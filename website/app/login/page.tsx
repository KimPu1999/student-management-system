'use client';

import Link from 'next/link';
import { FormEvent, useState } from 'react';
import { apiFetch } from '../lib/api';

export default function AdminLogin() {
  const [error, setError] = useState('');
  const [busy, setBusy] = useState(false);

  async function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const form = event.currentTarget;
    if (!(form instanceof HTMLFormElement)) return;
    setBusy(true);
    setError('');
    try {
      const response = await apiFetch('/api/v1/auth/login', {
        method: 'POST',
        credentials: 'include',
        headers: { Accept: 'application/json', 'Content-Type': 'application/json' },
        body: JSON.stringify(Object.fromEntries(new FormData(form))),
      });
      const body = await response.json();
      if (response.status === 202 && body.code === 'MFA_REQUIRED') { window.location.href = '/mfa?challenge=' + encodeURIComponent(body.data.challenge_id); return; }
      if (!response.ok) throw new Error(body.message || 'Unable to sign in.');
      window.location.href = process.env.NEXT_PUBLIC_ADMIN_APP_URL || 'http://127.0.0.1:5173/';
    } catch (reason) {
      setError(reason instanceof Error ? reason.message : 'Unable to connect to EDUCORE.');
    } finally {
      setBusy(false);
    }
  }

  return <main className="standalone-auth"><form onSubmit={submit}><p className="eyebrow">EDUCORE ADMINISTRATION</p><h1>Sign in</h1><p>Access the workspace assigned to your administrator account.</p><label>Email address<input name="email" type="email" required /></label><label>Password<input name="password" type="password" minLength={8} maxLength={12} required /></label>{error && <div className="form-error">{error}</div>}<button type="submit" className="button" disabled={busy}>{busy ? 'Signing in…' : 'Sign in'}</button><Link href="/forgot-password">Forgot password?</Link><Link href="/register">Accept an invitation</Link></form></main>;
}
