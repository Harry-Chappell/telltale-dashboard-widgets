=== Telltale Dashboard Widgets ===
Contributors: HarryChapp
Tags: dashboard, updates, security, error log, activity log
Requires at least: 5.9
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.2.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Dashboard widgets for updates, security, plugins, content, server, email, health and the error log, with alerts, update rules and an activity log.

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

* Totals for every post type with status counts, and when each was last edited and by whom
* Media totals by type, unattached files and size on disk; users by role; comment counts

**Server, PHP and Database**

* Web server, operating system, disk space, timezone, PHP version and limits, OPcache and missing extensions
* Database server, version, size, tables and character set
* DNS records and SSL certificate details for your domain
* Optional: hosting location and provider, and domain registration dates (see External services)

**Email Delivery**

* Detects your sending plugin (WP Mail SMTP, FluentSMTP, Post SMTP and more) and its settings. Passwords are never read.
* Failed emails, SMTP errors, and SPF, DKIM and DMARC checks
* Send a test email and see the SMTP conversation, with credentials removed

**Debugging and Error Log**

* Error counts for the last 24 hours and by type, with recent errors grouped and stack traces
* View, download or clear the log (clearing hides older entries; the file is never changed), with a full viewer under Tools → Error Log
* Separate tabs when PHP and WordPress write to different logs
* Warns if debug.log can be downloaded, and shows every debug setting at a glance

**Health Checks**

* Your latest WordPress Site Health results, plus extra checks for unused plugins and themes, and disk space
* Passed checks are tucked away so problems stand out
* Optional: PageSpeed scores and Core Web Vitals for your home page, from Google PageSpeed Insights (see External services below)

**Security**

* A report, not a firewall: it checks and recommends, and never changes anything
* Security plugin, login limits, two-factor (and which administrators lack it), an "admin" account, administrator count and open registration
* HTTPS, the file editor, errors shown on pages, XML-RPC, the database prefix, leftover backups, folder listings, REST API usernames and security headers
* WordPress core files checked against WordPress.org's checksums, on request

**Notes**

* Coloured notes on the dashboard, shared or just for you
* Written in Markdown: headings, bold and italic, lists, links, tables, quotes and code. Start a line with - [ ] for a checklist you can tick off

**Activity log (off by default)**

* Logins, failed logins, and changes to users, published content, plugins, themes, WordPress and important settings
* A dashboard widget and a searchable log under Tools → Activity Log
* You choose how long to keep entries (30 days to forever) and the most to keep (1,000 to 50,000, or no limit), and can empty it at any time
* IP addresses are only recorded if you turn that on

**Alerts and emails (all off by default)**

* Email when new errors of the types you choose appear in the error log, checked hourly, twice a day or daily
* Email when the error log grows past a size you set
* Email when new updates are waiting, and a weekly or monthly summary of updates, errors and anything flagged
* Switch off WordPress's own update emails, and see which ones another plugin already switches off
* Warns you when WordPress's scheduled tasks are running late, which would delay alerts

**Update rules**

* Wait a number of days before plugin and theme updates install automatically, so problems in new releases can be found first
* Run automatic updates once a day at a time you choose
* Choose how WordPress updates itself: security releases only, every release, or never
* Turn automatic translation updates on or off
* Flags plugins that have been closed on WordPress.org or not updated for two years
* A history of recent updates, showing who installed them or whether they were automatic

**Site tools**

* A site tag such as "Staging" or "Live" in the toolbar, with the toolbar tinted to match, and optionally on the site itself as a frame, a banner, a corner ribbon or a floating circle
* Maintenance mode with your own heading and message, served with the correct "temporarily unavailable" status for search engines
* Publish scheduled posts that WordPress missed
* Remove the emoji and embed scripts from every page
* Limit how many revisions are kept, and clean up old revisions, auto-drafts, the trash and expired transients from the De-bloat widget

**Dashboard and setup**

