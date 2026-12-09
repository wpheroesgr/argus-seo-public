=== Argus SEO ===
Contributors: wp-heroes
Tags: seo, metadata, woocommerce, ai, content optimization
Requires at least: 6.5
Tested up to: 6.9.4
Requires PHP: 8.2
Stable tag: 1.7.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Argus SEO delivers smart SEO analysis, metadata workflows, and optional AI-assisted suggestions directly inside wp-admin.

== Description ==

Product page: https://wpheroes.gr/plugins/argus-seo/

Argus SEO combines local on-site analysis and metadata workflows with standalone native SEO. It can instead act as an assistant alongside recognized SEO plugins.

It helps site owners with:

* Argus SEO score and issue discovery
* Meta title and description suggestions
* Page, post, product, category, and brand metadata workflows
* Suggestions center, scan history, local logs, and debug diagnostics
* Metadata migration from supported SEO plugins
* Native titles/descriptions, same-origin canonicals, additive robots controls and WordPress core sitemap filtering
* Open Graph/Twitter metadata and factual WebSite/WebPage/Article structured data for eligible public contexts
* Optional extra AI analysis with an explicitly saved provider, matching model, personal key and scan consent

Argus SEO does not require an external AI account for its core scans, recommendations, editor panels, logs, or diagnostics.

SEO integration scope: AIOSEO Lite 5.0.5.1 post title/description support is gated to that version and edition. Apply in the separate Suggestions screen; raw editor fields are not resolved previews. Pro and individual taxonomy overrides remain unavailable. Multiple detected SEO providers and detection-only SureRank, Slim SEO, Squirrly or SmartCrawl disable Argus writes/imports and native frontend output. Blank/template provider fields are not evaluated as rendered metadata.

Native output is suppressed when a recognized SEO owner is active. Mode transitions do not copy/delete metadata; native values remain dormant in assistant mode. Use assistant-only mode for unknown theme/MU/custom SEO output: universal detection is not possible. Canonical overrides must be same-origin; any custom canonical excludes the source from the core sitemap, even a self-canonical. Noindex excludes items too; sitemap exclusion alone does not prevent indexing. Core sitemap enablement and existing robots restrictions remain authoritative. Social images require public same-origin media. Argus does not replace WooCommerce Product schema or invent ratings/offers.

The declared minimums are WordPress 6.5 and PHP 7.4, not certification of every runtime/theme combination. Exact installed-package and minimum-runtime QA remain release gates. Native output is a bounded baseline, not complete SEO-suite parity, comprehensive structured-data validation or a ranking/rich-result guarantee. AI reasons over supplied data, not live web search or competitor crawling.

The plugin is inspired by Argus, the all-seeing guardian of Greek mythology.

== External services ==

