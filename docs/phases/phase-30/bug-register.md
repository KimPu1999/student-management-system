# Bug register

| ID | Severity | Area | Reproduction/evidence | Status |
|---|---|---|---|---|
| F30-001 | Critical | Runtime | Laravel dependencies were initially unavailable | Resolved for local verification; production dependency installation remains a deployment gate |
| F30-002 | Critical | Verification | API server was initially unavailable in the restricted sandbox | Resolved for local verification; live HTTP checks passed on port 8010 |
| F30-003 | High | Frontend | Frontend dependencies were initially absent | Resolved; typecheck and Vite build pass |
| F30-004 | High | Deployment | Docker unavailable; compose/images unverified | Open blocker |
| F30-005 | High | Mobile | Flutter/native toolchains unavailable | Open blocker |
| F30-006 | Critical | Recovery | No isolated backup/restore evidence | Open blocker |
