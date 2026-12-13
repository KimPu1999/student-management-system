# Risk register

| Risk | Impact | Treatment |
|---|---|---|
| Runtime not executable | Cannot verify workflows | Provision isolated environment |
| Unverified tenant/guardian authorization | Potential privacy breach | Mandatory security regression before release |
| Unverified finance/accounting reconciliation | Financial integrity risk | Synthetic fixture reconciliation and approval |
| Unverified recovery | Data-loss risk | Encrypted backup and isolated restore evidence |
| Unverified signed mobile artifacts | Distribution risk | Native toolchain and signing verification |
