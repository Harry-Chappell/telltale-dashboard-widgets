=== Telltale Dashboard Widgets ===
Contributors: HarryChapp
Tags: dashboard, updates, site health, error log, email
Requires at least: 5.9
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.2.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Dashboard widgets for updates, plugins, themes, content, server, domain, email delivery, health checks and the PHP error log, all at a glance.

== Description ==

Telltale Widgets adds a set of dashboard widgets that give you a clear, at-a-glance picture of your WordPress site, with the actions to deal with what you see right there on the dashboard. It's built entirely with native WordPress admin styling.

**System Overview**

* WordPress version, active theme and plugin count, each with its update status
* Admin email address and search engine visibility
* WordPress, theme, plugin and translation updates listed separately
* "Update all" shows exactly what will be updated (with version numbers) before anything runs, then updates each item in turn without leaving the dashboard
* Changelog tooltips on every available update

**Plugins and Themes**

* Every installed plugin and theme with its version, status and available update
* Update, activate, deactivate, delete (with confirmation) and auto-update toggles for each item
* Filter box for long plugin lists; must-use plugins and drop-ins listed separately
* The active theme is shown first, with other installed themes in a collapsible list

**Content**

* Totals for every post type, including custom post types, with published, draft, pending, scheduled, private and trashed counts
* When each type was last edited, what was edited and by whom
* Media library totals by type, unattached files and total size on disk
* Users by role, and comment moderation counts

**Server, PHP and Database**

* Web server, operating system, disk space and timezone
* PHP version (with recommended-version check), memory and upload limits, OPcache and missing extensions
* Database server, version, name, host, size, table count and character set
* Domain details: DNS records (A, AAAA, CNAME, MX, NS, TXT, CAA, SOA) and SSL certificate issuer, expiry and validity
* Optional: hosting location and provider, and domain registration and expiry dates (see External services below)

**Email Delivery**

* Detects which plugin is sending your email (WP Mail SMTP, FluentSMTP, Post SMTP and many more) and shows its mailer, host, port and encryption. Passwords are never read.
* Records failed emails and shows errors reported by your SMTP plugin
* Checks your sending domain's SPF, DKIM and DMARC records
* Send a test email and see the result, including the SMTP conversation with credentials removed

**Debugging and Error Log**

* Error counts for the last 24 hours and by type (fatal, warning, notice, deprecated, database)
* Recent errors grouped by message, with stack traces
* View or download the log; a full log viewer lives under Tools → Error Log
* Clear the log to start afresh: older entries are hidden from the widgets and the viewer (the file itself is never changed), and Show everything brings them back
* Warns you if your debug.log can be downloaded by anyone from the web
* All debug-related settings (WP_DEBUG, WP_DEBUG_LOG, WP_DEBUG_DISPLAY and more) at a glance

**Health Checks**

* Your latest WordPress Site Health results, plus extra checks for HTTPS, object caching, autoloaded options, overdue cron events, background updates, the file editor, administrator accounts, unused plugins and themes, and disk space
* Passed checks are tucked away so problems stand out

**Connect to Telltale Console (alpha preview, off by default)**

Telltale Console hasn't been released to the public yet. Connections are hidden and turned off unless an administrator opts in for testing by ticking "Turn on connections to Telltale Console" at the bottom of Settings → Telltale Widgets. They may change before release, so don't rely on them for live sites yet.

* See this site alongside your other sites in Telltale Console, a separate free plugin you install on a WordPress site you control
* Nothing is connected or sent until an administrator here approves a connection. Connections are read only unless an administrator also allows the Console to install updates
* A Console can never log in, see passwords, or change settings or content
* Every request is signed and checked, and appears in a connection activity log
* Disconnect at any time under Settings → Telltale Widgets

The widgets are only shown to users who can manage options, and every action checks the matching WordPress capability, so `DISALLOW_FILE_MODS` and similar settings are respected.

== External services ==

This plugin can connect to the following third-party services. **The optional services are all turned off by default** and can be turned on under Settings → Telltale Widgets. Nothing is sent until a dashboard widget needs the data, and results are cached for 12 hours.

= ipinfo.io (optional, off by default) =

Used to show the hosting location, network provider and public IP address of your server in the "Server, PHP & Database" widget. When enabled, your server makes a request to `https://ipinfo.io/json`. No data is included in the request, but ipinfo.io necessarily receives your server's public IP address.

* Terms of service: https://ipinfo.io/terms-of-service
* Privacy policy: https://ipinfo.io/privacy-policy

