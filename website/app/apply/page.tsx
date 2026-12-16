'use client';

import Link from 'next/link';
import { FormEvent, useEffect, useState } from 'react';
import SiteShell from '../components/SiteShell';
import { apiFetch, apiJson } from '../lib/api';

const defaultTenant = process.env.NEXT_PUBLIC_TENANT_SLUG || 'educore-test-school';

type Intake = { id: string; name: string; code?: string | null };
type FieldName = 'tenant_slug' | 'intake_id' | 'branch_id' | 'name' | 'email' | 'phone' | 'requested_level';
type FieldErrors = Partial<Record<FieldName, string>>;

const uuidPattern = /^[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i;

export default function Apply() {
  const [tenantSlug, setTenantSlug] = useState(defaultTenant);
  const [intakes, setIntakes] = useState<Intake[]>([]);
  const [message, setMessage] = useState('');
  const [error, setError] = useState('');
  const [intakeError, setIntakeError] = useState('');
  const [fieldErrors, setFieldErrors] = useState<FieldErrors>({});
  const [busy, setBusy] = useState(false);

  useEffect(() => {
    setIntakes([]);
    setIntakeError('');
    if (!tenantSlug.trim()) return;
    apiJson<{ success: boolean; message?: string; data: { intakes: Intake[] } }>('/api/v1/public/admissions/intakes?tenant_slug=' + encodeURIComponent(tenantSlug))
      .then((body) => {
        if (!body.success) throw new Error(body.message || 'Unable to load admission intakes.');
        setIntakes(Array.isArray(body.data?.intakes) ? body.data.intakes : []);
      })
      .catch((reason) => setIntakeError(reason instanceof Error ? reason.message : 'Unable to load admission intakes.'));
  }, [tenantSlug]);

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
    event.preventDefault(); const form = event.currentTarget; if (!(form instanceof HTMLFormElement) || busy) return;
    setBusy(true); setMessage(''); setError(''); setFieldErrors({});
    try {
      const values = Object.fromEntries(new FormData(form));
      if (!uuidPattern.test(String(values.branch_id || ''))) {
        setFieldErrors({ branch_id: 'Enter the valid UUID provided by the school.' });
        return;
      }
      const response = await apiFetch('/api/v1/public/admissions/applications', { method: 'POST', headers: { Accept: 'application/json', 'Content-Type': 'application/json' }, body: JSON.stringify({ ...values, tenant_slug: tenantSlug }) });
      const body = await response.json().catch(() => ({}));
      if (!response.ok) {
        const errors = body && typeof body === 'object' && body.errors && typeof body.errors === 'object' ? body.errors as Record<string, unknown> : {};
        const mapped = Object.fromEntries(Object.entries(errors).map(([field, messages]) => [field, Array.isArray(messages) ? String(messages[0]) : String(messages)])) as FieldErrors;
        setFieldErrors(mapped);
        throw new Error(body.message || 'Unable to submit your application.');
      }
      const application = body?.data?.application;
      const reference = application?.application_reference || application?.application_number;
      setMessage(reference ? `Application submitted. Reference: ${reference}` : 'Application submitted successfully.');
      form.reset();
    } catch (reason) { setError(reason instanceof Error ? reason.message : 'Unable to submit your application.'); }
    finally { setBusy(false); }
  }

  return <SiteShell><section className="page-hero apply-hero"><p className="eyebrow">ONLINE ADMISSION</p><h1>Start your application.</h1><p>Choose a published intake and send only the details required by the current school application flow.</p></section><form className="contact-form apply-form" onSubmit={submit}><fieldset><legend>School and intake</legend><label>School workspace <span>(required)</span><input value={tenantSlug} onChange={(event) => { setTenantSlug(event.target.value); clearFieldError('tenant_slug'); }} required aria-describedby={fieldErrors.tenant_slug ? 'tenant_slug-error' : undefined} /></label>{fieldErrors.tenant_slug && <small id="tenant_slug-error" className="field-error">{fieldErrors.tenant_slug}</small>}<label>Admission intake <span>(required)</span><select name="intake_id" defaultValue="" required {...fieldProps('intake_id')}><option value="" disabled>{intakeError ? 'Unable to load intakes' : intakes.length ? 'Choose an intake' : 'No published intakes found'}</option>{intakes.map((intake) => <option key={intake.id} value={intake.id}>{intake.name}</option>)}</select></label>{intakeError && <small className="field-error">{intakeError}</small>}{fieldErrors.intake_id && <small id="intake_id-error" className="field-error">{fieldErrors.intake_id}</small>}<label>Branch ID <span>(required)</span><input name="branch_id" required placeholder="School-provided UUID" {...fieldProps('branch_id')} /></label>{fieldErrors.branch_id && <small id="branch_id-error" className="field-error">{fieldErrors.branch_id}</small>}</fieldset><fieldset><legend>Applicant details</legend><label>Applicant name <span>(required)</span><input name="name" required {...fieldProps('name')} /></label>{fieldErrors.name && <small id="name-error" className="field-error">{fieldErrors.name}</small>}<label>Email <span>(required)</span><input name="email" type="email" required {...fieldProps('email')} /></label>{fieldErrors.email && <small id="email-error" className="field-error">{fieldErrors.email}</small>}<label>Phone <span>(optional)</span><input name="phone" {...fieldProps('phone')} /></label>{fieldErrors.phone && <small id="phone-error" className="field-error">{fieldErrors.phone}</small>}<label>Requested level <span>(optional)</span><input name="requested_level" {...fieldProps('requested_level')} /></label>{fieldErrors.requested_level && <small id="requested_level-error" className="field-error">{fieldErrors.requested_level}</small>}</fieldset>{error && <div className="form-error" role="alert">{error}</div>}{message && <div className="form-success" role="status">{message}</div>}<button type="submit" className="button" disabled={busy}>{busy ? 'Submitting…' : 'Submit application'}</button><Link href="/admissions">Back to admissions</Link></form></SiteShell>;
}
