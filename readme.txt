=== Hipform – Healthcare Form Embedder by hipaaform.ai ===
Contributors: hipaaform
Tags: hipaa, forms, healthcare, patient intake, elementor
Requires at least: 6.3
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 1.0.3
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Embed secure, HIPAA-ready forms from hipaaform.ai. Submissions are never stored in WordPress.

== Description ==

Hipform is the WordPress plugin for hipaaform.ai, the HIPAA-ready form service.

Build your form at hipaaform.ai, then place it with the "HIPAA Form" block, the Elementor widget, the WPBakery element or a shortcode.

* Submissions go straight to hipaaform.ai over TLS and are encrypted at rest. Nothing is saved in your WordPress database.
* Connect the plugin to your workspace and pick forms by name, with a live preview in the editor. The plugin warns when a form is a draft or is limited to other websites.
* Agencies can connect a client's site to the client's workspace from their own hipaaform.ai account. The practice sees the connection and can remove it.
* The connection can only list form names. It never sees submissions, so nothing about patients reaches WordPress.
* Works with speed-optimization plugins: WP Rocket, Autoptimize, LiteSpeed Cache and SiteGround Optimizer are told to leave the form's script alone.
* Tools → Site Health and the "Test connection" button explain what stops a form from showing: forms limited to other websites, optimization plugins and cookie banners.
* The form runs in an isolated frame, resizes automatically and reserves its space so the page does not jump.
* UTM parameters and ad-click IDs are captured with each submission. A `hipaaform:submit` browser event and `hipaaform_submit` dataLayer event let you track conversions without exposing answers.

A hipaaform.ai account is required.

== Installation ==

1. Install and activate the plugin.
2. Go to Settings → hipaaform.ai and select **Connect to hipaaform.ai**. Sign in, choose the workspace (agencies choose the client), and approve.
3. Add the **HIPAA Form** block (or the Elementor widget) to a page and choose your form.

Not connecting is fine too: copy the shortcode from the Share tab of your form in hipaaform.ai and paste it into a Shortcode block, for example `[hipaaform id="your-form-id"]`.

== Frequently Asked Questions ==

= Does any patient information pass through WordPress? =

No. The form is served by hipaaform.ai in an isolated frame, and answers go straight there. The plugin's connection can list your forms' names and nothing else.

= Our agency manages the website. Can they connect it? =

Yes. Whoever connects signs in to hipaaform.ai. An agency's people choose which client workspace the site belongs to. The practice's owner sees the connection under Workspace → Connected websites and can remove it.

= The Connect button does not bring me back to WordPress =

In hipaaform.ai, open any form's Share tab, follow "Connected websites", and make a connection key for your site. Paste it under Settings → hipaaform.ai → Connect with a key.

= The page shows the shortcode as text =

WordPress is not running the shortcode. Check that the plugin is active, and that the shortcode is in a Shortcode block (a Code or Preformatted block always shows it as text). Or use the HIPAA Form block instead.

= The form does not show on my site =

Select Test connection under Settings → hipaaform.ai. The most common causes are a form limited to other websites (Share → Allowed websites in hipaaform.ai), a speed-optimization plugin delaying scripts, and a cookie banner blocking the form until visitors accept.

= The form says it is unavailable =

The form is still a draft. Publish it in hipaaform.ai.

== External services ==

This plugin is the WordPress side of hipaaform.ai, a hosted service for healthcare forms, provided by hipaaform.ai. It does nothing without it. It contacts the service at app.hipaaform.ai (or the address set in HIPAAFORM_HOST) in these cases:

* **Showing a form.** On pages with a form, visitors' browsers load the form script (`embed.js`) and the form itself from app.hipaaform.ai. Whatever a visitor enters is sent from their browser to hipaaform.ai, never to WordPress. The address of the page is sent so the form can check it is allowed on this site. For attribution, the page the visitor landed on, its referrer, and UTM parameters and ad-click IDs in its address are sent with a submission.
* **Previewing a form in the editor.** The block, Elementor widget and WPBakery element show the form from app.hipaaform.ai to people editing the page.
* **Connecting the site (optional).** Selecting Connect sends the administrator's browser to app.hipaaform.ai with this site's address. After approval, the site exchanges a one-time code for a connection key. Pasting a connection key sends that key.
* **Listing forms (when connected).** The site sends its connection key to fetch the workspace's form names, status and allowed websites, when an editor opens the form picker or the settings page.
* **Checks.** Tools → Site Health and the Test connection button contact app.hipaaform.ai to see whether it can be reached and whether the connection still works.
* **Disconnecting.** Disconnecting, changing the hipaaform.ai address or deleting the plugin tells hipaaform.ai to revoke the site's connection key.

No information about the site's visitors is sent by WordPress itself, and no submissions are ever sent to or stored in WordPress.

Terms of service: https://hipaaform.ai/terms
Privacy policy: https://hipaaform.ai/privacy

== Changelog ==

= 1.0.3 =
* The plugin is now called Hipform – Healthcare Form Embedder by hipaaform.ai. Nothing else changes: the block, the Elementor widget, the WPBakery element, the [hipaaform] shortcode and your settings work as before.

= 1.0.2 =
* Security: the block's wrapper attributes are used only when they are plain attributes, so nothing else can add markup around a form.

= 1.0.1 =
* Security: text placed between [hipaaform] and [/hipaaform] is ignored. It was added to the page as HTML attributes, so a post's author could add script to it.
* The WPBakery element offers a Form ID box when the site is not connected, and tells apart forms with the same name.
* Page builders no longer ask hipaaform.ai for the form list while visitors load a page.
* SiteGround Speed Optimizer now leaves the form loader alone, and the Complianz setting allows only hipaaform.ai's loader.
* Elementor: an ID typed after disconnecting is used instead of an earlier choice from the list.

= 1.0.0 =
* First release: the HIPAA Form block, Elementor widget, WPBakery element and [hipaaform] shortcode.
* Connect to your hipaaform.ai workspace (or, as an agency, your client's) and choose forms by name, with a live preview and warnings in the editor.
* Works alongside WP Rocket, Autoptimize, LiteSpeed Cache and SiteGround Optimizer; optional setting for cookie banners.
* Site Health checks and a Test connection button.
* On multisite, only network administrators can change the hipaaform.ai address; it can also be pinned with HIPAAFORM_HOST in wp-config.php.
