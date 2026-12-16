import React, { useEffect, useMemo, useState } from 'react';
import { createRoot } from 'react-dom/client';
import './styles.css';
import './styles/tokens.css';
import { AccountPage } from './features/auth/AccountPages';
import { RecoveryPage } from './features/auth/RecoveryPages';
import { ExecutiveAnalyticsPage } from './features/analytics/ExecutiveAnalyticsPage';
import { EnterpriseModulePage } from './features/modules/EnterpriseModulePage';
import { backendConnectionError, backendResponseError, ensureCsrf, fetchBackend } from './lib/network';

type Locale = 'en' | 'my';
type Theme = 'system' | 'light' | 'dark';
type User = { id: string; name: string; email: string };
type Membership = { id: string; name: string; slug: string; roles?: string[]; platform?: boolean };
type Session = { user: User; memberships: Membership[]; platform_roles?: string[]; is_platform_admin?: boolean };
type TrendPoint = { label: string; value?: number | null; revenue?: number | null; expenses?: number | null };
type Metrics = Record<string, number | null> & { recent_payments?: Array<Record<string, unknown>>; recent_activities?: Array<Record<string, unknown>>; notifications?: Array<Record<string, unknown>>; calendar?: Array<Record<string, unknown>>; upcoming_examination_sessions?: Array<Record<string, unknown>>; quick_actions?: Array<{ key: string; label: string; module: string }>; academic_performance?: { average_percentage?: number | null; graded_subjects?: number | null }; enrollment_trend?: TrendPoint[]; finance_trend?: TrendPoint[]; notification_count?: number | null };
type ModuleItem = { key: string; title: string; href: string; available: boolean; read_only: boolean; unavailable_reason?: string | null };
type ModuleGroup = { key: string; label: string; items: ModuleItem[] };
type ModuleResponse = { data: { module: string; title: string; columns: string[]; fields?: string[]; read_only: boolean; rows: { data: Array<Record<string, unknown>>; total: number; current_page: number; last_page: number } } };

function normalizeModuleGroups(value: unknown): ModuleGroup[] {
  if (!Array.isArray(value)) return [];
  return value.flatMap((candidate): ModuleGroup[] => {
    if (!candidate || typeof candidate !== 'object') return [];
    const group = candidate as Record<string, unknown>;
    if (typeof group.key !== 'string' || typeof group.label !== 'string' || !Array.isArray(group.items)) return [];
    const items = group.items.flatMap((candidateItem): ModuleItem[] => {
      if (!candidateItem || typeof candidateItem !== 'object') return [];
      const item = candidateItem as Record<string, unknown>;
      if (typeof item.key !== 'string' || typeof item.title !== 'string' || typeof item.href !== 'string') return [];
      return [{
        key: item.key,
        title: item.title,
        href: item.href,
        available: item.available === true,
        read_only: item.read_only !== false,
        unavailable_reason: typeof item.unavailable_reason === 'string' ? item.unavailable_reason : null,
      }];
    });
    return [{ key: group.key, label: group.label, items }];
  });
}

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
  let response: Response;
  try {
    if (options.method && !['GET', 'HEAD', 'OPTIONS'].includes(options.method.toUpperCase())) {
      await ensureCsrf(headers);
    }
    response = await fetchBackend(path, { ...options, credentials: 'include', headers });
  }
  catch (error) { throw backendConnectionError(error, path); }
  const body = await response.json().catch(() => ({}));
  if (!response.ok) throw backendResponseError(response.status, body, path);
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
    event.preventDefault(); const form = event.currentTarget; if (!(form instanceof HTMLFormElement)) return; if (busy) return; setBusy(true); setError('');
    try {
      const result = await api<{ code?: string; data?: { challenge_id?: string } }>('/api/v1/auth/login', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(Object.fromEntries(new FormData(form))) });
      if (result.code === 'MFA_REQUIRED' && result.data?.challenge_id) { navigate('/mfa?challenge=' + encodeURIComponent(result.data.challenge_id)); return; }
      onSignedIn();
    } catch (reason) { setError(reason instanceof Error ? reason.message : 'Authentication service unavailable.'); } finally { setBusy(false); }
  }
  return <div className="auth-page"><div className="auth-brand"><div className="brand"><span className="brand-mark">⌂</span><span>EDUCORE</span></div><p>Smart Education Management</p></div><form className="auth-card" onSubmit={submit}><p className="eyebrow">SECURE ADMINISTRATION</p><h1>{t.login}</h1><p className="subtitle">Access the education workspace assigned to your account.</p><label>{t.email}<input name="email" type="email" autoComplete="email" required /></label><label>{t.password}<input name="password" type="password" autoComplete="current-password" minLength={8} maxLength={12} required /></label><label className="check"><input name="remember" type="checkbox" value="1" /> Remember this device</label>{error && <div className="error" role="alert">{error}</div>}<button type="submit" className="primary full" disabled={busy}>{busy ? t.loading : t.login}</button><button type="button" className="link center" onClick={() => navigate('/forgot-password')}>Forgot password?</button></form></div>;
}

