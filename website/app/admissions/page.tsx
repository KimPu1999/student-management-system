import Link from 'next/link';
import SiteShell from '../components/SiteShell';
import AdmissionIntakes from './AdmissionIntakes';

export const metadata = {
  title: 'Admissions · EDUCORE',
  description: 'Review published EDUCORE admission intakes and start an online application.',
};

export default function Admissions() {
  return (
    <SiteShell>
      <section className="page-hero admissions-hero">
        <p className="eyebrow">ADMISSIONS</p>
        <h1>A clearer first step for every family.</h1>
        <p>Review the school’s currently published intake information, then send your details securely through the online application.</p>
        <div className="admissions-actions" aria-label="Admission actions">
          <Link className="button" href="/apply">Start an online application</Link>
          <Link className="text-link" href="/contact">Contact the school →</Link>
        </div>
      </section>

      <AdmissionIntakes />

      <section className="admissions-process" aria-labelledby="admissions-process-heading">
        <div className="admissions-section-heading">
          <p className="eyebrow">HOW IT WORKS</p>
          <h2 id="admissions-process-heading">Submit the details the current application flow accepts.</h2>
        </div>
        <div className="admissions-step-list">
          <article><span>01</span><div><h3>Choose an intake</h3><p>Select a published intake that is available for online applications.</p></div></article>
          <article><span>02</span><div><h3>Identify the school branch</h3><p>Use the branch identifier provided by the school. The server verifies that it belongs to the selected school workspace and intake.</p></div></article>
          <article><span>03</span><div><h3>Send applicant details</h3><p>Provide the applicant name, email, phone number, and requested level when applicable.</p></div></article>
          <article><span>04</span><div><h3>Keep the reference</h3><p>The application service returns a reference after a successful submission.</p></div></article>
        </div>
      </section>

      <section className="admissions-note" aria-labelledby="admissions-note-heading">
        <div>
          <p className="eyebrow">BEFORE YOU APPLY</p>
          <h2 id="admissions-note-heading">Confirm school-specific details before submitting.</h2>
        </div>
        <p>The current public admissions response does not publish fees, required documents, eligibility policies, or school contact details. Please confirm those items with the school before applying; no unverified requirements are shown here.</p>
      </section>
    </SiteShell>
  );
}
