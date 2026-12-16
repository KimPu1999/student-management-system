import React, { useEffect, useState } from 'react';
import { WorkflowActionPanel } from '../workflows/WorkflowActionPanel';
import { backendConnectionError, backendResponseError, ensureCsrf, fetchBackend } from '../../lib/network';

type Copy = { search: string; retry: string; create: string; save: string; cancel: string; archive: string; readOnly: string; live: string; noData: string };
type RecordValue = Record<string, unknown>;
type FieldMeta = { name: string; type: 'string' | 'integer' | 'number' | 'boolean' | 'date' | 'datetime' | 'json' | 'uuid'; required: boolean; nullable: boolean; max_length?: number | null };
type ModuleData = { module: string; title: string; columns: string[]; fields?: string[]; field_meta?: FieldMeta[]; read_only: boolean; rows: { data: RecordValue[]; total: number; current_page: number; last_page: number } };
type ModuleResponse = { data: ModuleData };

async function moduleApi<T>(path: string, options: RequestInit = {}): Promise<T> {
  const headers = new Headers({ Accept: 'application/json', ...(options.headers || {}) });
  let response: Response;
  try {
    if (options.method && !['GET', 'HEAD', 'OPTIONS'].includes(options.method.toUpperCase())) await ensureCsrf(headers);
    response = await fetchBackend(path, { ...options, credentials: 'include', headers });
  } catch (error) { throw backendConnectionError(error, path); }
  const body = await response.json().catch(() => ({}));
  if (!response.ok) {
    const validation = body.errors && typeof body.errors === 'object' ? Object.values(body.errors as Record<string, unknown>).flat().filter((item): item is string => typeof item === 'string').join(' ') : '';
    throw validation ? new Error(validation) : backendResponseError(response.status, body, path);
  }
  return body as T;
}

function display(value: unknown): string { if (value === null || value === undefined) return '—'; if (typeof value === 'object') return JSON.stringify(value); return String(value); }