* Choose up to how many columns the dashboard uses. On narrower screens the columns are spread so they end up about the same height
* Show the Content, Notes and Notices widgets to other roles, such as editors
* Optional dark mode for wp-admin. Everyone starts in light mode until they choose otherwise
* A short visual setup in the dashboard's welcome banner, offered after activation
* Copy AI prompt: everything Telltale flagged, as a prompt for an AI assistant to plan the fixes. Only copied to your clipboard
* A visual Screen Options picker for which widgets show, including WordPress's own, with Show all and Hide all
* Export and import settings, and WP-CLI commands (`wp telltale export` and `wp telltale import`) for setting up many sites
* Live server load (CPU, memory, OPcache and database connections, where the server reports them), and full PHP information and database variables, with passwords and keys hidden

**Connect to Telltale Console (alpha preview, off by default)**

Telltale Console isn't released yet. Connections stay off unless an administrator ticks "Turn on connections to Telltale Console" at the bottom of Settings → Telltale Widgets, and may change before release.

* See this site alongside your others in Telltale Console, a separate free plugin on a site you control
* Nothing is sent until an administrator approves a connection; connections are read only unless updates are also allowed
* A Console can never log in, see passwords, or change settings or content; every request is signed and logged

The widgets are only shown to users who can manage options (plus any widgets you choose to share with other roles), and every action checks the matching WordPress capability, so `DISALLOW_FILE_MODS` and similar settings are respected.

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

= Google PageSpeed Insights (optional, off by default) =

Used to show your home page's PageSpeed performance score and Core Web Vitals in the Health Checks widget. When enabled, a test only runs when an administrator clicks "Run test" or "Test again". Your server then requests `https://www.googleapis.com/pagespeedinsights/v5/runPagespeed` with your home page's address, the device type (mobile or desktop) and, if you've added one, your own PageSpeed API key. Google then loads your home page to test it. Results are kept on your site until the next test. Sites with local or private addresses are never sent.

* Terms of service: https://developers.google.com/terms
* Privacy policy: https://policies.google.com/privacy

= Telltale Console (alpha preview, off by default) =

Connections are an alpha preview, off unless an administrator ticks "Turn on connections to Telltale Console" at the bottom of Settings → Telltale Widgets. Until then the plugin adds no connection routes and never contacts a Console.

Telltale Console is a separate, free plugin that shows many sites in one place. It runs on a WordPress site that you, or someone you choose such as your web agency, control. It is not run by the author of this plugin, and nothing is ever sent to the author. Only connect to a Console you trust.

**When something is sent.** Nothing, until an administrator of this site approves a connection. While connecting, this site requests the Console's name and public key. After that the Console asks this site for information (nothing is sent on a schedule), and this site tells the Console when you disconnect.

**What a connected Console can request.**

* A summary, which it may store: the site's name, address, icon, admin email, environment type, language and search engine setting; WordPress and PHP versions; theme and plugin names, slugs, versions and updates; error log counts and the time of the last fatal error; Site Health counts; SSL and domain expiry; email sending status (sending plugin, failures in 7 days, SPF/DKIM/DMARC); backup plugin status; free disk space; Security widget results; abandoned plugins; the site tag; whether maintenance mode is on; and the last 10 updates (what and when, not who). No other email addresses, usernames, post content or log contents.
* Full details, the same as these widgets show, only while someone is viewing this site in the Console, and not stored. These can include the server's host name and IP, recent post titles and their last editors' display names, failed email recipients and subjects, and recent error log messages. Database details, the log's location, passwords and keys are never sent.

**Protection.** Connecting needs a one-time code and a PKCE check approved by an administrator on both sides. Each connection has its own Ed25519 key pair; every request must be signed, timestamped within 5 minutes and use a fresh nonce. Only HTTPS is accepted, except on local or development sites or when `ADVDW_ALLOW_INSECURE_CONNECTIONS` is defined. The private key is stored encrypted with wp-config.php's security keys.

**Public routes.** Two routes under `/wp-json/advdw/v1/` work without a signature: `hello` tells a Console the plugin is installed and where to approve a connection (no version numbers), and `pair/exchange` completes a connection an administrator approved in the last 5 minutes. Everything else needs a signed request.

