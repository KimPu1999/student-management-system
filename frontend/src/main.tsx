import React, { useEffect, useState } from 'react';
import { createRoot } from 'react-dom/client';
import './styles.css';
import './styles/tokens.css';

const copy = {
  en: { dashboard: 'School Overview', welcome: 'Build a clearer path for every learner.', language: 'Language', appearance: 'Appearance', light: 'Light', dark: 'Dark', system: 'System', login: 'Sign in', email: 'Email address', password: 'Password', security: 'Security dashboard', securityIntro: 'Manage the ways your EDUCORE account stays protected.', logout: 'Sign out', retry: 'Try again', loading: 'Loading…', students: 'Students', branches: 'Branches', employees: 'Employees', guardians: 'Guardians', attendance: "Today's attendance", admissions: 'Pending admissions', chooseSchool: 'School workspace', noWorkspace: 'No authorized school workspace is available.' },
  my: { dashboard: 'ကျောင်းအနှစ်ချုပ်', welcome: 'ကျောင်းသားတိုင်းအတွက် ပိုမိုရှင်းလင်းသော လမ်းကြောင်းကို တည်ဆောက်ပါ။', language: 'ဘာသာစကား', appearance: 'အသွင်အပြင်', light: 'အလင်း', dark: 'အမှောင်', system: 'စနစ်', login: 'ဝင်ရောက်ရန်', email: 'အီးမေးလ်', password: 'စကားဝှက်', security: 'လုံခြုံရေး ဒက်ရှ်ဘုတ်', securityIntro: 'သင်၏ EDUCORE အကောင့်ကို ကာကွယ်ထားသည့် နည်းလမ်းများကို စီမံပါ။', logout: 'ထွက်ရန်', retry: 'ထပ်စမ်းရန်', loading: 'ဖွင့်နေသည်…', students: 'ကျောင်းသားများ', branches: 'ဌာနခွဲများ', employees: 'ဝန်ထမ်းများ', guardians: 'အုပ်ထိန်းသူများ', attendance: 'ယနေ့ တက်ရောက်မှု', admissions: 'စောင့်ဆိုင်းနေသော လျှောက်လွှာများ', chooseSchool: 'ကျောင်းအလုပ်နေရာ', noWorkspace: 'ခွင့်ပြုထားသော ကျောင်းအလုပ်နေရာ မရှိပါ။' },
} as const;
type Locale = keyof typeof copy;
type Copy = { [Key in keyof typeof copy.en]: string };
type User = { id: string; name: string; email: string };
type Membership = { id: string; name: string; slug: string };
type Session = { user: User; memberships: Membership[] };
type Metrics = Record<'students' | 'branches' | 'employees' | 'guardians' | 'attendance_today' | 'pending_admissions', number | null>;

async function api<T>(path: string, options: RequestInit = {}): Promise<T> {
  const response = await fetch(path, { ...options, credentials: 'include', headers: { Accept: 'application/json', ...(options.headers || {}) } });
  const body = await response.json().catch(() => ({}));
  if (!response.ok) throw new Error(body.message || `Request failed (${response.status})`);
  return body as T;
}

function useTheme() {
  const [theme, setTheme] = useState(localStorage.getItem('theme') || 'system');
  useEffect(() => { localStorage.setItem('theme', theme); document.documentElement.dataset.theme = theme; document.documentElement.classList.toggle('dark', theme === 'dark'); }, [theme]);
  return [theme, setTheme] as const;
}

