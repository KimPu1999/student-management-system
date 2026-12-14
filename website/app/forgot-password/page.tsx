'use client';

import Link from 'next/link';
import { FormEvent, useState } from 'react';
import { apiFetch } from '../lib/api';

export default function ForgotPassword() {
  const [message, setMessage] = useState('');
  const [error, setError] = useState('');
  const [busy, setBusy] = useState(false);
  async function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault(); const form = event.currentTarget; if (!(form instanceof HTMLFormElement)) return; if (busy) return; setBusy(true); setMessage(''); setError('');
    try {
      const email = new FormData(form).get('email');
      const response = await apiFetch('/api/v1/auth/forgot-password', { method: 'POST', headers: { Accept: 'application/json', 'Content-Type': 'application/json' }, body: JSON.stringify({ email }) });
      const body = await response.json().catch(() => ({}));
      if (!response.ok) throw new Error(body.message || 'Unable to request a reset.');
      setMessage(body.message || 'If the account exists, reset instructions will be sent.');
    } catch (reason) { setError(reason instanceof Error ? reason.message : 'Unable to request a reset.'); }
    finally { setBusy(false); }
  }
  return <main className="standalone-auth"><form onSubmit={submit}><p className="eyebrow">ACCOUNT RECOVERY</p><h1>Reset your password</h1><p>Enter your account email. If it exists, EDUCORE will send reset instructions.</p><label>Email address<input name="email" type="email" required /></label>{error && <div className="form-error">{error}</div>}{message && <div className="form-success">{message}</div>}<button type="submit" className="button" disabled={busy}>{busy ? 'Sending…' : 'Send instructions'}</button><Link href="/login">Return to sign in</Link></form></main>;
}
