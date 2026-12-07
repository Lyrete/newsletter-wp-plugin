=== Newsletter Publisher ===
Contributors: Tommi Alajoki
Tags: newsletter, events, multilingual, gutenberg, shortcode
Requires at least: 6.4
Tested up to: 7.1.5
Requires PHP: 8.5
Stable tag: 0.4.5
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Publish multilingual newsletter issues on your website with configurable layouts, categories, events and appearance.

== Description ==

Newsletter Publisher turns newsletter issues into regular WordPress content. Create events, group them by category, and publish an issue through a shortcode or the Newsletter block. You can also compose and send each issue as email, or export a plain-text or minimal HTML copy for manual sending.

**Content**

* Newsletter issues and events are WordPress custom post types.
* Events have start and end dates, an optional attachment, and a category.
* Issues select events automatically from a date period or use a manual selection.
* Event content stays live: editing an event updates every issue that includes it.
* Saved issues are rendered through a shortcode or block, not a public issue URL.

**Languages**

* Configure any number of languages with their own label, short code, locale and direction.
* Drag languages into order. The top enabled language is used when no language is requested, and missing text falls back down the list.
* Every language is stored the same way: each issue and event has a Content panel with a title and text per language.
* Write descriptions as plain HTML or in the visual editor, switchable on the edit screen.
* Category labels and interface strings can be translated per language.
* Choose site-language mode or show all languages back to back, globally and per content type.
* Optionally hide events that have no translation for the active language.

**Layout and appearance**

* Category ordering and visibility.
* Continuous or per-category event numbering.
* Native accessible accordion with optional single-open behaviour.
* Date formats, date ranges and attachment links.
* Color presets, custom colors, typography, spacing, logo and custom CSS.
* Shortcode and block overrides for issue, language and display mode.

**Email**

* Compose and send each issue from Newsletter → Email.
* Choose which configured languages are included in the email and which one is primary.
* Combine multilingual titles, category labels, event titles and descriptions with configurable separators and optional language labels.
* Plain text by default, with an optional minimal HTML format.
* Preview, copy and download the rendered message for manual sending.
* Sends through `wp_mail()`; install an SMTP or email delivery plugin for reliable transport. Newsletter Publisher does not configure mail transport.

== Installation ==

1. Upload the `newsletter-wp-plugin` folder to `/wp-content/plugins/`.
2. Activate the plugin through the Plugins screen.
3. Open Newsletter → Settings and configure languages, layout, appearance and email defaults.
4. Create events under Newsletter → Events.
5. Create an issue under Newsletter → Newsletter Issues, then place `[nlwp_newsletter]` or the Newsletter block on a page.
6. To send the issue, open Newsletter → Email, choose the issue, review the languages and formatting, then send or export a copy.

== Usage ==

Basic shortcode:

`[nlwp_newsletter]`

Show a specific issue in a specific language:

`[nlwp_newsletter issue_id="123" language="fi" display_mode="site"]`

Available attributes:

* `issue_id` – Issue post ID. Defaults to the latest published issue.
* `issue` – Alias for `issue_id`.
* `language` – Language code. Defaults to the active site language.
* `display_mode` – `site` or `stacked`. Overrides the plugin settings.
* `show_title` – `true` or `false`.
* `show_intro` – `true` or `false`.
* `class` – Additional CSS classes.

The same options are available in the Newsletter block sidebar.

== Frequently Asked Questions ==

= Does this plugin send email? =

Yes. Newsletter → Email composes an issue and sends it with the WordPress `wp_mail()` function. Install and configure an SMTP or email delivery plugin for reliable sending; this plugin does not configure mail transport. You can also copy or download the rendered message and send it manually.

= Which languages are included in an email? =

Each issue can include one or more configured languages. The selected languages are combined into one email, and the primary language supplies the subject, header, footer and interface labels.

= Are issue pages public? =

No. Issues and events are edited in the admin but are not publicly queryable. Output happens through the shortcode or block.

= Can I use translations without a multilingual plugin? =

Yes. Add languages in the plugin settings and fill in the translation fields. If Polylang or WPML is active, the plugin also reads the current front-end language from it.

= What happens when a translation is missing? =

The text falls back to the next language in the order set under Settings → Languages. You can also hide events that lack a translation for the active language.

== Screenshots ==

1. Newsletter settings, languages tab.
2. Issue editor with event selection.
3. Published newsletter with categories and accordion events.
4. Email compose screen with language and formatting controls.

== Changelog ==

= 0.4.5 =
* Changed: The email header is now a branding band built from an image, text and colours instead of raw HTML (Settings → Email → Branding). Each issue can still override it on the compose screen. Headers saved earlier are kept as the header text.
* Added: Header image width presets (Small, Medium, Large, Full width) or a custom width, up to 600 px. The image is embedded in the email like event pictures.
* Added: Header text uses the visual editor, with a font size list.
* Added: Header background and text colours. Links in the header follow the text colour.
* Added: Header position (left, center or right) aligns the image and the text together, and the text goes below or beside the image. Text beside the image moves below it on screens too narrow for both.
* Added: A collapsible preview of the header on Settings → Email that updates as you edit.
* Changed: The header only appears in HTML emails. Plain-text emails no longer include it; the footer is unchanged.

