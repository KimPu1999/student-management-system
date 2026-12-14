import React, { useEffect, useMemo, useState } from 'react';
import { createRoot } from 'react-dom/client';
import './styles.css';
import './styles/tokens.css';
import { AccountPage } from './features/auth/AccountPages';
import { RecoveryPage } from './features/auth/RecoveryPages';
import { ExecutiveAnalyticsPage } from './features/analytics/ExecutiveAnalyticsPage';
import { EnterpriseModulePage } from './features/modules/EnterpriseModulePage';

type Locale = 'en' | 'my';
type Theme = 'system' | 'light' | 'dark';
type User = { id: string; name: string; email: string };
type Membership = { id: string; name: string; slug: string };
type Session = { user: User; memberships: Membership[] };
type TrendPoint = { label: string; value?: number | null; revenue?: number | null; expenses?: number | null };
type Metrics = Record<string, number | null> & { recent_payments?: Array<Record<string, unknown>>; recent_activities?: Array<Record<string, unknown>>; notifications?: Array<Record<string, unknown>>; calendar?: Array<Record<string, unknown>>; upcoming_examination_sessions?: Array<Record<string, unknown>>; quick_actions?: Array<{ key: string; label: string; module: string }>; academic_performance?: { average_percentage: number | null; graded_subjects: number }; enrollment_trend?: TrendPoint[]; finance_trend?: TrendPoint[]; notification_count?: number | null };
type ModuleItem = { key: string; title: string; href: string; available: boolean; read_only: boolean; unavailable_reason?: string | null };
type ModuleGroup = { key: string; label: string; items: ModuleItem[] };
type ModuleResponse = { data: { module: string; title: string; columns: string[]; fields?: string[]; read_only: boolean; rows: { data: Array<Record<string, unknown>>; total: number; current_page: number; last_page: number } } };

const copy = {
  en: { login: 'Sign in', email: 'Email address', password: 'Password', dashboard: 'Dashboard', logout: 'Sign out', loading: 'Loading…', chooseSchool: 'School workspace', language: 'Language', appearance: 'Appearance', light: 'Light', dark: 'Dark', system: 'System', retry: 'Try again', search: 'Search records', create: 'Create record', save: 'Save', cancel: 'Cancel', archive: 'Archive', readOnly: 'Read only', live: 'Live PostgreSQL data', noData: 'No records yet', overview: 'Overview', welcome: 'A connected view of the authorized education workspace.' },
  my: { login: 'ဝင်ရောက်ရန်', email: 'အီးမေးလ်', password: 'စကားဝှက်', dashboard: 'ဒက်ရှ်ဘုတ်', logout: 'ထွက်ရန်', loading: 'ဖွင့်နေသည်…', chooseSchool: 'ကျောင်းအလုပ်နေရာ', language: 'ဘာသာစကား', appearance: 'အသွင်အပြင်', light: 'အလင်း', dark: 'အမှောင်', system: 'စနစ်', retry: 'ထပ်စမ်းရန်', search: 'မှတ်တမ်းများရှာရန်', create: 'မှတ်တမ်းအသစ်', save: 'သိမ်းရန်', cancel: 'ပယ်ဖျက်ရန်', archive: 'သိမ်းဆည်းရန်', readOnly: 'ဖတ်ရှုရန်သာ', live: 'PostgreSQL ဒေတာ', noData: 'မှတ်တမ်းမရှိသေးပါ', overview: 'အနှစ်ချုပ်', welcome: 'ခွင့်ပြုထားသော ပညာရေးအလုပ်နေရာ၏ ချိတ်ဆက်ထားသော မြင်ကွင်း။' },
} as const;
type Copy = { [Key in keyof typeof copy.en]: string };