function Header({ locale, setLocale, theme, setTheme, t, session, memberships, tenantId, setTenantId, onLogout }: { locale: Locale; setLocale: (value: Locale) => void; theme: string; setTheme: (value: string) => void; t: Copy; session: Session; memberships: Membership[]; tenantId: string; setTenantId: (value: string) => void; onLogout: () => void }) {
  return <header><button className="menu" aria-label="Toggle navigation">☰</button><div className="crumb">EDUCORE</div><div className="header-actions"><select aria-label={t.chooseSchool} value={tenantId} onChange={(event) => setTenantId(event.target.value)}><option value="">{t.chooseSchool}</option>{memberships.map((membership) => <option value={membership.id} key={membership.id}>{membership.name}</option>)}</select><select aria-label={t.language} value={locale} onChange={(event) => setLocale(event.target.value as Locale)}><option value="en">English</option><option value="my">မြန်မာ</option></select><select aria-label={t.appearance} value={theme} onChange={(event) => setTheme(event.target.value)}><option value="system">{t.system}</option><option value="light">{t.light}</option><option value="dark">{t.dark}</option></select><span className="user-name">{session.user.name}</span><button className="link" onClick={onLogout}>{t.logout}</button></div></header>;
}

function Login({ t, onSignedIn }: { t: Copy; onSignedIn: () => void }) {
  const [busy, setBusy] = useState(false); const [showPassword, setShowPassword] = useState(false); const [message, setMessage] = useState('');
  async function submit(event: React.FormEvent<HTMLFormElement>) {
    event.preventDefault(); setBusy(true); setMessage('');
    try {
      await fetch('/sanctum/csrf-cookie', { credentials: 'include' });
      const token = decodeURIComponent(document.cookie.split('; ').find((cookie) => cookie.startsWith('XSRF-TOKEN='))?.split('=')[1] || '');
      await api('/api/v1/auth/login', { method: 'POST', headers: { 'Content-Type': 'application/json', 'X-XSRF-TOKEN': token }, body: JSON.stringify(Object.fromEntries(new FormData(event.currentTarget))) });
      onSignedIn();
    } catch (error) { setMessage(error instanceof Error ? error.message : 'Unable to connect to the authentication service.'); } finally { setBusy(false); }
  }
  return <div className="auth-page"><div className="auth-brand"><div className="brand"><span className="brand-mark">⌂</span><span>EDUCORE</span></div><p>Smart Education Management</p></div><form className="auth-card" onSubmit={submit}><p className="eyebrow">WELCOME BACK</p><h1>{t.login}</h1><p className="subtitle">Access your authorized education workspace.</p><label>{t.email}<input name="email" type="email" autoComplete="email" required /></label><label>{t.password}<span className="password-field"><input name="password" type={showPassword ? 'text' : 'password'} autoComplete="current-password" required /><button type="button" className="show-password" onClick={() => setShowPassword(!showPassword)}>{showPassword ? 'Hide' : 'Show'}</button></span></label><label className="check"><input name="remember" type="checkbox" value="1" /> Remember me</label>{message && <div className="error" role="alert">{message}</div>}<button className="primary full" disabled={busy}>{busy ? 'Checking…' : t.login}</button><a className="link center" href="mailto:support@educore.local">Forgot password?</a></form></div>;
}

function MetricCard({ label, value }: { label: string; value: number | null }) { return <article className="card metric-card"><span className="muted">{label}</span><strong>{value === null ? '—' : value.toLocaleString()}</strong><span className="metric-caption">Live PostgreSQL data</span></article>; }

function Dashboard({ t, session, tenantId, retry, onRetry }: { t: Copy; session: Session; tenantId: string; retry: number; onRetry: () => void }) {
  const [metrics, setMetrics] = useState<Metrics | null>(null); const [error, setError] = useState('');
  useEffect(() => { if (!tenantId) return; setMetrics(null); setError(''); api<{ data: Metrics }>('/api/v1/dashboard/overview', { headers: { 'X-Tenant-Id': tenantId } }).then((result) => setMetrics(result.data)).catch((reason) => setError(reason instanceof Error ? reason.message : 'Unable to load dashboard.')); }, [tenantId, retry]);
  if (!tenantId) return <section className="content"><div className="empty"><div className="empty-icon">◈</div><strong>{t.chooseSchool}</strong><p>{t.noWorkspace}</p></div></section>;
  if (error) return <section className="content"><div className="error" role="alert">{error} <button className="link" onClick={onRetry}>{t.retry}</button></div></section>;
  const cards: Array<[string, number | null]> = [[t.students, metrics?.students ?? null], [t.branches, metrics?.branches ?? null], [t.employees, metrics?.employees ?? null], [t.guardians, metrics?.guardians ?? null], [t.attendance, metrics?.attendance_today ?? null], [t.admissions, metrics?.pending_admissions ?? null]];
  return <section className="content"><div className="page-head"><div><p className="eyebrow">OVERVIEW</p><h1>{t.dashboard}</h1><p className="subtitle">{t.welcome}</p></div><span className="badge success">{session.user.email}</span></div><div className="metric-grid">{cards.map(([label, value]) => <MetricCard key={label} label={label} value={value} />)}</div><div className="notice"><div className="notice-icon">✓</div><div><strong>Connected to the authorized workspace</strong><p>Dashboard metrics are loaded from the API and scoped to the selected school.</p></div></div></section>;
}

