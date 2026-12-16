'use client';

import { useEffect, useState } from 'react';
import { apiJson } from '../lib/api';

type Course = {
  slug?: string | null;
  title_en?: string | null;
  short_description?: string | null;
  difficulty?: string | null;
};

const tenantSlug = process.env.NEXT_PUBLIC_TENANT_SLUG || 'educore-test-school';

export default function CourseCollection() {
  const [courses, setCourses] = useState<Course[]>([]);
  const [state, setState] = useState<'loading' | 'ready' | 'error'>('loading');
  const [error, setError] = useState('');

  useEffect(() => {
    let active = true;
    apiJson<{ success: boolean; message?: string; data?: { items?: Course[] } }>(
      `/api/v1/public/content/courses?tenant_slug=${encodeURIComponent(tenantSlug)}`,
    )
      .then((body) => {
        if (!active) return;
        if (!body.success) throw new Error(body.message || 'Courses are currently unavailable.');
        setCourses(Array.isArray(body.data?.items) ? body.data.items : []);
        setState('ready');
      })
      .catch((reason) => {
        if (!active) return;
        setError(reason instanceof Error ? reason.message : 'Courses are currently unavailable.');
        setState('error');
      });
    return () => { active = false; };
  }, []);

  if (state === 'loading') return <section className="course-collection" aria-live="polite"><div className="course-state">Loading published courses…</div></section>;
  if (state === 'error') return <section className="course-collection" aria-live="polite"><div className="course-state course-error"><h2>Courses are currently unavailable.</h2><p>{error}</p></div></section>;
  if (!courses.length) return <section className="course-collection" aria-live="polite"><div className="course-state"><h2>No published courses yet.</h2><p>This school has not published any public courses. Please check back later or contact the school for enrollment information.</p></div></section>;

  return <section className="course-collection" aria-label="Published courses"><div className="course-grid">{courses.map((course, index) => <article className="course-card" key={course.slug || index}><div className="course-card-top"><span className="eyebrow">PUBLISHED COURSE</span>{course.difficulty && <span className="course-tag">{course.difficulty}</span>}</div><h2>{course.title_en || course.slug || 'Published course'}</h2>{course.short_description && <p>{course.short_description}</p>}</article>)}</div></section>;
}