**Installing updates (off unless allowed).** Connections are read only. An administrator who can install updates can allow a Console to install them (in the welcome banner, on the approval screen, or under Connections). The Console can then ask for one update at a time from those already offered on Dashboard → Updates; it names the item, never a file or address. Updates use WordPress's own upgraders as that administrator, stop if they lose the capability, and are logged. Turn this off for every connection with `define( 'ADVDW_DISABLE_REMOTE_UPDATES', true );`, the `advdw_remote_updates_enabled` filter, or `DISALLOW_FILE_MODS`.

**Turning connections off.** Disconnect a Console at any time, or untick the box in Settings to remove the feature and its routes. `define( 'ADVDW_ENABLE_CONNECTIONS', true );` or `define( 'ADVDW_DISABLE_CONNECTIONS', true );` in wp-config.php, or the `advdw_connections_enabled` filter, override the setting.

= WordPress.org =

When you open a changelog tooltip for an available update, the plugin requests that plugin's or theme's details from the WordPress.org API (`https://api.wordpress.org`), exactly as WordPress's own "View details" links do. The plugin or theme slug is sent. Update checks themselves are performed by WordPress core.

To flag abandoned plugins (on by default, and can be turned off under Settings → Telltale Widgets → Updates), the plugin asks the same API about each installed plugin once a week. Only the plugin's slug is sent. Plugins with their own update server are skipped.

When you click "Check WordPress files" in the Security widget, the plugin downloads the official checksums for your WordPress version from `https://api.wordpress.org/core/checksums/`, using WordPress's own function for this. The WordPress version and language are sent.

* Privacy policy: https://wordpress.org/about/privacy/

= Your own site =

To check whether your SSL certificate is valid, whether your debug.log file is publicly downloadable, and for the Security widget's checks (security headers on the home page, the REST API user list, folder listing in the uploads folder), the plugin makes requests to your own site's address. No third party is involved.

= Emails =

