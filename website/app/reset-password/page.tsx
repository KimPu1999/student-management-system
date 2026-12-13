'use client';

import Link from 'next/link';
import { FormEvent, useState } from 'react';

const apiBase = process.env.NEXT_PUBLIC_API_URL || 'http://127.0.0.1:8000';

export default function ResetPassword() {
  const [message, setMessage] = useState('');
  const [error, setError] = useState('');
  async function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    setMessage('');
    setError('');
    const form = new FormData(event.currentTarget);
    const values = Object.fromEntries(form);
    const token = new URLSearchParams(window.location.search).get('token') || '';
    const response = await fetch(apiBase + '/api/v1/auth/reset-password', { method: 'POST', headers: { Accept: 'application/json', 'Content-Type': 'application/json' }, body: JSON.stringify({ ...values, token }) });
    const body = await response.json();
    if (!response.ok) setError(body.message || 'This reset link is invalid or expired.');
    else setMessage(body.message);
  }
  return <main className="standalone-auth"><form onSubmit={submit}><p className="eyebrow">ACCOUNT RECOVERY</p><h1>Choose a new password</h1><label>Email address<input name="email" type="email" required /></label><label>New password<input name="password" type="password" minLength={12} required /></label><label>Confirm password<input name="password_confirmation" type="password" minLength={12} required /></label>{error && <div className="form-error">{error}</div>}{message && <div className="form-success">{message}</div>}<button className="button">Update password</button><Link href="/login">Return to sign in</Link></form></main>;
}
