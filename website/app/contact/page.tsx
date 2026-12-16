import SiteShell from '../components/SiteShell';
import ContactForm from './ContactForm';

export const metadata = {
  title: 'Contact · EDUCORE',
  description: 'Send a message to the EDUCORE team through the secure contact form.',
};

export default function Contact() { return <SiteShell><section className="page-hero contact-hero"><p className="eyebrow">CONTACT</p><h1>Let’s make education work more clearly.</h1><p>Send a message and the EDUCORE team will follow up through the secure contact channel.</p></section><section className="contact-layout"><div className="contact-channel-note"><p className="eyebrow">CONTACT CHANNEL</p><h2>Send a message securely.</h2><p>No verified public address, phone number, office hours, or social account is configured in the current project. Use this form instead of relying on unverified contact details.</p><p>Include the relevant school workspace in your message when your question is school-specific.</p></div><ContactForm /></section></SiteShell>; }
