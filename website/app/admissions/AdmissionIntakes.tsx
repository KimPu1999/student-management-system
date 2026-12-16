'use client';

import Link from 'next/link';
import { useEffect, useState } from 'react';
import { apiJson } from '../lib/api';

type Intake = {
  id: string;
  code?: string | null;
  name: string;
  opens_at?: string | null;
  closes_at?: string | null;
  status?: string | null;
};

const tenantSlug = process.env.NEXT_PUBLIC_TENANT_SLUG || 'educore-test-school';

function formatDate(value?: string | null): string | null {
  if (!value) return null;
  const date = new Date(value);
  if (Number.isNaN(date.getTime())) return null;
  return new Intl.DateTimeFormat(undefined, { dateStyle: 'medium' }).format(date);
}

export default function AdmissionIntakes() {
  const [intakes, setIntakes] = useState<Intake[]>([]);
  const [state, setState] = useState<'loading' | 'ready' | 'error'>('loading');
  const [error, setError] = useState('');

  useEffect(() => {
    let active = true;
    if (!tenantSlug) {
      setError('No school workspace is configured for public admissions.');
      setState('error');
      return () => { active = false; };
    }

    apiJson<{ success: boolean; message?: string; data?: { intakes?: Intake[] } }>(
      `/api/v1/public/admissions/intakes?tenant_slug=${encodeURIComponent(tenantSlug)}`,
    )
      .then((body) => {
        if (!body.success) throw new Error(body.message || 'Unable to load admission intakes.');
        if (!active) return;
        setIntakes(Array.isArray(body.data?.intakes) ? body.data.intakes : []);
        setState('ready');
      })
      .catch((reason) => {
        if (!active) return;
        setError(reason instanceof Error ? reason.message : 'Unable to load admission intakes.');
        setState('error');
      });

    return () => { active = false; };
  }, []);

  if (state === 'loading') {
    return <section className="admissions-intakes" aria-live="polite"><div className="admissions-state">Loading published admission intakes…</div></section>;
  }

  if (state === 'error') {
    return <section className="admissions-intakes" aria-live="polite"><div className="admissions-state admissions-error"><h2>Admission information is currently unavailable.</h2><p>{error}</p><Link className="text-link" href="/contact">Contact the school for help →</Link></div></section>;
  }

  if (!intakes.length) {
    return <section className="admissions-intakes" aria-live="polite"><div className="admissions-state"><h2>No published intakes right now.</h2><p>The selected school workspace has not published an intake that is currently open for online applications.</p><Link className="text-link" href="/contact">Ask the school about admissions →</Link></div></section>;
  }

  return (
    <section className="admissions-intakes" aria-labelledby="published-intakes-heading">
      <div className="admissions-intakes-heading">
        <p className="eyebrow">PUBLISHED INTAKES</p>
        <h2 id="published-intakes-heading">Current online application windows.</h2>
      </div>
      <div className="admissions-intake-grid">
        {intakes.map((intake) => {
          const opens = formatDate(intake.opens_at);
          const closes = formatDate(intake.closes_at);
          return <article className="admissions-intake-card" key={intake.id}>
            <span className="admissions-status">Open for applications</span>
            <h3>{intake.name}</h3>
            {intake.code && <p className="admissions-code">{intake.code}</p>}
            {(opens || closes) && <p className="admissions-dates">{opens && `Opens ${opens}`}{opens && closes && ' · '}{closes && `Closes ${closes}`}</p>}
            <Link className="text-link" href="/apply">Apply for this intake →</Link>
          </article>;
        })}
      </div>
    </section>
  );
}