Optional AI analysis can contact OpenAI (https://api.openai.com/v1/responses), Google Gemini (https://generativelanguage.googleapis.com/v1beta/models/) or Anthropic (https://api.anthropic.com/v1/messages). Simple Scan stays local. Smart Scan/Full AI Review requires an explicitly saved provider, matching available model, personal nonblank API key and per-scan AI consent or separately enabled scheduled AI. Requests can send eligible public post/page/product text snippets, URL/ID/type, modification time, metadata, findings and product type/categories, but not separate SKU/price/stock fields. Auto or default-only configuration does not authorize external analysis; no provider/model is silently substituted. Retired/unknown models are blocked locally; explicit deprecated selections warn and remain subject to provider access/routing changes. Connection tests send the selected model, credential and a synthetic OK prompt, not site content; charges can apply.

Review provider agreements before use:
OpenAI terms: https://openai.com/policies/services-agreement/
OpenAI privacy: https://openai.com/policies/privacy-policy/
Gemini terms: https://ai.google.dev/gemini-api/terms
Google privacy: https://policies.google.com/privacy
Anthropic terms: https://www.anthropic.com/legal/commercial-terms
Anthropic privacy: https://www.anthropic.com/legal/privacy

Planner cost/workload estimates are informational, not actual usage. Per-scan attempt limits and request locks are not account/daily financial caps. Provider billing, free availability and real response behavior are not guaranteed or certified by mocked tests.

Keys are stored in the WordPress database without application-level encryption. Public content can still contain personal data; review it before enabling AI. Protected/unpublished content is excluded. Provider/account terms govern remote handling; this plugin does not accept agreements for you. See the public repository README for AI data handling.

== Installation ==

1. Upload the `argus-seo` folder to `/wp-content/plugins/`.
2. Activate the plugin through the WordPress admin.
3. Open `Argus SEO` from the admin menu.
4. Configure scan mode, scan schedule, and site preferences.
5. Run the first local scan from Scan History. Leave external AI unchecked until you have reviewed content and provider terms.
6. If another SEO plugin is already in use, run the metadata import before deactivating it.

== Frequently Asked Questions ==

= Does the plugin work without an AI account? =

Yes. Simple Scan and the core metadata workflows work without external AI credentials.

= Does this plugin use third-party services? =

Yes, only after explicit per-scan AI consent or separate scheduled-AI opt-in, with an explicitly saved provider, matching available model, personal key and AI-capable scan mode. Auto does not authorize external analysis. Dashboard/settings page loads stay local. The connection-test button also sends a synthetic prompt. Simple Scan does not send content.

When AI-assisted features are enabled, selected content from the current site can be sent to one of these services:

* OpenAI: [https://openai.com/policies/privacy-policy](https://openai.com/policies/privacy-policy)
* Google Gemini API: [https://policies.google.com/privacy](https://policies.google.com/privacy)
* Anthropic Claude API: [https://www.anthropic.com/legal/privacy](https://www.anthropic.com/legal/privacy)

Review the External services section above before enabling a provider. Page loads are not a per-request confirmation step.

= Does the plugin collect tracking or telemetry data? =

No. Argus SEO does not send usage tracking or telemetry by default.

= Can it work with another SEO plugin? =

Yes. Argus SEO can work alongside supported SEO plugins such as Yoast SEO, Rank Math SEO, SEOPress, and The SEO Framework, plus the narrowly gated AIOSEO Lite adapter described above. Imports are explicit and scoped; review supported fields before switching. It does not promise compatibility with every SEO plugin or edition.

= Is WooCommerce supported? =

Yes. Argus SEO includes product-aware auditing and SEO workflows for products, product categories, and supported brand taxonomies.

== Changelog ==

<!-- ARGUS:CHANGELOG:START -->
= 1.7.0 =

* Add custom structured data to individual entries and use Argus branding across the plugin.
* Add a JSON-LD field for posts, pages and supported public custom post types. Invalid JSON shows an inline error and preserves the saved value.
* Output the custom JSON-LD once per entry alongside the automatic schema when native schema is enabled.
* Rename the editor panel to Argus Assistant and update the name throughout the admin interface and diagnostics.

= 1.6.1 =

* Update the Stoa artwork and Kirke module card.
* Include Kirke in the group illustration and link the card to its installed plugin folder.

= 1.6.0 =

* Add evidence-based AI editorial review, editor actions and background batches to Argus SEO.
* Show separately scored AI reviews with source quotes, priorities and reasons. Local technical scores and findings remain independent.
* Preview the data in the editor before authorizing a request. Compare current and proposed metadata and apply each field separately, with checks for changed inputs.
* Process selected pages in background batches with saved progress, pause, cancellation and resume. Count optional retries toward the original request limit.
* Filter restricted text from titles, excerpts and metadata. Recheck the approved evidence before dispatch and hide saved reviews when visibility or edit access is revoked.
* Keep existing scan history through an additive schema update. AI requires an explicitly selected provider and model, a personal key and consent.

== Upgrade Notice ==

<!-- ARGUS:UPGRADE_NOTICE:START -->
= 1.7.0 =

Add custom structured data to individual entries and use Argus branding across the plugin.
<!-- ARGUS:UPGRADE_NOTICE:END -->
