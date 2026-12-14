import React, { FormEvent, useEffect, useState } from 'react';
import { backendConnectionError, backendResponseError, ensureCsrf, fetchBackend } from '../../lib/network';

type RecoveryKind = 'forgot-password' | 'reset-password' | 'verify-email' | 'mfa' | 'register';

async function recoveryApi(path: string, options: RequestInit = {}): Promise<{ message?: string; code?: string; data?: { user?: unknown } }> {
  const headers = new Headers({ Accept: 'application/json', ...(options.headers || {}) });
  let response: Response;
  try {
    if (options.method && !['GET', 'HEAD', 'OPTIONS'].includes(options.method.toUpperCase())) await ensureCsrf(headers);
    response = await fetchBackend(path, { ...options, credentials: 'include', headers });
  } catch (error) { throw backendConnectionError(error, path); }
  const body = await response.json().catch(() => ({}));
  if (!response.ok) throw backendResponseError(response.status, body, path);
  return body;
}

export function RecoveryPage({ kind, navigate }: { kind: RecoveryKind; navigate: (path: string) => void }) {
  if (kind === 'verify-email') return <VerifyEmailPage navigate={navigate} />;
  if (kind === 'mfa') return <MfaPage navigate={navigate} />;
  if (kind === 'register') return <RegisterPage navigate={navigate} />;
  return <PasswordRecoveryPage kind={kind} navigate={navigate} />;
}

function AuthFrame({ eyebrow, title, subtitle, children }: { eyebrow: string; title: string; subtitle?: string; children: React.ReactNode }) {
  return <div className="auth-page"><div className="auth-brand"><div className="brand"><span className="brand-mark">⌂</span><span>EDUCORE</span></div><p>Smart Education Management</p></div><div className="auth-card"><p className="eyebrow">{eyebrow}</p><h1>{title}</h1>{subtitle && <p className="subtitle">{subtitle}</p>}{children}</div></div>;
}

function PasswordRecoveryPage({ kind, navigate }: { kind: 'forgot-password' | 'reset-password'; navigate: (path: string) => void }) {
  const [message, setMessage] = useState(''); const [error, setError] = useState(''); const [busy, setBusy] = useState(false);
  async function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault(); const form = event.currentTarget; if (!(form instanceof HTMLFormElement)) return; if (busy) return; setBusy(true); setMessage(''); setError('');
    try { const values = Object.fromEntries(new FormData(form)); if (kind === 'reset-password') values.token = new URLSearchParams(window.location.search).get('token') || ''; const result = await recoveryApi(`/api/v1/auth/${kind === 'forgot-password' ? 'forgot-password' : 'reset-password'}`, { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(values) }); setMessage(result.message || 'Request completed.'); if (kind === 'reset-password') form.reset(); }
    catch (reason) { setError(reason instanceof Error ? reason.message : 'Unable to complete the request.'); } finally { setBusy(false); }
  }
  const reset = kind === 'reset-password';
  return <AuthFrame eyebrow="ACCOUNT RECOVERY" title={reset ? 'Choose a new password' : 'Reset your password'} subtitle={reset ? 'Use a password with 8–12 characters.' : 'If the account exists, EDUCORE will send reset instructions.'}><form className="account-form" onSubmit={submit}><label>Email address<input name="email" type="email" autoComplete="email" required /></label>{reset && <><label>New password<input name="password" type="password" minLength={8} maxLength={12} autoComplete="new-password" required /></label><label>Confirm password<input name="password_confirmation" type="password" minLength={8} maxLength={12} autoComplete="new-password" required /></label></>}{error && <div className="error" role="alert">{error}</div>}{message && <div className="success-message" role="status">{message}</div>}<button type="submit" className="primary" disabled={busy}>{busy ? 'Working…' : reset ? 'Update password' : 'Send instructions'}</button><button type="button" className="link center" onClick={() => navigate('/login')}>Return to sign in</button></form></AuthFrame>;
}

