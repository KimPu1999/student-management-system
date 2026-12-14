'use client';

import Link from 'next/link';
import { FormEvent, useState } from 'react';
import { apiFetch } from '../lib/api';

export default function ResetPassword() {
  const [message, setMessage] = useState('');
  const [error, setError] = useState('');
  const [busy, setBusy] = useState(false);
  async function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault(); const form = event.currentTarget; if (!(form instanceof HTMLFormElement)) return; if (busy) return; setBusy(true); setMessage(''); setError('');
    try {
      const values = Object.fromEntries(new FormData(form));
      const token = new URLSearchParams(window.location.search).get('token') || '';
      const response = await apiFetch('/api/v1/auth/reset-password', { method: 'POST', headers: { Accept: 'application/json', 'Content-Type': 'application/json' }, body: JSON.stringify({ ...values, token }) });
      const body = await response.json().catch(() => ({}));
      if (!response.ok) throw new Error(body.message || 'This reset link is invalid or expired.');
      setMessage(body.message || 'Your password has been updated.');
    } catch (reason) { setError(reason instanceof Error ? reason.message : 'This reset link is invalid or expired.'); }
    finally { setBusy(false); }
  }
  return <main className="standalone-auth"><form onSubmit={submit}><p className="eyebrow">ACCOUNT RECOVERY</p><h1>Choose a new password</h1><label>Email address<input name="email" type="email" required /></label><label>New password<input name="password" type="password" minLength={8} maxLength={12} required /></label><label>Confirm password<input name="password_confirmation" type="password" minLength={8} maxLength={12} required /></label>{error && <div className="form-error">{error}</div>}{message && <div className="form-success">{message}</div>}<button type="submit" className="button" disabled={busy}>{busy ? 'Updating…' : 'Update password'}</button><Link href="/login">Return to sign in</Link></form></main>;
}
