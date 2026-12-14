import React, { FormEvent, useMemo, useState } from 'react';
import { formDataToObject } from '../../lib/formData';
import { backendConnectionError, backendResponseError, ensureCsrf, fetchBackend } from '../../lib/network';

type FieldType = 'text' | 'number' | 'date' | 'textarea' | 'checkbox';
type WorkflowField = { name: string; label: string; type?: FieldType; required?: boolean; placeholder?: string };
type WorkflowDefinition = { key: string; title: string; description: string; endpoint: string; fields: WorkflowField[] };

const field = (name: string, label: string, required = true, type: FieldType = 'text', placeholder?: string): WorkflowField => ({ name, label, required, type, placeholder });

const workflowDefinitions: Record<string, WorkflowDefinition[]> = {
  'academic-years': [{ key: 'academic-setup', title: 'Set up academic structure', description: 'Create or reuse an academic year, grade, class, subject, and optional section in one transaction.', endpoint: '/api/v1/workflows/academic/setup', fields: [field('branch_id', 'Branch ID'), field('year_code', 'Academic year code'), field('year_name', 'Academic year name'), field('start_date', 'Start date', true, 'date'), field('end_date', 'End date', true, 'date'), field('year_status', 'Year status', false, 'text', 'draft or active'), field('grade_code', 'Grade code'), field('grade_name', 'Grade name'), field('class_code', 'Class code'), field('class_name', 'Class name'), field('subject_code', 'Subject code'), field('subject_name', 'Subject name'), field('section_code', 'Section code', false), field('section_name', 'Section name', false)] }],
  enrollment: [{ key: 'enroll-student', title: 'Enroll a student', description: 'Persist a tenant-scoped enrollment for an existing student, branch, and academic year.', endpoint: '/api/v1/workflows/enrollments', fields: [field('student_id', 'Student ID'), field('branch_id', 'Branch ID'), field('academic_year_id', 'Academic year ID'), field('status', 'Status', false, 'text', 'active')] }],
  'student-attendance': [{ key: 'mark-attendance', title: 'Record attendance', description: 'Record or revise the student attendance record for a date.', endpoint: '/api/v1/workflows/attendance', fields: [field('student_id', 'Student ID'), field('enrollment_id', 'Enrollment ID'), field('branch_id', 'Branch ID'), field('service_date', 'Service date', true, 'date'), field('status', 'Status', true, 'text', 'present, absent, late, excused'), field('class_id', 'Class ID', false), field('section_id', 'Section ID', false), field('subject_id', 'Subject ID', false), field('attendance_credit', 'Attendance credit', false, 'number', '0 to 1')] }],
  'attendance-reports': [{ key: 'generate-attendance-report', title: 'Generate attendance report', description: 'Generate a tenant-scoped date-range attendance summary and persist its report job.', endpoint: '/api/v1/workflows/attendance/reports', fields: [field('report_type', 'Report type', true, 'text', 'daily_summary, period_summary, student_summary'), field('from_date', 'From date', true, 'date'), field('to_date', 'To date', true, 'date'), field('branch_id', 'Branch ID', false), field('student_id', 'Student ID', false)] }],
  examinations: [{ key: 'create-examination', title: 'Create examination and registration', description: 'Create an examination, subject registration, and eligible student registration together.', endpoint: '/api/v1/workflows/examinations', fields: [field('branch_id', 'Branch ID'), field('academic_year_id', 'Academic year ID'), field('subject_id', 'Subject ID'), field('student_id', 'Student ID'), field('enrollment_id', 'Enrollment ID'), field('code', 'Exam code'), field('name', 'Exam name'), field('total_marks', 'Total marks', true, 'number'), field('duration_minutes', 'Duration in minutes', true, 'number')] }],
  results: [{ key: 'record-result', title: 'Calculate academic result', description: 'Record a score and create the calculated result/GPA snapshot for an enrolled subject.', endpoint: '/api/v1/workflows/results', fields: [field('student_id', 'Student ID'), field('enrollment_id', 'Enrollment ID'), field('academic_year_id', 'Academic year ID'), field('subject_id', 'Subject ID'), field('section_id', 'Section ID'), field('class_subject_id', 'Class subject ID'), field('score', 'Score', true, 'number'), field('maximum_score', 'Maximum score', true, 'number')] }],
  invoices: [{ key: 'create-invoice', title: 'Create student invoice', description: 'Create a billing account and invoice with an auditable invoice item.', endpoint: '/api/v1/workflows/invoices', fields: [field('student_id', 'Student ID'), field('branch_id', 'Branch ID', false), field('invoice_number', 'Invoice number'), field('amount', 'Amount', true, 'number'), field('currency', 'Currency', true, 'text', 'MMK'), field('description', 'Description', true, 'textarea')] }],
  payments: [{ key: 'record-payment', title: 'Record payment', description: 'Allocate a confirmed payment to an invoice and post its balanced journal entry.', endpoint: '/api/v1/workflows/payments', fields: [field('invoice_id', 'Invoice ID'), field('amount', 'Amount', true, 'number'), field('payment_number', 'Payment number'), field('idempotency_key', 'Idempotency key'), field('method_code', 'Payment method', false, 'text', 'CASH')] }],
  'finance-reports': [{ key: 'generate-finance-report', title: 'Generate finance report', description: 'Generate a tenant-scoped invoice, receivables, and confirmed-payment summary for a date range.', endpoint: '/api/v1/workflows/finance/reports', fields: [field('report_type', 'Report type', true, 'text', 'revenue_summary, receivables_summary, cash_summary'), field('from_date', 'From date', true, 'date'), field('to_date', 'To date', true, 'date'), field('branch_id', 'Branch ID', false)] }],
  courses: [{ key: 'create-course', title: 'Create LMS course', description: 'Create a course and its initial draft version.', endpoint: '/api/v1/workflows/lms/courses', fields: [field('branch_id', 'Branch ID'), field('code', 'Course code'), field('slug', 'Slug'), field('title_en', 'English title'), field('title_my', 'Myanmar title', false), field('short_description', 'Short description', false, 'textarea'), field('course_type', 'Course type', true, 'text', 'subject or enrichment'), field('difficulty', 'Difficulty', false), field('status', 'Status', false, 'text', 'draft'), field('visibility', 'Visibility', false, 'text', 'private, catalog, public')] }],
  lessons: [{ key: 'create-lesson', title: 'Create LMS lesson', description: 'Create a lesson with a draft version and rich-text content block.', endpoint: '/api/v1/workflows/lms/lessons', fields: [field('course_id', 'Course ID'), field('stable_code', 'Stable code'), field('slug', 'Slug'), field('lesson_type', 'Lesson type'), field('title_en', 'English title'), field('title_my', 'Myanmar title', false), field('content', 'Lesson content', true, 'textarea'), field('estimated_minutes', 'Estimated minutes', false, 'number'), field('required', 'Required lesson', false, 'checkbox')] }],
  'website-pages': [{ key: 'publish-page', title: 'Publish website page', description: 'Publish a tenant-scoped CMS page and its English content block.', endpoint: '/api/v1/workflows/cms/pages/publish', fields: [field('slug', 'Page slug'), field('title', 'Page title'), field('content', 'Page content', true, 'textarea'), field('page_type', 'Page type', false, 'text', 'content')] }],
  guardians: [{ key: 'link-guardian', title: 'Link guardian to student', description: 'Create the approved relationship and optional education/finance access grants.', endpoint: '/api/v1/workflows/guardians/link', fields: [field('student_id', 'Student ID'), field('guardian_id', 'Guardian ID'), field('relationship_type', 'Relationship'), field('is_primary', 'Primary relationship', false, 'checkbox'), field('is_emergency_contact', 'Emergency contact', false, 'checkbox'), field('pickup_authorized', 'Pickup authorized', false, 'checkbox'), field('educational_access', 'Education portal access', false, 'checkbox'), field('financial_access', 'Finance portal access', false, 'checkbox'), field('consent_authority', 'Consent authority', false, 'checkbox'), field('user_id', 'Linked user ID', false)] }],
};