function Sidebar({ groups, collapsed, setCollapsed, hash }: { groups: ModuleGroup[]; collapsed: boolean; setCollapsed: (value: boolean) => void; hash: string }) {
  const [open, setOpen] = useState<Record<string, boolean>>(() => JSON.parse(localStorage.getItem('nav-groups') || '{}'));
  const toggle = (key: string) => { const next = { ...open, [key]: open[key] === false }; setOpen(next); localStorage.setItem('nav-groups', JSON.stringify(next)); };
  return <aside className={collapsed ? 'sidebar collapsed' : 'sidebar'}><div className="brand"><span className="brand-mark">⌂</span>{!collapsed && <span>EDUCORE</span>}</div><nav className="nav-groups">{groups.filter((item) => item.items.some((nav) => nav.available)).map((item) => <div className="nav-group" key={item.key}><button type="button" className="nav-group-title" onClick={() => toggle(item.key)}><span>{item.label}</span><span>{open[item.key] === false ? '+' : '−'}</span></button>{open[item.key] !== false && item.items.filter((nav) => nav.available).map((nav) => <a className={hash === nav.href || (!hash && nav.key === 'dashboard') ? 'nav-item active' : 'nav-item'} href={nav.href} key={nav.key} title={nav.title} onClick={(event) => { event.preventDefault(); window.history.pushState({}, '', '/dashboard' + nav.href); window.dispatchEvent(new PopStateEvent('popstate')); }}><span className="nav-icon">·</span>{!collapsed && <span>{nav.title}</span>}</a>)}</div>)}</nav><button type="button" className="collapse-button" onClick={() => setCollapsed(!collapsed)}>{collapsed ? '→' : '←'} {!collapsed && 'Collapse'}</button></aside>;
}

