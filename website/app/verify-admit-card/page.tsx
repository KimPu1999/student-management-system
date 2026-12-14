'use client';

import Link from 'next/link';
import { useEffect, useState } from 'react';

const apiBase = process.env.NEXT_PUBLIC_API_URL || 'http://localhost:8000';

export default function VerifyAdmitCard() {
  const [token, setToken] = useState('');
  const [message, setMessage] = useState('');
  const [card, setCard] = useState<Record<string, string | null> | null>(null);
  const [busy, setBusy] = useState(false);
  async function verify(value = token) {
    setBusy(true); setMessage(''); setCard(null);
    try { const response = await fetch(apiBase + '/api/v1/public/admit-cards/verify/' + encodeURIComponent(value.trim()), { headers: { Accept: 'application/json' } }); const body = await response.json(); if (!response.ok) throw new Error(body.message || 'Admit card could not be verified.'); setCard(body.data.admit_card); }
    catch (error) { setMessage(error instanceof Error ? error.message : 'Admit card could not be verified.'); }
    finally { setBusy(false); }
  }
  useEffect(() => { const initial = new URLSearchParams(window.location.search).get('token') || ''; if (initial) { setToken(initial); void verify(initial); } }, []);
  return <main className="standalone-auth"><form onSubmit={(event) => { event.preventDefault(); void verify(); }}><p className="eyebrow">EXAMINATION VERIFICATION</p><h1>Verify an admit card</h1><p>Enter the verification token from the school-issued examination admit card.</p><label>Verification token<input value={token} onChange={(event) => setToken(event.target.value)} pattern="[A-Za-z0-9]{48}" minLength={48} maxLength={48} required /></label>{message && <div className="form-error" role="alert">{message}</div>}{card && <div className="form-success" role="status"><strong>Verified admit card</strong><br />{card.card_reference}<br />{card.examination_name} · {card.examination_group}<br />{card.school_name} · {card.examination_starts_on || 'Date pending'}</div>}<button className="button" disabled={busy}>{busy ? 'Checking…' : 'Verify admit card'}</button><Link href="/">Return to EDUCORE</Link></form></main>;
}
