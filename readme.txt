=== doCaptcha ===
Contributors: kkilanijrad
Tags: captcha, spam, bot protection, recaptcha alternative, woocommerce
Requires at least: 6.2
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 0.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Privacy-friendly bot protection from Germany for logins, comments, contact forms and WooCommerce. No image puzzles, no tracking cookies.

== Description ==

doCaptcha protects your forms against bots without image puzzles. The visitor's browser solves a small proof-of-work task in the background; your server then confirms the result with the doCaptcha API before the form is processed. doCaptcha is run by Applox GmbH in Germany and hosted in Germany.

Protected forms (each one can be switched on or off):

* WordPress login, registration, lost password and comments
* Contact Form 7 (add the `[docaptcha]` tag to a form)
* WPForms (all forms)
* Gravity Forms (add the "doCaptcha" field from Advanced Fields)
* WooCommerce checkout (classic checkout and block checkout), My Account login and registration
* Elementor Pro forms (add the "doCaptcha" field)

An integration is only loaded when its plugin is active.

Every submission is verified on your server. The plugin never trusts the browser: a missing, reused or forged token is rejected.

= What you need =

A doCaptcha account with a site key and a secret key. The free plan covers 1,000 verifications per month. [See the plans](https://docaptcha.com/pricing).

Agencies that run doCaptcha on many client websites get a partner discount: [Partner program](https://docaptcha.com/partner).

= Switching from reCAPTCHA =

Deactivate your reCAPTCHA plugin (or remove the reCAPTCHA field from your forms), activate doCaptcha, enter the keys and switch on the same forms. Details: [Switch from reCAPTCHA](https://docaptcha.com/switch/recaptcha).

= External services =

This plugin relies on the doCaptcha service of Applox GmbH. It is needed to tell humans from bots.

* **Widget script.** On pages with a protected form, the visitor's browser loads `https://widget.docaptcha.com/v1/widget.min.js`. The widget then talks to `api.docaptcha.com` to fetch and solve a challenge. It sends the technical signals the check needs: the browser's user agent, a hash built from browser properties and interaction timing. The service stores IP addresses only as hashes. The form widget sets no cookies and uses no browser storage.
* **Server verification.** When a protected form is submitted, your server sends the token from the form and your secret key to `https://api.docaptcha.com/api/v1/siteverify`. No form content, no IP address and no personal data of the visitor are sent by the plugin.
* **Test connection.** The "Test connection" button on the settings page sends your secret key and a dummy token to the same endpoint.

Service terms: https://docaptcha.com/terms
Privacy policy: https://docaptcha.com/privacy

The plugin makes no other external requests. The links to the doCaptcha website on the settings page are plain links.

== Installation ==

1. Install and activate the plugin.
2. In the [doCaptcha dashboard](https://app.docaptcha.com/dashboard) create a site for your domain and copy the site key and the secret key.
3. Open Settings > doCaptcha, paste both keys and save.
4. Click "Test connection".
5. Choose the forms to protect. For Contact Form 7 add `[docaptcha]` above the submit button; for Gravity Forms and Elementor Pro add the doCaptcha field.

Until both keys are saved the plugin does nothing, so it can never lock you out of the login page by accident.

== Frequently Asked Questions ==

= What happens if the doCaptcha API is down? =

By default the submission is blocked and the visitor sees "The bot check could not be completed right now". You can change this to let submissions through during an outage (Settings > doCaptcha > When the doCaptcha API cannot be reached). A missing or invalid token is always rejected, whatever this setting says.

= Does it work with page caching? =

Yes. The widget markup contains only your public site key; the token is created in the browser for every visit.

= Can logged-in users skip the check? =

Yes, there is a setting for comments, contact forms and checkout. Login, registration and lost password always show the check.

= Does it protect XML-RPC or the REST API? =

No. The login check applies to wp-login.php. Disable XML-RPC if you do not need it.

= Can I use staging keys? =

Yes. Use the filter `docaptcha_siteverify_url` to point the server check to another endpoint, for example `https://api.docaptcha.dev/api/v1/siteverify`.

== Changelog ==

= 0.1.0 =
* First release: settings page with connection test, WordPress login, registration, lost password, comments, Contact Form 7, WPForms, Gravity Forms, WooCommerce (checkout, login, registration), Elementor Pro forms.

== Upgrade Notice ==

= 0.1.0 =
First release.
