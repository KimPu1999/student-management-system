import React, { FormEvent, useEffect, useState } from 'react';

type RecoveryKind = 'forgot-password' | 'reset-password' | 'verify-email' | 'mfa';

async function recoveryApi(path: string, options: RequestInit = {}): Promise<{ message?: string; code?: string; data?: { user?: unknown } }> {
  const headers = new Headers({ Accept: 'application/json', ...(options.headers || {}) });
  if (options.method && !['GET', 'HEAD', 'OPTIONS'].includes(options.method.toUpperCase())) {
    await fetch('/sanctum/csrf-cookie', { credentials: 'include' });
    const token = decodeURIComponent(document.cookie.split('; ').find((cookie) => cookie.startsWith('XSRF-TOKEN='))?.split('=')[1] || '');
    if (token) headers.set('X-XSRF-TOKEN', token);
  }
  const response = await fetch(path, { ...options, credentials: 'include', headers });
  const body = await response.json().catch(() => ({}));
  if (!response.ok) throw new Error(body.message || `Request failed (${response.status})`);
  return body;
}

export function RecoveryPage({ kind, navigate }: { kind: RecoveryKind; navigate: (path: string) => void }) {
  if (kind === 'verify-email') return <VerifyEmailPage navigate={navigate} />;
  if (kind === 'mfa') return <MfaPage navigate={navigate} />;
  return <PasswordRecoveryPage kind={kind} navigate={navigate} />;
}

function AuthFrame({ eyebrow, title, subtitle, children }: { eyebrow: string; title: string; subtitle?: string; children: React.ReactNode }) {
  return <div className="auth-page"><div className="auth-brand"><div className="brand"><span className="brand-mark">⌂</span><span>EDUCORE</span></div><p>Smart Education Management</p></div><div className="auth-card"><p className="eyebrow">{eyebrow}</p><h1>{title}</h1>{subtitle && <p className="subtitle">{subtitle}</p>}{children}</div></div>;
}

function PasswordRecoveryPage({ kind, navigate }: { kind: 'forgot-password' | 'reset-password'; navigate: (path: string) => void }) {
  const [message, setMessage] = useState(''); const [error, setError] = useState(''); const [busy, setBusy] = useState(false);
  async function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault(); setBusy(true); setMessage(''); setError('');
    try { const values = Object.fromEntries(new FormData(event.currentTarget)); if (kind === 'reset-password') values.token = new URLSearchParams(window.location.search).get('token') || ''; const result = await recoveryApi(`/api/v1/auth/${kind === 'forgot-password' ? 'forgot-password' : 'reset-password'}`, { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(values) }); setMessage(result.message || 'Request completed.'); if (kind === 'reset-password') event.currentTarget.reset(); }
    catch (reason) { setError(reason instanceof Error ? reason.message : 'Unable to complete the request.'); } finally { setBusy(false); }
  }
  const reset = kind === 'reset-password';
  return <AuthFrame eyebrow="ACCOUNT RECOVERY" title={reset ? 'Choose a new password' : 'Reset your password'} subtitle={reset ? 'Use a strong password with at least 12 characters.' : 'If the account exists, EDUCORE will send reset instructions.'}><form className="account-form" onSubmit={submit}><label>Email address<input name="email" type="email" autoComplete="email" required /></label>{reset && <><label>New password<input name="password" type="password" minLength={12} autoComplete="new-password" required /></label><label>Confirm password<input name="password_confirmation" type="password" minLength={12} autoComplete="new-password" required /></label></>}{error && <div className="error" role="alert">{error}</div>}{message && <div className="success-message" role="status">{message}</div>}<button className="primary" disabled={busy}>{busy ? 'Working…' : reset ? 'Update password' : 'Send instructions'}</button><button type="button" className="link center" onClick={() => navigate('/login')}>Return to sign in</button></form></AuthFrame>;
}

function VerifyEmailPage({ navigate }: { navigate: (path: string) => void }) {
  const [message, setMessage] = useState('Verifying your email link…'); const [error, setError] = useState('');
  useEffect(() => { const query = new URLSearchParams(window.location.search); const id = encodeURIComponent(query.get('id') || ''); const hash = encodeURIComponent(query.get('hash') || ''); const params = new URLSearchParams({ expires: query.get('expires') || '', signature: query.get('signature') || '' }); recoveryApi(`/api/v1/auth/email/verify/${id}/${hash}?${params.toString()}`).then((result) => setMessage(result.message || 'Email verified successfully.')).catch((reason) => setError(reason instanceof Error ? reason.message : 'Unable to verify this email.')); }, []);
  return <AuthFrame eyebrow="EMAIL VERIFICATION" title={error ? 'Verification unavailable' : 'Email status'}><p className={error ? 'error' : 'success-message'} role="status">{error || message}</p><button className="link center" onClick={() => navigate('/login')}>Return to sign in</button></AuthFrame>;
}

function MfaPage({ navigate }: { navigate: (path: string) => void }) {
  const [message, setMessage] = useState(''); const [error, setError] = useState(''); const [busy, setBusy] = useState(false);
  async function submit(event: FormEvent<HTMLFormElement>) { event.preventDefault(); setBusy(true); setMessage(''); setError(''); try { const values = Object.fromEntries(new FormData(event.currentTarget)); values.challenge_id = new URLSearchParams(window.location.search).get('challenge') || ''; const result = await recoveryApi('/api/v1/auth/mfa/verify', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(values) }); if (result.data?.user) navigate('/dashboard'); else setMessage(result.message || 'MFA verified.'); } catch (reason) { setError(reason instanceof Error ? reason.message : 'MFA verification failed.'); } finally { setBusy(false); } }
  return <AuthFrame eyebrow="MULTI-FACTOR AUTHENTICATION" title="Verify your sign-in" subtitle="Enter the six-digit code from your authenticator app, or use a recovery code."><form className="account-form" onSubmit={submit}><label>Authenticator code<input name="code" inputMode="numeric" pattern="[0-9]{6}" maxLength={6} /></label><label>Recovery code<input name="recovery_code" autoComplete="one-time-code" /></label>{error && <div className="error" role="alert">{error}</div>}{message && <div className="success-message" role="status">{message}</div>}<button className="primary" disabled={busy}>{busy ? 'Verifying…' : 'Verify and continue'}</button><button type="button" className="link center" onClick={() => navigate('/login')}>Return to sign in</button></form></AuthFrame>;
}
