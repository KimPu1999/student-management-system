'use client';

import { FormEvent, useState } from 'react';

const apiBase = process.env.NEXT_PUBLIC_API_URL || 'http://127.0.0.1:8000';

export default function PortalLogin({ role, title, description }: { role: string; title: string; description: string }) {
  const [challengeId, setChallengeId] = useState('');
  const [message, setMessage] = useState('');
  const [error, setError] = useState('');
  const [busy, setBusy] = useState(false);

  async function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault(); setBusy(true); setError(''); setMessage('');
    const values = Object.fromEntries(new FormData(event.currentTarget));
    try {
      const response = await fetch(apiBase + '/api/v1/auth/token', { method: 'POST', headers: { Accept: 'application/json', 'Content-Type': 'application/json' }, body: JSON.stringify({ ...values, device_name: `${role.toLowerCase()}-web` }) });
      const body = await response.json();
      if (response.status === 202 && body.code === 'MFA_REQUIRED') { setChallengeId(body.data.challenge_id); setMessage('Enter the code from your authenticator to finish signing in.'); return; }
      if (!response.ok) throw new Error(body.message || 'Unable to sign in.');
      sessionStorage.setItem('educore_access_token', body.data.token);
      sessionStorage.setItem('educore_portal_role', role);
      setMessage(`${role} portal access granted. Your session is ready.`);
    } catch (reason) { setError(reason instanceof Error ? reason.message : 'Unable to connect to EDUCORE.'); } finally { setBusy(false); }
  }

  async function verifyMfa(event: FormEvent<HTMLFormElement>) {
    event.preventDefault(); setBusy(true); setError(''); setMessage('');
    const code = new FormData(event.currentTarget).get('code');
    try {
      const response = await fetch(apiBase + '/api/v1/auth/mfa/verify', { method: 'POST', headers: { Accept: 'application/json', 'Content-Type': 'application/json' }, body: JSON.stringify({ challenge_id: challengeId, code }) });
      const body = await response.json();
      if (!response.ok) throw new Error(body.message || 'MFA verification failed.');
      sessionStorage.setItem('educore_access_token', body.data.token);
      sessionStorage.setItem('educore_portal_role', role);
      setChallengeId(''); setMessage(`${role} portal access granted. Your session is ready.`);
    } catch (reason) { setError(reason instanceof Error ? reason.message : 'MFA verification failed.'); } finally { setBusy(false); }
  }

  return <section className="portal-login"><div className="portal-login-copy"><p className="eyebrow">{role.toUpperCase()} PORTAL</p><h2>{title}</h2><p>{description}</p></div>{challengeId ? <form onSubmit={verifyMfa}><label>Authenticator code<input name="code" inputMode="numeric" pattern="[0-9]{6}" maxLength={6} required /></label>{error && <div className="form-error">{error}</div>}{message && <div className="form-success">{message}</div>}<button className="button" disabled={busy}>{busy ? 'Verifying…' : 'Verify and continue'}</button></form> : <form onSubmit={submit}><label>Email address<input name="email" type="email" autoComplete="username" required /></label><label>Password<input name="password" type="password" autoComplete="current-password" required /></label>{error && <div className="form-error">{error}</div>}{message && <div className="form-success">{message}</div>}<button className="button" disabled={busy}>{busy ? 'Signing in…' : 'Sign in securely'}</button></form>}</section>;
}
