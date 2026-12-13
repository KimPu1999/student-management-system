# Communication domain architecture

Phase 23 separates conversations and memberships, messages and versions, attachments, reactions, read cursors and receipts, announcements and recipients, notification events/recipients/deliveries/provider attempts, campaigns, meetings, moderation cases/evidence, retention/legal holds, and access/disclosure audit records. Provider acceptance is not delivery, delivery is not reading, and acknowledgement is not proof of physical safety.

Tenant context, conversation membership, guardian authorization, age-appropriate safeguards, and human moderation decisions are enforced before disclosure or WebSocket subscription. Communication events integrate through idempotent inbox/outbox records.
