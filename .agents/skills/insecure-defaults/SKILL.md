---
name: insecure-defaults
description: "Audit files, directories, or the repository for fail-open insecure default configurations: fallback secrets, default credentials, fail-open security switches, weak crypto, permissive access, and debug leakage. Use when auditing config, auth, middleware, pricing/authorization fallbacks, or production readiness."
license: CC-BY-SA-4.0
metadata:
  source: trailofbits/skills (plugins/insecure-defaults/references)
---

# Insecure Defaults Audit

Find fail-open insecure default configurations that let the application run with weakened security rather than failing closed.

## Operating Principle

Only report findings where an insecure default actually reaches a security decision or production runtime path (fail-open). Distinguish between:
- **Fail-open (report)**: missing env var or config falls back to a hardcoded secret, weak credential, bypassed auth/role check, permissive CORS/proxy, debug leakage, or fallback buy-price/access.
- **Fail-closed (safe)**: missing config throws an exception, aborts, or denies access.

## Reference Corpus

Read only the reference files relevant to the scope being audited:

- `references/fallback-secrets.md` — hardcoded secret fallbacks (`env('KEY', 'default')`, weak JWT/signing keys)
- `references/default-credentials.md` — seeded/demo/default accounts active in production
- `references/fail-open-security.md` — auth, 2FA, CSRF, role, webhook, or policy checks that silently allow on error/missing config
- `references/permissive-access.md` — wildcard CORS, `trustProxies('*')`, public storage for private files, overly broad permissions
- `references/debug-features.md` — `APP_DEBUG`, verbose stack traces, exposed debug/dev routes
- `references/weak-crypto.md` — weak hashing/PRNG/encryption algorithms or disabled TLS verification

## Audit Workflow

1. Identify config, env, auth, middleware, policy, seeder, and integration files in scope.
2. Load matching `references/*.md` files and search for fail-open patterns.
3. Trace each candidate to its actual runtime security decision to eliminate false positives.
4. Report confirmed findings with file/line evidence, impact, and smallest fail-closed fix.