Alerts and summaries are only sent if an administrator turns them on, and only to the addresses entered under Settings → Telltale Widgets → Emails & alerts (or the site's admin email). They're sent by your site's own email setup through `wp_mail()`. No other service is involved.

== Installation ==

1. Upload the `telltale-dashboard-widgets` folder to `/wp-content/plugins/`, or install the plugin through the Plugins screen in WordPress.
2. Activate the plugin through the Plugins screen.
3. Visit your Dashboard. WordPress's default widgets are hidden automatically. Use the welcome banner (or Settings → Telltale Widgets) to bring them back or enable the external lookups, then click Save and close.
4. Optionally, run setup (offered on the Plugins screen, or "Run setup" in Settings → Telltale Widgets). It opens in the dashboard's welcome banner, where you can choose alerts, update rules and the rest.

Choose which widgets show in Screen Options, at the top right of the Dashboard, and drag or collapse them just like WordPress's own widgets.

== Frequently Asked Questions ==

= Who can see the widgets? =

Users with the `manage_options` capability (Administrators by default). Change this with the `advdw_capability` filter. Under Settings → Telltale Widgets → Dashboard you can also show the Content, Notes and Notices widgets to other roles. Individual actions such as updating or deleting also require the matching WordPress capability.

= Does the Security widget protect my site? =

No. It's a report: it checks for common problems and explains what to do, but it never changes anything and isn't a firewall or malware scanner. If it finds no security plugin, it suggests some well-maintained free ones.

= Will the activity log fill up my database? =

Not unless you want it to. It's off by default. When on, you choose how long entries are kept and the most entries to keep, and the oldest are removed first. Each entry is around 0.3 KB, so the default of 10,000 entries is about 3 MB. The settings screen shows the log's current size, and you can empty it at any time. Deleting the plugin removes the log's table.

= Why didn't an alert arrive on time? =

Alerts are sent by WordPress's scheduled tasks, which run when someone visits the site. On a quiet site they can run late. The Emails & alerts settings tab warns you when this is happening; a server cron job that calls wp-cron.php fixes it.

= Will delaying updates stop security fixes? =

The delay only applies to plugins and themes you've set to update automatically, and only to automatic updates. You can still install any update straight away from the dashboard. WordPress's own security releases aren't delayed.

= Does maintenance mode affect search engines? =

Visitors get a "back soon" page with the HTTP 503 status and a Retry-After header, which tells search engines the site is only temporarily unavailable. Administrators (or everyone logged in, if you choose) still see the site, and the login page and admin keep working.

= Where does the site tag's "From WordPress's environment type" come from? =

WordPress's `WP_ENVIRONMENT_TYPE` setting in wp-config.php: production, staging, development or local. Production shows as "Live".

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

Deleting the plugin from the Plugins screen removes everything it stored: its settings, notes, update history, the activity log and its table, the notices each user hid and their light/dark choice, the failed-email log, its scheduled tasks and all cached lookups. On multisite this covers every site in the network. Deactivating the plugin stops its scheduled tasks but keeps everything else, so you can switch it back on later.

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

= 1.2.1 =
* New: Copy AI prompt, at the foot of the System Overview. It copies everything Telltale has flagged, written as a prompt to paste into an AI assistant for a plan to fix it. It only goes to your clipboard, leaves out email addresses, and can be turned off in Settings.
* The Notices widget hides itself when there are no notices.
* New: Remove all in the De-bloat widget's Database section, which runs every clean-up listed there in turn.
* New: Clear failed emails in the Email Delivery widget. A successful send after a failure now also marks the failures as fixed, so the widget turns green again.
* Email Delivery now recognises Admin and Site Enhancements (ASE) when its Email Delivery module is on, and shows its SMTP host and From address.
* Plugins that send email through a callback named for SMTP or mail now count as the email handler, even if the plugin's own name doesn't say so.
* WP Mail SMTP errors show the actual message again, instead of a list of numbers.

= 1.2.0 =
* WordPress's own dashboard widgets and Welcome panel can start hidden, and anyone can bring them back in Screen Options.
* New: a Clear button for the error log, in the widget and under Tools → Error Log. It hides everything logged so far without touching the log file, and Show everything brings it back.
* New: the PHP error log and WordPress's debug.log are shown separately when they're different files.
* New: Security widget, a report of login, configuration, file and header checks with recommendations, including a check of WordPress's core files.
* New: Notes widget, with colours, private notes, Markdown and checklists.
* New: activity log (off by default), with your choice of how much to keep.
* New: email alerts for new errors and a large error log, emails for new updates and a weekly or monthly summary, and switches for WordPress's own update emails. All off by default.
* New: update rules: wait before automatic updates, run them at a set time, and choose how WordPress and translations update.
* New: flags for plugins closed on WordPress.org or not updated for two years, and a history of recent updates.
* New: site tag in the toolbar and optionally on the site, maintenance mode, publishing missed scheduled posts, removing the emoji and embed scripts, and a revisions limit.
* New: database clean-up in the De-bloat widget.
* New: live server load and an advanced section with full PHP information and database variables.
* New: optional PageSpeed scores (Google PageSpeed Insights, off by default).
* New: a dashboard column setting, and columns now balance their heights on narrower screens.
* New: show the Content, Notes and Notices widgets to other roles.
* New: optional dark mode, light by default for everyone.
* New: Screen Options on the dashboard is now a visual picker for its widgets.
* New: settings are split into tabs, with a visual setup in the welcome banner, import and export, and WP-CLI commands.
* The file editor and administrator account checks moved from Health Checks to the Security widget.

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
Adds Security and Notes widgets, an activity log, email alerts, update rules, site tags, maintenance mode and more. Everything that sends email or changes how WordPress behaves is off until you turn it on.

= 1.1.0 =
Adds an alpha preview of connections to Telltale Console. It's off by default, so nothing changes unless you turn it on for testing.

= 1.0.1 =
Icons updated to match WordPress's new line icons, plus small fixes.

= 1.0.0 =
Initial release.
