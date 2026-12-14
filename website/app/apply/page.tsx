'use client';

import Link from 'next/link';
import { FormEvent, useEffect, useState } from 'react';
import SiteShell from '../components/SiteShell';
import { apiFetch } from '../lib/api';

const apiBase = process.env.NEXT_PUBLIC_API_URL || 'http://localhost:8000';
const defaultTenant = process.env.NEXT_PUBLIC_TENANT_SLUG || 'educore-test-school';

type Intake = { id: string; name: string; code: string };

export default function Apply() {
  const [tenantSlug, setTenantSlug] = useState(defaultTenant);
  const [intakes, setIntakes] = useState<Intake[]>([]);
  const [message, setMessage] = useState('');
  const [error, setError] = useState('');
  const [busy, setBusy] = useState(false);

  useEffect(() => {
    if (!tenantSlug) return;
    fetch(apiBase + '/api/v1/public/admissions/intakes?tenant_slug=' + encodeURIComponent(tenantSlug))
      .then((response) => response.json())
      .then((body) => { if (!body.success) throw new Error(body.message); setIntakes(body.data.intakes); })
      .catch((reason) => setError(reason instanceof Error ? reason.message : 'Unable to load admission intakes.'));
  }, [tenantSlug]);

  async function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault(); const form = event.currentTarget; if (!(form instanceof HTMLFormElement)) return; setBusy(true); setMessage(''); setError('');
    try {
      const values = Object.fromEntries(new FormData(form));
      const response = await apiFetch('/api/v1/public/admissions/applications', { method: 'POST', headers: { Accept: 'application/json', 'Content-Type': 'application/json' }, body: JSON.stringify({ ...values, tenant_slug: tenantSlug }) });
      const body = await response.json().catch(() => ({}));
      if (!response.ok) throw new Error(body.message || 'Unable to submit your application.');
      setMessage('Application submitted. Reference: ' + (body.data?.application?.application_reference || 'received')); form.reset();
    } catch (reason) { setError(reason instanceof Error ? reason.message : 'Unable to submit your application.'); }
    finally { setBusy(false); }
  }

  return <SiteShell><section className="page-hero"><p className="eyebrow">ONLINE ADMISSION</p><h1>Start your application.</h1><p>Choose a published intake and send your details securely to the school.</p></section><form className="contact-form" onSubmit={submit}><label>School workspace<input value={tenantSlug} onChange={(event) => setTenantSlug(event.target.value)} required /></label><label>Admission intake<select name="intake_id" required defaultValue=""><option value="" disabled>{intakes.length ? 'Choose an intake' : 'No published intakes found'}</option>{intakes.map((intake) => <option key={intake.id} value={intake.id}>{intake.name}</option>)}</select></label><label>Branch ID<input name="branch_id" required placeholder="School-provided branch identifier" /></label><label>Applicant name<input name="name" required /></label><label>Email<input name="email" type="email" required /></label><label>Phone<input name="phone" /></label><label>Requested level<input name="requested_level" /></label>{error && <div className="form-error">{error}</div>}{message && <div className="form-success">{message}</div>}<button className="button" disabled={busy}>{busy ? 'Submitting…' : 'Submit application'}</button><Link href="/admissions">Back to admissions</Link></form></SiteShell>;
}
