import React, { useEffect, useState } from 'react';
import QRCode from 'qrcode';
import { backendConnectionError, backendResponseError, ensureCsrf, fetchBackend } from '../../lib/network';

type AccountUser = { id: string; name: string; email: string; email_verified_at?: string | null; status?: string };
type SecurityStatus = { email_verified: boolean; mfa_enabled: boolean; mfa_required: boolean; active_tokens: number; recovery_codes_remaining: number };
type SessionRow = { id: number | string; name: string; last_used_at?: string | null; created_at?: string | null; expires_at?: string | null };
type LoginAttempt = { id: string; channel: string; succeeded: boolean; user_agent?: string | null; created_at?: string | null };

async function accountApi<T>(path: string, options: RequestInit = {}): Promise<T> {
  const headers = new Headers({ Accept: 'application/json', ...(options.headers || {}) });
  let response: Response;
  try {
    if (options.method && !['GET', 'HEAD', 'OPTIONS'].includes(options.method.toUpperCase())) await ensureCsrf(headers);
    response = await fetchBackend(path, { ...options, credentials: 'include', headers });
  } catch (error) { throw backendConnectionError(error, path); }
  const body = await response.json().catch(() => ({}));
  if (!response.ok) throw backendResponseError(response.status, body, path);
  return body as T;
}

function ErrorMessage({ message }: { message: string }) { return message ? <div className="error" role="alert">{message}</div> : null; }

function MfaQrCode({ value }: { value: string }) {
  const [error, setError] = useState('');
  const canvasRef = React.useRef<HTMLCanvasElement>(null);

  useEffect(() => {
    let active = true;
    setError('');
    if (!value || !canvasRef.current) return () => { active = false; };
    QRCode.toCanvas(canvasRef.current, value, { width: 220, margin: 2, errorCorrectionLevel: 'M' })
      .catch(() => { if (active) setError('Unable to render the MFA QR code. Use the secret below instead.'); });
    return () => { active = false; };
  }, [value]);

  return <div className="mfa-qr-wrap"><canvas ref={canvasRef} aria-label="MFA authenticator QR code" />{error && <small className="error mfa-qr-error" role="alert">{error}</small>}</div>;
}