function Header({ t, session, memberships, tenantId, setTenantId, locale, setLocale, theme, setTheme, onLogout, onMenu }: { t: Copy; session: Session; memberships: Membership[]; tenantId: string; setTenantId: (value: string) => void; locale: Locale; setLocale: (value: Locale) => void; theme: Theme; setTheme: (value: Theme) => void; onLogout: () => void; onMenu: () => void }) {
  return <header className="topbar"><button type="button" className="mobile-menu" onClick={onMenu} aria-label="Open navigation">☰</button><div className="topbar-title">EDUCORE <span>/ Admin workspace</span></div><div className="topbar-actions"><select aria-label={t.chooseSchool} value={tenantId} onChange={(event) => setTenantId(event.target.value)}><option value="">{t.chooseSchool}</option>{memberships.map((membership) => <option key={membership.id} value={membership.id}>{membership.name}</option>)}</select><select aria-label={t.language} value={locale} onChange={(event) => setLocale(event.target.value as Locale)}><option value="en">EN</option><option value="my">မြန်မာ</option></select><select aria-label={t.appearance} value={theme} onChange={(event) => setTheme(event.target.value as Theme)}><option value="system">{t.system}</option><option value="light">{t.light}</option><option value="dark">{t.dark}</option></select><details className="profile-menu"><summary><span className="avatar">{session.user.name.slice(0, 1).toUpperCase()}</span><span className="profile-name">{session.user.name}</span></summary><div className="profile-menu-panel"><a href="/profile">Profile</a><a href="/security">Security</a><button type="button" className="link" onClick={onLogout}>{t.logout}</button></div></details></div></header>;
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
  useEffect(() => { let cancelled = false; setMetrics(null); setError(''); if (!tenantId) return; api<{ data: Metrics }>('/api/v1/dashboard/overview', { headers: { 'X-Tenant-Id': tenantId } }).then((result) => { if (!cancelled) setMetrics(result.data); }).catch((reason) => { if (!cancelled) setError(reason instanceof Error ? reason.message : 'Unable to load dashboard.'); }); return () => { cancelled = true; }; }, [tenantId, retry]);
  if (!tenantId) return <section className="content"><div className="empty-state"><h2>{t.chooseSchool}</h2><p>Select an authorized workspace to load live metrics.</p></div></section>;
  if (error) return <section className="content"><div className="error" role="alert">{error} <button type="button" className="link" onClick={onRetry}>{t.retry}</button></div></section>;
  if (!metrics) return <section className="content"><div className="loading-page">{t.loading}</div></section>;
  const cards = [['Students', metrics?.students, 'ST'], ['Teachers', metrics?.teachers, 'TR'], ['Guardians', metrics?.guardians, 'GU'], ['Employees', metrics?.employees, 'EM'], ['Active classes', metrics?.active_classes, 'CL'], ['Pending admissions', metrics?.pending_admissions, 'AD'], ['Upcoming examinations', metrics?.upcoming_examinations, 'EX'], ['Attendance today', metrics?.attendance_today, 'AT'], ['Attendance rate (%)', metrics?.attendance_rate, 'AT'], ['Outstanding fees', metrics?.outstanding_fees, 'MMK'], ['Total revenue', metrics?.total_revenue, 'RV'], ['Total expenses', metrics?.total_expenses, 'EX'], ['Branches', metrics?.branches, 'BR']] as const;
  const notifications = metrics?.notifications || [];
  const calendar = metrics?.calendar || [];
  return <section className="content"><div className="page-head"><div><p className="eyebrow">{t.overview.toUpperCase()}</p><h1>{t.dashboard}</h1><p className="subtitle">{t.welcome}</p></div><span className="badge success">{session.user.email}</span></div><div className="metric-grid">{cards.map(([label, value, icon]) => <MetricCard key={label} label={label} value={value} icon={icon} />)}</div><article className="panel quick-actions"><div className="panel-head"><h2>Quick actions</h2><span className="muted">Open a live workspace</span></div>{metrics?.quick_actions?.length ? <div className="quick-action-list">{metrics.quick_actions.map((action) => <button type="button" className="secondary" key={action.key} onClick={() => { window.location.hash = '#module/' + action.module; }}>{action.label}</button>)}</div> : <div className="empty-inline">No write actions are available for this role.</div>}</article><div className="dashboard-columns"><article className="panel"><div className="panel-head"><h2>Enrollment trend</h2><span className="muted">Admissions by month</span></div>{metrics?.enrollment_trend?.length ? <TrendBars points={metrics.enrollment_trend} /> : <div className="empty-inline">Enrollment trend is unavailable.</div>}</article><article className="panel"><div className="panel-head"><h2>Financial trend</h2><span className="muted">Revenue / expenses</span></div>{metrics?.finance_trend?.length ? <TrendBars points={metrics.finance_trend} mode="finance" /> : <div className="empty-inline">Financial trend is unavailable.</div>}</article></div><div className="dashboard-columns"><article className="panel"><div className="panel-head"><h2>Recent payments</h2><span className="muted">Live records</span></div>{metrics?.recent_payments?.length ? <div className="activity-list">{metrics.recent_payments.map((item, index) => <div className="activity-row" key={index}><span className="activity-dot">₿</span><div><strong>{String(item.payment_number || 'Payment')}</strong><small>{String(item.status || 'pending')}</small></div><b>{String(item.amount || '—')} {String(item.currency || '')}</b></div>)}</div> : <div className="empty-inline">No payment records are available.</div>}</article><article className="panel"><div className="panel-head"><h2>Academic performance</h2><span className="muted">Published grade data</span></div>{metrics?.academic_performance ? <div className="performance-stat"><strong>{metrics.academic_performance.average_percentage == null ? '—' : `${metrics.academic_performance.average_percentage}%`}</strong><span>{typeof metrics.academic_performance.graded_subjects === 'number' ? metrics.academic_performance.graded_subjects.toLocaleString() : '—'} graded subjects</span></div> : <div className="empty-inline">Academic performance is unavailable.</div>}</article></div><div className="dashboard-columns"><article className="panel"><div className="panel-head"><h2>Notifications</h2><span className="muted">{metrics?.notification_count ?? '—'} total</span></div>{notifications.length ? <div className="activity-list">{notifications.map((item, index) => <div className="activity-row" key={index}><span className="activity-dot">!</span><div><strong>{String(item.notification_type || 'Notification')}</strong><small>{String(item.status || 'queued')}</small></div><b>{String(item.created_at || '')}</b></div>)}</div> : <div className="empty-inline">No notifications are available.</div>}</article><article className="panel"><div className="panel-head"><h2>School calendar</h2><span className="muted">Upcoming events</span></div>{calendar.length ? <div className="activity-list">{calendar.map((item, index) => <div className="activity-row" key={index}><span className="activity-dot">◆</span><div><strong>{String(item.title || 'Calendar event')}</strong><small>{String(item.event_type || 'event')}</small></div><b>{String(item.starts_on || '')}</b></div>)}</div> : <div className="empty-inline">No upcoming calendar events.</div>}</article></div><div className="dashboard-columns"><article className="panel"><div className="panel-head"><h2>Recent activities</h2><span className="muted">Audit trail</span></div>{metrics?.recent_activities?.length ? <div className="activity-list">{metrics.recent_activities.map((item, index) => <div className="activity-row" key={index}><span className="activity-dot">·</span><div><strong>{String(item.action || 'Activity')}</strong><small>{String(item.subject_type || 'System')}</small></div><b>{String(item.created_at || '')}</b></div>)}</div> : <div className="empty-inline">No activity has been recorded yet.</div>}</article><article className="panel"><div className="panel-head"><h2>Upcoming examination sessions</h2><span className="muted">Scheduled</span></div>{metrics?.upcoming_examination_sessions?.length ? <div className="activity-list">{metrics.upcoming_examination_sessions.map((item, index) => <div className="activity-row" key={index}><span className="activity-dot">EX</span><div><strong>{String(item.service_date || 'Exam session')}</strong><small>{String(item.status || 'scheduled')}</small></div><b>{String(item.starts_at || '')}</b></div>)}</div> : <div className="empty-inline">No upcoming examination sessions.</div>}</article></div></section>;
}

