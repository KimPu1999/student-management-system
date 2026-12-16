import Link from 'next/link';
import SiteShell from '../components/SiteShell';

export const metadata = {
  title: 'Academics · EDUCORE',
  description: 'See how EDUCORE connects academic years, classes, subjects, curriculum, attendance, and results.',
};

export default function Academics() {
  return (
    <SiteShell>
      <section className="page-hero academics-hero">
        <p className="eyebrow">ACADEMIC PROGRAMS</p>
        <h1>From first lesson to final result.</h1>
        <p>Academic management designed around the complete learner journey.</p>
        <div className="academics-actions" aria-label="Academic actions">
          <Link className="button" href="/courses">Explore courses</Link>
          <Link className="text-link" href="/apply">Start an application →</Link>
        </div>
      </section>

      <section className="academic-structure" aria-labelledby="academic-structure-heading">
        <div className="academic-section-heading">
          <p className="eyebrow">ACADEMIC STRUCTURE</p>
          <h2 id="academic-structure-heading">The records that shape a connected academic journey.</h2>
        </div>
        <div className="academic-structure-list">
          <article><span>01</span><div><h3>Plan</h3><p>Academic years, terms, classes, sections, subjects, and curriculum in one place.</p></div></article>
          <article><span>02</span><div><h3>Connect</h3><p>Link classes, grade levels, subjects, curriculum versions, and learner enrolments through tenant-scoped academic records.</p></div></article>
          <article><span>03</span><div><h3>Understand</h3><p>Keep attendance, assessments, grading, report cards, transcripts, and certificates connected to the learner journey.</p></div></article>
        </div>
      </section>

      <section className="academic-approach" aria-labelledby="academic-approach-heading">
        <div>
          <p className="eyebrow">LEARNING APPROACH</p>
          <h2 id="academic-approach-heading">Clear records help people make better next steps.</h2>
        </div>
        <p>EDUCORE is organized around the complete learner journey: plan the academic structure, keep the daily record connected, and make progress easier to understand.</p>
      </section>

      <section className="academic-empty" aria-labelledby="academic-data-heading">
        <p className="eyebrow">LIVE ACADEMIC DATA</p>
        <h2 id="academic-data-heading">School-specific academic records stay in the secure workspace.</h2>
        <p>Public academic names, grade lists, subjects, and results are not published by the current public API. Authorized school users can manage these records in their workspace.</p>
        <div className="academics-actions">
          <Link className="button" href="/contact">Talk to the EDUCORE team</Link>
          <Link className="text-link" href="/about">Learn about EDUCORE →</Link>
        </div>
      </section>
    </SiteShell>
  );
}
