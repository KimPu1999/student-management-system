import SiteShell from '../components/SiteShell';

export default function Terms() {
  return <SiteShell>
    <section className="page-hero policy-hero"><p className="eyebrow">TERMS</p><h1>Terms and conditions.</h1><p>These terms describe the responsible use of EDUCORE public pages, online applications, and authorized school workspaces.</p><p className="policy-meta">Effective date: 14 December 2026 · Version 1.0</p></section>
    <section className="policy-grid">
      <article className="policy-section"><h2>Using EDUCORE</h2><p>You may use EDUCORE only for lawful education, administration, communication, or application purposes. You must provide accurate information, keep credentials and recovery codes private, and promptly report suspected account misuse.</p></article>
      <article className="policy-section"><h2>Authorized accounts</h2><p>School workspaces are permissioned environments. You may access only the records and actions assigned to your role and workspace. Sharing accounts, bypassing access controls, scraping private data, or attempting to disrupt the service is prohibited.</p></article>
      <article className="policy-section"><h2>Applications and communications</h2><p>Information submitted through an admission or contact form must be truthful and appropriate. Submission does not guarantee admission, enrollment, a response, or any contract with a school. The school reviews applications and makes decisions under its own policies.</p></article>
      <article className="policy-section"><h2>Content and ownership</h2><p>EDUCORE and its software, branding, interface, and documentation are protected by applicable intellectual-property laws. Schools and users retain rights in content they submit, while granting the permissions needed to store, display, process, and deliver it through the requested service.</p></article>
      <article className="policy-section"><h2>Availability and changes</h2><p>We may maintain, update, restrict, or discontinue features to protect users, comply with law, or improve the service. Public information may change without notice. School-specific policies, fees, admissions rules, and academic decisions come from the relevant school and take precedence where applicable.</p></article>
      <article className="policy-section"><h2>Contact</h2><p>Questions about these terms, a school workspace, or an application should be sent through the <a href="/contact">EDUCORE contact form</a>. If a school has provided separate terms, those terms govern the school’s own services.</p></article>
    </section>
  </SiteShell>;
}