= IANA and your domain registry (optional, off by default) =

Used to show your domain's registrar, registration date, expiry date, nameservers and status, using RDAP (the replacement for WHOIS). When enabled:

1. Your server downloads IANA's public list of registry RDAP services from `https://data.iana.org/rdap/dns.json` (at most once a week). No site details are included, but IANA necessarily receives your server's public IP address. IANA is operated by PTI, an affiliate of ICANN.
2. Your site's domain name is then sent to the RDAP service of the registry that runs your domain's ending, as given in that list (for example `https://rdap.verisign.com/com/v1/domain/{your-domain}` for .com, or Nominet's service for .uk). No other data is sent.

* IANA / ICANN terms of service: https://www.icann.org/en/data-protection/terms-of-service
* IANA / ICANN privacy policy: https://www.icann.org/en/data-protection/privacy-policy
* Which registry runs each domain ending: https://www.iana.org/domains/root/db
* About RDAP and the rules registries follow: https://www.icann.org/rdap

Each registry publishes its own terms of use in its RDAP response; the widget shows which registry answered and links to its terms.

= php.net (optional, off by default) =

Used to check whether your server is running the latest PHP release for its branch (for example 8.5.12 rather than 8.5.3), and whether that branch still receives security fixes. When enabled, your server requests `https://www.php.net/releases/branches.php`. No site details are included, but php.net necessarily receives your server's public IP address.

* Privacy policy: https://www.php.net/privacy.php

= Cloudflare DNS-over-HTTPS (optional, off by default) =

DNS records for the domain panel and the SPF/DKIM/DMARC email checks are normally looked up using your own server's DNS resolver, and no third party is contacted. Only if your server cannot perform DNS lookups, and this option is enabled, the plugin queries `https://cloudflare-dns.com/dns-query` instead. The host names being looked up (your site's domain and your email sending domain) are sent to Cloudflare.

* Privacy policy: https://developers.cloudflare.com/1.1.1.1/privacy/public-dns-resolver/
* Terms of use: https://www.cloudflare.com/website-terms/

= Telltale Console (alpha preview, off by default) =

Connections are an alpha preview and are turned off unless an administrator ticks "Turn on connections to Telltale Console" at the bottom of Settings → Telltale Widgets. Until then, the plugin adds no connection routes or settings and never contacts a Console. When it is turned on, the following applies.

Telltale Console is a separate, free plugin that shows many sites running this plugin in one place. It runs on a WordPress site that you, or someone you choose such as your web agency, install and control. It is not run by the author of this plugin, and no data is ever sent to the author. Information goes only to the Console an administrator of this site approves, so only connect to a Console you trust.

**When something is sent.** Nothing is sent, and no Console can make requests, until an administrator of this site approves a connection, either on the approval screen a Console sends them to or under Settings → Telltale Widgets → Connections. While connecting, this site requests the Console's name and public key from the address entered or approved. After that, the Console asks this site for information (this site does not send anything on a schedule), and this site tells the Console when you disconnect.

**What a connected Console can request.**

