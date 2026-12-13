'use client';

import Link from 'next/link';
import { FormEvent, useState } from 'react';

const apiBase = process.env.NEXT_PUBLIC_API_URL || 'http://127.0.0.1:8000';

export default function ForgotPassword() {
  const [message, setMessage] = useState('');
  const [error, setError] = useState('');
  async function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    setMessage('');
    setError('');
    const email = new FormData(event.currentTarget).get('email');
    const response = await fetch(apiBase + '/api/v1/auth/forgot-password', { method: 'POST', headers: { Accept: 'application/json', 'Content-Type': 'application/json' }, body: JSON.stringify({ email }) });
    const body = await response.json();
    if (!response.ok) setError(body.message || 'Unable to request a reset.');
    else setMessage(body.message);
  }
  return <main className="standalone-auth"><form onSubmit={submit}><p className="eyebrow">ACCOUNT RECOVERY</p><h1>Reset your password</h1><p>Enter your account email. If it exists, EDUCORE will send reset instructions.</p><label>Email address<input name="email" type="email" required /></label>{error && <div className="form-error">{error}</div>}{message && <div className="form-success">{message}</div>}<button className="button">Send instructions</button><Link href="/login">Return to sign in</Link></form></main>;
}
