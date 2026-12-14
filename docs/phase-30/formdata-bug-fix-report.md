# EDUCORE FormData and form-interaction bug fix

Date: 2026-12-14 (Asia/Yangon)

## Root cause

The runtime exception came from submit handlers constructing `FormData` directly from `event.currentTarget` (for example the admin login and portal handlers) without first retaining and validating the `HTMLFormElement`. The same pattern appeared across authentication, recovery, account/security, module, workflow, admissions, registration, contact, and portal forms. The handlers also reused `event.currentTarget` after awaited requests for resets, which made event-target lifetime assumptions unsafe.

The repaired pattern is:

```tsx
event.preventDefault();
const form = event.currentTarget;
if (!(form instanceof HTMLFormElement)) return;
// only now read FormData(form); use `form` after awaits
```

## Repaired sources

- `frontend/src/main.tsx` — admin login and generic module form submission.
- `frontend/src/features/modules/EnterpriseModulePage.tsx` — create/edit modal form.
- `frontend/src/features/workflows/WorkflowActionPanel.tsx` — transactional workflow forms, duplicate-submit busy guard, checkbox normalization, repeated-field serialization.
- `frontend/src/features/auth/AccountPages.tsx` — profile, password, MFA confirm, and MFA disable forms.
- `frontend/src/features/auth/RecoveryPages.tsx` — forgot/reset password, registration, and MFA forms.
- `website/app/login/page.tsx` — admin login.
- `website/app/forgot-password/page.tsx`, `website/app/reset-password/page.tsx`, `website/app/mfa/page.tsx` — recovery and MFA forms.
- `website/app/register/page.tsx`, `website/app/apply/page.tsx`, `website/app/contact/ContactForm.tsx` — registration, admissions, and contact forms.
- `website/app/components/PortalLogin.tsx` — portal login, MFA, and service-request forms.
- `frontend/src/lib/formData.ts` and `frontend/src/lib/formData.test.ts` — validated form boundary and repeated/file-value serialization regression coverage.

No `new FormData(event...)`, `new FormData(event.currentTarget)`, or `event.currentTarget.reset()` patterns remain in the frontend or website source.

## Verification

- Frontend regression tests: **3 passed**.
- Frontend TypeScript check: **passed**.
- Vite production build: **passed**.
- Next.js production build: **passed**, 29 routes.
- Live local website `/login`: **HTTP 200**.
- Live Laravel `/api/v1/health`: **HTTP 200**.
- Invalid login validation: **HTTP 422** with `INVALID_CREDENTIALS`.
- Valid login: **HTTP 200** with a bearer token.
- Browser click/Enter-key and console/network inspection: **not executed** because the in-app browser runtime was unavailable in this session.

Ordinary forms continue to send JSON to Laravel. The repository currently has no browser file-upload form; the shared serializer preserves `File` values and repeated names for future multipart forms. Multipart requests must continue to let the browser set the boundary.
