---
{
  "title": "Build a course platform with JWT Auth Pro",
  "date": "2026-12-09",
  "description": "Fieldnote, a headless members area on JWT Auth Pro 1.3.0: try the demo on GitHub Pages against your own WordPress, launch the back end from a WordPress Studio Blueprint, and see how Teacher and Student roles, lesson access and sign-up work.",
  "category": "Build a product",
  "lead": "Fieldnote is a small course platform with a React front end and WordPress as the back end. Students sign in with JWT Auth Pro 1.3.0, read lessons only for the courses they joined, and teachers publish through the same REST API.",
  "applies": "Applies to JuanMa JWT Auth Pro 1.3.0"
}
---

<ul class="post-meta" aria-label="Article details"><li><a href="https://github.com/juanma-wp/juanma-jwt-auth-pro/releases/tag/1.3.0">JuanMa JWT Auth Pro 1.3.0</a></li><li>Quick start requires WordPress Studio</li><li><a href="https://github.com/juanma-wp/juanma-jwt-auth-pro-examples/tree/main/courses-members-area">Fieldnote source</a></li></ul>

<section>

<h2 id="quick-start">Quick start</h2>

**Required: [WordPress Studio](https://wordpress.studio/) installed on your computer.** Use the [published Fieldnote app](https://juanma-wp.github.io/juanma-jwt-auth-pro-examples/courses-members-area/) with a WordPress site running in Studio on the same computer. You need internet access for downloads and permission to add a local domain and trust its certificate. No Node.js, npm, Git, Docker, hosting plan or WordPress.com account is needed for this path.

<h3 id="1-create-a-studio-site-with-https">1. Create a Studio site with HTTPS</h3>

In Studio choose **Add site → Blank site**, name it **Fieldnote**, and open **Advanced**. Set **Domain name** to `fieldnote.wp.local` and enable **HTTPS**. Under **WordPress credentials**, set a username and password you can use in Fieldnote. Create the site and keep it running.

Accept the system prompt to configure the local domain. Complete certificate trust using Studio's **Show certificate** or **Trust certificate** control. On macOS, follow the [certificate trust instructions](https://wordpress.studio/docs/ssl-in-studio/). This guide uses `fieldnote.wp.local` as a sample local domain; substitute the one you chose throughout.

**Check:** open `https://fieldnote.wp.local` directly in this browser without a certificate warning. Open **WP Admin** from Studio. Studio's automatic admin login does not supply a password for Fieldnote: if necessary, set one in **Users → Profile** and save it.

<h3 id="2-install-both-plugins-and-configure-jwt">2. Install both plugins and configure JWT</h3>

Download the installable [JWT Auth Pro 1.3.0 zip](https://downloads.wordpress.org/plugin/juanma-jwt-auth-pro.1.3.0.zip) and [Fieldnote plugin zip](https://juanma-wp.github.io/juanma-jwt-auth-pro-examples/courses-members-area/fieldnote-courses.zip). In this site's WP Admin, use **Plugins → Add New Plugin → Upload Plugin** for each zip and activate both. The GitHub source-code zip is not the installable plugin. Fieldnote activation creates the Student and Teacher roles and the course and lesson post types.

In **Settings → JuanMa JWT Auth Pro → JWT Settings**, choose **Generate New Secret**, then **Save Changes**. Keep the secret in WordPress. If `JMJAP_SECRET` is already configured in `wp-config.php`, it takes precedence over this saved value.

In **General Settings → CORS Allowed Origins**, add the following origin and save. Enable the CORS switch if your version shows one:

<div class="term"><pre><code class="language-text">https://juanma-wp.github.io&#10;</code></pre></div>

Use the origin only: no trailing slash and no demo path. CORS permission and cookie permission are separate browser requirements.

**Check:** both plugins are active, a signing secret is configured, and the saved CORS list contains the origin above.

<h3 id="3-import-courses-and-create-your-student">3. Import courses and create your student</h3>

Download [fieldnote-sample.xml](https://raw.githubusercontent.com/juanma-wp/juanma-jwt-auth-pro-examples/main/courses-members-area/wordpress/fieldnote-courses/sample/fieldnote-sample.xml) using your browser's **Save link as** if it displays XML. In WP Admin choose **Tools → Import → WordPress**; install and run the importer if prompted, upload the XML and assign its content to your existing administrator. Keep Fieldnote active during the import so WordPress recognizes the course and lesson post types. Run the import once on this fresh site; it supplies three sample courses and their lessons, not demo users or enrollments.

In **Users → Add New User**, create a user with the **Student** role and a password you know. For the first test, create the user here rather than relying on a registration email. Keep your administrator account for site configuration and publishing.

**Check:** the WordPress **Courses** and **Lessons** lists contain the imported content, and the new user has the Student role. The `maya` and `elena` accounts are created only by the optional Docker seed; they do not exist on this Studio site.

<h3 id="4-connect-and-test-the-student-journey">4. Connect and test the student journey</h3>

On this same computer, open the [published Fieldnote app](https://juanma-wp.github.io/juanma-jwt-auth-pro-examples/courses-members-area/). Enter `https://fieldnote.wp.local` on **Connect a site**. Use the WordPress site root, leaving off `/wp-admin` and `/wp-json/`. Allow local-network access if the browser asks for it.

Browse the catalog while signed out. Open a course and lesson: the title and excerpt are public; the lesson body is withheld. Sign in with the **Student** credentials from step 3. Open a course, choose **Enroll**, open a lesson and mark it complete. Open **Account** to check progress.

**Check:** the enrolled student can read the lesson body and save progress. A new student starts with no enrollments. This example lets any student enroll in any published course; it has no payment or invitation check.

To test publishing, sign out and sign in with your Studio administrator, or create a separate **Teacher** user in WP Admin. Open **Studio** in Fieldnote and publish a course and its first lesson. **Studio** in the app is its publishing screen; **WordPress Studio** is the desktop application running WordPress. A Student who submits the publishing form receives WordPress's expected **403**.

<h3 id="if-a-step-does-not-work">If a step does not work</h3>

*   **Site URL does not open directly:** start the site in Studio, check its custom domain and HTTPS, and finish certificate trust.
*   **Connect fails:** check both active plugins, the exact CORS origin and local-network permission. A URL that ends in `/wp-admin` or `/wp-json/` is not the site root.
*   **Sign-in fails:** use a WordPress user on this site with a known password. Set a password in WP Admin if Studio logged you in automatically. Check the signing secret if the error concerns configuration.
*   **The catalog is empty:** activate Fieldnote before importing the XML and check that Courses and Lessons exist in WP Admin. Connecting alone does not seed a site.
*   **A student sees no lesson body:** enroll in that course first. A 403 on publishing is expected for Student accounts.
*   **Sign-in works but a reload loses it:** your browser may block the cross-site refresh cookie. Use a browser profile that permits it for this test; private browsing may block it. Starting the frontend on localhost alone does not remove this requirement.

<h3 id="quick-cookie">The refresh cookie across two sites</h3>

GitHub Pages and the Studio domain are different sites. Refresh requires HTTPS WordPress and a `SameSite=None; Secure` HttpOnly refresh cookie. JWT Auth Pro chooses these attributes for HTTPS cross-site requests unless cookie constants override them. Browser third-party cookie blocking can still prevent restoration. See the [HTTP and HTTPS guide](https://jwt-auth-pro.juanma.codes/blog/frontend-wordpress-http-https/) and [cookie reference](https://jwt-auth-pro.juanma.codes/docs/cookies/) for deployment choices and overrides.

The app stores the site address as `fieldnote.wpUrl` in localStorage and a cross-site login flag in sessionStorage. Neither is a token. Access tokens stay in JavaScript memory and refresh tokens in the HttpOnly cookie.

<figure class="shot"><img src="/assets/blog/build-a-course-platform-with-jwt-auth-pro/connect-site.png" width="1280" height="800" alt="The published Fieldnote app on GitHub Pages: a Connect a site screen with a Site URL field and a Connect button. The text says only that address is saved in this browser and that sign-in tokens stay in memory, and that on GitHub Pages the WordPress site must be HTTPS and its CORS allow-list must include this page's origin." loading="lazy"><figcaption>The first screen of the published demo. You enter the address of your WordPress site.</figcaption></figure>

</section>

<section>

<h2 id="what">What you are building</h2>

Fieldnote is a members' studio for short practical courses. The catalog is public. A student signs in to see which courses they joined, opens a lesson, marks it complete and edits their profile. A teacher publishes courses and lessons. The front end is a React and Vite single-page app. WordPress stores the users, the courses, the lessons and the progress, and it answers only through the REST API. The code is in the [`courses-members-area`](https://github.com/juanma-wp/juanma-jwt-auth-pro-examples/tree/main/courses-members-area) folder of the examples repository.

<figure class="shot"><img src="/assets/blog/build-a-course-platform-with-jwt-auth-pro/catalog-signed-out.png" width="1280" height="800" alt="The Fieldnote catalog for a signed-out visitor: three course cards (Letterpress for small studios, Natural dye from garden to cloth, Pricing a workshop) with their lesson counts and a Sign in button." loading="lazy"><figcaption>The catalog as a visitor sees it. Titles and summaries are public.</figcaption></figure>

<figure class="shot"><img src="/assets/blog/build-a-course-platform-with-jwt-auth-pro/catalog-student.png" width="1280" height="800" alt="The Fieldnote catalog for a signed-in student, Maya Chen: Letterpress shows 1 of 3 lessons complete at 33 percent, Natural dye shows 0 of 3, Pricing a workshop shows no enrollment." loading="lazy"><figcaption>The same catalog for a student enrolled in two of the three courses, with her progress.</figcaption></figure>

The app has seven [routes](https://github.com/juanma-wp/juanma-jwt-auth-pro-examples/blob/main/courses-members-area/src/App.tsx#L45-L68): the catalog, sign-in, the connection _Settings_, a course, a lesson, _Account_ and _Studio_ (the teacher's form to add a course). It uses a [hash router](https://github.com/juanma-wp/juanma-jwt-auth-pro-examples/blob/main/courses-members-area/src/main.tsx#L13-L22), so an address looks like `/#/login` and works on a static host such as GitHub Pages. The first screen asks for the address of a WordPress site. The optional Docker demo seeds two accounts, `maya` (a student) and `elena` (a teacher); their demo passwords are in the [README](https://github.com/juanma-wp/juanma-jwt-auth-pro-examples/blob/main/courses-members-area/README.md#alternative-docker-and-wp-env).

The plugin does the sign-in and the sessions. Everything else is WordPress as it ships, plus one small plugin, [`fieldnote-courses.php`](https://github.com/juanma-wp/juanma-jwt-auth-pro-examples/blob/main/courses-members-area/wordpress/fieldnote-courses/fieldnote-courses.php) (527 lines), that registers the roles, the post types and two routes, and a development-only [mail log](https://github.com/juanma-wp/juanma-jwt-auth-pro-examples/blob/main/courses-members-area/wordpress/mu-plugins/fieldnote-dev-mail.php) of 77 lines.

</section>

<section>

<h2 id="architecture">The architecture</h2>

There are two tokens with two jobs. The values below are the 1.3.0 defaults.

<div class="tbl-wrap"><table class="tbl"><thead><tr><th>Token</th><th>Lifetime</th><th>Where the app keeps it</th><th>What sends it</th></tr></thead><tbody><tr><td>Access token (a JWT)</td><td><a href="https://github.com/juanma-wp/juanma-jwt-auth-pro/blob/1.3.0/plugin/juanma-jwt-auth-pro/includes/class-auth-jwt.php#L665-L670">1 hour</a> unless <code>JMJAP_ACCESS_TTL</code> is set</td><td>JavaScript memory only. Neither token is stored in <code>localStorage</code> or <code>sessionStorage</code>.</td><td><code>Authorization: [redacted] on REST requests, as in <a href="https://www.rfc-editor.org/rfc/rfc6750.html#section-2.1">RFC 6750, Section 2.1</a></code></td></tr><tr><td>Refresh token (opaque)</td><td><a href="https://github.com/juanma-wp/juanma-jwt-auth-pro/blob/1.3.0/plugin/juanma-jwt-auth-pro/includes/class-auth-jwt.php#L679-L684">30 days</a> unless <code>JMJAP_REFRESH_TTL</code> is set</td><td>The <a href="https://github.com/juanma-wp/juanma-jwt-auth-pro/blob/1.3.0/plugin/juanma-jwt-auth-pro/includes/class-auth-jwt.php#L41"><code>wp_jwt_refresh_token</code></a> cookie, <a href="https://github.com/juanma-wp/juanma-jwt-auth-pro/blob/1.3.0/plugin/juanma-jwt-auth-pro/includes/class-jwt-cookie-config.php#L105"><code>HttpOnly</code></a></td><td>The browser, on <code>POST /wp-json/jwt/v1/refresh</code></td></tr></tbody></table></div>

<h3 id="why-memory">Why the access token stays in memory and the refresh token in a cookie</h3>

The [OWASP Session Management Cheat Sheet](https://cheatsheetseries.owasp.org/cheatsheets/Session_Management_Cheat_Sheet.html#the-localstorage-api) says not to store JWTs or refresh tokens in `localStorage` or `sessionStorage`, and [RFC 10017, Section 8.5](https://www.rfc-editor.org/rfc/rfc10017.html#section-8.5), says `localStorage` "does not protect against unauthorized access from malicious JavaScript". So the app keeps the access token in a variable that disappears on reload, and the refresh token sits in an [`HttpOnly`](https://developer.mozilla.org/en-US/docs/Web/HTTP/Reference/Headers/Set-Cookie#httponly) cookie that page scripts cannot read. Short lifetimes limit how long a leaked access token is useful. [Modern JWT security best practices in WordPress](/blog/modern-jwt-security-best-practices/) explains each practice, the standard behind it and what `HttpOnly` does not protect against ([the cookie section](/blog/modern-jwt-security-best-practices/#httponly)).

<h3 id="flow">How a session runs</h3>

1.  **Sign in.** [`POST /wp-json/jwt/v1/token`](https://github.com/juanma-wp/juanma-jwt-auth-pro-examples/blob/main/courses-members-area/src/lib/auth-api.ts#L57-L63) with the username and password and `credentials: 'include'`. The access token comes back in `data.access_token`. The refresh cookie comes back as a `Set-Cookie` header.
2.  **Call the API.** A [`beforeRequest` hook](https://github.com/juanma-wp/juanma-jwt-auth-pro-examples/blob/main/courses-members-area/src/lib/http.ts#L41-L49) adds the Bearer header to each request.
3.  **Reload the page.** The memory is empty, so the app [asks for a new access token](https://github.com/juanma-wp/juanma-jwt-auth-pro-examples/blob/main/courses-members-area/src/lib/session.ts#L61-L82) with the cookie and then calls `GET /wp-json/jwt/v1/verify` to learn who the user is. No password is needed again if the browser kept and sends the refresh cookie.
4.  **Sign out.** [`POST /wp-json/jwt/v1/logout`](https://github.com/juanma-wp/juanma-jwt-auth-pro-examples/blob/main/courses-members-area/src/lib/auth-api.ts#L96-L102) revokes the refresh token and deletes the cookie.

The app uses the four authentication routes the plugin registers under `jwt/v1`: [`token`, `refresh`, `logout` and `verify`](https://github.com/juanma-wp/juanma-jwt-auth-pro/blob/1.3.0/plugin/juanma-jwt-auth-pro/includes/class-auth-jwt.php#L76-L125). The refresh call is a POST that sends only the cookie:\[redacted\]

<div class="term"><div class="term-bar"><span class="title">courses-members-area/src/lib/auth-api.ts L72-L77</span><button class="copy" type="button" data-copy="refresh-code">Copy</button></div><pre id="refresh-code">export async function refreshRequest(): Promise&lt;TokenBundle&gt; {&#10;  const response = await fetch(endpoint('/jwt/v1/refresh'), {&#10;    method: 'POST',&#10;    credentials: 'include',&#10;    headers: { Accept: 'application/json' },&#10;  })</pre></div>

<h3 id="retry">One 401, one retry, one refresh</h3>

An access token that expires between two requests makes the API answer 401. The HTTP client catches that response and [retries the request once](https://github.com/juanma-wp/juanma-jwt-auth-pro-examples/blob/main/courses-members-area/src/lib/http.ts#L50-L65) with a new token:\[redacted\]

<div class="term"><div class="term-bar"><span class="title">courses-members-area/src/lib/http.ts L50-L65</span><button class="copy" type="button" data-copy="retry-code">Copy</button></div><pre id="retry-code">afterResponse: [&#10;  async (request: Request, _options: unknown, response: Response) =&gt; {&#10;    if (response.status !== 401) return&#10;    if (request.headers.get(RETRY_HEADER) === '1') return&#10;    if (isAuthCall(request.url)) return&#10;    if (!options.auth.getAccessToken()) return&#10;    if (options.debug) console.info('[fieldnote] 401, refreshing once', request.url)&#10;    try {&#10;      const next = await options.auth.refresh()&#10;      request.headers.set('Authorization', `Bearer ${next}`)&#10;      request.headers.set(RETRY_HEADER, '1')&#10;      return ky(request, { credentials: 'include', retry: { limit: 0 }, fetch: options.fetch })&#10;    } catch (error) {&#10;      if (options.debug) console.info('[fieldnote] refresh after 401 failed', error)&#10;    }&#10;  },</pre></div>

A page often fires several requests at once, and every one of them can get a 401 together. That matters because [refresh token rotation is on by default](https://github.com/juanma-wp/juanma-jwt-auth-pro/blob/1.3.0/plugin/juanma-jwt-auth-pro/includes/class-auth-jwt.php#L288-L294): each refresh revokes the cookie it was given. Two refreshes with the same cookie would make the second fail. The app therefore keeps [one refresh in flight](https://github.com/juanma-wp/juanma-jwt-auth-pro-examples/blob/main/courses-members-area/src/lib/coordinator.ts#L152-L160) and lets every waiting request share it. Across browser tabs it takes a [Web Lock](https://developer.mozilla.org/en-US/docs/Web/API/Web_Locks_API) and passes the new token to the other tabs over a [`BroadcastChannel`](https://developer.mozilla.org/en-US/docs/Web/API/BroadcastChannel), so a second tab does not present a cookie that was just rotated:

<div class="term"><div class="term-bar"><span class="title">courses-members-area/src/lib/coordinator.ts L137-L160</span><button class="copy" type="button" data-copy="lock-code">Copy</button></div><pre id="lock-code">async function runRefresh(seen: number): Promise&lt;string&gt; {&#10;  const exec = async (): Promise&lt;string&gt; =&gt; {&#10;    if (version !== seen &amp;&amp; token &amp;&amp; token.expiresAt - now() &gt; 15_000) {&#10;      log('refresh skipped; another tab already rotated the cookie')&#10;      return token.accessToken&#10;    }&#10;    const bundle = await options.refresh()&#10;    adopt(bundle, true)&#10;    log('refresh stored a new access token')&#10;    return bundle.accessToken&#10;  }&#10;  if (options.locks) return options.locks.request(REFRESH_LOCK, exec)&#10;  return exec()&#10;}&#10;&#10;function refresh(): Promise&lt;string&gt; {&#10;  if (!inflight) {&#10;    const seen = version&#10;    inflight = runRefresh(seen).finally(() =&gt; {&#10;      inflight = null&#10;    })&#10;  }&#10;  return inflight&#10;}</pre></div>

The [tests](https://github.com/juanma-wp/juanma-jwt-auth-pro-examples/blob/main/courses-members-area/tests/client.test.ts) cover the shared refresh, the single retry and the claim parsing. The current review passes 21 tests with Vitest, including connection and startup checks.

<p class="doc-link">In the docs: <a href="/docs/endpoints/#token">Login reference</a> · <a href="/docs/endpoints/#refresh">Refresh reference</a> · <a href="/docs/endpoints/#verify">Verify reference</a> · <a href="/docs/endpoints/#logout">Logout reference</a> · <a href="/docs/refresh-tokens-and-rotation/#rotation">Rotation</a></p>

</section>

<section>

<h2 id="studio">Develop the frontend against Studio</h2>

**Required:** the working Studio site from the quick start, Node.js 22.12+ or a newer supported LTS release, npm and Git. Clone the full repository: the sibling `packages/wp-connect/` folder is required by the app's imports. Docker is not used in this path.

<div class="term"><pre><code class="language-bash">git clone https://github.com/juanma-wp/juanma-jwt-auth-pro-examples.git&#10;cd juanma-jwt-auth-pro-examples/courses-members-area&#10;npm ci&#10;npm run dev&#10;</code></pre></div>

Keep the terminal open and visit `http://localhost:5173`. In WordPress **Settings → JuanMa JWT Auth Pro → General Settings → CORS Allowed Origins**, add `http://localhost:5173` on its own line. Keep `https://juanma-wp.github.io` if you also use the published app. Connect the local app to your Studio site's HTTPS URL and use the same WordPress user credentials.

`npm run dev` starts only the frontend. It does not create WordPress, install plugins, import content or seed users. An empty connection form is expected. Optionally copy `.env.example` to `.env.local` and set `VITE_WP_BASE_URL` to your Studio URL to prefill it. Port 5173 must be free; Vite uses `strictPort` and exits rather than silently switching ports. Stop Vite with Ctrl+C and stop WordPress separately in Studio.

Localhost and `fieldnote.wp.local` are still different sites: the cross-site cookie requirements from the quick start apply here too.

</section>

<section>

<h2 id="run">Alternative: Docker and wp-env</h2>

**Required:** Node.js 22.12+ or a newer supported LTS release, npm, Git, a running Docker engine and Bash. On Windows use a Bash-capable environment for the seed script. This creates a separate WordPress site; it does not use or change Studio. Ports 8888, 8889 and 5173 must be free. From `courses-members-area/`, after `npm ci`, run:

<div class="term"><pre><code class="language-bash">npm run demo&#10;</code></pre></div>

This starts WordPress on `http://localhost:8888`, installs JWT Auth Pro 1.3.0 and Fieldnote, seeds courses and users, and starts the frontend on `http://localhost:5173` with that backend explicitly selected. Stop an existing frontend on 5173 first. If this browser remembers another backend, use the app's WordPress settings to connect to `http://localhost:8888`.

**Docker-only users:** Student `maya` / `studio-maya-demo`; Teacher `elena` / `studio-elena-demo`. They are created by the seed, never by Studio or the published frontend. The seed enrolls Maya in two courses and preserves passwords of existing users on later runs. The signing secret in `.wp-env.json` is a development placeholder.

Stop Vite with Ctrl+C, then run `npm run wp:stop` from this example folder. `wp:start`, `wp:seed` and the file-based mail log belong to this Docker path. Do not run `scripts/seed.sh` to configure Studio: it invokes Docker's `wp-env run cli`. The PHP and Playground runtimes of wp-env cannot run that command.

The Docker app and WordPress use HTTP on different ports of localhost. They are cross-origin but same-site, so their cookie behavior differs from the HTTPS Studio domain.

</section>

<section>

<h2 id="optional-registration">Optional registration and password reset</h2>

The quick start creates users directly in WP Admin and needs no mail delivery. To test self-registration, in **Settings → General** enable **Anyone can register** and set **New User Default Role → Student**. Registration and password reset open WordPress's native `wp-login.php` pages. A working mail delivery or local mail capture setup is required to receive the password link.

For Studio, configure and verify mail delivery or capture before testing those email flows. Installing Fieldnote or importing its sample XML does not install the Docker mail log. You can continue testing sign-in with a password set by an administrator.

For Docker, `wordpress/mu-plugins/fieldnote-dev-mail.php` is mounted by `.wp-env.json` and writes messages under `wordpress/mu-plugins/mail-log/` on your machine for local/development environments. It captures mail instead of delivering it; open the newest `.eml` for the password link.

After registration or a reset, return to Fieldnote and sign in there. WordPress may keep you on its own host. Its wp-admin cookie does not sign you in to the app.

</section>

<section>

<h2 id="verification">Verify changes</h2>

From `courses-members-area/`, run `npm test` and `npm run build`. These require Node and npm, not WordPress or Docker. From the repository root, `node scripts/build-pages.mjs` builds both published demos. Automated frontend checks do not prove Studio's desktop setup or email delivery works end to end.

</section>

<section>

<h2 id="blueprint">Optional Studio Blueprint</h2>

The [repository Blueprint](https://github.com/juanma-wp/juanma-jwt-auth-pro-examples/blob/main/courses-members-area/blueprint.json) automates plugin installation, the signing secret, CORS, registration settings and sample content. Use it instead of the manual installation and import on a fresh site, not in addition to those steps. It does not create Maya, Elena or enrollments. It installs JWT Auth Pro from the directory, which can differ from the 1.3.0 zip used in this guide. For a reproducible 1.3.0 setup, use the manual quick start above.

Follow the [official Studio import instructions](https://wordpress.studio/docs/blueprints/), then configure HTTPS, trust the certificate and create your student as in the quick start. No CLI is required. Sharing a Studio preview is a separate optional workflow; see [Studio preview documentation](https://wordpress.studio/docs/preview-sites/) for its account requirements and current limits.

</section>

<section>

<h2 id="roles">Roles and capabilities</h2>

WordPress has no Teacher or Student role, so the example plugin [adds them](https://github.com/juanma-wp/juanma-jwt-auth-pro-examples/blob/main/courses-members-area/wordpress/fieldnote-courses/fieldnote-courses.php#L101-L112) with [`add_role()`](https://developer.wordpress.org/reference/functions/add_role/) and gives each its own capabilities. Administrators receive the teacher's capabilities too.

<div class="tbl-wrap"><table class="tbl"><thead><tr><th>Role</th><th>Slug</th><th>Capabilities</th></tr></thead><tbody><tr><td>Student</td><td><code>student</code></td><td><a href="https://github.com/juanma-wp/juanma-jwt-auth-pro-examples/blob/main/courses-members-area/wordpress/fieldnote-courses/fieldnote-courses.php#L30-L34"><code>read</code>, <code>read_fieldnote_lessons</code>, <code>track_fieldnote_progress</code></a></td></tr><tr><td>Teacher</td><td><code>teacher</code></td><td>The same three, plus the <a href="https://github.com/juanma-wp/juanma-jwt-auth-pro-examples/blob/main/courses-members-area/wordpress/fieldnote-courses/fieldnote-courses.php#L36-L61">create, edit, publish and delete capabilities</a> for courses and lessons</td></tr></tbody></table></div>

The two post types are `fieldnote_course`, served at `/wp/v2/courses`, and `fieldnote_lesson`, served at `/wp/v2/lessons`. A lesson is a child of its course through the post's parent. Both are registered with [`register_post_type()`](https://developer.wordpress.org/reference/functions/register_post_type/), using its own `capability_type` and `map_meta_cap`, and with `show_in_rest` so that WordPress core's REST controller serves them:

<div class="term"><div class="term-bar"><span class="title">courses-members-area/wordpress/fieldnote-courses/fieldnote-courses.php L159-L181</span><button class="copy" type="button" data-copy="cpt-code">Copy</button></div><pre id="cpt-code">register_post_type(&#10;    'fieldnote_lesson',&#10;    array(&#10;        'labels'              =&gt; array(&#10;            'name'          =&gt; __( 'Lessons', 'fieldnote' ),&#10;            'singular_name' =&gt; __( 'Lesson', 'fieldnote' ),&#10;        ),&#10;        'public'              =&gt; true,&#10;        'show_ui'             =&gt; true,&#10;        'show_in_rest'        =&gt; true,&#10;        'rest_base'           =&gt; 'lessons',&#10;        'hierarchical'        =&gt; true,&#10;        'capability_type'     =&gt; array( 'fieldnote_lesson', 'fieldnote_lessons' ),&#10;        'map_meta_cap'        =&gt; true,&#10;        'capabilities'        =&gt; array(&#10;            'create_posts'  =&gt; 'publish_fieldnote_lessons',&#10;            'publish_posts' =&gt; 'publish_fieldnote_lessons',&#10;        ),&#10;        'supports'            =&gt; array( 'title', 'editor', 'excerpt', 'author', 'page-attributes', 'custom-fields' ),&#10;        'menu_icon'           =&gt; 'dashicons-media-text',&#10;        'exclude_from_search' =&gt; true,&#10;    )&#10;);</pre></div>

Because the capability names are specific to these post types, the REST controller can decide who may create, edit or delete a course without any route of ours. [`map_meta_cap()`](https://developer.wordpress.org/reference/functions/map_meta_cap/) turns a request such as "edit this lesson" into the primitive capabilities the role must hold.

<h3 id="403">A student cannot publish a course</h3>

The Studio page in the app posts to `/wp/v2/courses`. When a student does it, core's REST controller [checks the `create_posts` capability](https://github.com/WordPress/wordpress-develop/blob/7.2.0/src/wp-includes/rest-api/endpoints/class-wp-rest-posts-controller.php#L713-L719) of the post type, which the example [maps to `create_fieldnote_courses`](https://github.com/juanma-wp/juanma-jwt-auth-pro-examples/blob/main/courses-members-area/wordpress/fieldnote-courses/fieldnote-courses.php#L150-L152), and returns `rest_cannot_create`. The status is [403 for a signed-in user](https://github.com/WordPress/wordpress-develop/blob/7.2.0/src/wp-includes/rest-api.php#L1558-L1560). The example has no code for this refusal.

<figure class="shot"><img src="/assets/blog/build-a-course-platform-with-jwt-auth-pro/student-403.png" width="1280" height="1168" alt="The Add a course form in Fieldnote, signed in as the student Maya Chen, filled in with a test course. A red message under the form reads: 403 Sorry, you are not allowed to create posts as this user." loading="lazy"><figcaption>A student submits the Studio form. WordPress answers 403 <code>rest_cannot_create</code>.</figcaption></figure>

Core's message says "posts" because that is the text of the controller WordPress uses for every post type, including custom ones.

</section>

<section>

<h2 id="protect">Protect the lesson content</h2>

Core's REST controller [lets everyone read a published post](https://github.com/WordPress/wordpress-develop/blob/7.2.0/src/wp-includes/rest-api/endpoints/class-wp-rest-posts-controller.php#L1789). A lesson has to be published so that its title and excerpt can show in the catalog, so the example removes the body from the response unless the reader may see it. It does that in a filter on [`rest_prepare_{post_type}`](https://developer.wordpress.org/reference/hooks/rest_prepare_this-post_type/), here `rest_prepare_fieldnote_lesson`, which runs [for every item the controller returns](https://github.com/WordPress/wordpress-develop/blob/7.2.0/src/wp-includes/rest-api/endpoints/class-wp-rest-posts-controller.php#L2197):

<div class="term"><div class="term-bar"><span class="title">courses-members-area/wordpress/fieldnote-courses/fieldnote-courses.php L344-L359</span><button class="copy" type="button" data-copy="prepare-code">Copy</button></div><pre id="prepare-code">function fieldnote_prepare_lesson( WP_REST_Response $response, WP_Post $post ): WP_REST_Response {&#10;    if ( fieldnote_can_read_lesson( (int) $post-&gt;ID, get_current_user_id() ) ) {&#10;        return $response;&#10;    }&#10;    $data = $response-&gt;get_data();&#10;    $data['content'] = array(&#10;        'rendered'  =&gt; '',&#10;        'protected' =&gt; true,&#10;    );&#10;    if ( isset( $data['excerpt'] ) &amp;&amp; is_array( $data['excerpt'] ) ) {&#10;        $data['excerpt']['rendered'] = $post-&gt;post_excerpt ? wpautop( $post-&gt;post_excerpt ) : '';&#10;    }&#10;    $response-&gt;set_data( $data );&#10;    return $response;&#10;}&#10;add_filter( 'rest_prepare_fieldnote_lesson', 'fieldnote_prepare_lesson', 10, 2 );</pre></div>

A reader may see the body if they teach or if they are enrolled in the lesson's course. This [function decides](https://github.com/juanma-wp/juanma-jwt-auth-pro-examples/blob/main/courses-members-area/wordpress/fieldnote-courses/fieldnote-courses.php#L300-L313):

<div class="term"><div class="term-bar"><span class="title">courses-members-area/wordpress/fieldnote-courses/fieldnote-courses.php L300-L313</span><button class="copy" type="button" data-copy="canread-code">Copy</button></div><pre id="canread-code">function fieldnote_can_read_lesson( int $lesson_id, int $user_id ): bool {&#10;    $lesson = get_post( $lesson_id );&#10;    if ( ! $lesson || 'fieldnote_lesson' !== $lesson-&gt;post_type || 'publish' !== $lesson-&gt;post_status ) {&#10;        return false;&#10;    }&#10;    if ( user_can( $user_id, 'edit_fieldnote_lessons' ) ) {&#10;        return true;&#10;    }&#10;    if ( ! user_can( $user_id, 'read_fieldnote_lessons' ) ) {&#10;        return false;&#10;    }&#10;    $course_id = (int) $lesson-&gt;post_parent;&#10;    return in_array( $course_id, fieldnote_user_ids( $user_id, 'fieldnote_enrolled_courses' ), true );&#10;}</pre></div>

The lesson response also carries a [`fieldnote_can_read` field](https://github.com/juanma-wp/juanma-jwt-auth-pro-examples/blob/main/courses-members-area/wordpress/fieldnote-courses/fieldnote-courses.php#L319-L335), so the app can show "Lesson text withheld" without guessing from an empty string. A signed-out visitor, and a student who has not joined the course, get the title, the duration and the excerpt, and nothing else.

<figure class="shot"><img src="/assets/blog/build-a-course-platform-with-jwt-auth-pro/lesson-withheld.png" width="1280" height="620" alt="A Fieldnote lesson page for a signed-out visitor. Under the title Setting type and locking the form, a card headed Lesson text withheld says that WordPress would send this published lesson to anyone and that Fieldnote removes the body unless you are enrolled in the course or you teach, with a Sign in button." loading="lazy"><figcaption>A visitor who is not signed in opens a lesson.</figcaption></figure>

<h3 id="enrollment">Enrollment and progress</h3>

Which courses a user joined, and which lessons they finished, are two lists of IDs saved as user meta. They are [registered with `register_meta()`](https://github.com/juanma-wp/juanma-jwt-auth-pro-examples/blob/main/courses-members-area/wordpress/fieldnote-courses/fieldnote-courses.php#L223-L245), which makes them part of `GET /wp-json/wp/v2/users/me?context=edit`, and only the user themselves, or someone who can `edit_users`, may [write them](https://github.com/juanma-wp/juanma-jwt-auth-pro-examples/blob/main/courses-members-area/wordpress/fieldnote-courses/fieldnote-courses.php#L257-L268).

The plugin adds only two routes of its own: [`POST /fieldnote/v1/courses/<id>/enroll` and `POST` or `DELETE /fieldnote/v1/lessons/<id>/complete`](https://github.com/juanma-wp/juanma-jwt-auth-pro-examples/blob/main/courses-members-area/wordpress/fieldnote-courses/fieldnote-courses.php#L366-L394). The reason is in the code comments: core can store the meta, but [it cannot tell an enrolled lesson from any other integer](https://github.com/juanma-wp/juanma-jwt-auth-pro-examples/blob/main/courses-members-area/wordpress/fieldnote-courses/fieldnote-courses.php#L361-L365), and an auth callback does not receive the submitted value. The two routes check that the course exists and that the lesson is readable before they save. A [filter on `update_user_metadata`](https://github.com/juanma-wp/juanma-jwt-auth-pro-examples/blob/main/courses-members-area/wordpress/fieldnote-courses/fieldnote-courses.php#L517-L539) refuses the same bad values when someone writes the meta directly through `users/me`.

The profile form is the core endpoint: [`POST /wp-json/wp/v2/users/me`](https://github.com/juanma-wp/juanma-jwt-auth-pro-examples/blob/main/courses-members-area/src/api/courses.ts#L132-L134) ([REST API handbook, Users](https://developer.wordpress.org/rest-api/reference/users/)).

<figure class="shot"><img src="/assets/blog/build-a-course-platform-with-jwt-auth-pro/account.png" width="1280" height="871" alt="The Fieldnote Account page for Maya Chen, a student with 2 courses enrolled and 1 lesson marked complete, with name, email and bio fields and a Save profile button." loading="lazy"><figcaption>The account page. The progress counters come from the user meta, not from the browser.</figcaption></figure>

</section>

<section>

<h2 id="account">Sign-up and password reset through wp-login.php</h2>

The REST API has no endpoint for a visitor to register or to ask for a password reset, so Fieldnote uses WordPress's own pages. The sign-in screen has two links that open `wp-login.php` with `action=register` or `action=lostpassword`, and a `redirect_to` request subject to WordPress’s same-host checks described below:

<div class="term"><div class="term-bar"><span class="title">courses-members-area/src/pages/LoginPage.tsx L9-L19</span><button class="copy" type="button" data-copy="login-code">Copy</button></div><pre id="login-code">function wpLoginUrl(action: 'register' | 'lostpassword', next: string): string {&#10;  const site = getSite()&#10;  const base = site ? site.url : ''&#10;  const redirectTo = appUrl(`/login?${next}`)&#10;  const params = new URLSearchParams({&#10;    action,&#10;    redirect_to: redirectTo,&#10;  })&#10;  return `${base}/wp-login.php?${params.toString()}`&#10;}&#10;</pre></div>

<figure class="shot"><img src="/assets/blog/build-a-course-platform-with-jwt-auth-pro/login-links.png" width="1280" height="720" alt="The Fieldnote sign-in screen with username and password fields, a Sign in button, and the links Create account and Forgot password below it, above a box of local demo accounts." loading="lazy"><figcaption>The sign-in screen. The two links go to WordPress.</figcaption></figure>

<h3 id="register">Who a new account is</h3>

The seed turns on [`users_can_register` and sets `default_role` to `student`](https://github.com/juanma-wp/juanma-jwt-auth-pro-examples/blob/main/courses-members-area/scripts/seed.sh#L22-L23). [`register_new_user()`](https://developer.wordpress.org/reference/functions/register_new_user/) creates the user through [`wp_create_user()`](https://github.com/WordPress/wordpress-develop/blob/7.2.0/src/wp-includes/user.php#L3662), and [`wp_insert_user()` gives a user without an explicit role the `default_role`](https://github.com/WordPress/wordpress-develop/blob/7.2.0/src/wp-includes/user.php#L2691-L2693). A person who signs up on `wp-login.php` is a student with no further code.

<h3 id="redirects">What returns to the app and what does not</h3>

<div class="tbl-wrap"><table class="tbl"><thead><tr><th>Step</th><th>Returns to the app?</th></tr></thead><tbody><tr><td>After the registration form</td><td>Only to the same host as WordPress. <a href="https://github.com/WordPress/wordpress-develop/blob/7.2.0/src/wp-login.php#L1124-L1125"><code>wp-login.php</code> sends the browser to <code>redirect_to</code></a> with <a href="https://github.com/WordPress/wordpress-develop/blob/7.2.0/src/wp-includes/pluggable.php#L1638-L1654"><code>wp_safe_redirect()</code></a>, which <a href="https://github.com/WordPress/wordpress-develop/blob/7.2.0/src/wp-includes/pluggable.php#L1735">allows only the site's own host</a> unless the <code>allowed_redirect_hosts</code> filter adds more, and otherwise goes to the admin area. The Docker app on <code>localhost:5173</code> and WordPress on <code>localhost:8888</code> share a host. The Studio custom domain and localhost do not. The GitHub Pages demo does not.</td></tr><tr><td>After the lost-password form</td><td>Same rule. <a href="https://github.com/WordPress/wordpress-develop/blob/7.2.0/src/wp-login.php#L832-L833">It uses the same redirect</a>.</td></tr><tr><td>The link in the reset email</td><td>No. <a href="https://github.com/WordPress/wordpress-develop/blob/7.2.0/src/wp-includes/user.php#L3426">Core builds a <code>wp-login.php?action=rp</code> link</a>.</td></tr><tr><td>After saving the new password</td><td>No. <a href="https://github.com/WordPress/wordpress-develop/blob/7.2.0/src/wp-login.php#L992-L1000">The page shows "Your password has been reset" with a link to <code>wp-login.php</code></a>.</td></tr></tbody></table></div>

On the GitHub Pages demo the user opens the demo again after sign-up and after the reset and signs in there. After the reset the user signs in again on the Fieldnote screen. The WordPress cookie they may have is not the access token, and the app asks the plugin for its own tokens with `/jwt/v1/token`.

The email flows need working delivery or a local capture setup; the quick start creates users directly and does not depend on email. A local wp-env site has no mail server by default. The [development mail log](https://github.com/juanma-wp/juanma-jwt-auth-pro-examples/blob/main/courses-members-area/wordpress/mu-plugins/fieldnote-dev-mail.php#L25-L27) saves each message as a file in `wordpress/mu-plugins/mail-log` when the environment type is `local` or `development`, so you open the newest file to find the reset link.

<h3 id="sessions">What happens to the sessions</h3>

A reset ends the user's refresh sessions. The `wp-login.php` form calls [`reset_password()`](https://developer.wordpress.org/reference/functions/reset_password/), which [calls `wp_set_password()`](https://github.com/WordPress/wordpress-develop/blob/7.2.0/src/wp-includes/user.php#L3555-L3557), and that function fires the [`wp_set_password` action](https://developer.wordpress.org/reference/hooks/wp_set_password/). Since 1.3.0 the plugin [hooks that action](https://github.com/juanma-wp/juanma-jwt-auth-pro/blob/1.3.0/plugin/juanma-jwt-auth-pro/includes/class-jwt-sessions.php#L37) and [revokes all of the user's refresh tokens](https://github.com/juanma-wp/juanma-jwt-auth-pro/blob/1.3.0/plugin/juanma-jwt-auth-pro/includes/class-jwt-sessions.php#L162-L170). The filter `juanma_jwt_auth_pro_revoke_sessions_on_password_change` turns that off. A refresh cookie from before the reset now fails with [`401` `invalid_refresh_token`](https://github.com/juanma-wp/juanma-jwt-auth-pro/blob/1.3.0/plugin/juanma-jwt-auth-pro/includes/class-auth-jwt.php#L488-L495).

An access token issued before the reset keeps working until it expires, because the server checks its signature and expiry and does not look it up. [RFC 7009 compliance](/blog/rfc-7009-compliance/#access) covers that in detail.

<p class="doc-link">In the docs: <a href="/docs/sessions/#password">Sessions: password changes</a> · <a href="/docs/refresh-tokens-and-rotation/#access">Refresh tokens and rotation</a> · <a href="/docs/errors/#invalid_refresh_token">Errors: invalid_refresh_token</a></p>

</section>

<section>

<h2 id="cors">The CORS allow-list since 1.3.0</h2>

The optional Docker app runs on `http://localhost:5173` and calls WordPress on `http://localhost:8888`, and the published demo runs on `https://juanma-wp.github.io`. In both cases every request is cross-origin and carries a cookie. Since 1.3.0 the plugin [sends credentialed CORS headers only for an origin on its allow-list](https://github.com/juanma-wp/juanma-jwt-auth-pro/blob/1.3.0/plugin/juanma-jwt-auth-pro/juanma-jwt-auth-pro.php#L190-L212). The list is the `cors_allowed_origins` value of the `jwt_auth_pro_general_settings` option, one origin per line, with scheme and port matching exactly. An empty list denies cross-origin requests, and a bare `*` is ignored. The seed script writes the local app's origin into it. On your own site, add the `https://juanma-wp.github.io` origin, with no path, the same way:

<div class="term"><div class="term-bar"><span class="title">courses-members-area/scripts/seed.sh L27-L31</span><button class="copy" type="button" data-copy="cors-code">Copy</button></div><pre id="cors-code">if wp option get jwt_auth_pro_general_settings &gt;/dev/null 2&gt;&amp;1; then&#10;  wp option patch update jwt_auth_pro_general_settings cors_allowed_origins "$ORIGIN"&#10;else&#10;  wp option update jwt_auth_pro_general_settings --format=json "{\"cors_allowed_origins\":\"${ORIGIN}\"}"&#10;fi</pre></div>

You can set the same value in the plugin's settings screen. Without the entry, the browser blocks the sign-in call with `TypeError: Failed to fetch` before any cookie is involved. [Frontend and WordPress over HTTP and HTTPS](/blog/frontend-wordpress-http-https/) tests that case and the other combinations of scheme, port and domain.

The Docker example is HTTP on `localhost` for both sides, which the browser treats as the same site, so the refresh cookie is `SameSite=Lax` without `Secure`. The published demo is a different site from your WordPress, so that site must be HTTPS, and a front end on HTTPS against a WordPress on HTTP loses the cookie. The [HTTPS guide](/blog/frontend-wordpress-http-https/), the [wp-env guide](/blog/jwt-auth-pro-with-wp-env/) and the [WordPress Studio guide](/blog/jwt-auth-pro-with-wordpress-studio/) give the setup for each case, including production.

<p class="doc-link">In the docs: <a href="/docs/cors/">CORS reference</a></p>

</section>

<section>

<h2 id="limits">Limits</h2>

*   **Lesson titles and excerpts are public.** The body is removed from the REST response. It is not hidden from anything that reads the post another way, such as a WordPress theme that prints `post_content`. The example [excludes lessons from search](https://github.com/juanma-wp/juanma-jwt-auth-pro-examples/blob/main/courses-members-area/wordpress/fieldnote-courses/fieldnote-courses.php#L179), and nothing in it covers a theme.
*   **Anyone can enroll in any published course.** The [enroll route](https://github.com/juanma-wp/juanma-jwt-auth-pro-examples/blob/main/courses-members-area/wordpress/fieldnote-courses/fieldnote-courses.php#L421-L448) checks that the course exists and is published. It does not check a payment, a seat count or an invitation, so a paid product needs its own rule there.
*   **Registration is open.** The optional Docker seed turns on `users_can_register`, so anyone can create a student account on `wp-login.php`.
*   **Progress is a list of lesson IDs on the user.** It follows the account, not the device. It is not a gradebook: there are no scores, dates or attempts.
*   **An access token outlives logout and a password reset.** In 1.3.0 the plugin revokes refresh tokens and does not revoke access tokens, so a token issued before stays valid for up to its lifetime (1 hour by default). See [RFC 7009 compliance](/blog/rfc-7009-compliance/).
    
    <span class="doc-link"><br>In the docs: <a href="/docs/refresh-tokens-and-rotation/#access">Refresh tokens and rotation</a></span>
    
*   **Sign-in takes the user's password.** [`POST /jwt/v1/token`](https://github.com/juanma-wp/juanma-jwt-auth-pro/blob/1.3.0/plugin/juanma-jwt-auth-pro/includes/class-auth-jwt.php#L178-L179) receives the username and password from the front end, which is the password grant that [RFC 9700, Section 2.4](https://www.rfc-editor.org/rfc/rfc9700.html#section-2.4), says "MUST NOT be used". [RFC 9700 compliance](/blog/rfc-9700-compliance/#password) explains what that means for the plugin.
*   **The reset flow leaves the app.** The email link and the password form are on `wp-login.php`, in WordPress's design, and the user returns to the app by signing in again.
*   **The sample setup is a demo.** The local seed creates accounts with published demo passwords, the signing secret in `.wp-env.json` is a placeholder, and the mail log is for development. The Blueprint site has a random secret and no fixed accounts, but a production site still needs HTTPS, its own secret choices and a real mail setup.
*   **The published demo needs a browser that keeps a third-party cookie.** Safari, Firefox and Chrome with third-party cookies blocked can sign in and then lose the session on reload. A front end on the same site as WordPress, such as a subdomain, avoids that, as the [HTTPS guide](/blog/frontend-wordpress-http-https/#same-site) shows.
*   **A Studio preview is temporary.** It expires, it is a snapshot, and an account has a limited number of them, as the [preview documentation](https://developer.wordpress.com/docs/developer-tools/studio/preview-sites/) describes. A site you keep needs a hosting plan.
*   **The local seed needs Docker.** It uses `wp-env run cli`. The Blueprint and the Studio quick start do not. The [README](https://github.com/juanma-wp/juanma-jwt-auth-pro-examples/blob/main/courses-members-area/README.md#quick-start) separates the Studio and Docker paths.

</section>