export function RegisterPage({ navigate }: { navigate: (path: string) => void }) {
  const [message, setMessage] = useState(''); const [error, setError] = useState(''); const [busy, setBusy] = useState(false);
  const invitation = new URLSearchParams(window.location.search).get('invitation') || '';
  const selfRegistration = invitation === '';
  async function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault(); const form = event.currentTarget; if (!(form instanceof HTMLFormElement)) return; if (busy) return; setBusy(true); setMessage(''); setError('');
    try {
      const values = Object.fromEntries(new FormData(form));
      const result = await recoveryApi(selfRegistration ? '/api/v1/auth/registration-requests' : '/api/v1/auth/register', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(values) });
      setMessage(result.message || (selfRegistration ? 'Registration request received.' : 'Registration completed. Check your email to continue.'));
      form.reset();
    } catch (reason) { setError(reason instanceof Error ? reason.message : 'Unable to complete registration.'); } finally { setBusy(false); }
  }
  return <AuthFrame eyebrow={selfRegistration ? 'WORKSPACE REQUEST' : 'INVITED ACCOUNT'} title={selfRegistration ? 'Request an EDUCORE workspace' : 'Create your EDUCORE account'} subtitle={selfRegistration ? 'Submit your organization details for review. No workspace access is granted automatically.' : 'Use the invitation token supplied by your school administrator.'}><form className="account-form" onSubmit={submit}><label>Full name<input name={selfRegistration ? 'full_name' : 'name'} autoComplete="name" required maxLength={160} /></label><label>Email address<input name="email" type="email" autoComplete="email" required /></label><label>Password<input name="password" type="password" autoComplete="new-password" minLength={8} maxLength={12} required /></label><label>Confirm password<input name="password_confirmation" type="password" autoComplete="new-password" minLength={8} maxLength={12} required /></label>{selfRegistration ? <><label>Organization name<input name="organization_name" required maxLength={200} /></label><label>Country<input name="country" required maxLength={100} /></label><label>Contact number<input name="contact_number" maxLength={40} /></label><label className="check"><input name="terms_accepted" type="checkbox" value="1" required /> I accept the terms and conditions</label><label className="check"><input name="privacy_acknowledged" type="checkbox" value="1" required /> I acknowledge the privacy policy</label></> : <label>Invitation token<input name="invitation_token" defaultValue={invitation} pattern="[a-fA-F0-9]{64}" minLength={64} maxLength={64} required /></label>}{error && <div className="error" role="alert">{error}</div>}{message && <div className="success-message" role="status">{message}</div>}<button type="submit" className="primary" disabled={busy}>{busy ? 'Working…' : selfRegistration ? 'Submit request' : 'Create account'}</button><button type="button" className="link center" onClick={() => navigate('/login')}>Return to sign in</button></form></AuthFrame>;
}

function VerifyEmailPage({ navigate }: { navigate: (path: string) => void }) {
  const [message, setMessage] = useState('Verifying your email link…'); const [error, setError] = useState('');
  useEffect(() => { const query = new URLSearchParams(window.location.search); const id = encodeURIComponent(query.get('id') || ''); const hash = encodeURIComponent(query.get('hash') || ''); const params = new URLSearchParams({ expires: query.get('expires') || '', signature: query.get('signature') || '' }); recoveryApi(`/api/v1/auth/email/verify/${id}/${hash}?${params.toString()}`).then((result) => setMessage(result.message || 'Email verified successfully.')).catch((reason) => setError(reason instanceof Error ? reason.message : 'Unable to verify this email.')); }, []);
  return <AuthFrame eyebrow="EMAIL VERIFICATION" title={error ? 'Verification unavailable' : 'Email status'}><p className={error ? 'error' : 'success-message'} role="status">{error || message}</p><button type="button" className="link center" onClick={() => navigate('/login')}>Return to sign in</button></AuthFrame>;
}

function MfaPage({ navigate }: { navigate: (path: string) => void }) {
  const [message, setMessage] = useState(''); const [error, setError] = useState(''); const [busy, setBusy] = useState(false);
  async function submit(event: FormEvent<HTMLFormElement>) { event.preventDefault(); const form = event.currentTarget; if (!(form instanceof HTMLFormElement)) return; if (busy) return; setBusy(true); setMessage(''); setError(''); try { const values = Object.fromEntries(new FormData(form)); values.challenge_id = new URLSearchParams(window.location.search).get('challenge') || ''; const result = await recoveryApi('/api/v1/auth/mfa/verify', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(values) }); if (result.data?.user) navigate('/dashboard'); else setMessage(result.message || 'MFA verified.'); } catch (reason) { setError(reason instanceof Error ? reason.message : 'MFA verification failed.'); } finally { setBusy(false); } }
  return <AuthFrame eyebrow="MULTI-FACTOR AUTHENTICATION" title="Verify your sign-in" subtitle="Enter the six-digit code from your authenticator app, or use a recovery code."><form className="account-form" onSubmit={submit}><label>Authenticator code<input name="code" inputMode="numeric" pattern="[0-9]{6}" maxLength={6} /></label><label>Recovery code<input name="recovery_code" autoComplete="one-time-code" /></label>{error && <div className="error" role="alert">{error}</div>}{message && <div className="success-message" role="status">{message}</div>}<button type="submit" className="primary" disabled={busy}>{busy ? 'Verifying…' : 'Verify and continue'}</button><button type="button" className="link center" onClick={() => navigate('/login')}>Return to sign in</button></form></AuthFrame>;
}