type PlatformOverview = { metrics: { tenants: number; active_tenants: number; users: number; students: number; teachers: number; branches: number }; recent_activity: Array<Record<string, unknown>> };

function PlatformDashboard({ t, retry, onRetry, session }: { t: Copy; retry: number; onRetry: () => void; session: Session }) {
  const [data, setData] = useState<PlatformOverview | null>(null); const [error, setError] = useState('');
  useEffect(() => { setError(''); api<{ data: PlatformOverview }>('/api/v1/platform/overview').then((result) => setData(result.data)).catch((reason) => setError(reason instanceof Error ? reason.message : 'Unable to load platform dashboard.')); }, [retry]);
  if (error) return <section className="content"><div className="error" role="alert">{error} <button type="button" className="link" onClick={onRetry}>{t.retry}</button></div></section>;
  if (!data) return <section className="content"><div className="loading-page">{t.loading}</div></section>;
  const cards = [['Schools', data.metrics.tenants, 'SC'], ['Active schools', data.metrics.active_tenants, 'AC'], ['Users', data.metrics.users, 'US'], ['Students', data.metrics.students, 'ST'], ['Teachers', data.metrics.teachers, 'TR'], ['Branches', data.metrics.branches, 'BR']] as const;
  return <section className="content"><div className="page-head"><div><p className="eyebrow">PLATFORM ADMINISTRATION</p><h1>{t.dashboard}</h1><p className="subtitle">Live PostgreSQL metrics across authorized EDUCORE workspaces.</p></div><span className="badge success">{session.user.email}</span></div><div className="metric-grid">{cards.map(([label, value, icon]) => <MetricCard key={label} label={label} value={value} icon={icon} />)}</div><article className="panel"><div className="panel-head"><h2>Recent administrative activity</h2><span className="muted">Audit trail</span></div>{data.recent_activity.length ? <div className="activity-list">{data.recent_activity.map((item, index) => <div className="activity-row" key={String(item.id || index)}><span className="activity-dot">·</span><div><strong>{String(item.action || 'Activity')}</strong><small>{String(item.subject_type || 'System')}</small></div><b>{String(item.created_at || '')}</b></div>)}</div> : <div className="empty-inline">No administrative activity has been recorded yet.</div>}</article></section>;
}

