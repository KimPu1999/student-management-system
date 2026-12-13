# Branch and campus architecture

Branch codes are unique within a tenant. A tenant may designate one main branch. Campus, building, floor, and room identifiers are UUIDs with tenant-scoped unique codes. Facility records use explicit archive/status workflows and restrict destructive deletion when dependent records exist. Academic scheduling and room allocation remain deferred to later modules.
