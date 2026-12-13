# EDUCORE design system

Phase 05 establishes semantic CSS tokens in `frontend/src/styles/tokens.css`, a canonical navigation registry, and a dashboard widget registry. Feature code should consume semantic tokens and registry metadata rather than role-name checks or hardcoded colors. Widgets expose availability states so unavailable domains are not rendered as false zeroes.
