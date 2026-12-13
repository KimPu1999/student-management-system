# Deployment foundation

Use separate secrets/configuration for API, web, database, Redis, and mail. Put Nginx/TLS in front of the API and do not expose PostgreSQL/Redis publicly. Run queue workers and scheduler separately. CI builds are provided; production deployment is deliberately deferred.
