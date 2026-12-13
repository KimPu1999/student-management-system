'use client';

import Link from 'next/link';
import { useEffect, useState } from 'react';

const apiBase = process.env.NEXT_PUBLIC_API_URL || 'http://127.0.0.1:8000';

export default function VerifyEmail() {
  const [message, setMessage] = useState('Verifying your email link…');
  const [error, setError] = useState('');
  useEffect(() => {
    const query = new URLSearchParams(window.location.search);
    const path = `/api/v1/auth/email/verify/${encodeURIComponent(query.get('id') || '')}/${encodeURIComponent(query.get('hash') || '')}?expires=${encodeURIComponent(query.get('expires') || '')}&signature=${encodeURIComponent(query.get('signature') || '')}`;
    fetch(apiBase + path, { headers: { Accept: 'application/json' } }).then(async (response) => { const body = await response.json(); if (!response.ok) throw new Error(body.message || 'This verification link is invalid or expired.'); setMessage(body.message || 'Email verified successfully.'); }).catch((reason) => setError(reason instanceof Error ? reason.message : 'Unable to verify this email.'));
  }, []);
  return <main className="standalone-auth"><div className="auth-result"><p className="eyebrow">EMAIL VERIFICATION</p><h1>{error ? 'Verification unavailable' : 'Email status'}</h1><p className={error ? 'form-error' : 'form-success'}>{error || message}</p><Link href="/login">Return to sign in</Link></div></main>;
}
