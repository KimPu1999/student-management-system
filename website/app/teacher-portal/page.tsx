import Link from 'next/link';
import SiteShell from '../components/SiteShell';
export default function TeacherPortal() { return <SiteShell><section className="page-hero"><p className="eyebrow">TEACHER PORTAL</p><h1>More time for teaching.</h1><p>Ask your school for the teacher portal address and sign-in instructions.</p><Link className="button" href="/contact">Contact your school →</Link></section></SiteShell>; }
