'use client';

import { useEffect, useState } from 'react';
import { apiJson } from '../lib/api';
const tenantSlug = process.env.NEXT_PUBLIC_TENANT_SLUG || 'educore-test-school';

export default function PublicCollection({ type, title, description }: { type: string; title: string; description: string }) {
  const [items, setItems] = useState<Array<Record<string, string | number | null>>>([]);
  const [error, setError] = useState('Loading published content…');
  useEffect(() => { apiJson<{ success: boolean; message?: string; data: { items: Array<Record<string, string | number | null>> } }>('/api/v1/public/content/' + type + '?tenant_slug=' + encodeURIComponent(tenantSlug)).then((body) => { if (!body.success) throw new Error(body.message); setItems(body.data.items); setError(''); }).catch((reason) => setError(reason instanceof Error ? reason.message : 'Content is currently unavailable.')); }, [type]);
  return <main><section className="page-hero"><p className="eyebrow">EDUCORE PUBLIC CONTENT</p><h1>{title}</h1><p>{description}</p></section><section className="features">{error && !items.length ? <article><p>{error}</p></article> : items.length ? items.map((item, index) => <article key={index}><b>{String(item.title_en || item.title || item.question_en || item.announcement_type || item.slug || 'Published item')}</b><p>{String(item.short_description || item.answer_en || item.published_at || item.starts_at || item.status || '')}</p></article>) : <article><p>No published items are available yet.</p></article>}</section></main>;
}
