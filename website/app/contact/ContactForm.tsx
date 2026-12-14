'use client';

import { FormEvent, useState } from 'react';
import { apiFetch } from '../lib/api';

export default function ContactForm() {
  const [state, setState] = useState<'idle' | 'busy' | 'success' | 'error'>('idle');
  const [message, setMessage] = useState('');
  async function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault(); const form = event.currentTarget; if (!(form instanceof HTMLFormElement)) return; if (state === 'busy') return; setState('busy'); setMessage('');
    try {
      const response = await apiFetch('/api/v1/public/contact', { method: 'POST', headers: { 'Content-Type': 'application/json', Accept: 'application/json' }, body: JSON.stringify(Object.fromEntries(new FormData(form))) });
      const body = await response.json();
      if (!response.ok) throw new Error(body.message || 'Unable to send your message.');
      form.reset(); setState('success'); setMessage(body.message);
    } catch (error) { setState('error'); setMessage(error instanceof Error ? error.message : 'Unable to send your message.'); }
  }
  return <form className="contact-form" onSubmit={submit}><input name="name" placeholder="Your name" required /><input name="email" type="email" placeholder="Email address" required /><input name="subject" placeholder="Subject" required /><textarea name="message" placeholder="How can we help?" rows={6} minLength={10} required /><input type="hidden" name="tenant_slug" value={process.env.NEXT_PUBLIC_TENANT_SLUG || ''} /><input name="website" className="honeypot" tabIndex={-1} autoComplete="off" aria-hidden="true" />{message && <p className={state === 'success' ? 'form-success' : 'form-error'} role="status">{message}</p>}<button className="button" type="submit" disabled={state === 'busy'}>{state === 'busy' ? 'Sending…' : 'Send message'}</button></form>;
}
