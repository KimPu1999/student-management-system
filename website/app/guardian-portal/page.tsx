import SiteShell from '../components/SiteShell';
import PortalLogin from '../components/PortalLogin';
export default function GuardianPortal() { return <SiteShell><section className="page-hero"><p className="eyebrow">GUARDIAN PORTAL</p><h1>Stay close to progress.</h1><p>Use your school-issued EDUCORE account to access attendance, results, balances, and notifications for authorized students.</p></section><PortalLogin role="Guardian" title="Continue to your family workspace." description="Your school account determines the tenant and the students you are authorized to view." /></SiteShell>; }
