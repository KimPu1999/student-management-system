# Scheduling engine

The planned solver contract is a bounded deterministic constraint search with hard constraints separated from weighted soft preferences. Inputs are snapshotted with solver version, constraint version, seed, time limit, and tenant/branch scope. Results can be feasible, optimal, infeasible, partial, timed out, cancelled, or failed. A timeout is not proof of infeasibility. Candidate output is independently validated before a draft is created.

If a dedicated optimization worker is introduced, it remains internal and Laravel remains authoritative for authorization, persistence, validation, and publication.
