# Domain verification

Custom domains use unique DNS TXT challenges stored only as hashes. Hostnames are normalized and validated against reserved/internal names; arbitrary URL fetching is prohibited to reduce SSRF risk. A domain is not active until ownership and routing are independently verified. TLS provisioning is a provider abstraction and remains blocked/deferred without production infrastructure.
