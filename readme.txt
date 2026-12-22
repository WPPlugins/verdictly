=== Verdictly - Fact Check Verdicts for ClaimReview ===
Contributors: arathergoodidea
Tags: fact check, claimreview, schema, structured data, journalism
Requires at least: 6.6
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Publish fact checks with ClaimReview structured data and show readers a clear, accessible verdict box.

== Description ==

Verdictly is a free plugin for fact-checking organisations and newsrooms. It does two things:

* Adds ClaimReview and MediaReview structured data (JSON-LD) to your fact checks.
* Shows readers a verdict box in the article: the claim, who made it, your verdict and why.

Your editors decide every verdict. The plugin does not fact-check anything itself, and it does not use AI.

= Verdict box =

* Three styles: **Claim card**, **Scale** (every step of your rating scale, with the verdict marked) and **Stamp**.
* Expanded or compact layout, and theme, light, dark or automatic colours.
* Add it with the **Verdictly** block, the `[verdictly]` shortcode, or automatic insertion above, below or inside the content.
* Built to meet WCAG 2.2 AA. The verdict is always text, never colour alone, and every colour in the starter scale passes contrast checks.
* Works in right-to-left languages.

= Your own rating scale =

The plugin starts with a scale of True, Mostly true, Misleading, Partly false, False and Unverified. You can rename, recolour and reorder its verdicts, or add your own verdicts. Verdicts outside the order, such as "Unverified", output no rating value.

= Both editors =

Claims are added in a sidebar in the block editor, and in a metabox in the Classic Editor. Both use the same claim form. A post can hold several claims.

= Structured data =

* ClaimReview for every claim with a verdict, and MediaReview for checks of images, video or audio.
* Joins the Yoast SEO schema graph when Yoast is active.
* Steps aside on posts where Rank Math or All in One SEO already output a ClaimReview, so reviews are never duplicated.

= Moving from Full Fact's ClaimReview plugin =

Posts with claims saved by Full Fact's "Claim Review Schema" plugin keep working. Their claims show in the box and the structured data straight away, and editors can convert them to edit them. Full Fact's data is never changed or deleted.

= About Google Search =

Google stopped showing ClaimReview results in Search in 2025. The markup is still read by Google Fact Check Explorer and by research databases such as Duke Reporters' Lab Fact-Check Insights. This plugin does not promise rich results in Google Search.

= Your data stays yours =

Claims are stored in post meta and can be exported as JSON or CSV at any time. The plugin collects no data, tracks no one, and connects to no outside service.

== Installation ==

1. Install and activate the plugin from Plugins → Add New.
2. Go to Settings → Verdictly. Check your organisation's name, and choose your methodology and corrections pages.
3. Edit a post, open the **Verdictly** sidebar, and add a claim.
4. Insert the **Verdictly** block where the box should appear, or turn on automatic insertion in Settings → Verdictly → Display.

== Frequently Asked Questions ==

= Can a post have more than one claim? =

Yes. Each claim gets its own box and its own ClaimReview. The block and shortcode can show all claims or one.

= Which shortcode options are there? =

`[verdictly claim="2" style="stamp" layout="compact" scheme="dark" heading="Our verdict" heading_level="h3" show="source,explanation" open="1" post="123"]`

Every option is optional. Missing options use the site settings.

= Can my theme style the box? =

Yes. The box uses CSS custom properties such as `--verdictly-bg` and `--verdictly-verdict`, and you can turn off the plugin's stylesheet in Settings → Verdictly → Display.

= Can developers change the structured data? =

Use the `verdictly_schema_nodes` filter. It receives the ClaimReview and MediaReview nodes of a post.

= What happens to my data if I delete the plugin? =

Nothing, unless you turn on "Delete all Verdictly data when the plugin is deleted" in Settings → Verdictly → Import & export.

== Screenshots ==

1. The verdict box in an article, in the Claim card style.
2. Three styles: Claim card, Scale and Stamp.
3. Dark colours and compact layouts.
4. Claims are added in the Verdictly sidebar, and the block previews the box.
5. The claim editor, shared by the block editor and the Classic Editor.
6. The Verdictly metabox in the Classic Editor.
7. The rating scale, with a contrast check for every colour.
8. Display settings with a live preview.
9. The structured data a claim produces, previewed in the claim editor.

== Changelog ==

= 1.0.0 =
* First release.
