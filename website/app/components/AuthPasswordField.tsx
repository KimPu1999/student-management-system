'use client';

import { useState } from 'react';

type AuthPasswordFieldProps = {
  name: string;
  label: string;
  autoComplete: string;
  error?: string;
  required?: boolean;
};

export default function AuthPasswordField({ name, label, autoComplete, error, required = true }: AuthPasswordFieldProps) {
  const [visible, setVisible] = useState(false);
  const errorId = `${name}-error`;

  return <label className="auth-field">{label}<span className="auth-password-control"><input name={name} type={visible ? 'text' : 'password'} autoComplete={autoComplete} minLength={8} maxLength={12} required={required} aria-invalid={Boolean(error)} aria-describedby={error ? errorId : undefined} /><button type="button" className="password-toggle" onClick={() => setVisible((current) => !current)} aria-label={visible ? `Hide ${label.toLowerCase()}` : `Show ${label.toLowerCase()}`} aria-pressed={visible}>{visible ? 'Hide' : 'Show'}</button></span>{error && <small id={errorId} className="auth-field-error">{error}</small>}</label>;
}
