=== Monolytics – Session Replay & Surveys ===
Contributors: monolytics
Tags: session-recording, session-replay, survey, website-feedback, user-behavior
Requires at least: 6.8
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.6.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Session recordings and website surveys for WordPress on the Monolytics Free plan. Connect from wp-admin without copying code.

== Description ==

Monolytics is session replay and behavior analytics for WordPress site owners, marketers and agencies. Connect your site from `wp-admin` without copying tracking code, and the Monolytics tracker starts to record visits on your public pages. You then open a visitor recording in the Monolytics replay player to watch that session.

With Monolytics surveys you ask your visitors for feedback on the site itself. Create a survey in the Monolytics dashboard and start it: the Monolytics tracker that the plugin adds to your public pages shows it to visitors. Their answers appear in the survey results in Monolytics, and you can export them as a CSV file.

Start on the Monolytics Free plan: $0, with 25,000 tracked visits a month for one website and a 30-day history of visits and recordings. Paid plans add more tracked visits and websites. See the current plans and limits at https://monolytics.app/pricing/.

The recordings, the replay player, the surveys, their results and the analysis are in Monolytics, the hosted service at `cloud.monolytics.app`. The plugin connects your site to it, adds the tracker to your public pages and opens your Monolytics dashboard from `wp-admin`.

With the plugin installed, a WordPress admin can:

* connect the current site to Monolytics from `wp-admin`
* verify whether the site is connected
* review whether DataLayer event tracking is enabled
* see how many sessions have been tracked for the connected domain in the current billing cycle
* disconnect the site from Monolytics: this ends the site's access to your Monolytics account and stops tracking, but it does not delete the Monolytics domain or historical analytics data
* open the connected Monolytics dashboard in the correct site context
* send plugin error reports to Monolytics through Sentry, only after you turn this on (it is off by default)

= External services =

This plugin connects to Monolytics-hosted services to sign the WordPress admin in to Monolytics, create or reuse the connected site in Monolytics, and fetch canonical domain settings.

The plugin does not contact Monolytics until a WordPress administrator explicitly starts the connect flow from `wp-admin`.

It communicates with:

* `https://api.monolytics.app` for sign-in when you click `Connect Monolytics`, plugin onboarding, connection state, canonical domain settings, and ending the site's access when you disconnect or uninstall the plugin
* `https://cloud.monolytics.app` for the Monolytics login and signup pages the connect flow may show, and for the dashboard that `Open Monolytics dashboard` opens
* `https://cloud.monolytics.app/tracker.js` only after the site is connected and local tracking stays enabled on the public front end

When a site is connected, the plugin may send:

* the current WordPress site URL
* the WordPress site name
* the generated installation and domain identifiers required for the connected setup flow
* plugin setting updates such as the DataLayer interception state
* the site's stored Monolytics refresh token when you disconnect or uninstall the plugin, so Monolytics can end that access

These requests are required so Monolytics can create or reuse the correct connected site and keep WordPress plugin settings aligned with the canonical Monolytics domain configuration.

Service website: https://monolytics.app/
WordPress integration page: https://monolytics.app/integrations/wordpress/
Privacy policy: https://monolytics.app/privacy-policy/
Terms of use: https://monolytics.app/terms-of-use/

The `Service website`, `Privacy policy`, and `Terms of use` links above are the same links the plugin adds to the suggested text of your site's privacy policy.

Error reporting to Sentry is off by default. A WordPress administrator can turn it on with the `Send plugin error reports to Monolytics through Sentry` checkbox on the Monolytics page in `wp-admin`, and turn it off there again at any time. While it is on, and only on a publicly reachable site, an error the plugin meets while connecting to Monolytics, refreshing the connection status, saving analytics settings, or disconnecting from Monolytics is sent to Sentry, the error tracking service Monolytics uses, at:

* `https://o1358954.ingest.us.sentry.io` (Sentry, United States region)

An error report contains:

* the error message and stack trace, with source lines of Monolytics plugin files
* the plugin version
* the WordPress site URL, host, and site name
* the Monolytics installation identifier when the site has one

Sentry service: https://sentry.io/
Sentry privacy policy: https://sentry.io/privacy/
Sentry terms of service: https://sentry.io/terms/

== Installation ==

