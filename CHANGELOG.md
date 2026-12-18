# Changelog

## 2.1.2

- Reader Insights can now be saved on tutorials and workshops from the Learning Resources plugin (types that are not registered are skipped). Added the `intelligent_code_assistant_reader_insights_post_types` filter to change the list.

## 2.1.1

- Fixed block styles being cached from the previous release (the block stylesheet was served with a fixed version number), which left code blocks uncollapsed on the front end and misaligned in the editor after updating. The block version now matches the plugin version.

## 2.1.0

- Added a Settings screen (Intelligent Code > Settings): turn visitor AI ("Ask about this code" and suggested questions) and reader analytics on or off, and delete analytics older than a chosen number of days. New installs start with both off; existing sites keep their current behaviour. When visitor AI is off, the Ask option is hidden from visitors and the endpoints refuse them; editors are unaffected.
- Added suggested privacy policy text under Settings > Privacy.
- Now requires WordPress 7.0 (the AI Client); tested up to 7.1.
- Code Snippets are non-public by default again (use the `intelligent_code_assistant_code_snippet_public` filter to change it).
- A second copy of the plugin installed under another folder no longer causes a fatal error; the first one loaded wins.
- Fixed "Ask about this code", suggested questions, analytics and mark-complete on sites that are in a subdirectory or use plain permalinks: the front-end scripts called a hardcoded `/wp-json/` address. They now use the REST address the page advertises in its head.
- Removed the legacy "Code Assistance" editor sidebar (`assets/post-assistance.js`). It duplicated the article workspace and toolbar button, and called the pre-migration `ica_code_example` post type, which returns "No route was found".
- Renamed the plugin's display name from "WP Intelligent Code Assistant" to "Intelligent Code Assistant". The folder and text domain are unchanged.
- Renamed the block namespace from `wpe/` to `ica/` (`ica/intelligent-code-assistant`, `ica/code-header`, `ica/code-content`) and the matching CSS classes and Interactivity store, so the plugin no longer uses a WP Engine-style prefix. Existing posts and Code Snippets are rewritten once automatically the first time an administrator opens wp-admin after updating; until then, the front end renders old content correctly. Code that referenced the old block names or `wp-block-wpe-*` classes needs updating.
- WordPress.org readiness: the GitHub updater is now optional (`includes/github-updater.php` is loaded only if present) and is left out of the directory build together with the `Update URI` header.
- Prism.js is used from `assets/vendor/prism/` when present, falling back to cdnjs otherwise. Run `bin/vendor-prism.sh` to bundle it; `bin/build-wporg.sh` refuses to build without it and strips the CDN fallback.
- Added `uninstall.php`: deleting the plugin drops the analytics table, options and plugin transients. Posts and Code Examples are kept.
- readme.txt now includes the required compatibility fields and sections on AI provider use, stored analytics, rate limiting and third-party code.
- Stopped tracking `node_modules/` in git (it was already listed in `.gitignore`). Clones are much smaller; run `npm install` to restore dependencies.
- Removed the unused canvas-confetti script that was loaded from a CDN on every front-end page.
- Prism.js (syntax highlighting) now loads only on pages that render an Intelligent Code block, instead of every front-end page. Return `false` from the `intelligent_code_assistant_load_prism` filter to load your own highlighter.
- New filter `intelligent_code_assistant_code_snippet_public` (default `true`, so behaviour is unchanged). Return `false` to make Code Examples non-public: they then stay out of sitemaps, site search and `?code_snippet=` URLs.

## 2.0.0

- Redesigned the Intelligent Code dashboard. The Overview is now a live dashboard with headline numbers, an interactions-over-time chart, most active articles, most asked questions and snippets that still need an explanation.
- Added a date range filter (7, 30, 90 days or all time) to the Overview, Reader Insights and Code Snippet Insights screens, including each article and snippet detail page.
- Added an interactions-over-time chart and a most asked reader questions list to every insights screen. Questions asked using a suggested question are marked, and new questions record whether they were suggested or typed.
- Added CSV export for articles and reader questions. Cells are escaped so they cannot run as spreadsheet formulas.
- Moved the inline styles on the insights screens into shared CSS so all three screens look consistent.
- Fixed the bullet formatting fix not appearing for visitors and logged-in users who had the old script cached. The formatting script and the Reader Insights admin assets were loaded with a fixed version number, so browsers and page caches kept serving the old files after an update. They now change version whenever the files change.
- Reorganised the block sidebar into three panels: Assistant (status, AI suggestions, your own starter questions), Code (auto-fill, filename, language, highlight, line numbers) and Appearance (theme, compact, height, font size, accent colour, dim page).
- Removed the duplicate readiness summary from the post sidebar. Each snippet card in the Code Assistant workspace now has an "Edit Code Example" link instead. Removed the unused Reader Insights sidebar panel file.
- Fixed "Explain selected line" showing in the assistant menu before a line was selected.
- Restyled the Code Assistant modal: accent-coloured header, blue-tinted panel, larger default size (about 520px) and a roomier expanded size (about 880px).
- The rest of the page now fades while the assistant is open, leaving the focused code block bright. Press Escape to close the assistant.
- Redesigned the suggested questions in "Ask about this code" as accent chips, distinct from the knowledge check answers.
- New block settings: accent colour and dim the page on/off (Appearance), and AI suggested questions on/off and your own starter questions, up to three, shown instead of AI suggestions (Assistant).
- New reader controls in the assistant header: light, dark or match-the-code-block theme, text size, and a Copy answer button on Ask answers. Choices are remembered in the browser.

## 1.3.2

- Fixed automatic plugin updates. The v1.2.9, v1.3.0 and v1.3.1 release ZIPs shipped with an older plugin header than their tag, so WordPress kept offering the same update after installing it. Plugin header, `package.json`, `package-lock.json` and the readme stable tag are now all 1.3.2.
- The release workflow now fails if the pushed tag does not match the plugin header, `package.json` or the readme stable tag.
- Fixed "Ask about this code" failing for visitors with "No models found that support text_generation" when using the WP Engine AI Connector.
- Added 2-3 suggested starter questions to "Ask about this code", generated on first use and cached.
- Added an expand option that makes the assistant panel larger without going full screen.
- Fixed run-together and doubled bullets in the "Explain this code" and Ask panels.
- Added an "Intelligent Code" column to the wp-admin posts and pages lists showing whether each post contains Intelligent Code blocks, and how many, including blocks nested in other blocks or pulled in through synced patterns.

## 1.2.3

- Align plugin, npm package, lockfile, and WordPress readme version metadata for the next release.
- Automate creation of the GitHub release when a version tag is pushed, then attach the built plugin ZIP.

## 1.1.0

- Added contextual frontend AI assistance for code examples: Explain Code, Explain Line, Ask about this code, and Check Your Understanding.
- Added a hardened public reader AI boundary with server-side provider execution, validation, request-size limits, same-site checks, privacy-preserving rate limiting, and normalized provider errors.
- Added Reader Insights for article-level interactions and reusable Code Examples.
- Added concept-level Code Example analytics across multiple articles.
- Added AI Editorial Insights based on deterministic reader analytics.
- Preserved canonical/reference Code Example identity and canonical editing from article references.
- Added the floating frontend AI Assistant with discoverability reminders, reduced-motion support, and contextual Code Example highlighting.
- Refined Reader Insights dashboard hierarchy, loading/generating states, tables, metrics, and AI surfaces.
- Updated the build configuration so all block source assets, including the floating assistant, are compiled into tracked production assets.