// The fallback is a structural shell only. It must never imply that a module
// is backed by the current database when the tenant-scoped catalog is down.
const pairs = (values: string[][], readOnly = true): ModuleItem[] => values.map(([key, title]) => ({ key, title, href: '#module/' + key, available: false, read_only: readOnly }));
const group = (key: string, label: string, values: string[][], readOnly = true): ModuleGroup => ({ key, label, items: pairs(values, readOnly) });
const fallbackGroups: ModuleGroup[] = [
  group('overview', 'Overview', [['dashboard', 'Dashboard'], ['analytics', 'Analytics'], ['activities', 'Activities']]),
  group('organization', 'Organization', [['schools', 'Schools'], ['tenants', 'Tenants'], ['school-profile', 'School profile'], ['branches', 'Branches'], ['departments', 'Departments'], ['academic-years', 'Academic years']], false),
  group('people', 'People', [['students', 'Students'], ['teachers', 'Teachers'], ['guardians', 'Guardians'], ['employees', 'Employees'], ['enrollment', 'Student enrollment']], false),
  group('academic', 'Academic', [['grades', 'Grades'], ['classes', 'Classes'], ['sections', 'Sections'], ['subjects', 'Subjects'], ['curriculum', 'Curriculum'], ['academic-terms', 'Academic terms']], false),
  group('attendance', 'Attendance and Timetable', [['student-attendance', 'Student attendance'], ['teacher-attendance', 'Teacher attendance'], ['attendance-reports', 'Attendance reports'], ['timetable', 'Timetable'], ['classroom-scheduling', 'Classroom scheduling']]),
  group('examinations', 'Examinations', [['examinations', 'Examinations'], ['exam-schedule', 'Exam schedule'], ['marks-entry', 'Marks entry'], ['grading', 'Grading'], ['gpa', 'GPA'], ['cgpa', 'CGPA'], ['results', 'Results'], ['transcripts', 'Transcripts'], ['certificates', 'Certificates']]),
  group('lms', 'Learning Management System', [['courses', 'Courses'], ['modules', 'Modules'], ['lessons', 'Lessons'], ['learning-materials', 'Learning materials'], ['assignments', 'Assignments'], ['submissions', 'Submissions'], ['quizzes', 'Quizzes'], ['question-banks', 'Question banks'], ['learning-progress', 'Learning progress']]),
  group('admissions', 'Admissions', [['applications', 'Applications'], ['admission-review', 'Admission review'], ['admission-approval', 'Admission approval'], ['admission-enrollment', 'Enrollment'], ['student-transfers', 'Student transfers']]),
  group('finance', 'Finance', [['fee-structures', 'Fee structures'], ['student-billing', 'Student billing'], ['invoices', 'Invoices'], ['payments', 'Payments'], ['receipts', 'Receipts'], ['discounts', 'Discounts'], ['scholarships', 'Scholarships'], ['refunds', 'Refunds'], ['outstanding-balances', 'Outstanding balances']]),
  group('accounting', 'Accounting', [['chart-of-accounts', 'Chart of accounts'], ['journal-entries', 'Journal entries'], ['general-ledger', 'General ledger'], ['trial-balance', 'Trial balance'], ['income-statement', 'Income statement'], ['balance-sheet', 'Balance sheet'], ['cash-flow', 'Cash flow']]),
  group('hr', 'Human Resources', [['hr-employees', 'Employees'], ['hr-departments', 'Departments'], ['staff-attendance', 'Staff attendance'], ['leave-management', 'Leave management'], ['payroll', 'Payroll'], ['salary-management', 'Salary management']]),
  group('library', 'Library', [['books', 'Books'], ['book-categories', 'Categories'], ['authors', 'Authors'], ['borrowing', 'Borrowing'], ['returns', 'Returns'], ['library-reports', 'Library reports']]),
  group('transport', 'Transport', [['vehicles', 'Vehicles'], ['drivers', 'Drivers'], ['routes', 'Routes'], ['transport-student-assignments', 'Student assignments'], ['transport-fees', 'Transport fees']]),
  group('hostel', 'Hostel', [['hostel-buildings', 'Buildings'], ['rooms', 'Rooms'], ['beds', 'Beds'], ['hostel-allocation', 'Student allocation'], ['hostel-fees', 'Hostel fees']]),
  group('inventory', 'Inventory and Purchasing', [['products', 'Products'], ['product-categories', 'Categories'], ['suppliers', 'Suppliers'], ['warehouses', 'Warehouses'], ['stock-movements', 'Stock movements'], ['purchase-orders', 'Purchase orders'], ['stock-reports', 'Stock reports']]),
  group('assets', 'Fixed Assets', [['asset-register', 'Asset register'], ['asset-categories', 'Asset categories'], ['depreciation', 'Depreciation'], ['asset-maintenance', 'Maintenance'], ['asset-disposal', 'Asset disposal']]),
  group('health', 'Health Operations', [['student-health-profiles', 'Student health profiles'], ['medical-records', 'Medical records'], ['clinic-visits', 'Clinic visits'], ['health-reports', 'Health reports']]),
  group('communication', 'Communication', [['messages', 'Messages'], ['notifications', 'Notifications'], ['announcements', 'Announcements'], ['support', 'Support']]),
  group('website', 'Website and CMS', [['website-pages', 'Website pages'], ['media-library', 'Media library'], ['news', 'News'], ['events', 'Events'], ['public-admissions', 'Public admissions'], ['contact-messages', 'Contact messages']]),
  group('reports', 'Reports', [['student-reports', 'Student reports'], ['academic-reports', 'Academic reports'], ['attendance-reports-all', 'Attendance reports'], ['examination-reports', 'Examination reports'], ['finance-reports', 'Finance reports'], ['accounting-reports', 'Accounting reports'], ['hr-reports', 'HR reports'], ['operational-reports', 'Operational reports']]),
  group('ai', 'AI Intelligence', [['ai-assistant', 'AI assistant'], ['academic-insights', 'Academic insights'], ['knowledge-base', 'Knowledge base'], ['rag-integration', 'RAG integration']]),
  group('administration', 'Administration', [['users', 'Users'], ['roles', 'Roles'], ['permissions', 'Permissions'], ['tenant-management', 'Tenant management'], ['branch-management', 'Branch management'], ['security', 'Security'], ['audit-logs', 'Audit logs'], ['system-settings', 'System settings']]),
];