function PlatformTenantsPage({ t, retry, onRetry }: { t: Copy; retry: number; onRetry: () => void }) {
  const [rows, setRows] = useState<Array<Record<string, unknown>>>([]); const [showCreate, setShowCreate] = useState(false); const [busy, setBusy] = useState(false); const [error, setError] = useState('');
  const load = () => { setError(''); api<{ data: { rows: { data?: Array<Record<string, unknown>> } } }>('/api/v1/platform/tenants').then((result) => setRows(result.data.rows.data || [])).catch((reason) => setError(reason instanceof Error ? reason.message : 'Unable to load school workspaces.')); };
  useEffect(load, [retry]);
  async function create(event: React.FormEvent<HTMLFormElement>) { event.preventDefault(); const form = event.currentTarget; if (!(form instanceof HTMLFormElement) || busy) return; setBusy(true); setError(''); try { await api('/api/v1/platform/tenants', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(Object.fromEntries(new FormData(form))) }); form.reset(); setShowCreate(false); load(); onRetry(); } catch (reason) { setError(reason instanceof Error ? reason.message : 'Unable to create school workspace.'); } finally { setBusy(false); } }
  return <section className="content"><div className="page-head"><div><p className="eyebrow">PLATFORM ADMINISTRATION</p><h1>Schools and workspaces</h1><p className="subtitle">Create and inspect real tenant workspaces without bypassing authorization.</p></div><button type="button" className="primary" onClick={() => setShowCreate(true)}>Create school</button></div>{error && <div className="error" role="alert">{error}</div>}{showCreate && <div className="modal-backdrop"><form className="modal" onSubmit={create}><div className="panel-head"><h2>Create school workspace</h2><button type="button" className="link" onClick={() => setShowCreate(false)}>×</button></div><label>School name<input name="name" required maxLength={160} /></label><label>School code<input name="slug" placeholder="optional-school-slug" pattern="[a-z0-9]+(?:-[a-z0-9]+)*" /></label><label>Branch name<input name="branch_name" defaultValue="Main Branch" required /></label><label>Branch code<input name="branch_code" defaultValue="MAIN" required /></label><div className="modal-actions"><button type="button" className="secondary" onClick={() => setShowCreate(false)}>Cancel</button><button type="submit" className="primary" disabled={busy}>{busy ? 'Creating…' : 'Create school'}</button></div></form></div>}{rows.length ? <div className="table-card"><table><thead><tr><th>Name</th><th>Slug</th><th>Status</th><th>Timezone</th><th>Created</th></tr></thead><tbody>{rows.map((row, index) => <tr key={String(row.id || index)}><td>{String(row.name || '')}</td><td>{String(row.slug || '')}</td><td>{String(row.status || '')}</td><td>{String(row.timezone || '')}</td><td>{String(row.created_at || '')}</td></tr>)}</tbody></table></div> : <div className="empty-state"><h2>No school workspaces yet</h2><p>Create the first workspace to begin onboarding.</p></div>}</section>;
}

