import SiteShell from '../components/SiteShell';
import PortalLogin from '../components/PortalLogin';
export default function TeacherPortal() { return <SiteShell><section className="page-hero"><p className="eyebrow">TEACHER PORTAL</p><h1>More time for teaching.</h1><p>Use your school-issued EDUCORE account to access classes, timetable, attendance, assignments, courses, and notifications.</p></section><PortalLogin role="Teacher" title="Continue to your teaching workspace." description="Your school account determines the tenant and permissions available after authentication." /></SiteShell>; }