async function api<T>(path: string, options: RequestInit = {}): Promise<T> {
  const headers = new Headers({ Accept: 'application/json', ...(options.headers || {}) });
  if (options.method && !['GET', 'HEAD', 'OPTIONS'].includes(options.method.toUpperCase())) {
    await fetch('/sanctum/csrf-cookie', { credentials: 'include' });
    const token = decodeURIComponent(document.cookie.split('; ').find((cookie) => cookie.startsWith('XSRF-TOKEN='))?.split('=')[1] || '');
    if (token) headers.set('X-XSRF-TOKEN', token);
  }
  const response = await fetch(path, { ...options, credentials: 'include', headers });
  const body = await response.json().catch(() => ({}));
  if (!response.ok) throw new Error(body.message || 'Request failed (' + response.status + ')');
  return body as T;
}

function useTheme(): [Theme, (theme: Theme) => void] {
  const [theme, setTheme] = useState<Theme>((localStorage.getItem('theme') as Theme) || 'system');
  useEffect(() => {
    localStorage.setItem('theme', theme);
    const media = window.matchMedia('(prefers-color-scheme: dark)');
    const apply = () => {
      const dark = theme === 'dark' || (theme === 'system' && media.matches);
      document.documentElement.dataset.theme = theme;
      document.documentElement.classList.toggle('dark', dark);
    };
    apply();
    if (theme === 'system') media.addEventListener('change', apply);
    return () => media.removeEventListener('change', apply);
  }, [theme]);
  return [theme, setTheme];
}

function Login({ t, onSignedIn, navigate }: { t: Copy; onSignedIn: () => void; navigate: (path: string) => void }) {
  const [busy, setBusy] = useState(false); const [error, setError] = useState('');
  async function submit(event: React.FormEvent<HTMLFormElement>) {
    event.preventDefault(); const form = event.currentTarget; if (!(form instanceof HTMLFormElement)) return; setBusy(true); setError('');
    try {
      await fetch('/sanctum/csrf-cookie', { credentials: 'include' });
      const token = decodeURIComponent(document.cookie.split('; ').find((cookie) => cookie.startsWith('XSRF-TOKEN='))?.split('=')[1] || '');
      const result = await api<{ code?: string; data?: { challenge_id?: string } }>('/api/v1/auth/login', { method: 'POST', headers: { 'Content-Type': 'application/json', 'X-XSRF-TOKEN': token }, body: JSON.stringify(Object.fromEntries(new FormData(form))) });
      if (result.code === 'MFA_REQUIRED' && result.data?.challenge_id) { navigate('/mfa?challenge=' + encodeURIComponent(result.data.challenge_id)); return; }
      onSignedIn();
    } catch (reason) { setError(reason instanceof Error ? reason.message : 'Authentication service unavailable.'); } finally { setBusy(false); }
  }
  return <div className="auth-page"><div className="auth-brand"><div className="brand"><span className="brand-mark">⌂</span><span>EDUCORE</span></div><p>Smart Education Management</p></div><form className="auth-card" onSubmit={submit}><p className="eyebrow">SECURE ADMINISTRATION</p><h1>{t.login}</h1><p className="subtitle">Access the education workspace assigned to your account.</p><label>{t.email}<input name="email" type="email" autoComplete="email" required /></label><label>{t.password}<input name="password" type="password" autoComplete="current-password" required /></label><label className="check"><input name="remember" type="checkbox" value="1" /> Remember this device</label>{error && <div className="error" role="alert">{error}</div>}<button className="primary full" disabled={busy}>{busy ? t.loading : t.login}</button><button type="button" className="link center" onClick={() => navigate('/forgot-password')}>Forgot password?</button></form></div>;
}