function ModulePage({ module, tenantId, t }: { module: string; tenantId: string; t: Copy }) {
  const [data, setData] = useState<ModuleResponse['data'] | null>(null); const [error, setError] = useState(''); const [query, setQuery] = useState(''); const [busy, setBusy] = useState(false); const [showCreate, setShowCreate] = useState(false); const [editing, setEditing] = useState<Record<string, unknown> | null>(null); const [viewing, setViewing] = useState<Record<string, unknown> | null>(null);
  const load = () => { setBusy(true); setError(''); api<ModuleResponse>('/api/v1/modules/' + module + '?q=' + encodeURIComponent(query), { headers: { 'X-Tenant-Id': tenantId } }).then((result) => setData(result.data)).catch((reason) => setError(reason instanceof Error ? reason.message : 'Module unavailable.')).finally(() => setBusy(false)); };
  useEffect(load, [module, tenantId, query]);
  const fields = data?.fields || data?.columns.filter((column) => !['id', 'tenant_id', 'created_at', 'updated_at'].includes(column)) || [];
  async function save(event: React.FormEvent<HTMLFormElement>) { event.preventDefault(); const form = event.currentTarget; if (!(form instanceof HTMLFormElement)) return; if (busy) return; setBusy(true); try { const key = editing ? '/' + String(editing.id || editing.tenant_id || '') : ''; await api('/api/v1/modules/' + module + key, { method: editing ? 'PATCH' : 'POST', headers: { 'Content-Type': 'application/json', 'X-Tenant-Id': tenantId }, body: JSON.stringify(Object.fromEntries(new FormData(form))) }); setShowCreate(false); setEditing(null); load(); } catch (reason) { setError(reason instanceof Error ? reason.message : 'Unable to save record.'); } finally { setBusy(false); } }
  async function archive(record: Record<string, unknown>) { const key = String(record.id || record.tenant_id || ''); if (!key || !confirm('Archive this record?')) return; try { await api('/api/v1/modules/' + module + '/' + key, { method: 'DELETE', headers: { 'X-Tenant-Id': tenantId } }); load(); } catch (reason) { setError(reason instanceof Error ? reason.message : 'Unable to archive record.'); } }
  return <section className="content"><div className="page-head"><div><p className="eyebrow">MODULE WORKSPACE</p><h1>{data?.title || module.replace(/-/g, ' ')}</h1><p className="subtitle">{data?.read_only ? t.readOnly : t.live}</p></div>{data && !data.read_only && <button type="button" className="primary" onClick={() => { setEditing(null); setShowCreate(true); }}>+ {t.create}</button>}</div><div className="toolbar"><input value={query} onChange={(event) => setQuery(event.target.value)} placeholder={t.search} /><button type="button" className="secondary" onClick={load}>{t.retry}</button></div>{error && <div className="error" role="alert">{error}</div>}{busy && <div className="loading-bar">{t.loading}</div>}{data && <div className="table-card"><table><thead><tr>{data.columns.map((column) => <th key={column}>{column.replace(/_/g, ' ')}</th>)}<th>Actions</th></tr></thead><tbody>{data.rows.data.map((row, index) => <tr key={String(row.id || row.tenant_id || index)}>{data.columns.map((column) => <td key={column}>{formatCell(row[column])}</td>)}<td className="row-actions"><button type="button" className="link" onClick={() => setViewing(row)}>View</button>{!data.read_only && <><button type="button" className="link" onClick={() => { setEditing(row); setShowCreate(true); }}>Edit</button><button type="button" className="link danger" onClick={() => archive(row)}>{t.archive}</button></>}</td></tr>)}</tbody></table>{data.rows.data.length === 0 && <div className="empty-inline">{t.noData}</div>}</div>}{showCreate && <div className="modal-backdrop"><form className="modal" onSubmit={save}><div className="panel-head"><h2>{editing ? 'Edit record' : t.create}</h2><button type="button" className="link" onClick={() => { setShowCreate(false); setEditing(null); }}>×</button></div>{fields.map((field) => <label key={field}>{field.replace(/_/g, ' ')}<input name={field} defaultValue={editing ? formatCell(editing[field]) : ''} required={['code', 'name', 'full_name', 'title_en', 'student_identifier'].includes(field)} /></label>)}<div className="modal-actions"><button type="button" className="secondary" onClick={() => { setShowCreate(false); setEditing(null); }}>{t.cancel}</button><button type="submit" className="primary" disabled={busy}>{t.save}</button></div></form></div>}{viewing && <div className="modal-backdrop"><div className="modal"><div className="panel-head"><h2>Record details</h2><button type="button" className="link" onClick={() => setViewing(null)}>×</button></div><pre className="record-json">{JSON.stringify(viewing, null, 2)}</pre></div></div>}</section>;
}

