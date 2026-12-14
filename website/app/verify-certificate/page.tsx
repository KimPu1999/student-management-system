'use client';

import Link from 'next/link';
import { useEffect, useState } from 'react';

const apiBase = process.env.NEXT_PUBLIC_API_URL || 'http://localhost:8000';

export default function VerifyCertificate() {
  const [token, setToken] = useState('');
  const [message, setMessage] = useState('');
  const [certificate, setCertificate] = useState<Record<string, string | null> | null>(null);
  const [busy, setBusy] = useState(false);

  async function verify(value = token) {
    setBusy(true); setMessage(''); setCertificate(null);
    try {
      const response = await fetch(apiBase + '/api/v1/public/certificates/verify/' + encodeURIComponent(value.trim()), { headers: { Accept: 'application/json' } });
      const body = await response.json();
      if (!response.ok) throw new Error(body.message || 'Certificate could not be verified.');
      setCertificate(body.data.certificate);
    } catch (error) { setMessage(error instanceof Error ? error.message : 'Certificate could not be verified.'); }
    finally { setBusy(false); }
  }

  useEffect(() => {
    const initial = new URLSearchParams(window.location.search).get('token') || '';
    if (initial) { setToken(initial); void verify(initial); }
  }, []);

  return <main className="standalone-auth"><form onSubmit={(event) => { event.preventDefault(); void verify(); }}><p className="eyebrow">DOCUMENT VERIFICATION</p><h1>Verify a certificate</h1><p>Enter the verification token from the school-issued certificate or scan its QR link.</p><label>Verification token<input value={token} onChange={(event) => setToken(event.target.value)} pattern="[A-Za-z0-9]{48}" minLength={48} maxLength={48} required /></label>{message && <div className="form-error" role="alert">{message}</div>}{certificate && <div className="form-success" role="status"><strong>Verified certificate</strong><br />{certificate.certificate_number}<br />{certificate.certificate_type || 'Academic certificate'} · {certificate.school_name}<br />Issued {certificate.issued_at || '—'}</div>}<button className="button" disabled={busy}>{busy ? 'Checking…' : 'Verify certificate'}</button><Link href="/">Return to EDUCORE</Link></form></main>;
}
