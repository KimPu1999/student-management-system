# Mobile deep links

Deep links are accepted only from approved hosts and known route families. A link is parsed, authenticated, tenant/workspace/resource-authorized, and then recorded as handled in `mobile_deep_link_events`. Unknown, expired, cross-tenant, or unauthorized targets are rejected without revealing resource existence.
