# Fixed bugs

No confirmed runtime bug was safely reproducible because the application services could not run. Phase 29 Nginx routing was corrected to use PHP-FPM rather than proxying HTTP to port 9000, and the website image no longer assumes a nonexistent `public/` directory. These changes received static syntax review only.
