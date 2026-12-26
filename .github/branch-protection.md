# Branch protection for `main`

This file documents the intended protection. It does not change live GitHub settings.

After CI is green on `main`, a maintainer can apply classic branch protection with:

```sh
gh api --method PUT \
  -H "Accept: application/vnd.github+json" \
  /repos/juanma-wp/juanma-jwt-auth-pro/branches/main/protection \
  --input - <<'EOF'
{
  "required_status_checks": {
    "strict": true,
    "checks": [
      {"context": "PHP CodeSniffer"},
      {"context": "PHPStan Static Analysis"},
      {"context": "Unit tests - PHP 8.2"},
      {"context": "Unit tests - PHP 8.3"},
      {"context": "Unit tests - PHP 8.4"},
      {"context": "Unit tests - PHP 8.5"},
      {"context": "Integration (minimum: WordPress 6.2.8)"},
      {"context": "Integration (latest: WordPress 7.1.5)"},
      {"context": "Behat (minimum: WordPress 6.2.8)"},
      {"context": "Behat (latest: WordPress 7.1.5)"},
      {"context": "Plugin Check"},
      {"context": "Semgrep"},
      {"context": "Gitleaks"},
      {"context": "Badge versions match readme.txt"}
    ]
  },
  "enforce_admins": true,
  "required_pull_request_reviews": {
    "required_approving_review_count": 1,
    "dismiss_stale_reviews": false,
    "require_code_owner_reviews": false
  },
  "restrictions": null,
  "allow_force_pushes": false,
  "allow_deletions": false,
  "required_linear_history": false
}
EOF
```

That command requires pull requests, one approving review, up-to-date status checks, no force pushes, no deletion of `main`, and enforcement for administrators.

Trunk jobs are experimental (`continue-on-error`) and are not in the required list. Documentation, package, and coexistence jobs can be added later if they should block merges.