function Sidebar({ groups, collapsed, setCollapsed, hash }: { groups: ModuleGroup[]; collapsed: boolean; setCollapsed: (value: boolean) => void; hash: string }) {
  const [open, setOpen] = useState<Record<string, boolean>>(() => JSON.parse(localStorage.getItem('nav-groups') || '{}'));
  const toggle = (key: string) => { const next = { ...open, [key]: open[key] === false }; setOpen(next); localStorage.setItem('nav-groups', JSON.stringify(next)); };
  return <aside className={collapsed ? 'sidebar collapsed' : 'sidebar'}><div className="brand"><span className="brand-mark">⌂</span>{!collapsed && <span>EDUCORE</span>}</div><nav className="nav-groups">{groups.map((item) => <div className="nav-group" key={item.key}><button className="nav-group-title" onClick={() => toggle(item.key)}><span>{item.label}</span><span>{open[item.key] === false ? '+' : '−'}</span></button>{open[item.key] !== false && item.items.map((nav) => nav.available ? <a className={hash === nav.href || (!hash && nav.key === 'dashboard') ? 'nav-item active' : 'nav-item'} href={nav.href} key={nav.key} title={nav.title}><span className="nav-icon">·</span>{!collapsed && <span>{nav.title}</span>}</a> : <span className="nav-item unavailable" key={nav.key} title={nav.unavailable_reason || 'Unavailable in this database contract'}><span className="nav-icon">·</span>{!collapsed && <span>{nav.title} <small>({nav.unavailable_reason || 'unavailable'})</small></span>}</span>)}</div>)}</nav><button className="collapse-button" onClick={() => setCollapsed(!collapsed)}>{collapsed ? '→' : '←'} {!collapsed && 'Collapse'}</button></aside>;
}

function Header({ t, session, memberships, tenantId, setTenantId, locale, setLocale, theme, setTheme, onLogout, onMenu }: { t: Copy; session: Session; memberships: Membership[]; tenantId: string; setTenantId: (value: string) => void; locale: Locale; setLocale: (value: Locale) => void; theme: Theme; setTheme: (value: Theme) => void; onLogout: () => void; onMenu: () => void }) {
  return <header className="topbar"><button className="mobile-menu" onClick={onMenu} aria-label="Open navigation">☰</button><div className="topbar-title">EDUCORE <span>/ Admin workspace</span></div><div className="topbar-actions"><select aria-label={t.chooseSchool} value={tenantId} onChange={(event) => setTenantId(event.target.value)}><option value="">{t.chooseSchool}</option>{memberships.map((membership) => <option key={membership.id} value={membership.id}>{membership.name}</option>)}</select><select aria-label={t.language} value={locale} onChange={(event) => setLocale(event.target.value as Locale)}><option value="en">EN</option><option value="my">မြန်မာ</option></select><select aria-label={t.appearance} value={theme} onChange={(event) => setTheme(event.target.value as Theme)}><option value="system">{t.system}</option><option value="light">{t.light}</option><option value="dark">{t.dark}</option></select><details className="profile-menu"><summary><span className="avatar">{session.user.name.slice(0, 1).toUpperCase()}</span><span className="profile-name">{session.user.name}</span></summary><div className="profile-menu-panel"><a href="/profile">Profile</a><a href="/security">Security</a><button className="link" onClick={onLogout}>{t.logout}</button></div></details></div></header>;
}

function MetricCard({ label, value, icon }: { label: string; value: number | null | undefined; icon: string }) {
  return <article className="metric-card"><div className="metric-icon">{icon}</div><div><span className="muted">{label}</span><strong>{value === null || value === undefined ? '—' : typeof value === 'number' ? value.toLocaleString() : value}</strong><small>PostgreSQL</small></div></article>;
}

