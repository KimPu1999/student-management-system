# API conventions

API version: `/api/v1`. Success responses use `{success,message,data}`. Errors use `{success:false,message,code,errors?}`. `X-Request-Id` is returned on every response. Health and public config expose no secrets. The dependency-light probe currently implements health, readiness, and public config; authenticated endpoints are intentionally not claimed as complete until Sanctum is installed.