* A summary, which the Console may store: the site's name, address, icon and admin email address; its environment type, language and search engine visibility setting; WordPress and PHP versions; the active theme's name, version and screenshot; the name, slug and version of each installed plugin and theme, and whether it has an update; update counts; error log counts by type and the time of the last fatal error; Site Health counts; SSL certificate expiry; domain expiry date; email sending status (the sending plugin's name, failures in the last 7 days, SPF, DKIM and DMARC results); backup plugin status; and free disk space. It contains no other email addresses, usernames, post content or log contents.
* Full details, the same information these widgets show, while someone is viewing this site in the Console. The Console displays them and does not store them. They can include the server's host name and IP address, recent post titles and the display name of whoever last edited them, the recipient addresses and subjects of failed emails, and recent error log messages. Database names, hosts, usernames and table prefix, the error log's location on the server, passwords and keys are never sent.

**How requests are protected.** Connecting uses a one-time code and a PKCE check approved by an administrator on both sides. Each connection then has its own Ed25519 key pair. Every request from the Console must be signed with that connection's key, include a timestamp within 5 minutes, and use a nonce that has not been seen before, so requests cannot be forged or replayed. Only HTTPS addresses are accepted; plain HTTP is allowed only on sites whose environment type is local or development, or where `ADVDW_ALLOW_INSECURE_CONNECTIONS` is defined for testing. This site's private key is stored encrypted with the security keys in wp-config.php.

**Public REST routes.** While connections are available, the plugin adds two routes that work without a signature, under `/wp-json/advdw/v1/`. `hello` lets a Console check that this plugin is installed and find the page where an administrator approves a connection; it returns nothing else (no version numbers). `pair/exchange` completes a connection and is refused unless an administrator approved one in the last 5 minutes, and then only accepts the one-time code issued for that approval. All other routes need a signed request from a connected Console.

**Installing updates (off unless you allow it).** Connections are read only. An administrator who can install updates can also allow a Console to install them: with the "Let Telltale Console install updates" switch in the welcome banner (which also pre-ticks the option for Consoles connected later), the tick box on the approval screen, or "Allow updates" under Settings → Telltale Widgets → Connections. Once allowed:

* The Console can ask this site to install one update at a time, chosen from the updates already listed on this site's Dashboard → Updates screen: WordPress, plugins, themes and translations, from WordPress.org or from a premium plugin's or theme's own updater, exactly as when you click Update. It names the item to update, never a file or download address, so nothing that isn't already offered can be installed.
* Updates use WordPress's own upgraders and run as the administrator who allowed them, so WordPress's normal capability checks apply exactly as if that person clicked Update. If that user loses the capability to install updates, or is deleted, the Console's update access stops automatically.
* Only one update runs at a time, the site is briefly in maintenance mode while WordPress itself is updated (as with any core update), and every update, refusal and failure is recorded in the connection activity log.
* You can switch a connection back to read only at any time. To turn remote updates off for every connection, add `define( 'ADVDW_DISABLE_REMOTE_UPDATES', true );` to wp-config.php, or use the `advdw_remote_updates_enabled` filter. `DISALLOW_FILE_MODS`, and anything else that blocks updates through WordPress's `file_mod_allowed` filter, also turns them off.

**Turning connections off.** You can disconnect a Console at any time. To turn the feature off again, including its REST routes, untick the box at the bottom of Settings → Telltale Widgets. In wp-config.php, `define( 'ADVDW_ENABLE_CONNECTIONS', true );` turns it on and `define( 'ADVDW_DISABLE_CONNECTIONS', true );` turns it off (and hides the tick box), whatever else is set. The `advdw_connections_enabled` filter can also turn it on or off.

= WordPress.org =

When you open a changelog tooltip for an available update, the plugin requests that plugin's or theme's details from the WordPress.org API (`https://api.wordpress.org`), exactly as WordPress's own "View details" links do. The plugin or theme slug is sent. Update checks themselves are performed by WordPress core.

* Privacy policy: https://wordpress.org/about/privacy/

= Your own site =

To check whether your SSL certificate is valid and whether your debug.log file is publicly downloadable, the plugin makes requests to your own site's address. No third party is involved.

== Installation ==

1. Upload the `telltale-dashboard-widgets` folder to `/wp-content/plugins/`, or install the plugin through the Plugins screen in WordPress.
2. Activate the plugin through the Plugins screen.
3. Visit your Dashboard. WordPress's default widgets are hidden automatically. Use the welcome banner (or Settings → Telltale Widgets) to bring them back or enable the external lookups, then click Save and close.

You can rearrange, collapse or hide any widget using the dashboard's Screen Options, just like WordPress's own widgets.

== Frequently Asked Questions ==

= Who can see the widgets? =

Users with the `manage_options` capability (Administrators by default). Change this with the `advdw_capability` filter. Individual actions such as updating or deleting also require the matching WordPress capability.

= Does "Clear" delete my error log? =

No. Telltale Widgets never writes to or empties the log file. Clear remembers where the log ended, and from then on the widgets, the counts and Tools → Error Log show only newer entries. Click Show everything to see the older ones again. Download always gives you the whole file.

= Can it hide the "Welcome to WordPress" panel? =

Yes. "Hide default dashboard widgets" in Settings → Telltale Widgets (on by default) hides the Welcome panel along with WordPress's At a Glance, Activity, Quick Draft, Site Health Status and Events & News widgets. Turn it off to bring them back.

= Why is the error log section empty? =

WordPress only writes a log when logging is enabled. Add `define( 'WP_DEBUG', true );` and `define( 'WP_DEBUG_LOG', true );` to wp-config.php. To avoid showing errors to visitors, also add `define( 'WP_DEBUG_DISPLAY', false );`.

= Does the "Update all" button update WordPress itself? =

Yes, if you select it. Plugins and themes are updated first, then translations, then WordPress core last. The site is briefly in maintenance mode while core files are replaced, exactly as when you update from Dashboard → Updates. Always keep a recent backup.

= DKIM shows as not found, but I know it's set up. Why? =

DKIM keys are stored under a "selector" chosen by your email provider, and DNS doesn't allow listing them. The plugin checks around 30 common selectors. If yours uses a custom one, it can't be detected automatically. You can add selectors with the `advdw_dkim_selectors` filter.

= Is the test email safe to send? =

Yes. It sends one short message to the address you enter, using whatever email setup your site already has. Any SMTP transcript shown has passwords and message contents removed.

= How do I try Telltale Console? =

Connections are an alpha preview while Telltale Console is being tested. To try them on a test site, tick "Turn on connections to Telltale Console" at the bottom of Settings → Telltale Widgets and save. A Connections section then appears under Settings → Telltale Widgets, marked Alpha. Please don't use it on live client sites yet.

= What can a connected Telltale Console do? =

By default, only read information: a summary, and full details while someone is viewing this site in the Console. If an administrator allows it, it can also install the updates listed on Dashboard → Updates, one at a time, as that administrator. It can never log in, see passwords, change settings or content, or install anything else. Connecting needs an administrator's approval on this site. See "Telltale Console" under External services for exactly what is sent.

= Who receives my site's information when I connect? =

Only whoever runs the Telltale Console you approve. Telltale Console runs on a WordPress site that you, or someone you choose, control; nothing is sent to the author of this plugin or to any other service.

= Why do remote updates run as an administrator? =

So that WordPress's own permission checks apply. The update runs as the administrator who allowed it, exactly as if they had clicked Update themselves, and stops working if that person can no longer install updates. The Console can't choose the user.

= What happens if I change the security keys in wp-config.php? =

This site's connection key is encrypted with them, so existing connections stop working and are marked "Needs reconnecting". Disconnect and connect again.

= Can I turn the external lookups on without the settings screen? =

Yes, each has a filter: `advdw_enable_ip_lookup`, `advdw_enable_rdap_lookup` and `advdw_enable_doh_fallback`. For example: `add_filter( 'advdw_enable_ip_lookup', '__return_true' );`

= What happens to my settings when I delete the plugin? =

Deleting the plugin from the Plugins screen removes everything it stored: its settings, the notices each user hid, the failed-email log and all cached lookups. On multisite this covers every site in the network. Deactivating the plugin keeps everything, so you can switch it back on later.

== Screenshots ==

1. System Overview with update status, admin email and search engine visibility.
2. The "Update all" review window, showing every update with its version numbers.
3. Plugins widget with per-plugin update, deactivate and delete actions.
4. Content widget with post type, media and user summaries.
5. Server, PHP & Database widget with hosting, server and PHP details.
6. Email Delivery widget with SPF, DKIM and DMARC checks and a test email.
7. Debugging & Error Log widget.
8. Health Checks widget with WordPress's own Site Health results.

== Changelog ==

= 1.2.0 =
* "Hide default dashboard widgets" now also hides the "Welcome to WordPress" panel.
* New: a Clear button for the error log, in the widget and under Tools → Error Log. It hides everything logged so far without touching the log file, and Show everything brings it back.

= 1.1.0 =
* New (alpha preview, off by default): connections to Telltale Console, a self-hosted hub for many sites. Hidden unless an administrator ticks a box at the bottom of the settings screen, and then nothing connects until an administrator approves it. Read only, unless an administrator also lets the Console install updates.

= 1.0.1 =
* Icons now match the line icons WordPress 7.2 uses in the admin, with Dashicons kept for older versions.
* Ticks, crosses and warnings stay solid so they're easy to read at small sizes.
* System Overview icons sit in solid circles in their status colour.
* New Telltale mark in the welcome banner.
* Redesigned the Review updates window, with the checkboxes lined up.
* The Error log and Failed emails sections start collapsed.
* Deleting the plugin also removes each user's hidden notices, and on multisite clears the settings of every site.
* Clearer wording in several places.

= 1.0.0 =
* Initial release.

== Upgrade Notice ==

= 1.2.0 =
Hides the Welcome to WordPress panel along with the other default widgets, and adds a Clear button to the error log that never changes the log file.

= 1.1.0 =
Adds an alpha preview of connections to Telltale Console. It's off by default, so nothing changes unless you turn it on for testing.

= 1.0.1 =
Icons updated to match WordPress's new line icons, plus small fixes.

= 1.0.0 =
Initial release.
