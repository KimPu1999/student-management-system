# Library domain architecture

Phase 19 separates libraries and locations, bibliographic titles, editions, identifiers, accessioned physical copies, memberships, loans, reservations, fines, acquisitions, inventory, transfers, digital resources/files/versions, licenses, entitlements, reading activity, and financial links. ISBN identifies an edition or identifier; accession and barcode identify a physical copy. Loans, reservations, fines, invoices, payments, and accounting records remain distinct.

Circulation requires transactional locking and partial uniqueness for active loans and reservations. Digital files are private storage references governed by copyright and license entitlements; public availability is not treated as redistribution permission.
