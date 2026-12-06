=== WP Intelligent Code Assistant ===
Contributors:      michael-bertram
Tags:              code, artificial intelligence, interactivity, developer tools, blocks
Stable tag:        1.3.3
License:           GPL-2.0-or-later
License URI:       https://www.gnu.org/licenses/gpl-2.0.html

Interactive Gutenberg code examples with contextual AI assistance and Reader Insights for technical content.

== Description ==

WP Intelligent Code Assistant keeps readers inside technical articles when they need help understanding a code example.

Code Examples can provide contextual reader tools including Explain Code, Explain Line, Ask about this code, and Check Your Understanding. WordPress supplies the surrounding code and tutorial context to the configured AI provider through the WordPress AI Client.

Reader interactions feed into Reader Insights so authors can see where readers request explanations, which lines attract attention, repeated questions, knowledge-check activity, and cross-article Code Example signals.

The plugin uses WordPress-native architecture including Gutenberg, the Interactivity API, the Abilities API, REST endpoints, and the WordPress AI Client.

== Installation ==

1. Upload the plugin to your WordPress plugins directory.
2. Install and configure the required WordPress AI provider/connector for your site.
3. Activate WP Intelligent Code Assistant.
4. Add an Intelligent Code Assistant block or referenced Code Example to an article.
5. Configure the code example and enable the reader assistance features you want to expose.

For development builds, run `npm install` followed by `npm run build`.

== Frequently Asked Questions ==

= Are AI provider credentials exposed to readers? =

No. Reader requests are sent to plugin-owned WordPress REST endpoints. Provider execution happens server-side through the WordPress AI Client.

= Do readers need to log in to use the assistant? =

No. Public reader assistance is designed to work for logged-out visitors. Public endpoints include validation and rate limiting before server-side AI execution.

= What can authors learn from Reader Insights? =

Reader Insights surfaces interaction counts, commonly explained lines, repeated questions, knowledge-check activity, article context, and aggregated Code Example analytics.

== Changelog ==

= 1.3.3 =
* Redesigned the Intelligent Code dashboard. The Overview is now a live dashboard with headline numbers, an interactions-over-time chart, most active articles, most asked questions and snippets that still need an explanation.
* Added a date range filter (7, 30, 90 days or all time) to the Overview, Reader Insights and Code Snippet Insights screens, including each article and snippet detail page.
* Added an interactions-over-time chart and a most asked reader questions list to every insights screen. Questions asked using a suggested question are marked, and new questions record whether they were suggested or typed.
* Added CSV export for articles and reader questions. Cells are escaped so they cannot run as spreadsheet formulas.
* Moved the inline styles on the insights screens into shared CSS so all three screens look consistent.
* Redesigned the Code Assistant modal: accent-coloured header, larger default and expanded sizes, and the page fades around the focused code block.
* Redesigned the suggested questions in Ask about this code.
* New block settings for accent colour, dimming the page, AI suggested questions and your own starter questions.
* New reader controls: light, dark or match-the-code-block theme, text size and a Copy answer button.
* Reorganised the block sidebar into Assistant, Code and Appearance panels, and removed the duplicate post sidebar summary.
* Fixed updated scripts not reaching browsers: the response formatting script is now versioned by file so the bullet fix shows after an update without clearing caches.

= 1.3.2 =
* Fixed automatic updates: previous release packages carried an older version number, so WordPress kept offering the same update.
* Fixed "Ask about this code" failing with "No models found that support text_generation" for visitors.
* Added suggested starter questions to "Ask about this code".
* Added an option to enlarge the assistant panel.
* Fixed run-together and doubled bullets in AI response panels.
* Added an "Intelligent Code" column to the posts and pages lists.

= 1.2.4 =
* Fixed HTML code being incorrectly escaped in code blocks after saving and reopening posts.
* Improved code text normalisation to preserve literal HTML entities and multiline formatting.
* Improved normalisation of legacy code line breaks in the editor and linked snippets.
* Improved consistency when restoring saved snippet content and readiness status.

= 1.1.0 =
* Added contextual frontend AI assistance for code examples.
* Added public reader AI requests with server-side provider execution, validation, and rate limiting.
* Added Reader Insights for articles and reusable Code Examples.
* Added AI-generated editorial interpretation of Reader Insights.
* Added concept-level analytics across articles referencing the same Code Example.
* Added persistent canonical Code Example editing from article references.
* Added floating AI Assistant discoverability and contextual active-block highlighting.
* Refined Reader Insights dashboard, loading states, and frontend interaction feedback.