function TrendBars({ points, mode = 'value' }: { points: TrendPoint[]; mode?: 'value' | 'finance' }) {
  const maximum = Math.max(1, ...points.flatMap((point) => mode === 'finance' ? [point.revenue || 0, point.expenses || 0] : [point.value || 0]));
  return <div className="trend-chart">{points.map((point) => <div className="trend-column" key={point.label}><div className="trend-bars">{mode === 'finance' ? <><span className="trend-bar revenue" style={{ height: `${((point.revenue || 0) / maximum) * 100}%` }} title={`Revenue: ${point.revenue ?? '—'}`} /><span className="trend-bar expenses" style={{ height: `${((point.expenses || 0) / maximum) * 100}%` }} title={`Expenses: ${point.expenses ?? '—'}`} /></> : <span className="trend-bar value" style={{ height: `${((point.value || 0) / maximum) * 100}%` }} title={`${point.value ?? '—'}`} />}</div><small>{point.label}</small></div>)}</div>;
}

function Dashboard({ t, tenantId, retry, onRetry, session, navigate }: { t: Copy; tenantId: string; retry: number; onRetry: () => void; session: Session; navigate: (path: string) => void }) {
  const [metrics, setMetrics] = useState<Metrics | null>(null); const [error, setError] = useState('');
  useEffect(() => { if (!tenantId) return; setError(''); api<{ data: Metrics }>('/api/v1/dashboard/overview', { headers: { 'X-Tenant-Id': tenantId } }).then((result) => setMetrics(result.data)).catch((reason) => setError(reason instanceof Error ? reason.message : 'Unable to load dashboard.')); }, [tenantId, retry]);
  if (!tenantId) return <section className="content"><div className="empty-state"><h2>{t.chooseSchool}</h2><p>Select an authorized workspace to load live metrics.</p></div></section>;
  if (error) return <section className="content"><div className="error" role="alert">{error} <button className="link" onClick={onRetry}>{t.retry}</button></div></section>;
  const cards = [['Students', metrics?.students, 'ST'], ['Teachers', metrics?.teachers, 'TR'], ['Guardians', metrics?.guardians, 'GU'], ['Employees', metrics?.employees, 'EM'], ['Active classes', metrics?.active_classes, 'CL'], ['Pending admissions', metrics?.pending_admissions, 'AD'], ['Upcoming examinations', metrics?.upcoming_examinations, 'EX'], ['Attendance today', metrics?.attendance_today, 'AT'], ['Attendance rate (%)', metrics?.attendance_rate, 'AT'], ['Outstanding fees', metrics?.outstanding_fees, 'MMK'], ['Total revenue', metrics?.total_revenue, 'RV'], ['Total expenses', metrics?.total_expenses, 'EX'], ['Branches', metrics?.branches, 'BR']] as const;
  const notifications = metrics?.notifications || [];
  const calendar = metrics?.calendar || [];
  return <section className="content"><div className="page-head"><div><p className="eyebrow">{t.overview.toUpperCase()}</p><h1>{t.dashboard}</h1><p className="subtitle">{t.welcome}</p></div><span className="badge success">{session.user.email}</span></div><div className="metric-grid">{cards.map(([label, value, icon]) => <MetricCard key={label} label={label} value={value} icon={icon} />)}</div><article className="panel quick-actions"><div className="panel-head"><h2>Quick actions</h2><span className="muted">Open a live workspace</span></div>{metrics?.quick_actions?.length ? <div className="quick-action-list">{metrics.quick_actions.map((action) => <button className="secondary" key={action.key} onClick={() => { window.location.hash = '#module/' + action.module; }}>{action.label}</button>)}</div> : <div className="empty-inline">No write actions are available for this role.</div>}</article><div className="dashboard-columns"><article className="panel"><div className="panel-head"><h2>Enrollment trend</h2><span className="muted">Admissions by month</span></div>{metrics?.enrollment_trend?.length ? <TrendBars points={metrics.enrollment_trend} /> : <div className="empty-inline">Enrollment trend is unavailable.</div>}</article><article className="panel"><div className="panel-head"><h2>Financial trend</h2><span className="muted">Revenue / expenses</span></div>{metrics?.finance_trend?.length ? <TrendBars points={metrics.finance_trend} mode="finance" /> : <div className="empty-inline">Financial trend is unavailable.</div>}</article></div><div className="dashboard-columns"><article className="panel"><div className="panel-head"><h2>Recent payments</h2><span className="muted">Live records</span></div>{metrics?.recent_payments?.length ? <div className="activity-list">{metrics.recent_payments.map((item, index) => <div className="activity-row" key={index}><span className="activity-dot">₿</span><div><strong>{String(item.payment_number || 'Payment')}</strong><small>{String(item.status || 'pending')}</small></div><b>{String(item.amount || '—')} {String(item.currency || '')}</b></div>)}</div> : <div className="empty-inline">No payment records are available.</div>}</article><article className="panel"><div className="panel-head"><h2>Academic performance</h2><span className="muted">Published grade data</span></div>{metrics?.academic_performance ? <div className="performance-stat"><strong>{metrics.academic_performance.average_percentage === null ? '—' : `${metrics.academic_performance.average_percentage}%`}</strong><span>{metrics.academic_performance.graded_subjects.toLocaleString()} graded subjects</span></div> : <div className="empty-inline">Academic performance is unavailable.</div>}</article></div><div className="dashboard-columns"><article className="panel"><div className="panel-head"><h2>Notifications</h2><span className="muted">{metrics?.notification_count ?? '—'} total</span></div>{notifications.length ? <div className="activity-list">{notifications.map((item, index) => <div className="activity-row" key={index}><span className="activity-dot">!</span><div><strong>{String(item.notification_type || 'Notification')}</strong><small>{String(item.status || 'queued')}</small></div><b>{String(item.created_at || '')}</b></div>)}</div> : <div className="empty-inline">No notifications are available.</div>}</article><article className="panel"><div className="panel-head"><h2>School calendar</h2><span className="muted">Upcoming events</span></div>{calendar.length ? <div className="activity-list">{calendar.map((item, index) => <div className="activity-row" key={index}><span className="activity-dot">◆</span><div><strong>{String(item.title || 'Calendar event')}</strong><small>{String(item.event_type || 'event')}</small></div><b>{String(item.starts_on || '')}</b></div>)}</div> : <div className="empty-inline">No upcoming calendar events.</div>}</article></div><div className="dashboard-columns"><article className="panel"><div className="panel-head"><h2>Recent activities</h2><span className="muted">Audit trail</span></div>{metrics?.recent_activities?.length ? <div className="activity-list">{metrics.recent_activities.map((item, index) => <div className="activity-row" key={index}><span className="activity-dot">·</span><div><strong>{String(item.action || 'Activity')}</strong><small>{String(item.subject_type || 'System')}</small></div><b>{String(item.created_at || '')}</b></div>)}</div> : <div className="empty-inline">No activity has been recorded yet.</div>}</article><article className="panel"><div className="panel-head"><h2>Upcoming examination sessions</h2><span className="muted">Scheduled</span></div>{metrics?.upcoming_examination_sessions?.length ? <div className="activity-list">{metrics.upcoming_examination_sessions.map((item, index) => <div className="activity-row" key={index}><span className="activity-dot">EX</span><div><strong>{String(item.service_date || 'Exam session')}</strong><small>{String(item.status || 'scheduled')}</small></div><b>{String(item.starts_at || '')}</b></div>)}</div> : <div className="empty-inline">No upcoming examination sessions.</div>}</article></div></section>;
}

