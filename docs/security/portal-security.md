# Portal security

Portal bootstrap and navigation are permission-aware but not authorization boundaries. The server revalidates workspace, tenant, branch, student, guardian-child, employee, clinical, financial, and academic scope on every resource request. Client-supplied identifiers are not ownership proof. Tenant or child switching clears restricted context. Portal access and export activity are auditable; sensitive records are not copied into editable preferences.