function Security({ t }: { t: Copy }) { const cards: Array<[string, string, string]> = [['Email verification', 'The authentication service reports the verified state.', 'Configured'], [t.security, 'MFA enrollment and recovery-code management.', 'Pending'], ['Active sessions', 'Review and revoke active sessions.', 'Pending'], ['Login history', 'Paginated successful and failed login events.', 'Pending']]; return <section className="content"><div className="page-head"><div><p className="eyebrow">ACCOUNT SECURITY</p><h1>{t.security}</h1><p className="subtitle">{t.securityIntro}</p></div></div><div className="security-grid">{cards.map(([title, description, status]) => <article className="card security-card" key={title}><div className="security-icon">✓</div><div><h3>{title}</h3><p>{description}</p><span className="badge neutral">{status}</span></div></article>)}</div></section>; }

function App() {
  const [locale, setLocale] = useState<Locale>((localStorage.getItem('locale') as Locale) || 'en'); const [theme, setTheme] = useTheme(); const [hash, setHash] = useState(location.hash); const [session, setSession] = useState<Session | null>(null); const [authLoading, setAuthLoading] = useState(true); const [retry, setRetry] = useState(0); const [tenantId, setTenantIdState] = useState(localStorage.getItem('tenant_id') || ''); const t: Copy = copy[locale];
  const setTenantId = (value: string) => { localStorage.setItem('tenant_id', value); setTenantIdState(value); };
  useEffect(() => { localStorage.setItem('locale', locale); document.documentElement.lang = locale; }, [locale]);
  useEffect(() => { const onHashChange = () => setHash(location.hash); addEventListener('hashchange', onHashChange); return () => removeEventListener('hashchange', onHashChange); }, []);
  useEffect(() => { api<{ data: Session }>('/api/v1/auth/me').then((result) => { setSession(result.data); if (!tenantId && result.data.memberships[0]) setTenantId(result.data.memberships[0].id); }).catch(() => setSession(null)).finally(() => setAuthLoading(false)); }, [retry]);
  const logout = async () => { await api('/api/v1/auth/logout', { method: 'POST' }).catch(() => undefined); setSession(null); location.hash = '#login'; };
  if (authLoading) return <div className="loading-page">{t.loading}</div>;
  if (hash === '#login' || !session) return <Login t={t} onSignedIn={() => { setAuthLoading(true); setRetry((value) => value + 1); location.hash = ''; }} />;
  return <div className="shell"><aside><div className="brand"><span className="brand-mark">⌂</span><span>EDUCORE</span></div><nav><a className={!hash ? 'active' : ''} href="#">⌂ <span>{t.dashboard}</span></a><a className={hash === '#security' ? 'active' : ''} href="#security">◈ <span>{t.security}</span></a><a href="#students">◌ <span>{t.students}</span></a></nav><div className="side-foot">Smart Education Management</div></aside><main><Header locale={locale} setLocale={setLocale} theme={theme} setTheme={setTheme} t={t} session={session} memberships={session.memberships} tenantId={tenantId} setTenantId={setTenantId} onLogout={logout} />{hash === '#security' ? <Security t={t} /> : <Dashboard t={t} session={session} tenantId={tenantId} retry={retry} onRetry={() => setRetry((value) => value + 1)} />}</main></div>;
}

createRoot(document.getElementById('app')!).render(<App />);
