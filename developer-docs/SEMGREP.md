# Semgrep security review

The Semgrep workflow runs on pull requests to main/develop, pushes to main, and manual dispatch. It uses Community Edition without an account or API key. Rules are versioned in `.semgrep/security.yml`; metrics and version checks are disabled. The job scans our PHP in `plugin/` and `mu-plugins/`, excluding bundled dependencies.

Findings appear in the Actions log and the `semgrep-results` JSON artifact. Findings are informational (no `--error` flag); invalid rules, failed rule tests and scanner errors still fail the job. No branch protection settings are changed. This is a full scan, not only new findings in the diff.

The initial rules flag eval, request data flowing to PHP/WordPress unserialization, and disabled TLS verification in WordPress HTTP calls. These focused checks supplement PHPStan, PHPCS and functional tests; they are not a complete security audit or an interprocedural analysis. Add positive and negative examples to `.semgrep/security.php` when changing rules.

Run from the repository root with Docker:

```sh
docker run --rm -v "$PWD:/src" -w /src semgrep/semgrep:1.189.0 semgrep --test --config .semgrep/security.yml .semgrep/security.php --metrics=off --disable-version-check
docker run --rm -v "$PWD:/src" -w /src semgrep/semgrep:1.189.0 semgrep scan --config .semgrep/security.yml --metrics=off --disable-version-check --strict --exclude '**/vendor/**' --exclude '**/vendor-dev/**' plugin/ mu-plugins/
```

Keep the image version in this guide and the workflow aligned. Review findings before considering any blocking policy. PR code is scanned, never executed by this workflow; it uses `pull_request`, read-only permissions and no secrets.
