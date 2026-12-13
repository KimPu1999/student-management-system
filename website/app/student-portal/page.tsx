import SiteShell from '../components/SiteShell';
import PortalLogin from '../components/PortalLogin';
export default function StudentPortal() { return <SiteShell><section className="page-hero"><p className="eyebrow">STUDENT PORTAL</p><h1>Your learning, in view.</h1><p>Use your school-issued EDUCORE account to access attendance, timetable, results, courses, assignments, and notifications.</p></section><PortalLogin role="Student" title="Continue to your learning workspace." description="Your school account determines the tenant and permissions available after authentication." /></SiteShell>; }
