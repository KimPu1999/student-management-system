'use client';

import { FormEvent, useState } from 'react';
import { apiFetch, apiJson, backendResponseError } from '../lib/api';

type JsonRecord = Record<string, unknown>;
type PortalWorkspace = { id: string; name: string; roles: string[] };
type PortalState = { token: string; tenantId: string; workspaces: PortalWorkspace[]; links: string[]; summary: JsonRecord; identity: JsonRecord; serviceRequests: JsonRecord[] };
type ResourceState = { key: string; records: JsonRecord[]; linked: boolean };

async function readJson(response: Response): Promise<JsonRecord> {
  const body = await response.json().catch(() => ({}));
  if (!response.ok) throw backendResponseError(response.status, body, response.url || '/api');
  return body as JsonRecord;
}

export default function PortalLogin({ role, title, description }: { role: string; title: string; description: string }) {
  const [challengeId, setChallengeId] = useState('');
  const [message, setMessage] = useState('');
  const [error, setError] = useState('');
  const [busy, setBusy] = useState(false);
  const [portal, setPortal] = useState<PortalState | null>(null);
  const [resource, setResource] = useState<ResourceState | null>(null);

  async function loadPortal(token: string, selectedTenantId?: string) {
    const authHeaders = { Accept: 'application/json', Authorization: `Bearer ${token}` };
    const me = await apiJson('/api/v1/auth/me', { headers: authHeaders });
    const memberships = (me.data as JsonRecord | undefined)?.memberships as JsonRecord[] | undefined;
    const workspaces = (memberships || []).map((membership) => ({ id: String(membership.id || ''), name: String(membership.name || 'School workspace'), roles: Array.isArray(membership.roles) ? membership.roles.map(String) : [] })).filter((workspace) => workspace.id);
    const tenantId = selectedTenantId && workspaces.some((workspace) => workspace.id === selectedTenantId) ? selectedTenantId : String(workspaces[0]?.id || '');
    if (!tenantId) throw new Error('No authorized school workspace is available for this account.');
    const overview = await apiJson(`/api/v1/portal/overview?portal_type=${encodeURIComponent(role.toLowerCase())}`, { headers: { ...authHeaders, 'X-Tenant-Id': tenantId } });
    const data = (overview.data || {}) as JsonRecord;
    setPortal({ token, tenantId, workspaces, links: (data.module_links as string[] | undefined) || [], summary: (data.summary as JsonRecord | undefined) || {}, identity: (data.identity as JsonRecord | undefined) || {}, serviceRequests: (data.service_requests as JsonRecord[] | undefined) || [] });
    setMessage(`${role} portal loaded from the live school workspace.`);
  }

  async function switchWorkspace(tenantId: string) {
    if (!portal || tenantId === portal.tenantId) return;
    setBusy(true); setError(''); setResource(null);
    try { await loadPortal(portal.token, tenantId); } catch (reason) { setError(reason instanceof Error ? reason.message : 'Unable to switch school workspace.'); } finally { setBusy(false); }
  }

  async function finishLogin(token: string, expiresAt?: string) {
    sessionStorage.setItem('educore_access_token', token);
    if (expiresAt) sessionStorage.setItem('educore_access_token_expires_at', expiresAt);
    sessionStorage.setItem('educore_portal_role', role);
    try {
      await loadPortal(token);
    } catch (reason) {
      sessionStorage.removeItem('educore_access_token');
      sessionStorage.removeItem('educore_access_token_expires_at');
      sessionStorage.removeItem('educore_portal_role');
      throw reason;
    }
  }

  async function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault(); const form = event.currentTarget; if (!(form instanceof HTMLFormElement)) return; if (busy) return; setBusy(true); setError(''); setMessage('');
    const values = Object.fromEntries(new FormData(form));
    try {
      const body = await readJson(await apiFetch('/api/v1/auth/token', { method: 'POST', headers: { Accept: 'application/json', 'Content-Type': 'application/json' }, body: JSON.stringify({ ...values, device_name: `${role.toLowerCase()}-web` }) }));
      if (body.code === 'MFA_REQUIRED') { setChallengeId(String((body.data as JsonRecord).challenge_id)); setMessage('Enter the code from your authenticator to finish signing in.'); return; }
      const data = body.data as JsonRecord;
      await finishLogin(String(data.token), data.expires_at ? String(data.expires_at) : undefined);
    } catch (reason) { setError(reason instanceof Error ? reason.message : 'Unable to connect to EDUCORE.'); } finally { setBusy(false); }
  }

  async function verifyMfa(event: FormEvent<HTMLFormElement>) {
    event.preventDefault(); const form = event.currentTarget; if (!(form instanceof HTMLFormElement)) return; if (busy) return; setBusy(true); setError(''); setMessage('');
    const values = Object.fromEntries(new FormData(form));
    if (!values.code && !values.recovery_code) { setError('Enter an authenticator code or a recovery code.'); setBusy(false); return; }
    try {
      const body = await readJson(await apiFetch('/api/v1/auth/mfa/verify', { method: 'POST', headers: { Accept: 'application/json', 'Content-Type': 'application/json' }, body: JSON.stringify({ challenge_id: challengeId, code: values.code || undefined, recovery_code: values.recovery_code || undefined }) }));
      const data = body.data as JsonRecord;
      await finishLogin(String(data.token), data.expires_at ? String(data.expires_at) : undefined); setChallengeId('');
    } catch (reason) { setError(reason instanceof Error ? reason.message : 'MFA verification failed.'); } finally { setBusy(false); }
  }

  async function loadResource(key: string) {
    if (!portal) return;
    setBusy(true); setError('');
    try {
      const body = await apiJson(`/api/v1/portal/resources/${key}?portal_type=${encodeURIComponent(role.toLowerCase())}`, { headers: { Accept: 'application/json', Authorization: `Bearer ${portal.token}`, 'X-Tenant-Id': portal.tenantId } });
      const data = (body.data || {}) as JsonRecord;
      setResource({ key, linked: Boolean(data.linked), records: (data.records as JsonRecord[] | undefined) || [] });
    } catch (reason) { setError(reason instanceof Error ? reason.message : 'Portal resource unavailable.'); } finally { setBusy(false); }
  }

  async function exportResource(key: string) {
    if (!portal) return;
    setBusy(true); setError('');
    try {
      const response = await apiFetch(`/api/v1/portal/resources/${key}/export?portal_type=${encodeURIComponent(role.toLowerCase())}`, { headers: { Accept: 'text/csv', Authorization: `Bearer ${portal.token}`, 'X-Tenant-Id': portal.tenantId } });
      if (!response.ok) { const body = await response.json().catch(() => ({})); throw new Error(String(body.message || `Export failed (${response.status})`)); }
      const blob = await response.blob();
      const url = URL.createObjectURL(blob); const anchor = document.createElement('a'); anchor.href = url; anchor.download = `educore-${key}.csv`; anchor.click(); URL.revokeObjectURL(url);
    } catch (reason) { setError(reason instanceof Error ? reason.message : 'Portal export unavailable.'); } finally { setBusy(false); }
  }

  async function submitServiceRequest(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const form = event.currentTarget;
    if (!(form instanceof HTMLFormElement) || !portal) return;
    setBusy(true); setError('');
    try {
      const values = {
        service_type: (form.elements.namedItem('service_type') as HTMLInputElement)?.value || '',
        subject: (form.elements.namedItem('subject') as HTMLInputElement)?.value || '',
        description: (form.elements.namedItem('description') as HTMLTextAreaElement)?.value || '',
      };
      const response = await apiFetch('/api/v1/portal/service-requests', { method: 'POST', headers: { Accept: 'application/json', 'Content-Type': 'application/json', Authorization: `Bearer ${portal.token}`, 'X-Tenant-Id': portal.tenantId }, body: JSON.stringify({ ...values, portal_type: role.toLowerCase() }) });
      await readJson(response); form.reset(); await loadPortal(portal.token, portal.tenantId); setMessage('Your service request was submitted to the school workspace.');
    } catch (reason) { setError(reason instanceof Error ? reason.message : 'Unable to submit the service request.'); } finally { setBusy(false); }
  }

  function signOut() { sessionStorage.removeItem('educore_access_token'); sessionStorage.removeItem('educore_access_token_expires_at'); sessionStorage.removeItem('educore_portal_role'); setPortal(null); setResource(null); setMessage('You have been signed out.'); }

  if (portal) {
    const attendance = (portal.summary.attendance as JsonRecord | undefined) || {};
    return <section className="portal-login"><div className="portal-login-copy"><p className="eyebrow">{role.toUpperCase()} PORTAL</p><h2>{title}</h2><p>{description}</p><div className="portal-summary"><strong>{String(portal.identity.full_name || 'Authorized workspace')}</strong><span>Attendance: {String(attendance.rate ?? '—')}%</span><span>Results: {String(portal.summary.results ?? 0)}</span><span>Courses: {String(portal.summary.courses ?? 0)}</span><span>Assignments: {String(portal.summary.assignments ?? 0)}</span><span>Outstanding fees: {String(portal.summary.outstanding_balance ?? 0)}</span></div></div><div className="portal-workspace"><label>School workspace<select value={portal.tenantId} onChange={(event) => void switchWorkspace(event.target.value)} disabled={busy}>{portal.workspaces.map((workspace) => <option key={workspace.id} value={workspace.id}>{workspace.name}</option>)}</select></label><div className="form-success">{message}</div><div className="portal-resource-grid">{portal.links.map((link) => <div key={link} className="portal-resource-actions"><button type="button" className="portal-resource" onClick={() => void loadResource(link)}>{link.replaceAll('-', ' ')}</button><button type="button" className="portal-export" onClick={() => void exportResource(link)} disabled={busy} aria-label={`Export ${link.replaceAll('-', ' ')}`}>CSV</button></div>)}</div><form className="portal-request-form" onSubmit={submitServiceRequest}><h3>Request school support</h3><input name="service_type" placeholder="Service type" required maxLength={80} /><input name="subject" placeholder="Subject" required maxLength={240} /><textarea name="description" placeholder="Describe what you need" rows={4} required maxLength={10000} /><button type="submit" className="button" disabled={busy}>{busy ? 'Submitting…' : 'Submit request'}</button></form>{portal.serviceRequests.length > 0 && <div className="portal-requests"><h3>Recent requests</h3>{portal.serviceRequests.map((request, index) => <article key={String(request.id || index)}><strong>{String(request.subject || 'Service request')}</strong><span>{String(request.status || 'submitted')} · {String(request.created_at || '')}</span></article>)}</div>}{busy && <p>Loading live portal data…</p>}{error && <div className="form-error">{error}</div>}{resource && <div className="portal-resource-results"><h3>{resource.key.replaceAll('-', ' ')}</h3>{!resource.linked || resource.records.length === 0 ? <p>No records are available for this linked account.</p> : resource.records.map((record, index) => <article key={String(record.id || index)}><strong>{String(record.title_en || record.invoice_number || record.status || resource.key)}</strong><span>{Object.entries(record).slice(0, 5).map(([key, value]) => `${key}: ${String(value ?? '—')}`).join(' · ')}</span></article>)}</div>}<button type="button" className="button" onClick={signOut}>Sign out</button></div></section>;
  }

  return <section className="portal-login"><div className="portal-login-copy"><p className="eyebrow">{role.toUpperCase()} PORTAL</p><h2>{title}</h2><p>{description}</p></div>{challengeId ? <form onSubmit={verifyMfa}><label>Authenticator code<input name="code" inputMode="numeric" pattern="[0-9]{6}" maxLength={6} /></label><label>Recovery code<input name="recovery_code" autoComplete="one-time-code" /></label><small>Use either your six-digit authenticator code or one unused recovery code.</small>{error && <div className="form-error">{error}</div>}{message && <div className="form-success">{message}</div>}<button type="submit" className="button" disabled={busy}>{busy ? 'Verifying…' : 'Verify and continue'}</button></form> : <form onSubmit={submit}><label>Email address<input name="email" type="email" autoComplete="username" required /></label><label>Password<input name="password" type="password" autoComplete="current-password" minLength={8} maxLength={12} required /></label>{error && <div className="form-error">{error}</div>}{message && <div className="form-success">{message}</div>}<button type="submit" className="button" disabled={busy}>{busy ? 'Signing in…' : 'Sign in securely'}</button></form>}</section>;
}