function formatCell(value: unknown): string { if (value === null || value === undefined) return '—'; if (typeof value === 'object') return JSON.stringify(value); return String(value); }

function App() {
  const initialPath = location.pathname.replace(/\/+$/, '') || '/';
  const initialPublicPath = ['/login', '/register', '/forgot-password', '/reset-password', '/verify-email', '/mfa'].includes(initialPath);
  const [path, setPath] = useState(initialPath); const [locale, setLocale] = useState<Locale>((localStorage.getItem('locale') as Locale) || 'en'); const [theme, setTheme] = useTheme(); const [hash, setHash] = useState(location.hash); const [session, setSession] = useState<Session | null>(null); const [groups, setGroups] = useState<ModuleGroup[]>([]); const [catalogScope, setCatalogScope] = useState(''); const [tenantId, setTenantIdState] = useState(localStorage.getItem('tenant_id') || ''); const [authLoading, setAuthLoading] = useState(!initialPublicPath); const [collapsed, setCollapsed] = useState(false); const [mobileOpen, setMobileOpen] = useState(false); const [retry, setRetry] = useState(0); const [catalogError, setCatalogError] = useState(''); const t: Copy = copy[locale];
  const publicPath = ['/login', '/register', '/forgot-password', '/reset-password', '/verify-email', '/mfa'].includes(path);
  const navigate = (nextPath: string) => { const [pathnameOnly, query = ''] = nextPath.split('?'); window.history.pushState({}, '', pathnameOnly + (query ? '?' + query : '')); setPath(pathnameOnly); setHash(''); };
  const setTenantId = (value: string) => { if (!session?.memberships.some((item) => item.id === value)) return; localStorage.setItem('tenant_id', value); setGroups([]); setCatalogScope(''); setCatalogError(''); setTenantIdState(value); navigate('/dashboard'); };
  useEffect(() => { localStorage.setItem('locale', locale); document.documentElement.lang = locale; }, [locale]);
  useEffect(() => { const onHashChange = () => { setHash(location.hash); setMobileOpen(false); }; const onPopState = () => { setPath(location.pathname.replace(/\/+$/, '') || '/'); setHash(location.hash); }; addEventListener('hashchange', onHashChange); addEventListener('popstate', onPopState); return () => { removeEventListener('hashchange', onHashChange); removeEventListener('popstate', onPopState); }; }, []);
  useEffect(() => { if (publicPath) { setAuthLoading(false); return; } setAuthLoading(true); api<{ data: Session }>('/api/v1/auth/me').then((result) => { const platform = result.data.is_platform_admin ? [{ id: 'platform', name: 'Platform administration', slug: 'platform', platform: true }] : []; const schoolMemberships = Array.isArray(result.data.memberships) ? result.data.memberships.filter((item) => item && typeof item.id === 'string' && typeof item.name === 'string') : []; const memberships = [...platform, ...schoolMemberships]; const next = memberships.some((item) => item.id === tenantId) ? tenantId : (schoolMemberships[0]?.id || platform[0]?.id || ''); setSession({ ...result.data, memberships }); setTenantIdState(next); if (next) localStorage.setItem('tenant_id', next); else localStorage.removeItem('tenant_id'); }).catch(() => setSession(null)).finally(() => setAuthLoading(false)); }, [retry, path, publicPath]);
  useEffect(() => {
    let cancelled = false;
    setGroups([]); setCatalogScope(''); setCatalogError('');
    if (!session?.memberships.some((item) => item.id === tenantId)) return;
    const platform = tenantId === 'platform';
    api<{ data: { groups: ModuleGroup[] } }>(platform ? '/api/v1/platform/modules' : '/api/v1/modules', platform ? {} : { headers: { 'X-Tenant-Id': tenantId } })
      .then((result) => { if (cancelled) return; if (!Array.isArray(result.data?.groups)) throw new Error('The server returned an invalid module catalog.'); setGroups(normalizeModuleGroups(result.data.groups)); setCatalogScope(tenantId); })
      .catch((reason) => { if (!cancelled) setCatalogError(reason instanceof Error ? reason.message : 'The live module catalog is unavailable.'); });
    return () => { cancelled = true; };
  }, [tenantId, retry, session]);
  const logout = async () => { await api('/api/v1/auth/logout', { method: 'POST' }).catch(() => undefined); setSession(null); setGroups([]); setCatalogScope(''); setCatalogError(''); setTenantIdState(''); localStorage.removeItem('tenant_id'); navigate('/login'); };
  const module = useMemo(() => hash.startsWith('#module/') ? hash.slice('#module/'.length) : '', [hash]);
  const account = path === '/profile' || path === '/security' ? path.slice(1) as 'profile' | 'security' : (hash === '#profile' || hash === '#security' ? hash.slice(1) as 'profile' | 'security' : null);
  const recoveryKind = path.slice(1) as 'forgot-password' | 'reset-password' | 'verify-email' | 'mfa' | 'register';
  if (authLoading) return <div className="loading-page">{t.loading}</div>;
  if (publicPath && path !== '/login') return <RecoveryPage kind={recoveryKind} navigate={navigate} />;
  if (!session) return <Login t={t} navigate={navigate} onSignedIn={() => { navigate('/dashboard'); setAuthLoading(true); setRetry((value) => value + 1); }} />;
  const authorizedWorkspace = session.memberships.some((item) => item.id === tenantId);
  const catalogReady = authorizedWorkspace && catalogScope === tenantId;
  const visibleGroups = catalogReady ? groups.filter((group) => Array.isArray(group.items) && group.items.length > 0) : [];
  const requestedModule = visibleGroups.flatMap((group) => group.items).find((item) => item.key === module);
  return <div className={mobileOpen ? 'app-shell mobile-open' : 'app-shell'}><Sidebar groups={visibleGroups} collapsed={collapsed} setCollapsed={setCollapsed} hash={hash} /><main className="workspace"><Header t={t} session={session} memberships={session.memberships} tenantId={tenantId} setTenantId={setTenantId} locale={locale} setLocale={setLocale} theme={theme} setTheme={setTheme} onLogout={logout} onMenu={() => setMobileOpen(!mobileOpen)} />{catalogError && <div className="error catalog-warning" role="status">{catalogError} <button type="button" className="link" onClick={() => setRetry((value) => value + 1)}>{t.retry}</button></div>}{account ? <AccountPage kind={account} /> : !authorizedWorkspace ? <section className="content"><div className="empty-state"><h2>No authorized workspace</h2><p>Your account is signed in, but it has no active school membership or platform administrator role. Ask your authorized administrator to assign a workspace, then refresh.</p><button type="button" className="secondary" onClick={() => setRetry((value) => value + 1)}>{t.retry}</button></div></section> : !catalogReady && !catalogError ? <section className="content"><div className="loading-page">{t.loading}</div></section> : module && (!catalogReady || !requestedModule?.available) ? <section className="content"><div className="empty-state"><h2>Module unavailable</h2><p>{requestedModule?.unavailable_reason || catalogError || 'This module is not available in the selected workspace or for your role.'}</p><button type="button" className="secondary" onClick={() => navigate('/dashboard')}>Back to dashboard</button></div></section> : tenantId === 'platform' && !module ? <><div className="content"><div className="panel"><h2>School workspaces</h2>{session.memberships.some((item) => !item.platform) ? <p>Choose a school in the workspace selector to use students, academics, finance and other school-specific modules.</p> : <><p>Create a school before using school-specific modules.</p><a className="primary" href="#module/tenants">Create school workspace</a></>}</div></div><PlatformDashboard t={t} retry={retry} onRetry={() => setRetry((value) => value + 1)} session={session} /></> : tenantId === 'platform' && (module === 'tenants' || module === 'schools') ? <PlatformTenantsPage t={t} retry={retry} onRetry={() => setRetry((value) => value + 1)} /> : module === 'analytics' ? <ExecutiveAnalyticsPage key={tenantId} tenantId={tenantId} /> : module ? <EnterpriseModulePage key={tenantId + ':' + module} module={module} tenantId={tenantId} t={t} /> : <Dashboard key={tenantId} t={t} tenantId={tenantId} retry={retry} onRetry={() => setRetry((value) => value + 1)} session={session} navigate={navigate} />}</main></div>;
}

createRoot(document.getElementById('app')!).render(<App />);