export function AccountPage({ kind }: { kind: 'profile' | 'security' }) {
  const [user, setUser] = useState<AccountUser | null>(null);
  const [security, setSecurity] = useState<SecurityStatus | null>(null);
  const [sessions, setSessions] = useState<SessionRow[]>([]);
  const [history, setHistory] = useState<LoginAttempt[]>([]);
  const [message, setMessage] = useState('');
  const [error, setError] = useState('');
  const [busy, setBusy] = useState(false);
  const [mfaSetup, setMfaSetup] = useState<{ secret: string; otpauth_url: string; recovery_codes: string[] } | null>(null);

  const load = async () => {
    setError('');
    try {
      const profile = await accountApi<{ data: { user: AccountUser } }>('/api/v1/auth/profile');
      setUser(profile.data.user);
      if (kind === 'security') {
        const [securityResponse, sessionsResponse, historyResponse] = await Promise.all([
          accountApi<{ data: SecurityStatus }>('/api/v1/auth/security'),
          accountApi<{ data: { sessions: SessionRow[] } }>('/api/v1/auth/sessions'),
          accountApi<{ data: { attempts: LoginAttempt[] } }>('/api/v1/auth/login-history'),
        ]);
        setSecurity(securityResponse.data);
        setSessions(sessionsResponse.data.sessions);
        setHistory(historyResponse.data.attempts);
      }
    } catch (reason) { setError(reason instanceof Error ? reason.message : 'Unable to load account data.'); }
  };

  useEffect(() => { void load(); }, [kind]);

  async function updateProfile(event: React.FormEvent<HTMLFormElement>) {
    event.preventDefault(); const form = event.currentTarget; if (!(form instanceof HTMLFormElement)) return; if (busy) return; setBusy(true); setMessage(''); setError('');
    try {
      const result = await accountApi<{ data: { user: AccountUser }; message: string }>('/api/v1/auth/profile', { method: 'PATCH', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(Object.fromEntries(new FormData(form))) });
      setUser(result.data.user); setMessage(result.message);
    } catch (reason) { setError(reason instanceof Error ? reason.message : 'Unable to update profile.'); } finally { setBusy(false); }
  }

  async function updatePassword(event: React.FormEvent<HTMLFormElement>) {
    event.preventDefault(); const form = event.currentTarget; if (!(form instanceof HTMLFormElement)) return; if (busy) return; setBusy(true); setMessage(''); setError('');
    try {
      const result = await accountApi<{ message: string }>('/api/v1/auth/password', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(Object.fromEntries(new FormData(form))) });
      form.reset(); setMessage(result.message); await load();
    } catch (reason) { setError(reason instanceof Error ? reason.message : 'Unable to update password.'); } finally { setBusy(false); }
  }

  async function resendVerification() {
    setBusy(true); setMessage(''); setError('');
    try {
      const result = await accountApi<{ message: string }>('/api/v1/auth/email/verification-notification', { method: 'POST' });
      setMessage(result.message);
    } catch (reason) { setError(reason instanceof Error ? reason.message : 'Unable to send verification instructions.'); } finally { setBusy(false); }
  }

  async function startMfa() {
    setBusy(true); setMessage(''); setError('');
    try { const result = await accountApi<{ data: { secret: string; otpauth_url: string; recovery_codes: string[] } }>('/api/v1/auth/mfa/setup', { method: 'POST' }); setMfaSetup(result.data); setMessage('Save the recovery codes before confirming MFA.'); }
    catch (reason) { setError(reason instanceof Error ? reason.message : 'Unable to start MFA enrollment.'); } finally { setBusy(false); }
  }

  async function confirmMfa(event: React.FormEvent<HTMLFormElement>) {
    event.preventDefault(); const form = event.currentTarget; if (!(form instanceof HTMLFormElement)) return; if (busy) return; setBusy(true); setMessage(''); setError('');
    try { const result = await accountApi<{ message: string }>('/api/v1/auth/mfa/confirm', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(Object.fromEntries(new FormData(form))) }); setMessage(result.message); setMfaSetup(null); await load(); }
    catch (reason) { setError(reason instanceof Error ? reason.message : 'Unable to confirm MFA.'); } finally { setBusy(false); }
  }

  async function disableMfa(event: React.FormEvent<HTMLFormElement>) {
    event.preventDefault(); const form = event.currentTarget; if (!(form instanceof HTMLFormElement)) return; if (busy) return; setBusy(true); setMessage(''); setError('');
    try { const result = await accountApi<{ message: string }>('/api/v1/auth/mfa/disable', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(Object.fromEntries(new FormData(form))) }); setMessage(result.message); form.reset(); await load(); }
    catch (reason) { setError(reason instanceof Error ? reason.message : 'Unable to disable MFA.'); } finally { setBusy(false); }
  }

  async function revokeSession(id: SessionRow['id']) {
    setBusy(true); setMessage(''); setError('');
    try { await accountApi(`/api/v1/auth/sessions/${id}`, { method: 'DELETE' }); setMessage('Session revoked.'); await load(); }
    catch (reason) { setError(reason instanceof Error ? reason.message : 'Unable to revoke session.'); } finally { setBusy(false); }
  }

  if (!user) return <section className="content"><div className="loading-bar">Loading account…</div><ErrorMessage message={error} /></section>;
  return <section className="content">
    <div className="page-head"><div><p className="eyebrow">ACCOUNT</p><h1>{kind === 'profile' ? 'Profile' : 'Security'}</h1><p className="subtitle">Manage the authenticated administrator account and active sessions.</p></div><span className="badge success">{user.email}</span></div>
    <ErrorMessage message={error} />{message && <div className="success-message" role="status">{message}</div>}
    {kind === 'profile' ? <div className="dashboard-columns">
      <form className="panel account-form" onSubmit={updateProfile}><div className="panel-head"><h2>Profile details</h2><span className="muted">{user.email_verified_at ? 'Verified email' : 'Verification required'}</span></div><label>Name<input name="name" defaultValue={user.name} required maxLength={160} /></label><label>Email address<input name="email" type="email" defaultValue={user.email} required /></label>{!user.email_verified_at && <div className="verification-callout"><strong>Verify your email address</strong><span>Verification is required before the next sign-in.</span><button type="button" className="secondary" onClick={() => void resendVerification()} disabled={busy}>Send verification email</button></div>}<button type="submit" className="primary" disabled={busy}>Save profile</button></form>
      <form className="panel account-form" onSubmit={updatePassword}><div className="panel-head"><h2>Password</h2><span className="muted">8–12 characters</span></div><label>Current password<input name="current_password" type="password" required /></label><label>New password<input name="password" type="password" minLength={8} maxLength={12} required /></label><label>Confirm new password<input name="password_confirmation" type="password" minLength={8} maxLength={12} required /></label><button type="submit" className="primary" disabled={busy}>Update password</button></form>
    </div> : <>
      {security && <div className="metric-grid"><article className="metric-card"><div><span className="muted">Email verification</span><strong>{security.email_verified ? 'Verified' : 'Required'}</strong></div></article><article className="metric-card"><div><span className="muted">MFA</span><strong>{security.mfa_enabled ? 'Enabled' : 'Disabled'}</strong></div></article><article className="metric-card"><div><span className="muted">Active sessions</span><strong>{security.active_tokens}</strong></div></article><article className="metric-card"><div><span className="muted">Recovery codes</span><strong>{security.recovery_codes_remaining}</strong></div></article></div>}
      <div className="dashboard-columns"><article className="panel account-form"><div className="panel-head"><h2>Multi-factor authentication</h2><span className="muted">TOTP authenticator</span></div>{security?.mfa_enabled ? <form onSubmit={disableMfa}><p>MFA is protecting this account. Enter a current authenticator code to disable it.</p><label>Authenticator code<input name="code" inputMode="numeric" pattern="[0-9]{6}" maxLength={6} required /></label><button type="submit" className="secondary" disabled={busy}>Disable MFA</button></form> : mfaSetup ? <form onSubmit={confirmMfa}><p>Scan this QR code with Google Authenticator, Microsoft Authenticator, or another TOTP app.</p><MfaQrCode value={mfaSetup.otpauth_url} /><p className="muted">If scanning is unavailable, enter this secret manually:</p><code className="security-secret">{mfaSetup.secret}</code><p className="muted">Recovery codes: {mfaSetup.recovery_codes.join(' · ')}</p><label>Authenticator code<input name="code" inputMode="numeric" pattern="[0-9]{6}" maxLength={6} required /></label><button type="submit" className="primary" disabled={busy}>Confirm MFA</button></form> : <><p>MFA is currently disabled for this account.</p><button type="button" className="primary" onClick={startMfa} disabled={busy}>Set up MFA</button></>}</article><article className="panel"><div className="panel-head"><h2>Active sessions</h2><span className="muted">Revoke individual tokens</span></div>{sessions.length ? <div className="activity-list">{sessions.map((session) => <div className="activity-row" key={session.id}><div><strong>{session.name}</strong><small>Created {session.created_at || 'unknown'}</small></div><button type="button" className="link danger" onClick={() => void revokeSession(session.id)}>Revoke</button></div>)}</div> : <div className="empty-inline">No active token sessions.</div>}</article></div>
      <article className="panel"><div className="panel-head"><h2>Login history</h2><span className="muted">Last 25 attempts</span></div>{history.length ? <div className="activity-list">{history.map((attempt) => <div className="activity-row" key={attempt.id}><div><strong>{attempt.succeeded ? 'Successful login' : 'Failed login'}</strong><small>{attempt.channel} · {attempt.user_agent || 'Unknown client'}</small></div><b>{attempt.created_at || ''}</b></div>)}</div> : <div className="empty-inline">No login history is available.</div>}</article>
    </>}
  </section>;
}