= 0.4.4 =
* Changed: Pictures in HTML emails are embedded in the email instead of loaded from the website, so they show even when the mail client blocks remote images. They are no longer also sent as a separate attachment. Plain-text emails still attach the file.
* Added: HTML emails include the plain-text version too, for mail clients that do not show HTML.
* Changed: The email preview on the compose screen updates as you edit the form; there is no need to save first. "Save and preview" is now "Save".
* Changed: The test email address defaults to your own address instead of the site admin's.
* Changed: The compose screen shows the email as it will look, with the settings and the preview side by side on wide screens. The HTML code is under "HTML source".
* Changed: The mail setup notice only appears when no mail plugin is detected, and can be dismissed. If sending fails, an error notice with the reason appears until it is dismissed or a later email is sent.

= 0.4.3 =
* Added: Temporary Settings → Advanced → "Legacy events" import. Upload the old system's legacy-events.jsonl, review the events in a dialog and import the selected ones. Events imported earlier are recognised and skipped. This will be removed once the old events are moved.
* Fixed: Lines in GitHub release notes containing characters such as "Å" or some emoji were split in the "View details" changelog.

= 0.4.2 =
* Fixed: Updates from GitHub now report the tested WordPress version (from "Tested up to" in readme.txt), so WordPress no longer shows "Not tested".
* Changed: The release check is cached for 10 minutes instead of 12 hours. WordPress's own update schedule decides how often it runs.
* Changed: "Tested up to" is the exact WordPress version the test matrix passed on (7.1.5).

= 0.4.1 =
* Tested with WordPress 6.4 through 7.1.
* Development: `make test-matrix` runs the test suite on every WordPress version from 6.4 to 7.1.

= 0.4.0 =
* Changed: The plain/visual editor choice is now a "Visual editor" switch in the Content box on the event and issue edit screens. It switches instantly without losing unsaved text and is remembered for each user. The site-wide option on Settings → General is gone; users who haven't used the switch yet start with the site's previous choice.
* Added: Image attachments are shown as a picture inside the event instead of a file link, on the website and in HTML emails. A Picture size option in Event details (Small, Medium, Large, Full width, or Show as a link) controls how large it is; existing image attachments show at Medium. Plain-text emails keep the file link.
* Added: Event attachments are sent as files with the newsletter email and the test email. The compose screen lists them with their total size and warns when the email gets large. Turning off "Show attachments" also stops attaching them.
* Added: Updates from GitHub releases. New versions appear under Dashboard → Updates and on the Plugins screen like any other plugin update, "View details" shows the changelog, and "Enable auto-updates" works. Sites on 0.3.1 or older need to install 0.4.0 by hand once.
* Added: Events slide open and closed on the website. Visitors who have reduced motion turned on still get the instant toggle.

= 0.3.1 =
* Removed: The issue date is no longer shown under the title in emails. Event dates are unchanged, and the website still shows the issue date when it is turned on.

= 0.3.0 =
* Changed: All languages are now stored the same way, as translations. There is no default language. The order on Settings → Languages decides which language is used when none is requested, and missing text falls back down that list.
* Changed: Issues and events have one Content box with a title and description per enabled language. Saving no longer erases text in languages that are turned off.
* Added: Choice between a plain HTML editor and the visual editor for descriptions (Settings → General). The visual editor turns repeated line breaks into paragraphs.
* Added: Drag-and-drop ordering of languages on Settings → Languages.
* Added: Categories can be deleted from Settings → Categories. Events in a deleted category can be moved to another category or left without one. The table also shows how many events each category has and has label fields for every language.
* Added: Emails start with a numbered list of events, grouped by category. HTML emails use horizontal lines between sections.
* Added: Email languages are a drag-and-drop checklist, and the top checked language is the primary language.
* Added: Global email header and footer (Settings → Email, HTML allowed), which each issue can override on the compose screen.
* Changed: The website layout now defaults to a classic look with collapsible events, and the Layout settings tab is more compact.
* Removed: Language labels such as "EN:" in emails and in back-to-back (stacked) mode, and the related settings.
* Fixed: Extra blank lines in emails from Windows line breaks, and differences between email and website formatting.
* Fixed: "Hide events without a translation" now also applies to the first language in the order.
* Fixed: Browsers now load updated plugin CSS and JavaScript right after an update.
* Upgrade: A one-time migration copies existing titles, descriptions and category names into the old default language's translations. It never overwrites existing translations, and that language moves to the top of the language order.
* Development: A PHPUnit test suite runs in GitHub Actions on WordPress 6.4 and latest, and releases are only built when it passes. Mailpit captures local test email.

= 0.2.0 =
* Added per-issue email composition, preview, send, copy and download.
* Added configurable email languages, primary language and multilingual title/description formatting.
* Added email sender settings, per-issue recipients, test sends and send history.
* Refactored shared content building so the website and email renderers use the same data.
* Email is sent through `wp_mail()` and requires an external SMTP or email delivery plugin.

= 0.1.0 =
* Initial website-side release: issues, events, categories, multilingual content, shortcode and block.

== Upgrade Notice ==

= 0.3.0 =
Content storage changes: all languages are stored as translations and the old default language setting is replaced by the language order. Existing content is migrated automatically on the first admin page load. Back up your database before updating.
