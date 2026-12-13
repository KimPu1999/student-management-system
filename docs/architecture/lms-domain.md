# LMS domain architecture

Phase 14 separates course identity, immutable course and lesson versions, curriculum nodes, resources/media, enrollment, progress, formative assessment, completion, credit requests, and certificate requests. An LMS course is not an academic subject or school enrollment. Backend progress is authoritative, published versions remain addressable, and completion does not silently grant credits or certificates.

Private media is represented by storage keys and processing state, not public URLs. Release rules, tenant scope, learner/guardian access, and version dimensions must be enforced before content or progress is returned.