async function submitWorkflow(endpoint: string, tenantId: string, form: HTMLFormElement): Promise<string> {
  const values = new FormData(form);
  const normalized = formDataToObject(values);
  const payload: Record<string, string | string[] | boolean> = {};
  Object.entries(normalized).forEach(([key, value]) => {
    const stringify = (item: string | File) => item instanceof File ? item.name : item;
    payload[key] = Array.isArray(value) ? value.map(stringify) : stringify(value);
  });
  form.querySelectorAll<HTMLInputElement>('input[type="checkbox"]').forEach((input) => { payload[input.name] = input.checked; });
  const headers = new Headers({ Accept: 'application/json', 'Content-Type': 'application/json', 'X-Tenant-Id': tenantId });
  let response: Response;
  try {
    await ensureCsrf(headers);
    response = await fetchBackend(endpoint, { method: 'POST', credentials: 'include', headers, body: JSON.stringify(payload) });
  } catch (error) { throw backendConnectionError(error, endpoint); }
  const body = await response.json().catch(() => ({}));
  if (!response.ok) {
    const validation = body.errors && typeof body.errors === 'object' ? Object.values(body.errors as Record<string, unknown>).flat().filter((item): item is string => typeof item === 'string').join(' ') : '';
    throw validation ? new Error(validation) : backendResponseError(response.status, body, endpoint);
  }
  return body.message || 'Workflow completed successfully.';
}

