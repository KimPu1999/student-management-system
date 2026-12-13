# Local development

Requirements: PHP 8.2+, Composer, Node 22+, PostgreSQL 16+, Redis 7+, Docker Desktop (optional), and Flutter 3.24+ for mobile. On this machine PHP 8.5, Composer 2.9, Node 22, and PostgreSQL client 16 are installed; Composer package resolution is blocked by DNS, while Docker, Redis server, and Flutter are unavailable.

Commands: `make setup`, `make dev`, `make up`, `make down`, `make status`, `make lint`, `make test`. Never point tests at a production database. Docker uses named PostgreSQL storage and configurable host ports.
