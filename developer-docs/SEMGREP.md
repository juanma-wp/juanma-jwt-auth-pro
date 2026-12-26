# Semgrep security review

The Semgrep workflow runs on pull requests to main/develop, pushes to main, and manual dispatch. It uses Community Edition without an account or API key. Rules are versioned in `.semgrep/security.yml`; metrics and version checks are disabled. The job scans our PHP in `plugin/` and `mu-plugins/`, excluding bundled dependencies.

Findings fail the job (`--error`). Invalid rules, failed rule tests, and scanner errors also fail the job. This is a full scan, not only new findings in the diff.

The rules flag eval, request data flowing to PHP/WordPress unserialization, disabled TLS verification in WordPress HTTP calls, a missing REST `permission_callback`, and `__return_true` as a permission callback. Public routes must use an explicit documented callback such as `permission_public_auth`. These focused checks supplement PHPStan, PHPCS and functional tests; they are not a complete security audit or an interprocedural analysis. Add positive and negative examples to `.semgrep/security.php` when changing rules.

Run from the repository root with Docker:

```sh
docker run --rm -v "$PWD:/src" -w /src semgrep/semgrep:1.189.0 semgrep --test --config .semgrep/security.yml .semgrep/security.php --metrics=off --disable-version-check
docker run --rm -v "$PWD:/src" -w /src semgrep/semgrep:1.189.0 semgrep scan --config .semgrep/security.yml --metrics=off --disable-version-check --strict --error --exclude '**/vendor/**' --exclude '**/vendor-dev/**' --exclude '**/vendor-prefixed/**' plugin/ mu-plugins/
```

Keep the image version in this guide and the workflow aligned. PR code is scanned, never executed by this workflow; it uses `pull_request`, read-only permissions and no secrets.
