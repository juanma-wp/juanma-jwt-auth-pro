---
{
  "title": "Use JWT Auth Pro with an AI agent",
  "date": "2026-12-11",
  "description": "Create a local WordPress Studio demo from a Blueprint, then exercise the JWT API with curl, jq and an AI coding agent.",
  "category": "AI agents",
  "lead": "Give your coding agent a real local WordPress site to work with. WordPress Studio can create the demo from its CLI, and curl can test the complete token and refresh-cookie flow from the terminal."
}
---

## What you need

- [WordPress Studio](https://wordpress.studio/) with its CLI enabled. The CLI can create local sites without a WordPress.com account.
- An AI coding agent with terminal access on the same computer as Studio. Studio’s custom domains resolve to loopback on that computer, so a remote agent cannot reach the `.local` site directly.
- To let the agent also inspect or manage the local WordPress site, connect it through Studio’s **Settings → Agents** or its [MCP server](https://wordpress.studio/agents/). The MCP connection is optional for the `curl` requests below.
- `curl` and [`jq`](https://jqlang.org/) installed.

This walkthrough creates a local test site and calls only that site. It does not publish or share the site.

## Create the demo site

Run this in a terminal where the `studio` command is available. Studio creates and starts the site from the demo [Blueprint](https://raw.githubusercontent.com/juanma-wp/juanma-jwt-auth-pro/main/assets/blueprints/blueprint.json):

````bash
studio create \
  --blueprint 'https://raw.githubusercontent.com/juanma-wp/juanma-jwt-auth-pro/main/assets/blueprints/blueprint.json' \
  --name 'JuanMa JWT Auth Pro Demo' \
  --path './juanma-jwt-auth-pro-demo' \
  --domain 'juanma-jwt-auth-pro-demo.local' \
  --https \
  --skip-browser
````

Studio may ask for permission to update your computer’s hosts file and trust its local certificate. Complete those prompts; do not work around certificate errors by disabling TLS verification. See [Studio’s HTTPS and custom domains guide](https://wordpress.studio/docs/ssl-in-studio/). The CLI’s [Blueprint options](https://wordpress.studio/docs/cli/#create-a-site-from-a-blueprint) explain the other supported ways to create a site from a Blueprint.

The site URL for the commands below is `https://juanma-jwt-auth-pro-demo.local`. If you chose another domain, use that instead. The Blueprint installs the current WordPress.org release and creates the `playground-demo` test account with password `playground-demo`; use these credentials only on this disposable local demo.

## Ask your agent to run the API flow

Paste this prompt into a coding agent running on the same computer as Studio:

````text
Create or use only this local WordPress Studio demo. If it does not exist yet,
run this command from a terminal where `studio` is available:

studio create --blueprint 'https://raw.githubusercontent.com/juanma-wp/juanma-jwt-auth-pro/main/assets/blueprints/blueprint.json' --name 'JuanMa JWT Auth Pro Demo' --path './juanma-jwt-auth-pro-demo' --domain 'juanma-jwt-auth-pro-demo.local' --https --skip-browser

The site URL is https://juanma-jwt-auth-pro-demo.local. If Studio asks for
permission to update the hosts file or trust its certificate, stop and ask me
to complete that operating-system prompt, then continue. Do not bypass it.

Use the demo account documented at https://jwt-auth-pro.juanma.codes/docs/try/.
Run the login, verify, refresh, verify-again and logout requests from
https://jwt-auth-pro.juanma.codes/docs/quick-start/#calls with curl and jq.
Keep the refresh cookie in a temporary cookie jar, and remove the jar when
finished. Fetch the API schema from
https://juanma-jwt-auth-pro-demo.local/wp-json/jwt/v1/openapi if you need
the exact route definitions.

Do not call any other site, publish or share a preview, or change other sites.
Do not include the access token or refresh-cookie value in your final report.
If the local HTTPS certificate is not trusted, stop and tell me to trust the
WordPress Studio certificate; do not disable certificate verification.
Report whether each request succeeded and the verified username.
````

The prompt asks the agent to use the existing [Quick Start curl example](/docs/quick-start/#calls), rather than duplicating its request details here. The API also serves its OpenAPI YAML at `/wp-json/jwt/v1/openapi`; the [Endpoints reference](/docs/endpoints/#openapi) describes it.

## Run the requests yourself

This Bash example runs the same lifecycle. It keeps the refresh cookie in a temporary jar, verifies both access tokens, and prints only the username and status fields—not the token values:

````bash
set -eu

SITE='https://juanma-jwt-auth-pro-demo.local'
API="$SITE/wp-json/jwt/v1"
COOKIE_JAR="$(mktemp)"
trap 'rm -f "$COOKIE_JAR"' EXIT

# Log in: the refresh cookie goes into the jar; the access token is in JSON.
LOGIN="$(curl -fsS -c "$COOKIE_JAR" -X POST "$API/token" \
  -H 'Content-Type: application/json' \
  -d '{"username":"playground-demo","password":"playground-demo"}')"
ACCESS_TOKEN="$(printf '%s' "$LOGIN" | jq -er '.data.access_token')"
printf '%s' "$LOGIN" | jq '{success, username: .data.user.username}'

# Verify the access token.
curl -fsS "$API/verify" -H "Authorization: Bearer $ACCESS_TOKEN" \
  | jq '{success, valid: .data.valid, username: .data.user.username}'

# Refresh: curl sends the jar and saves the rotated cookie back into it.
REFRESH="$(curl -fsS -b "$COOKIE_JAR" -c "$COOKIE_JAR" -X POST "$API/refresh")"
ACCESS_TOKEN="$(printf '%s' "$REFRESH" | jq -er '.data.access_token')"
printf '%s' "$REFRESH" | jq '{success, message}'

# Verify the new access token, then log out and clear the refresh cookie.
curl -fsS "$API/verify" -H "Authorization: Bearer $ACCESS_TOKEN" \
  | jq '{success, valid: .data.valid, username: .data.user.username}'
curl -fsS -b "$COOKIE_JAR" -c "$COOKIE_JAR" -X POST "$API/logout" \
  | jq '{success, message}'
````

If `curl` reports a certificate error, trust Studio’s local certificate as described above; do not add `-k` or `--insecure`. For the browser-cookie view, use the separate [Studio demo guide](/docs/try/): a cookie jar used by curl is not the browser’s **Application → Cookies** storage.

## What to check

- **Login:** `200`, `success: true`, and username `playground-demo`.
- **Verify:** `200` and `valid: true` before and after refresh.
- **Refresh:** `200` with a new access token; the cookie jar is updated with the rotated refresh cookie.
- **Logout:** `200` with `Logout successful`; the refresh cookie is cleared from the jar.

The access token is a bearer credential and the cookie jar contains a refresh credential. Keep both out of source control and logs. Delete the jar when the walkthrough ends. The session table stores a hash of the refresh token, not the cookie value; see [Sessions](/docs/sessions/) for details.