function ModulePage({ module, tenantId, t }: { module: string; tenantId: string; t: Copy }) {
  const [data, setData] = useState<ModuleResponse['data'] | null>(null); const [error, setError] = useState(''); const [query, setQuery] = useState(''); const [busy, setBusy] = useState(false); const [showCreate, setShowCreate] = useState(false); const [editing, setEditing] = useState<Record<string, unknown> | null>(null); const [viewing, setViewing] = useState<Record<string, unknown> | null>(null);
  const load = () => { setBusy(true); setError(''); api<ModuleResponse>('/api/v1/modules/' + module + '?q=' + encodeURIComponent(query), { headers: { 'X-Tenant-Id': tenantId } }).then((result) => setData(result.data)).catch((reason) => setError(reason instanceof Error ? reason.message : 'Module unavailable.')).finally(() => setBusy(false)); };
  useEffect(load, [module, tenantId, query]);
  const fields = data?.fields || data?.columns.filter((column) => !['id', 'tenant_id', 'created_at', 'updated_at'].includes(column)) || [];
  async function save(event: React.FormEvent<HTMLFormElement>) { event.preventDefault(); const form = event.currentTarget; if (!(form instanceof HTMLFormElement)) return; setBusy(true); try { const key = editing ? '/' + String(editing.id || editing.tenant_id || '') : ''; await api('/api/v1/modules/' + module + key, { method: editing ? 'PATCH' : 'POST', headers: { 'Content-Type': 'application/json', 'X-Tenant-Id': tenantId }, body: JSON.stringify(Object.fromEntries(new FormData(form))) }); setShowCreate(false); setEditing(null); load(); } catch (reason) { setError(reason instanceof Error ? reason.message : 'Unable to save record.'); } finally { setBusy(false); } }
  async function archive(record: Record<string, unknown>) { const key = String(record.id || record.tenant_id || ''); if (!key || !confirm('Archive this record?')) return; try { await api('/api/v1/modules/' + module + '/' + key, { method: 'DELETE', headers: { 'X-Tenant-Id': tenantId } }); load(); } catch (reason) { setError(reason instanceof Error ? reason.message : 'Unable to archive record.'); } }
  return <section className="content"><div className="page-head"><div><p className="eyebrow">MODULE WORKSPACE</p><h1>{data?.title || module.replace(/-/g, ' ')}</h1><p className="subtitle">{data?.read_only ? t.readOnly : t.live}</p></div>{data && !data.read_only && <button className="primary" onClick={() => { setEditing(null); setShowCreate(true); }}>+ {t.create}</button>}</div><div className="toolbar"><input value={query} onChange={(event) => setQuery(event.target.value)} placeholder={t.search} /><button className="secondary" onClick={load}>{t.retry}</button></div>{error && <div className="error" role="alert">{error}</div>}{busy && <div className="loading-bar">{t.loading}</div>}{data && <div className="table-card"><table><thead><tr>{data.columns.map((column) => <th key={column}>{column.replace(/_/g, ' ')}</th>)}<th>Actions</th></tr></thead><tbody>{data.rows.data.map((row, index) => <tr key={String(row.id || row.tenant_id || index)}>{data.columns.map((column) => <td key={column}>{formatCell(row[column])}</td>)}<td className="row-actions"><button className="link" onClick={() => setViewing(row)}>View</button>{!data.read_only && <><button className="link" onClick={() => { setEditing(row); setShowCreate(true); }}>Edit</button><button className="link danger" onClick={() => archive(row)}>{t.archive}</button></>}</td></tr>)}</tbody></table>{data.rows.data.length === 0 && <div className="empty-inline">{t.noData}</div>}</div>}{showCreate && <div className="modal-backdrop"><form className="modal" onSubmit={save}><div className="panel-head"><h2>{editing ? 'Edit record' : t.create}</h2><button type="button" className="link" onClick={() => { setShowCreate(false); setEditing(null); }}>×</button></div>{fields.map((field) => <label key={field}>{field.replace(/_/g, ' ')}<input name={field} defaultValue={editing ? formatCell(editing[field]) : ''} required={['code', 'name', 'full_name', 'title_en', 'student_identifier'].includes(field)} /></label>)}<div className="modal-actions"><button type="button" className="secondary" onClick={() => { setShowCreate(false); setEditing(null); }}>{t.cancel}</button><button className="primary" disabled={busy}>{t.save}</button></div></form></div>}{viewing && <div className="modal-backdrop"><div className="modal"><div className="panel-head"><h2>Record details</h2><button type="button" className="link" onClick={() => setViewing(null)}>×</button></div><pre className="record-json">{JSON.stringify(viewing, null, 2)}</pre></div></div>}</section>;
}

