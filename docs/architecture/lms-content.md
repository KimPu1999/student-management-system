# LMS content and media architecture

Lessons use versioned, locale-aware structured blocks. Server-side validation and sanitization allowlisted block types, links, media references, code examples, and accessibility metadata; arbitrary JavaScript and teacher-supplied code execution are excluded. Media assets move through upload, processing, ready, failed, quarantine, and archive states. HLS, transcoding, captions, PDF viewing, and offline delivery are runtime capabilities requiring the corresponding services.
