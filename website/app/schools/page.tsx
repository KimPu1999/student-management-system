import Link from 'next/link';
import SiteShell from '../components/SiteShell';

export const metadata = {
  title: 'Schools · EDUCORE',
  description: 'See how EDUCORE connects school operations, academic life, and family communication in one workspace.',
};

export default function Schools() {
  return (
    <SiteShell>
      <section className="page-hero schools-hero">
        <p className="eyebrow">FOR SCHOOLS</p>
        <h1>One shared view of your school.</h1>
        <p>Give administrators, teachers, guardians, and students the right information at the right time.</p>
        <div className="schools-actions" aria-label="School actions">
          <Link className="button" href="/admissions">Explore admissions</Link>
          <Link className="text-link" href="/contact">Talk to the EDUCORE team →</Link>
        </div>
      </section>

      <section className="school-pillars" aria-labelledby="school-pillars-heading">
        <div className="school-section-heading">
          <p className="eyebrow">ONE CONNECTED FOUNDATION</p>
          <h2 id="school-pillars-heading">The everyday work of a school, kept in view.</h2>
        </div>
        <div className="school-pillar-list">
          <article>
            <span className="school-pillar-number">01</span>
            <div><h3>Operations</h3><p>Manage people, branches, admissions, and daily school work.</p></div>
          </article>
          <article>
            <span className="school-pillar-number">02</span>
            <div><h3>Academic life</h3><p>Keep enrolment, attendance, timetables, assessments, and results connected.</p></div>
          </article>
          <article>
            <span className="school-pillar-number">03</span>
            <div><h3>Family connection</h3><p>Make progress, notices, and communication easier to access.</p></div>
          </article>
        </div>
      </section>

      <section className="school-note" aria-labelledby="school-note-heading">
        <div>
          <p className="eyebrow">A CLEARER SCHOOL DAY</p>
          <h2 id="school-note-heading">Designed for the people who move learning forward.</h2>
        </div>
        <p>EDUCORE brings schools, branches, teams, and settings into one calm, connected workspace with secure, tenant-aware foundations.</p>
      </section>

      <section className="school-cta" aria-labelledby="school-cta-heading">
        <p className="eyebrow">START A CONVERSATION</p>
        <h2 id="school-cta-heading">Find the right next step for your school community.</h2>
        <div className="schools-actions">
          <Link className="button" href="/apply">Start an application</Link>
          <Link className="text-link" href="/about">Learn about EDUCORE →</Link>
        </div>
      </section>
    </SiteShell>
  );
}
