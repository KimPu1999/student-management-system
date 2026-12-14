'use client';

import Link from 'next/link';
import { FormEvent, useState } from 'react';
import { apiFetch, backendResponseError } from '../lib/api';

export default function MfaPage() {
  const [message, setMessage] = useState(''); const [error, setError] = useState(''); const [busy, setBusy] = useState(false);
  async function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault(); const form = event.currentTarget; if (!(form instanceof HTMLFormElement)) return; if (busy) return; setBusy(true); setMessage(''); setError('');
    const query = new URLSearchParams(window.location.search); const code = new FormData(form).get('code');
    try { const response = await apiFetch('/api/v1/auth/mfa/verify', { method: 'POST', credentials: 'include', headers: { Accept: 'application/json', 'Content-Type': 'application/json' }, body: JSON.stringify({ challenge_id: query.get('challenge') || '', code }) }); const body = await response.json().catch(() => ({})); if (!response.ok) throw backendResponseError(response.status, body, '/api/v1/auth/mfa/verify'); if (body.data?.user) { window.location.href = (process.env.NEXT_PUBLIC_ADMIN_APP_URL || 'http://127.0.0.1:5173') + '/dashboard'; return; } if (body.data?.token) sessionStorage.setItem('educore_access_token', body.data.token); setMessage('Verification complete. Your secure session is ready.'); }
    catch (reason) { setError(reason instanceof Error ? reason.message : 'MFA verification failed.'); } finally { setBusy(false); }
  }
  return <main className="standalone-auth"><form onSubmit={submit}><p className="eyebrow">MULTI-FACTOR AUTHENTICATION</p><h1>Verify your sign-in</h1><p>Enter the six-digit code from your authenticator app.</p><label>Authenticator code<input name="code" inputMode="numeric" pattern="[0-9]{6}" maxLength={6} required /></label>{error && <div className="form-error">{error}</div>}{message && <div className="form-success">{message}</div>}<button type="submit" className="button" disabled={busy}>{busy ? 'Verifying…' : 'Verify and continue'}</button><Link href="/login">Return to sign in</Link></form></main>;
}
