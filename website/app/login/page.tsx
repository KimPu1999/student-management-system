'use client';

import Link from 'next/link';
import { FormEvent, useState } from 'react';
import { apiFetch } from '../lib/api';
import AuthPasswordField from '../components/AuthPasswordField';

export default function AdminLogin() {
  const [error, setError] = useState('');
  const [fieldErrors, setFieldErrors] = useState<Record<string, string>>({});
  const [busy, setBusy] = useState(false);

  async function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const form = event.currentTarget;
    if (!(form instanceof HTMLFormElement)) return;
    setBusy(true);
    setError('');
    setFieldErrors({});
    try {
      const response = await apiFetch('/api/v1/auth/login', {
        method: 'POST',
        credentials: 'include',
        headers: { Accept: 'application/json', 'Content-Type': 'application/json' },
        body: JSON.stringify(Object.fromEntries(new FormData(form))),
      });
      const body = await response.json().catch(() => ({}));
      if (response.status === 202 && body.code === 'MFA_REQUIRED') { window.location.href = '/mfa?challenge=' + encodeURIComponent(body.data.challenge_id); return; }
      if (!response.ok) {
        const errors = body && typeof body === 'object' && body.errors && typeof body.errors === 'object' ? body.errors as Record<string, unknown> : {};
        setFieldErrors(Object.fromEntries(Object.entries(errors).map(([field, messages]) => [field, Array.isArray(messages) ? String(messages[0]) : String(messages)])));
        throw new Error(body.message || 'Unable to sign in.');
      }
      window.location.href = process.env.NEXT_PUBLIC_ADMIN_APP_URL || 'http://127.0.0.1:5173/';
    } catch (reason) {
      setError(reason instanceof Error ? reason.message : 'Unable to connect to EDUCORE.');
    } finally {
      setBusy(false);
    }
  }

  return <main className="auth-page login-page"><section className="auth-frame"><header className="auth-frame-header"><div className="auth-frame-logo"><span>⌂</span><strong>EDUCORE</strong></div><div className="auth-frame-tools"><span className="auth-static-control">EN⌄</span><span className="auth-static-control" aria-label="Theme follows the application default">☼</span></div></header><div className="auth-frame-body"><aside className="auth-visual login-visual"><p className="auth-visual-kicker">EDUCORE ADMINISTRATION</p><h1>Welcome back</h1><p>Continue your learning journey with EDUCORE.</p><span className="auth-accent-line" /><svg viewBox="0 0 420 360" role="img" aria-label="Education building with books and laptop"><path d="M55 286h310M90 286V136l120-62 120 62v150M125 286V175h170v111M155 286v-62h110v62M90 136h240M210 74v-35m0 0-27 14m27-14 27 14" fill="none" stroke="currentColor" strokeWidth="5" strokeLinecap="round" strokeLinejoin="round" /><path d="M73 331c49-30 102-32 137-8 37-25 89-21 137 8M88 310l38-34 68 7M87 310l28 20h80M246 283l63-8 27 39-84 12-22-24 16-19Z" fill="none" stroke="currentColor" strokeWidth="5" strokeLinecap="round" strokeLinejoin="round" /><path d="M69 270c-17-34-12-64 16-88m-16 88c31-15 48-37 50-66m-50 66c-30-7-44-28-42-55" fill="none" stroke="currentColor" strokeWidth="5" strokeLinecap="round" /></svg></aside><section className="auth-form-panel"><div className="login-card-heading"><p className="eyebrow">SIGN IN</p><h2>Sign in to your account</h2></div><form className="login-form" onSubmit={submit}><label className="auth-field">Email<input name="email" type="email" autoComplete="username" placeholder="Enter your email address" required aria-invalid={Boolean(fieldErrors.email)} aria-describedby={fieldErrors.email ? 'email-error' : undefined} />{fieldErrors.email && <small id="email-error" className="auth-field-error">{fieldErrors.email}</small>}</label><AuthPasswordField name="password" label="Password" autoComplete="current-password" error={fieldErrors.password} /><div className="login-options"><label className="auth-checkbox"><input name="remember" type="checkbox" value="1" /> <span>Remember me</span></label><Link href="/forgot-password">Forgot password?</Link></div>{error && <div className="form-error" role="alert">{error}</div>}<button type="submit" className="button login-submit" disabled={busy}>{busy ? 'Signing in…' : 'Sign in'}</button><div className="auth-divider"><span>or</span></div><p className="login-register"><Link href="/register">Create an account</Link></p></form></section></div></section></main>;
}
