import Link from 'next/link';

export default function SiteShell({ children }: { children: React.ReactNode }) {
  return <><header className="site-header"><Link className="site-logo" href="/">⌂ EDUCORE</Link><nav><Link href="/about">About</Link><Link href="/schools">Schools</Link><Link href="/academics">Academics</Link><Link href="/courses">Courses</Link><Link href="/admissions">Admissions</Link><Link href="/apply">Apply</Link><Link href="/contact">Contact</Link><Link className="nav-button" href="/signin">Sign in</Link></nav></header><main>{children}</main><footer className="site-footer"><span>© EDUCORE · Smart Education Management</span><span><Link href="/news">News</Link> · <Link href="/events">Events</Link> · <Link href="/faq">FAQ</Link> · <Link href="/privacy">Privacy</Link> · <Link href="/terms">Terms</Link></span></footer></>;
}