export function WorkflowActionPanel({ module, tenantId, readOnly, onComplete }: { module: string; tenantId: string; readOnly: boolean; onComplete: () => void }) {
  const actions = useMemo(() => workflowDefinitions[module] || [], [module]);
  const [busy, setBusy] = useState(''); const [error, setError] = useState(''); const [success, setSuccess] = useState('');
  if (!actions.length || readOnly) return null;
  async function submit(event: FormEvent<HTMLFormElement>, action: WorkflowDefinition) {
    event.preventDefault(); const form = event.currentTarget; if (!(form instanceof HTMLFormElement)) return; if (busy) return; setBusy(action.key); setError(''); setSuccess('');
    try { const message = await submitWorkflow(action.endpoint, tenantId, form); setSuccess(message); form.reset(); onComplete(); }
    catch (reason) { setError(reason instanceof Error ? reason.message : 'The workflow could not be completed.'); }
    finally { setBusy(''); }
  }
  return <section className="workflow-panel" aria-label="Business workflows"><div className="panel-head"><div><h2>Business workflows</h2><span className="muted">Transactional actions connected to Laravel</span></div><span className="badge success">Authorized</span></div>{error && <div className="error" role="alert">{error}</div>}{success && <div className="success-message" role="status">{success}</div>}<div className="workflow-grid">{actions.map((action) => <details className="workflow-card" key={action.key}><summary>{action.title}</summary><p>{action.description}</p><form onSubmit={(event) => void submit(event, action)}>{action.fields.map((item) => <label key={item.name}>{item.label}{item.required && <span className="required-mark"> *</span>}{item.type === 'textarea' ? <textarea name={item.name} required={item.required} placeholder={item.placeholder} rows={3} /> : <input name={item.name} type={item.type === 'checkbox' ? 'checkbox' : item.type || 'text'} required={item.required} placeholder={item.placeholder} />}</label>)}<button type="submit" className="primary" disabled={busy === action.key}>{busy === action.key ? 'Saving…' : 'Run workflow'}</button></form></details>)}</div></section>;
}
