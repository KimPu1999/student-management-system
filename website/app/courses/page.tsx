import SiteShell from '../components/SiteShell';
import CourseCollection from './CourseCollection';

export const metadata = {
  title: 'Courses · EDUCORE',
  description: 'Browse courses that a school has chosen to publish publicly.',
};

export default function Courses() {
  return <SiteShell><section className="page-hero courses-hero"><p className="eyebrow">EDUCORE LEARNING</p><h1>Courses made visible.</h1><p>Browse courses that a school has chosen to publish publicly.</p></section><CourseCollection /></SiteShell>;
}
