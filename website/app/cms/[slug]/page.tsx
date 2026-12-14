'use client';

import Link from 'next/link';
import { useParams } from 'next/navigation';
import { useEffect, useState } from 'react';
import { apiJson } from '../../lib/api';
const tenantSlug = process.env.NEXT_PUBLIC_TENANT_SLUG || 'educore-test-school';

export default function CmsPage() {
  const params = useParams<{ slug: string }>();
  const [page, setPage] = useState<{ title?: string; summary?: string; blocks?: Array<{ payload?: { content?: string } }> } | null>(null);
  const [error, setError] = useState('Loading published page…');
  useEffect(() => {
    apiJson<{ success: boolean; message?: string; data: { translation?: { title?: string; summary?: string }; blocks?: Array<{ payload?: { content?: string } }> } }>('/api/v1/public/cms/pages/' + encodeURIComponent(params.slug) + '?tenant_slug=' + encodeURIComponent(tenantSlug))
      .then((body) => { if (!body.success) throw new Error(body.message); setPage({ title: body.data.translation?.title, summary: body.data.translation?.summary, blocks: body.data.blocks }); setError(''); })
      .catch((reason) => setError(reason instanceof Error ? reason.message : 'Published page unavailable.'));
  }, [params.slug]);
  if (error) return <main className="standalone-auth"><div><p>{error}</p><Link href="/">Return home</Link></div></main>;
  return <main><article className="page-hero"><p className="eyebrow">EDUCORE CMS</p><h1>{page?.title}</h1><p>{page?.summary}</p>{page?.blocks?.map((block, index) => <p key={index}>{block.payload?.content}</p>)}</article></main>;
}
