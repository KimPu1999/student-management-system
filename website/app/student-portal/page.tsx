import Link from 'next/link';
import SiteShell from '../components/SiteShell';
export default function StudentPortal() { return <SiteShell><section className="page-hero"><p className="eyebrow">STUDENT PORTAL</p><h1>Your learning, in view.</h1><p>Ask your school for the student portal address and sign-in instructions.</p><Link className="button" href="/contact">Contact your school →</Link></section></SiteShell>; }
