'use client';

import Link from 'next/link';
import { FormEvent, useEffect, useState } from 'react';
import { apiFetch } from '../lib/api';

export default function RegisterPage() {
  const [invitation, setInvitation] = useState('');
  const [message, setMessage] = useState('');
  const [error, setError] = useState('');
  const [busy, setBusy] = useState(false);

  useEffect(() => {
    setInvitation(new URLSearchParams(window.location.search).get('invitation') || '');
  }, []);

  async function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault(); const form = event.currentTarget; if (!(form instanceof HTMLFormElement)) return; if (busy) return; setBusy(true); setMessage(''); setError('');
    try {
      const response = await apiFetch(invitation ? '/api/v1/auth/register' : '/api/v1/auth/registration-requests', {
        method: 'POST',
        headers: { Accept: 'application/json', 'Content-Type': 'application/json' },
        body: JSON.stringify(Object.fromEntries(new FormData(form))),
      });
      const body = await response.json().catch(() => ({}));
      if (!response.ok) throw new Error(body.message || 'Unable to create the account.');
      setMessage(body.message || (invitation ? 'Registration completed. Check your email to continue.' : 'Registration request received.'));
      form.reset();
      setInvitation('');
    } catch (reason) {
      setError(reason instanceof Error ? reason.message : 'Unable to connect to EDUCORE.');
    } finally { setBusy(false); }
  }

  const invited = invitation !== '';
  return <main className="standalone-auth"><form onSubmit={submit}><p className="eyebrow">EDUCORE ACCOUNT</p><h1>{invited ? 'Accept invitation' : 'Request a workspace'}</h1><p>{invited ? 'Create the account assigned to your school workspace, then verify your email before signing in.' : 'Submit your organization details for review. No workspace access is granted automatically.'}</p><label>Full name<input name={invited ? 'name' : 'full_name'} autoComplete="name" required maxLength={160} /></label><label>Email address<input name="email" type="email" autoComplete="email" required /></label><label>Password<input name="password" type="password" autoComplete="new-password" minLength={8} maxLength={12} required /></label><label>Confirm password<input name="password_confirmation" type="password" autoComplete="new-password" minLength={8} maxLength={12} required /></label>{invited ? <label>Invitation token<input name="invitation_token" value={invitation} onChange={(event) => setInvitation(event.target.value)} pattern="[a-fA-F0-9]{64}" minLength={64} maxLength={64} required /></label> : <><label>Organization name<input name="organization_name" required maxLength={200} /></label><label>Country<input name="country" required maxLength={100} /></label><label>Contact number<input name="contact_number" maxLength={40} /></label><label className="check"><input name="terms_accepted" type="checkbox" value="1" required /> I accept the terms and conditions</label><label className="check"><input name="privacy_acknowledged" type="checkbox" value="1" required /> I acknowledge the privacy policy</label></>}{error && <div className="form-error">{error}</div>}{message && <div className="form-success">{message}</div>}<button type="submit" className="button" disabled={busy}>{busy ? 'Working…' : invited ? 'Create account' : 'Submit request'}</button><Link href="/login">Return to sign in</Link></form></main>;
}