function formatCell(value: unknown): string { if (value === null || value === undefined) return '—'; if (typeof value === 'object') return JSON.stringify(value); return String(value); }

function App() {
  const initialPath = location.pathname.replace(/\/+$/, '') || '/';
  const initialPublicPath = ['/login', '/register', '/forgot-password', '/reset-password', '/verify-email', '/mfa'].includes(initialPath);
  const [path, setPath] = useState(initialPath); const [locale, setLocale] = useState<Locale>((localStorage.getItem('locale') as Locale) || 'en'); const [theme, setTheme] = useTheme(); const [hash, setHash] = useState(location.hash); const [session, setSession] = useState<Session | null>(null); const [groups, setGroups] = useState(fallbackGroups); const [tenantId, setTenantIdState] = useState(localStorage.getItem('tenant_id') || ''); const [authLoading, setAuthLoading] = useState(!initialPublicPath); const [collapsed, setCollapsed] = useState(false); const [mobileOpen, setMobileOpen] = useState(false); const [retry, setRetry] = useState(0); const [catalogError, setCatalogError] = useState(''); const t: Copy = copy[locale];
  const publicPath = ['/login', '/register', '/forgot-password', '/reset-password', '/verify-email', '/mfa'].includes(path);
  const navigate = (nextPath: string) => { const [pathnameOnly, query = ''] = nextPath.split('?'); window.history.pushState({}, '', pathnameOnly + (query ? '?' + query : '')); setPath(pathnameOnly); setHash(''); };
  const setTenantId = (value: string) => { localStorage.setItem('tenant_id', value); setTenantIdState(value); };
  useEffect(() => { localStorage.setItem('locale', locale); document.documentElement.lang = locale; }, [locale]);
  useEffect(() => { const onHashChange = () => { setHash(location.hash); setMobileOpen(false); }; const onPopState = () => { setPath(location.pathname.replace(/\/+$/, '') || '/'); setHash(location.hash); }; addEventListener('hashchange', onHashChange); addEventListener('popstate', onPopState); return () => { removeEventListener('hashchange', onHashChange); removeEventListener('popstate', onPopState); }; }, []);
  useEffect(() => { if (publicPath) { setAuthLoading(false); return; } setAuthLoading(true); api<{ data: Session }>('/api/v1/auth/me').then((result) => { setSession(result.data); if (!tenantId && result.data.memberships[0]) setTenantIdState(result.data.memberships[0].id); }).catch(() => setSession(null)).finally(() => setAuthLoading(false)); }, [retry, path, publicPath]);
  useEffect(() => {
    if (!tenantId) { setGroups(fallbackGroups); setCatalogError(''); return; }
    setGroups(fallbackGroups); setCatalogError('');
    api<{ data: { groups: ModuleGroup[] } }>('/api/v1/modules', { headers: { 'X-Tenant-Id': tenantId } })
      .then((result) => setGroups(result.data.groups))
      .catch((reason) => setCatalogError(reason instanceof Error ? reason.message : 'The live module catalog is unavailable.'));
  }, [tenantId, retry]);
  const logout = async () => { await api('/api/v1/auth/logout', { method: 'POST' }).catch(() => undefined); setSession(null); navigate('/login'); };
  const module = useMemo(() => hash.startsWith('#module/') ? hash.slice('#module/'.length) : '', [hash]);
  const account = path === '/profile' || path === '/security' ? path.slice(1) as 'profile' | 'security' : (hash === '#profile' || hash === '#security' ? hash.slice(1) as 'profile' | 'security' : null);
  const recoveryKind = path.slice(1) as 'forgot-password' | 'reset-password' | 'verify-email' | 'mfa' | 'register';
  if (authLoading) return <div className="loading-page">{t.loading}</div>;
  if (publicPath && path !== '/login') return <RecoveryPage kind={recoveryKind} navigate={navigate} />;
  if (!session) return <Login t={t} navigate={navigate} onSignedIn={() => { navigate('/dashboard'); setAuthLoading(true); setRetry((value) => value + 1); }} />;
  return <div className={mobileOpen ? 'app-shell mobile-open' : 'app-shell'}><Sidebar groups={groups} collapsed={collapsed} setCollapsed={setCollapsed} hash={hash} /><main className="workspace"><Header t={t} session={session} memberships={session.memberships} tenantId={tenantId} setTenantId={setTenantId} locale={locale} setLocale={setLocale} theme={theme} setTheme={setTheme} onLogout={logout} onMenu={() => setMobileOpen(!mobileOpen)} />{catalogError && <div className="error catalog-warning" role="status">Live module catalog unavailable; module entries are disabled until the tenant catalog is reachable. <button className="link" onClick={() => setRetry((value) => value + 1)}>{t.retry}</button></div>}{account ? <AccountPage kind={account} /> : module === 'analytics' ? <ExecutiveAnalyticsPage tenantId={tenantId} /> : module ? <EnterpriseModulePage module={module} tenantId={tenantId} t={t} /> : <Dashboard t={t} tenantId={tenantId} retry={retry} onRetry={() => setRetry((value) => value + 1)} session={session} navigate={navigate} />}</main></div>;
}

createRoot(document.getElementById('app')!).render(<App />);