export function EnterpriseModulePage({ module, tenantId, t }: { module: string; tenantId: string; t: Copy }) {
  const [data, setData] = useState<ModuleData | null>(null); const [error, setError] = useState(''); const [query, setQuery] = useState(''); const [status, setStatus] = useState(''); const [page, setPage] = useState(1); const [sort, setSort] = useState(''); const [direction, setDirection] = useState<'asc' | 'desc'>('desc'); const [busy, setBusy] = useState(false); const [showForm, setShowForm] = useState(false); const [editing, setEditing] = useState<RecordValue | null>(null); const [viewing, setViewing] = useState<RecordValue | null>(null);
  useEffect(() => {
    const cleanups: Array<() => void> = [];
    document.querySelectorAll<HTMLElement>('.modal').forEach((modal) => {
      const handle = modal.querySelector<HTMLElement>('.panel-head');
      if (!handle) return;
      handle.style.cursor = 'move';
      const start = (event: PointerEvent) => {
        if ((event.target as HTMLElement).closest('button, input, textarea, select, a')) return;
        const rect = modal.getBoundingClientRect();
        const offsetX = event.clientX - rect.left;
        const offsetY = event.clientY - rect.top;
        modal.style.position = 'fixed';
        modal.style.left = `${rect.left}px`;
        modal.style.top = `${rect.top}px`;
        modal.style.margin = '0';
        modal.style.transform = 'none';
        const move = (moveEvent: PointerEvent) => {
          modal.style.left = `${Math.max(8, Math.min(window.innerWidth - modal.offsetWidth - 8, moveEvent.clientX - offsetX))}px`;
          modal.style.top = `${Math.max(8, Math.min(window.innerHeight - modal.offsetHeight - 8, moveEvent.clientY - offsetY))}px`;
        };
        const stop = () => { document.removeEventListener('pointermove', move); document.removeEventListener('pointerup', stop); };
        document.addEventListener('pointermove', move);
        document.addEventListener('pointerup', stop, { once: true });
      };
      handle.addEventListener('pointerdown', start);
      cleanups.push(() => handle.removeEventListener('pointerdown', start));
    });
    return () => cleanups.forEach((cleanup) => cleanup());
  }, [showForm, viewing]);
  const modulePath = tenantId === 'platform' ? `/api/v1/platform/modules/${module}` : `/api/v1/modules/${module}`;
  const tenantHeaders: Record<string, string> = tenantId === 'platform' ? {} : { 'X-Tenant-Id': tenantId };

  useEffect(() => {
    if (!tenantId) return;
    setBusy(true); setError('');
    const params = new URLSearchParams({ q: query, status, page: String(page), per_page: '25', sort, direction });
    moduleApi<ModuleResponse>(`${modulePath}?${params.toString()}`, { headers: tenantHeaders }).then((result) => setData(result.data)).catch((reason) => setError(reason instanceof Error ? reason.message : 'Module unavailable.')).finally(() => setBusy(false));
  }, [module, tenantId, query, status, page, sort, direction]);

  const reload = () => { setPage(1); setData(null); };
  const fields = data?.field_meta || (data?.fields || []).map((name) => ({ name, type: 'string' as const, required: false, nullable: true }));
  const setSortColumn = (column: string) => { setSort((current) => { if (current === column) setDirection((value) => value === 'asc' ? 'desc' : 'asc'); else setDirection('asc'); return column; }); setPage(1); };

  async function save(event: React.FormEvent<HTMLFormElement>) {
    event.preventDefault(); const formElement = event.currentTarget; if (!(formElement instanceof HTMLFormElement)) return; if (busy) return; setBusy(true); setError('');
    try {
      const form = new FormData(formElement);
      const payload: Record<string, FormDataEntryValue | boolean> = Object.fromEntries(form.entries());
      fields.forEach((field) => {
        if (field.type === 'boolean' && !form.has(field.name)) payload[field.name] = false;
        if (field.type === 'json' && payload[field.name] === '') delete payload[field.name];
      });
      const key = editing ? `/${String(editing.id || editing.tenant_id || '')}` : '';
      await moduleApi(`${modulePath}${key}`, { method: editing ? 'PATCH' : 'POST', headers: { 'Content-Type': 'application/json', ...tenantHeaders }, body: JSON.stringify(payload) });
      setShowForm(false); setEditing(null); reload();
    }
    catch (reason) { setError(reason instanceof Error ? reason.message : 'Unable to save record.'); } finally { setBusy(false); }
  }

  async function archive(record: RecordValue) {
    const key = String(record.id || record.tenant_id || ''); if (!key || !window.confirm('Archive this record?')) return; setBusy(true); setError('');
    try { await moduleApi(`${modulePath}/${key}`, { method: 'DELETE', headers: tenantHeaders }); reload(); } catch (reason) { setError(reason instanceof Error ? reason.message : 'Unable to archive record.'); } finally { setBusy(false); }
  }

  async function exportCsv() {
    setBusy(true); setError('');
    try { const params = new URLSearchParams({ q: query, status }); const exportPath = `${modulePath}/export?${params.toString()}`; const response = await fetchBackend(exportPath, { credentials: 'include', headers: { Accept: 'text/csv', ...tenantHeaders } }); if (!response.ok) { const body = await response.json().catch(() => ({})); throw backendResponseError(response.status, body, exportPath); } const blob = await response.blob(); const url = URL.createObjectURL(blob); const anchor = document.createElement('a'); anchor.href = url; anchor.download = `${module}-export.csv`; anchor.click(); URL.revokeObjectURL(url); } catch (reason) { setError(reason instanceof Error ? reason.message : 'Unable to export records.'); } finally { setBusy(false); }
  }

  if (!tenantId) return <section className="content"><div className="empty-state"><h2>Select a workspace</h2><p>Choose an authorized school workspace before opening this module.</p></div></section>;
  const control = (field: FieldMeta): React.ReactNode => {
    const value = editing ? display(editing[field.name]) : '';
    const common = { name: field.name, required: field.required, defaultValue: value, maxLength: field.max_length || undefined };
    if (field.type === 'boolean') return <input {...common} type="checkbox" value="1" defaultChecked={editing ? Boolean(editing[field.name]) : false} />;
    if (field.type === 'json') return <textarea {...common} rows={4} placeholder="JSON object or array" />;
    if (field.type === 'date' || field.type === 'datetime') return <input {...common} type={field.type === 'date' ? 'date' : 'datetime-local'} />;
    if (field.type === 'integer' || field.type === 'number') return <input {...common} type="number" step={field.type === 'integer' ? '1' : 'any'} />;
    return <input {...common} type="text" />;
  };
  return <section className="content"><nav className="muted" aria-label="Breadcrumb">EDUCORE / <strong>{data?.title || module.replace(/-/g, ' ')}</strong></nav><div className="page-head"><div><p className="eyebrow">MODULE WORKSPACE</p><h1>{data?.title || module.replace(/-/g, ' ')}</h1><p className="subtitle">{data?.read_only ? t.readOnly : t.live}</p></div><div className="row-actions"><button type="button" className="secondary" onClick={() => void exportCsv()} disabled={busy}>Export CSV</button>{data && !data.read_only && <button type="button" className="primary" onClick={() => { setEditing(null); setShowForm(true); }}>+ {t.create}</button>}</div></div>{data && <WorkflowActionPanel module={module} tenantId={tenantId} readOnly={data.read_only} onComplete={reload} />}<div className="toolbar"><input value={query} onChange={(event) => { setQuery(event.target.value); setPage(1); }} placeholder={t.search} /><button type="button" className="secondary" onClick={reload}>{t.retry}</button>{data?.columns.includes('status') && <select value={status} onChange={(event) => { setStatus(event.target.value); setPage(1); }} aria-label="Filter by status"><option value="">All statuses</option><option value="active">Active</option><option value="draft">Draft</option><option value="published">Published</option><option value="archived">Archived</option></select>}</div>{error && <div className="error" role="alert">{error}</div>}{busy && <div className="loading-bar">{t.retry}…</div>}{data && <div className="metric-card module-summary"><div><span className="metric-label">Total records</span><strong>{data.rows.total.toLocaleString()}</strong></div><span className="badge success">{data.read_only ? t.readOnly : t.live}</span></div>}{data && <><div className="table-card"><table><thead><tr>{data.columns.map((column) => <th key={column}><button type="button" className="table-sort" onClick={() => setSortColumn(column)}>{column.replace(/_/g, ' ')} {sort === column ? (direction === 'asc' ? '↑' : '↓') : ''}</button></th>)}<th>Actions</th></tr></thead><tbody>{data.rows.data.map((row, index) => <tr key={String(row.id || row.tenant_id || index)}>{data.columns.map((column) => <td key={column}>{display(row[column])}</td>)}<td className="row-actions"><button type="button" className="link" onClick={() => setViewing(row)}>View</button>{!data.read_only && <><button type="button" className="link" onClick={() => { setEditing(row); setShowForm(true); }}>Edit</button><button type="button" className="link danger" onClick={() => void archive(row)}>{t.archive}</button></>}</td></tr>)}</tbody></table>{data.rows.data.length === 0 && <div className="empty-inline">{t.noData}</div>}</div><div className="pagination"><span>{data.rows.total.toLocaleString()} records · Page {data.rows.current_page} of {Math.max(data.rows.last_page, 1)}</span><div><button type="button" className="secondary" disabled={data.rows.current_page <= 1 || busy} onClick={() => setPage((value) => value - 1)}>Previous</button><button type="button" className="secondary" disabled={data.rows.current_page >= data.rows.last_page || busy} onClick={() => setPage((value) => value + 1)}>Next</button></div></div></>}{showForm && <div className="modal-backdrop"><form className="modal" onSubmit={save}><div className="panel-head"><h2>{editing ? 'Edit record' : t.create}</h2><button type="button" className="link" onClick={() => { setShowForm(false); setEditing(null); }}>×</button></div>{fields.map((field) => <label key={field.name}>{field.name.replace(/_/g, ' ')}{field.required && <span className="required-mark"> *</span>}{control(field)}</label>)}<div className="modal-actions"><button type="button" className="secondary" onClick={() => { setShowForm(false); setEditing(null); }}>{t.cancel}</button><button type="submit" className="primary" disabled={busy}>{t.save}</button></div></form></div>}{viewing && <div className="modal-backdrop"><div className="modal"><div className="panel-head"><h2>Record details</h2><button type="button" className="link" onClick={() => setViewing(null)}>×</button></div><pre className="record-json">{JSON.stringify(viewing, null, 2)}</pre></div></div>}</section>;
}
