import React, { useEffect, useState } from 'react';
import { backendConnectionError, backendResponseError, fetchBackend } from '../../lib/network';

type AnalyticsData = {
  scope: { tenant_id: string; privacy: string };
  generated_at: string;
  metrics: {
    students: number | null;
    teachers: number | null;
    employees: number | null;
    guardians: number | null;
    active_enrollments: number | null;
    attendance?: { eligible_records: number; attended_records: number; rate_percent: number | null } | null;
    academic?: { graded_subjects: number; average_percentage: number | null; passing_subjects: number } | null;
    revenue: number | null;
    outstanding_fees: number | null;
    payroll: number | null;
    open_health_visits: number | null;
    active_hostel_residencies: number | null;
  };
  insights: Array<{ key: string; severity: 'info' | 'warning'; message: string }>;
  provider: { configured: boolean; mode: string };
};

async function analyticsApi(path: string, tenantId: string): Promise<{ data: AnalyticsData }> {
  let response: Response;
  try { response = await fetchBackend(path, { credentials: 'include', headers: { Accept: 'application/json', 'X-Tenant-Id': tenantId } }); }
  catch (error) { throw backendConnectionError(error, path); }
  const body = await response.json().catch(() => ({}));
  if (!response.ok) throw backendResponseError(response.status, body, path);
  return body;
}

function value(value: number | null | undefined): string { return value === null || value === undefined ? '—' : value.toLocaleString(); }

export function ExecutiveAnalyticsPage({ tenantId }: { tenantId: string }) {
  const [data, setData] = useState<AnalyticsData | null>(null); const [error, setError] = useState(''); const [busy, setBusy] = useState(false);
  const load = () => { if (!tenantId || tenantId === 'platform') return; setBusy(true); setData(null); setError(''); analyticsApi('/api/v1/analytics/executive', tenantId).then((result) => setData(result.data)).catch((reason) => setError(reason instanceof Error ? reason.message : 'Unable to load analytics.')).finally(() => setBusy(false)); };
  useEffect(load, [tenantId]);
  if (!tenantId || tenantId === 'platform') return <section className="content"><div className="empty-state"><h2>Select a school workspace</h2><p>Analytics requires an authorized school workspace. Platform administration does not use a school tenant context.</p></div></section>;
  if (error) return <section className="content"><div className="error" role="alert">{error} <button type="button" className="link" onClick={load}>Try again</button></div></section>;
  if (!data) return <section className="content"><div className="loading-page">{busy ? 'Loading analytics…' : 'Loading analytics…'}</div></section>;
  const metrics = data.metrics;
  const hasData = [metrics.students, metrics.teachers, metrics.employees, metrics.guardians, metrics.active_enrollments, metrics.revenue, metrics.outstanding_fees, metrics.payroll, metrics.open_health_visits, metrics.active_hostel_residencies].some((metric) => typeof metric === 'number' && metric > 0)
    || (metrics.attendance?.eligible_records ?? 0) > 0
    || (metrics.academic?.graded_subjects ?? 0) > 0;
  if (!hasData) return <section className="content"><nav className="muted" aria-label="Breadcrumb">EDUCORE / <strong>Analytics</strong></nav><div className="page-head"><div><p className="eyebrow">EXECUTIVE INTELLIGENCE</p><h1>Analytics</h1><p className="subtitle">Tenant-aggregated metrics calculated from authoritative transactional records.</p></div><span className="badge success">{data.scope.privacy}</span></div><div className="empty-state"><h2>No analytics data yet</h2><p>The selected school workspace has no student, attendance, academic, finance, payroll, health, or hostel records to aggregate.</p></div></section>;
  const cards: Array<[string, number | null | undefined, string]> = [['Students', metrics.students, 'ST'], ['Teachers', metrics.teachers, 'TR'], ['Guardians', metrics.guardians, 'GU'], ['Active enrollments', metrics.active_enrollments, 'EN'], ['Revenue', metrics.revenue, 'RV'], ['Outstanding fees', metrics.outstanding_fees, 'MMK'], ['Payroll', metrics.payroll, 'PR'], ['Open health visits', metrics.open_health_visits, 'HL'], ['Hostel residencies', metrics.active_hostel_residencies, 'HS']];
  return <section className="content"><nav className="muted" aria-label="Breadcrumb">EDUCORE / <strong>Analytics</strong></nav><div className="page-head"><div><p className="eyebrow">EXECUTIVE INTELLIGENCE</p><h1>Analytics</h1><p className="subtitle">Tenant-aggregated metrics calculated from authoritative transactional records.</p></div><div className="row-actions"><span className="badge success">{data.scope.privacy}</span><button type="button" className="secondary" onClick={load} disabled={busy}>Refresh</button></div></div><div className="metric-grid">{cards.map(([label, metric, icon]) => <article className="metric-card" key={label}><div className="metric-icon">{icon}</div><div><span className="muted">{label}</span><strong>{value(metric)}</strong><small>Live PostgreSQL aggregate</small></div></article>)}</div><div className="dashboard-columns"><article className="panel"><div className="panel-head"><h2>Attendance</h2><span className="muted">Current record set</span></div>{metrics.attendance ? <div className="performance-stat"><strong>{value(metrics.attendance.rate_percent)}%</strong><span>{value(metrics.attendance.attended_records)} of {value(metrics.attendance.eligible_records)} eligible records attended</span></div> : <div className="empty-inline">Attendance data is unavailable.</div>}</article><article className="panel"><div className="panel-head"><h2>Academic performance</h2><span className="muted">Published grade records</span></div>{metrics.academic ? <div className="performance-stat"><strong>{value(metrics.academic.average_percentage)}%</strong><span>{value(metrics.academic.passing_subjects)} passing of {value(metrics.academic.graded_subjects)} graded subjects</span></div> : <div className="empty-inline">Academic performance data is unavailable.</div>}</article></div><article className="panel"><div className="panel-head"><h2>Deterministic insights</h2><span className="badge">{data.provider.mode}</span></div>{data.insights.length ? <div className="activity-list">{data.insights.map((insight) => <div className="activity-row" key={insight.key}><span className={`activity-dot ${insight.severity}`}>!</span><div><strong>{insight.severity === 'warning' ? 'Monitoring warning' : 'Follow-up'}</strong><small>{insight.message}</small></div></div>)}</div> : <div className="empty-inline">No threshold-based insights were generated.</div>}<p className="muted">External AI provider: {data.provider.configured ? 'configured' : 'not configured'}; this page does not imply AI-generated decisions.</p></article><p className="muted">Generated {new Date(data.generated_at).toLocaleString()}</p></section>;
}
