import Link from 'next/link';
import SiteShell from '../components/SiteShell';

export const metadata = {
  title: 'About EDUCORE · Smart Education Management',
  description: 'Learn how EDUCORE connects school operations, teaching, families, and student progress in one secure workspace.',
};

export default function About() {
  return (
    <SiteShell>
      <section className="page-hero about-hero">
        <p className="eyebrow">ABOUT EDUCORE</p>
        <h1>Clarity for the work behind every learner.</h1>
        <p>EDUCORE connects school operations, teaching, families, and student progress in one secure platform.</p>
        <div className="about-actions" aria-label="About EDUCORE actions">
          <Link className="button" href="/schools">Explore schools</Link>
          <Link className="text-link" href="/contact">Talk to the EDUCORE team →</Link>
        </div>
      </section>

      <section className="about-section" aria-labelledby="organization-heading">
        <div className="about-section-heading">
          <p className="eyebrow">THE ORGANIZATION</p>
          <h2 id="organization-heading">One connected workspace for the people who make education work.</h2>
        </div>
        <div className="about-copy">
          <p>EDUCORE brings schools, branches, teams, and settings into one clear foundation for growth.</p>
          <p>Its purpose is practical: help administrators, teachers, students, and families move forward with the right information at the right time.</p>
        </div>
      </section>

      <section className="about-grid" aria-label="EDUCORE mission, vision, and values">
        <article><p className="eyebrow">MISSION</p><h2>Make every school day clearer.</h2><p>Clear workflows reduce the noise around admissions, attendance, academics, and communication.</p></article>
        <article><p className="eyebrow">VISION</p><h2>A calm, connected education workspace.</h2><p>Bring the people, processes, and insight of an education organization into one shared view.</p></article>
        <article><p className="eyebrow">VALUES</p><h2>Designed with care.</h2><p>Accessible tools, secure defaults, tenant-aware foundations, and transparent readiness for every module.</p></article>
      </section>

      <section className="about-highlights" aria-labelledby="highlights-heading">
        <div><p className="eyebrow">WHAT MATTERS</p><h2 id="highlights-heading">Built around the complete learner journey.</h2></div>
        <div className="about-highlight-list">
          <article><strong>Connected operations</strong><span>People, branches, admissions, and daily school work in one foundation.</span></article>
          <article><strong>Academic continuity</strong><span>Enrollment, attendance, timetables, assessments, and results stay connected.</span></article>
          <article><strong>Family connection</strong><span>Progress, notices, and communication are easier to access.</span></article>
        </div>
      </section>

      <section className="about-cta" aria-labelledby="next-step-heading">
        <p className="eyebrow">KEEP EXPLORING</p>
        <h2 id="next-step-heading">See how EDUCORE fits your education community.</h2>
        <div className="about-actions">
          <Link className="button" href="/admissions">Explore admissions</Link>
          <Link className="text-link" href="/academics">View academic programs →</Link>
        </div>
      </section>
    </SiteShell>
  );
}
