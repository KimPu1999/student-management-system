import SiteShell from '../components/SiteShell';

export default function Privacy() {
  return <SiteShell>
    <section className="page-hero policy-hero"><p className="eyebrow">PRIVACY</p><h1>Privacy at EDUCORE.</h1><p>We use the information entrusted to EDUCORE to operate education services, protect accounts, and help schools support learners and families.</p><p className="policy-meta">Effective date: 14 December 2026 · Version 1.0</p></section>
    <section className="policy-grid">
      <article className="policy-section"><h2>Information we handle</h2><p>Depending on the services enabled by a school, EDUCORE may handle account details, contact information, enrollment and attendance records, academic results, invoices, messages, support requests, security events, and application data submitted through the public website.</p></article>
      <article className="policy-section"><h2>Why we use it</h2><p>We use information to authenticate users, provide authorized school and portal features, process admissions, communicate important updates, maintain audit trails, prevent abuse, troubleshoot services, and meet legal or safeguarding obligations.</p></article>
      <article className="policy-section"><h2>Access and sharing</h2><p>Access is limited by school workspace, branch, role, and the permissions required for a user’s work. We do not make private student or family records public. Service providers may process data only to host, secure, deliver, or support EDUCORE under contractual controls.</p></article>
      <article className="policy-section"><h2>Retention and security</h2><p>Schools determine retention periods for their records. EDUCORE uses tenant isolation, authenticated access, role checks, encrypted transport, audit events, and least-privilege operational access. No online service can guarantee absolute security; suspected incidents are investigated and addressed through the school’s response process.</p></article>
      <article className="policy-section"><h2>Your choices</h2><p>Account holders can request access, correction, or removal of information where applicable through their school or the contact channel below. Parents and guardians should contact the school for child-record requests because the school controls the educational record and safeguarding decision.</p></article>
      <article className="policy-section"><h2>Contact</h2><p>For a privacy question, correction request, or security concern, use the <a href="/contact">EDUCORE contact form</a> and include the relevant school workspace. Do not include passwords, recovery codes, or sensitive medical details in an initial message.</p></article>
    </section>
  </SiteShell>;
}
