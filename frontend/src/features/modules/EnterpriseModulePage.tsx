import React, { useEffect, useState } from 'react';

type Copy = { search: string; retry: string; create: string; save: string; cancel: string; archive: string; readOnly: string; live: string; noData: string };
type RecordValue = Record<string, unknown>;
type ModuleData = { module: string; title: string; columns: string[]; fields?: string[]; read_only: boolean; rows: { data: RecordValue[]; total: number; current_page: number; last_page: number } };
type ModuleResponse = { data: ModuleData };

async function moduleApi<T>(path: string, options: RequestInit = {}): Promise<T> {
  const response = await fetch(path, { ...options, credentials: 'include', headers: { Accept: 'application/json', ...(options.headers || {}) } });
  const body = await response.json().catch(() => ({}));
  if (!response.ok) throw new Error(body.message || `Request failed (${response.status})`);
  return body as T;
}

function display(value: unknown): string { if (value === null || value === undefined) return '—'; if (typeof value === 'object') return JSON.stringify(value); return String(value); }

export function EnterpriseModulePage({ module, tenantId, t }: { module: string; tenantId: string; t: Copy }) {
  const [data, setData] = useState<ModuleData | null>(null); const [error, setError] = useState(''); const [query, setQuery] = useState(''); const [status, setStatus] = useState(''); const [page, setPage] = useState(1); const [sort, setSort] = useState(''); const [direction, setDirection] = useState<'asc' | 'desc'>('desc'); const [busy, setBusy] = useState(false); const [showForm, setShowForm] = useState(false); const [editing, setEditing] = useState<RecordValue | null>(null); const [viewing, setViewing] = useState<RecordValue | null>(null);

  useEffect(() => {
    if (!tenantId) return;
    setBusy(true); setError('');
    const params = new URLSearchParams({ q: query, status, page: String(page), per_page: '25', sort, direction });
    moduleApi<ModuleResponse>(`/api/v1/modules/${module}?${params.toString()}`, { headers: { 'X-Tenant-Id': tenantId } }).then((result) => setData(result.data)).catch((reason) => setError(reason instanceof Error ? reason.message : 'Module unavailable.')).finally(() => setBusy(false));
  }, [module, tenantId, query, status, page, sort, direction]);

  const reload = () => { setPage(1); setData(null); };
  const fields = data?.fields || [];
  const setSortColumn = (column: string) => { setSort((current) => { if (current === column) setDirection((value) => value === 'asc' ? 'desc' : 'asc'); else setDirection('asc'); return column; }); setPage(1); };

  async function save(event: React.FormEvent<HTMLFormElement>) {
    event.preventDefault(); setBusy(true); setError('');
    try { const key = editing ? `/${String(editing.id || editing.tenant_id || '')}` : ''; await moduleApi(`/api/v1/modules/${module}${key}`, { method: editing ? 'PATCH' : 'POST', headers: { 'Content-Type': 'application/json', 'X-Tenant-Id': tenantId }, body: JSON.stringify(Object.fromEntries(new FormData(event.currentTarget))) }); setShowForm(false); setEditing(null); reload(); }
    catch (reason) { setError(reason instanceof Error ? reason.message : 'Unable to save record.'); } finally { setBusy(false); }
  }

  async function archive(record: RecordValue) {
    const key = String(record.id || record.tenant_id || ''); if (!key || !window.confirm('Archive this record?')) return; setBusy(true); setError('');
    try { await moduleApi(`/api/v1/modules/${module}/${key}`, { method: 'DELETE', headers: { 'X-Tenant-Id': tenantId } }); reload(); } catch (reason) { setError(reason instanceof Error ? reason.message : 'Unable to archive record.'); } finally { setBusy(false); }
  }

  async function exportCsv() {
    setBusy(true); setError('');
    try { const params = new URLSearchParams({ q: query, status }); const response = await fetch(`/api/v1/modules/${module}/export?${params.toString()}`, { credentials: 'include', headers: { Accept: 'text/csv', 'X-Tenant-Id': tenantId } }); if (!response.ok) { const body = await response.json().catch(() => ({})); throw new Error(body.message || `Export failed (${response.status})`); } const blob = await response.blob(); const url = URL.createObjectURL(blob); const anchor = document.createElement('a'); anchor.href = url; anchor.download = `${module}-export.csv`; anchor.click(); URL.revokeObjectURL(url); } catch (reason) { setError(reason instanceof Error ? reason.message : 'Unable to export records.'); } finally { setBusy(false); }
  }

  if (!tenantId) return <section className="content"><div className="empty-state"><h2>Select a workspace</h2><p>Choose an authorized school workspace before opening this module.</p></div></section>;
  return <section className="content"><div className="page-head"><div><p className="eyebrow">MODULE WORKSPACE</p><h1>{data?.title || module.replace(/-/g, ' ')}</h1><p className="subtitle">{data?.read_only ? t.readOnly : t.live}</p></div><div className="row-actions"><button className="secondary" onClick={() => void exportCsv()} disabled={busy}>Export CSV</button>{data && !data.read_only && <button className="primary" onClick={() => { setEditing(null); setShowForm(true); }}>+ {t.create}</button>}</div></div><div className="toolbar"><input value={query} onChange={(event) => { setQuery(event.target.value); setPage(1); }} placeholder={t.search} /><button className="secondary" onClick={reload}>{t.retry}</button>{data?.columns.includes('status') && <select value={status} onChange={(event) => { setStatus(event.target.value); setPage(1); }} aria-label="Filter by status"><option value="">All statuses</option><option value="active">Active</option><option value="draft">Draft</option><option value="published">Published</option><option value="archived">Archived</option></select>}</div>{error && <div className="error" role="alert">{error}</div>}{busy && <div className="loading-bar">{t.retry}…</div>}{data && <><div className="table-card"><table><thead><tr>{data.columns.map((column) => <th key={column}><button className="table-sort" onClick={() => setSortColumn(column)}>{column.replace(/_/g, ' ')} {sort === column ? (direction === 'asc' ? '↑' : '↓') : ''}</button></th>)}<th>Actions</th></tr></thead><tbody>{data.rows.data.map((row, index) => <tr key={String(row.id || row.tenant_id || index)}>{data.columns.map((column) => <td key={column}>{display(row[column])}</td>)}<td className="row-actions"><button className="link" onClick={() => setViewing(row)}>View</button>{!data.read_only && <><button className="link" onClick={() => { setEditing(row); setShowForm(true); }}>Edit</button><button className="link danger" onClick={() => void archive(row)}>{t.archive}</button></>}</td></tr>)}</tbody></table>{data.rows.data.length === 0 && <div className="empty-inline">{t.noData}</div>}</div><div className="pagination"><span>{data.rows.total.toLocaleString()} records · Page {data.rows.current_page} of {Math.max(data.rows.last_page, 1)}</span><div><button className="secondary" disabled={data.rows.current_page <= 1 || busy} onClick={() => setPage((value) => value - 1)}>Previous</button><button className="secondary" disabled={data.rows.current_page >= data.rows.last_page || busy} onClick={() => setPage((value) => value + 1)}>Next</button></div></div></>}{showForm && <div className="modal-backdrop"><form className="modal" onSubmit={save}><div className="panel-head"><h2>{editing ? 'Edit record' : t.create}</h2><button type="button" className="link" onClick={() => { setShowForm(false); setEditing(null); }}>×</button></div>{fields.map((field) => <label key={field}>{field.replace(/_/g, ' ')}{field === 'status' ? <select name={field} defaultValue={editing ? display(editing[field]) : 'active'}><option value="active">Active</option><option value="draft">Draft</option><option value="published">Published</option><option value="archived">Archived</option></select> : <input name={field} defaultValue={editing ? display(editing[field]) : ''} required={['code', 'name', 'full_name', 'title_en', 'student_identifier'].includes(field)} />}</label>)}<div className="modal-actions"><button type="button" className="secondary" onClick={() => { setShowForm(false); setEditing(null); }}>{t.cancel}</button><button className="primary" disabled={busy}>{t.save}</button></div></form></div>}{viewing && <div className="modal-backdrop"><div className="modal"><div className="panel-head"><h2>Record details</h2><button type="button" className="link" onClick={() => setViewing(null)}>×</button></div><pre className="record-json">{JSON.stringify(viewing, null, 2)}</pre></div></div>}</section>;
}
