'use client';

import { FormEvent, useState } from 'react';
import { apiFetch } from '../lib/api';

type FieldName = 'name' | 'email' | 'subject' | 'message' | 'tenant_slug';
type FieldErrors = Partial<Record<FieldName, string>>;

export default function ContactForm() {
  const [state, setState] = useState<'idle' | 'busy' | 'success' | 'error'>('idle');
  const [message, setMessage] = useState('');
  const [fieldErrors, setFieldErrors] = useState<FieldErrors>({});

  function clearFieldError(field: FieldName) {
    setFieldErrors((current) => {
      if (!current[field]) return current;
      const next = { ...current };
      delete next[field];
      return next;
    });
  }

  function fieldProps(field: FieldName) {
    return {
      'aria-invalid': Boolean(fieldErrors[field]),
      'aria-describedby': fieldErrors[field] ? `${field}-error` : undefined,
      onChange: () => clearFieldError(field),
    };
  }

  async function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault(); const form = event.currentTarget; if (!(form instanceof HTMLFormElement) || state === 'busy') return; setState('busy'); setMessage(''); setFieldErrors({});
    try {
      const response = await apiFetch('/api/v1/public/contact', { method: 'POST', headers: { 'Content-Type': 'application/json', Accept: 'application/json' }, body: JSON.stringify(Object.fromEntries(new FormData(form))) });
      const body = await response.json().catch(() => ({}));
      if (!response.ok) {
        const errors = body && typeof body === 'object' && body.errors && typeof body.errors === 'object' ? body.errors as Record<string, unknown> : {};
        const mapped = Object.fromEntries(Object.entries(errors).map(([field, messages]) => [field, Array.isArray(messages) ? String(messages[0]) : String(messages)])) as FieldErrors;
        setFieldErrors(mapped);
        throw new Error(body.message || 'Unable to send your message.');
      }
      form.reset(); setState('success'); setMessage(typeof body.message === 'string' ? body.message : 'Your message has been received.');
    } catch (error) { setState('error'); setMessage(error instanceof Error ? error.message : 'Unable to send your message.'); }
  }
  return <form className="contact-form" onSubmit={submit}><label>Name<input name="name" placeholder="Your name" maxLength={160} required {...fieldProps('name')} /></label>{fieldErrors.name && <small id="name-error" className="field-error">{fieldErrors.name}</small>}<label>Email<input name="email" type="email" placeholder="Email address" maxLength={190} required {...fieldProps('email')} /></label>{fieldErrors.email && <small id="email-error" className="field-error">{fieldErrors.email}</small>}<label>Subject<input name="subject" placeholder="Subject" maxLength={200} required {...fieldProps('subject')} /></label>{fieldErrors.subject && <small id="subject-error" className="field-error">{fieldErrors.subject}</small>}<label>Message<textarea name="message" placeholder="How can we help?" rows={6} minLength={10} maxLength={5000} required {...fieldProps('message')} /></label>{fieldErrors.message && <small id="message-error" className="field-error">{fieldErrors.message}</small>}<input type="hidden" name="tenant_slug" value={process.env.NEXT_PUBLIC_TENANT_SLUG || ''} />{fieldErrors.tenant_slug && <small id="tenant_slug-error" className="field-error">{fieldErrors.tenant_slug}</small>}<input type="hidden" name="website" value="" autoComplete="off" tabIndex={-1} aria-hidden="true" />{message && <p className={state === 'success' ? 'form-success' : 'form-error'} role="status">{message}</p>}<button className="button" type="submit" disabled={state === 'busy'}>{state === 'busy' ? 'Sending…' : 'Send message'}</button></form>;
}
