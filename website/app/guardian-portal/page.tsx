import Link from 'next/link';
import SiteShell from '../components/SiteShell';
export default function GuardianPortal() { return <SiteShell><section className="page-hero"><p className="eyebrow">GUARDIAN PORTAL</p><h1>Stay close to progress.</h1><p>Ask your school for the guardian portal address and sign-in instructions.</p><Link className="button" href="/contact">Contact your school →</Link></section></SiteShell>; }
