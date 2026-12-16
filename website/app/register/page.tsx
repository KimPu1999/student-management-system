'use client';

import Link from 'next/link';
import { FormEvent, useEffect, useState } from 'react';
import { apiFetch } from '../lib/api';
import AuthPasswordField from '../components/AuthPasswordField';

export default function RegisterPage() {
  const [invitation, setInvitation] = useState('');
  const [message, setMessage] = useState('');
  const [error, setError] = useState('');
  const [fieldErrors, setFieldErrors] = useState<Record<string, string>>({});
  const [busy, setBusy] = useState(false);

  useEffect(() => {
    setInvitation(new URLSearchParams(window.location.search).get('invitation') || '');
  }, []);

  async function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault(); const form = event.currentTarget; if (!(form instanceof HTMLFormElement)) return; if (busy) return; setBusy(true); setMessage(''); setError(''); setFieldErrors({});
    try {
      const values = Object.fromEntries(new FormData(form));
      if (!invitation && values.terms_accepted) values.privacy_acknowledged = '1';
      const response = await apiFetch(invitation ? '/api/v1/auth/register' : '/api/v1/auth/registration-requests', {
        method: 'POST',
        headers: { Accept: 'application/json', 'Content-Type': 'application/json' },
        body: JSON.stringify(values),
      });
      const body = await response.json().catch(() => ({}));
      if (!response.ok) {
        const errors = body && typeof body === 'object' && body.errors && typeof body.errors === 'object' ? body.errors as Record<string, unknown> : {};
        setFieldErrors(Object.fromEntries(Object.entries(errors).map(([field, messages]) => [field, Array.isArray(messages) ? String(messages[0]) : String(messages)])));
        throw new Error(body.message || 'Unable to create the account.');
      }
      setMessage(body.message || (invitation ? 'Registration completed. Check your email to continue.' : 'Registration request received.'));
      form.reset();
      setInvitation('');
    } catch (reason) {
      setError(reason instanceof Error ? reason.message : 'Unable to connect to EDUCORE.');
    } finally { setBusy(false); }
  }

  const invited = invitation !== '';
  const fieldError = (field: string) => fieldErrors[field] && <small id={`${field}-error`} className="auth-field-error">{fieldErrors[field]}</small>;
  return <main className="auth-page register-page"><section className="auth-frame"><header className="auth-frame-header"><div className="auth-frame-logo"><span>⌂</span><strong>EDUCORE</strong></div><div className="auth-frame-tools"><span className="auth-static-control">EN⌄</span><span className="auth-static-control" aria-label="Theme follows the application default">☼</span></div></header><div className="auth-frame-body"><aside className="auth-visual register-visual"><p className="auth-visual-kicker">EDUCORE ACCOUNT</p><h1>Join EDUCORE</h1><p>Create your account and start learning.</p><span className="auth-accent-line" /><svg viewBox="0 0 420 360" role="img" aria-label="Graduation cap and open book illustration"><path d="m210 42 126 48-126 48L84 90l126-48Z" fill="none" stroke="currentColor" strokeWidth="5" strokeLinejoin="round" /><path d="M126 106v34c45 31 123 31 168 0v-34M336 90v58M318 156h36M133 162c26 18 54 26 77 26s51-8 77-26" fill="none" stroke="currentColor" strokeWidth="5" strokeLinecap="round" strokeLinejoin="round" /><path d="M154 159c20 21 42 31 56 31s36-10 56-31M210 127v62" fill="none" stroke="currentColor" strokeWidth="4" strokeLinecap="round" /><path d="M91 293c43-31 79-34 119-7 40-27 76-24 119 7M210 286l-33-20-48 16 81 57 81-57-48-16-33 20Z" fill="none" stroke="currentColor" strokeWidth="5" strokeLinecap="round" strokeLinejoin="round" /></svg></aside><section className="auth-form-panel"><div className="register-card-heading"><p className="eyebrow">CREATE ACCOUNT</p><h2>{invited ? 'Accept invitation' : 'Create your account'}</h2><p>{invited ? 'Complete your account details to continue.' : 'Create a request for your education organization.'}</p></div><p className="register-policy">Password must be 8–12 characters.</p><form className="register-form" onSubmit={submit}><label className="auth-field">Full name<input name={invited ? 'name' : 'full_name'} autoComplete="name" placeholder="Enter your full name" required maxLength={160} aria-invalid={Boolean(fieldErrors.name || fieldErrors.full_name)} aria-describedby={(fieldErrors.name || fieldErrors.full_name) ? 'register-full-name-error' : undefined} />{(fieldErrors.name || fieldErrors.full_name) && <small id="register-full-name-error" className="auth-field-error">{fieldErrors.name || fieldErrors.full_name}</small>}</label><label className="auth-field">Email<input name="email" type="email" autoComplete="email" placeholder="Enter your email address" required maxLength={190} aria-invalid={Boolean(fieldErrors.email)} aria-describedby={fieldErrors.email ? 'register-email-error' : undefined} />{fieldErrors.email && <small id="register-email-error" className="auth-field-error">{fieldErrors.email}</small>}</label><AuthPasswordField name="password" label="Password" autoComplete="new-password" error={fieldErrors.password} /><AuthPasswordField name="password_confirmation" label="Confirm password" autoComplete="new-password" error={fieldErrors.password_confirmation} />{invited ? <label className="auth-field">Invitation token<input name="invitation_token" value={invitation} onChange={(event) => setInvitation(event.target.value)} pattern="[a-fA-F0-9]{64}" minLength={64} maxLength={64} required aria-invalid={Boolean(fieldErrors.invitation_token)} aria-describedby={fieldErrors.invitation_token ? 'register-invitation-error' : undefined} />{fieldErrors.invitation_token && <small id="register-invitation-error" className="auth-field-error">{fieldErrors.invitation_token}</small>}</label> : <><label className="auth-field">Organization name<input name="organization_name" required maxLength={200} aria-invalid={Boolean(fieldErrors.organization_name)} aria-describedby={fieldErrors.organization_name ? 'register-organization-error' : undefined} />{fieldErrors.organization_name && <small id="register-organization-error" className="auth-field-error">{fieldErrors.organization_name}</small>}</label><label className="auth-field">Country<input name="country" required maxLength={100} aria-invalid={Boolean(fieldErrors.country)} aria-describedby={fieldErrors.country ? 'register-country-error' : undefined} />{fieldErrors.country && <small id="register-country-error" className="auth-field-error">{fieldErrors.country}</small>}</label><label className="auth-field">Contact number <span>(optional)</span><input name="contact_number" maxLength={40} aria-invalid={Boolean(fieldErrors.contact_number)} aria-describedby={fieldErrors.contact_number ? 'register-contact-error' : undefined} />{fieldErrors.contact_number && <small id="register-contact-error" className="auth-field-error">{fieldErrors.contact_number}</small>}</label><label className="auth-checkbox"><input name="terms_accepted" type="checkbox" value="1" required /> <span>I agree to the <Link href="/terms">Terms of Service</Link> and <Link href="/privacy">Privacy Policy</Link>.</span></label></>}{error && <div className="form-error" role="alert">{error}</div>}{message && <div className="form-success" role="status">{message}</div>}<button type="submit" className="button register-submit" disabled={busy}>{busy ? 'Working…' : invited ? 'Create account' : 'Create account'}</button><div className="register-login"><span>Already have an account?</span> <Link href="/login">Sign in</Link></div></form></section></div></section></main>;
}