1. Install `Monolytics – Session Replay & Surveys` from the WordPress.org plugin directory, or upload the plugin zip through the WordPress plugin installer.
2. Activate `Monolytics – Session Replay & Surveys` on the `Plugins` screen.
3. Open `Monolytics` in the WordPress admin sidebar.
4. Click `Connect Monolytics`.
5. Complete the Monolytics login, signup, or Google auth flow.
6. Return to WordPress and confirm the connected status.

== Screenshots ==

1. A visit recording in the Monolytics replay player, with the visitor's journey beside it.
2. A Monolytics survey on a WordPress page. The Monolytics tracker that the plugin adds shows it to visitors.
3. The survey results in Monolytics: the Net Promoter Score and how many visitors gave each score.
4. The Monolytics page in `wp-admin` once the site is connected: the next step to watch visit recordings, the connection status, DataLayer tracking state, sessions tracked, and a link to the Monolytics dashboard.
5. The Monolytics page in `wp-admin` before the site is connected, with `Connect Monolytics`.

== Frequently Asked Questions ==

= Do I need a Monolytics account? =

Yes. The plugin uses a Monolytics-hosted connect flow. You can either log into an existing account or create one during setup.

= What does Monolytics cost? =

The plugin is free. Monolytics itself has a Free plan at $0; paid plans add more tracked visits and websites. See https://monolytics.app/pricing/ for the current plans.

= Where do I watch the session recordings? =

In Monolytics. On the Monolytics page in `wp-admin`, click `Open Monolytics dashboard` to open Monolytics for the connected site.

= How do I show a survey on my site? =

Connect the site with the plugin first. Then create a survey in the Monolytics dashboard for the connected site and start it. The Monolytics tracker that the plugin adds to your public pages shows the active survey to visitors, and their answers appear in the survey results in Monolytics, where you can export them as a CSV file. You do not add survey code to WordPress.

= Does the plugin track all of wp-admin? =

No. The plugin is designed to avoid globally tracking the WordPress admin area by default.

= Does disconnecting or uninstalling the plugin delete my Monolytics domain? =

No. `Disconnect` asks Monolytics to end this site's access to your Monolytics account, removes the connection from WordPress, and stops adding the Monolytics tracker to the site. Uninstalling the plugin does the same and also removes the plugin's settings; on a multisite network it removes them on every site of the network. If a request to Monolytics fails, the plugin still removes the connection from WordPress; during an uninstall on a network, it then stops asking Monolytics for the remaining sites. Neither deletes the Monolytics domain or historical analytics data.

== Changelog ==

= 1.6.0 =

* Pin Sentry release action.
* Reconnect when Monolytics refuses the token refresh.
* Reread the plugin state before each partial state write.
* Revoke access on Disconnect and uninstall, clean every network site.
* Make Sentry error reporting opt-in and disclose it.
* Keep a disconnect another request saved during a status sync.
* Keep the activation redirect out of WP-CLI commands.
* Send grant_type on plugin code exchange and token refresh.
* Add a reproducible WordPress sandbox for plugin snapshots.
* Capture every plugin screen for Parallax and upload check runs.
* Explain plugin screen states in plain words.
* Say plainly when the Monolytics connection is cancelled.
* Describe sign-in, disconnect and links as the plugin works, tested up to WordPress 7.1.
* Describe session recordings and the Monolytics Free plan in the listing.
* Name the plugin Monolytics – Session Replay & Surveys and describe website surveys.
* Show the visit recordings next step once the site is connected.
* Tested up to WordPress 7.2.
* Show session replay and surveys first in the catalog screenshots and banner.
* Outline Monolytics admin menu icon.
* Say a lost connection is no longer connected.
* Name visitor data in the suggested privacy text.
* Gate WordPress.org publication on the tag's Parallax release run.

= 1.1.5 =

* Declares compatibility with WordPress 7.0 after verification.

= 1.1.4 =

* Updates the plugin homepage and public listing links to the current Monolytics WordPress integration page.

= 1.1.3 =

* See the GitHub release notes or `CHANGELOG.md` for the full list of changes in this version.

= 1.1.2 =

* See the GitHub release notes or `CHANGELOG.md` for the full list of changes in this version.

= 1.1.1 =

* See the GitHub release notes or `CHANGELOG.md` for the full list of changes in this version.

== Upgrade Notice ==

= 1.1.5 =

Declares compatibility with WordPress 7.0 after verification.

= 1.1.4 =

Updates the plugin homepage and public listing links to the current Monolytics WordPress integration page.
