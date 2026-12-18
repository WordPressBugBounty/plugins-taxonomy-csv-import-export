=== WP Taxonomy Manager – CSV Import, Export & Bulk Term Tools ===
Contributors: rlorakib, auvrenthstudio
Author URI: https://rlorakib.wp-taxonomy-manager.com/
Plugin URI: https://wp-taxonomy-manager.com/
Tags: csv import, csv export, taxonomy, custom taxonomy, bulk import
Requires at least: 6.0
Tested up to: 7.2
Requires PHP: 8.0
Stable tag: 2.8.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Manage taxonomies and terms with CSV import/export, bulk editing, safe delete with undo, history, quality audit, redirects, and user transfers.

== Description ==

**WP Taxonomy Manager** brings taxonomy setup, term maintenance, and CSV transfers into one WordPress admin workspace. Work with categories, tags, WooCommerce product taxonomies, and custom taxonomies that your account can manage. Optional add-ons, such as Post Order, Auto Links & Term Cloud and MCP Abilities, are switched on from the Add-ons screen and stay hidden until you do.

= Video tutorial =

See how to import and export WordPress categories and tags from CSV:

https://www.youtube.com/watch?v=fFs29XtRRjA

= Website and documentation =

* **Live website:** [wp-taxonomy-manager.com](https://wp-taxonomy-manager.com/) - see the features, screenshots, and latest updates.
* **Documentation:** [Setup and feature guides](https://wp-taxonomy-manager.com/docs/) for every screen, including CSV import and export.
* **Pro plans:** [Compare plans and pricing](https://wp-taxonomy-manager.com/pricing) for the Pro tools listed below.

= Free features =

* **CSV term export** - Download term names, slugs, descriptions, parent slugs, and custom links from a selected taxonomy.
* **Export preview** - Review the selected terms in the admin before downloading a file.
* **Export filters** - Narrow exports by empty state, name, parent, or term count.
* **CSV term import** - Create new terms from CSV and skip existing names or slugs. Parent rows are created before their children wherever they appear in the file, and equal names can be imported under different parents.
* **Spreadsheet-friendly CSV** - Comma, semicolon, and tab-separated files are detected automatically, and UTF-16 or Windows-1252 files saved by Excel are converted to UTF-8.
* **Term paths** - Describe a hierarchy in one column, such as "Clothing > Men > Shirts"; missing parent terms are created.
* **Import undo** - Review the last five CSV imports and undo one. Undo previews every term first and keeps terms that are now in use.
* **Term icons** - Give any term an icon (a Dashicons class such as `dashicons-tag`, or a Font Awesome Free solid class such as `fa-graduation-cap`) on the Add and Edit Term screens, in All Terms, and in the term list. Show it on your site with the `[taxocsie_term_icon]` shortcode, or turn on the setting to add it before term names in post term lists, the Categories widget and the Tag Cloud widget. Icons also show on the Academy LMS course category screen.
* **Visual column mapping** - Match source CSV columns to import fields and ignore columns you do not need. Pro adds your Field Builder fields (for example an icon) as extra import destinations.
* **Custom taxonomy builder** - Register hierarchical or non-hierarchical taxonomies and attach them to selected post types without code.
* **Term creation** - Add terms from the plugin workspace, including an AJAX form for quick creation.
* **All Terms workspace** - Browse, edit, and delete terms from one admin area, with bulk deletion for selected terms.
* **Inline mass editor** - Search and page through terms, then update names and slugs in place.
* **Custom term links** - Point a term to an internal or external HTTP(S) URL through the term form or a CSV column.
* **Term redirects** - Record same-site archive URL changes and redirect old 404 URLs to the current term URL. Merged terms also redirect to the surviving term; admins can review and remove rules. Requires path-based permalinks.
* **Unused term cleanup** - Preview terms with no content relationships or children, delete up to 50 selected terms after confirmation, and restore them from cleanup history with new IDs.
* **Demo term generator** - Create sample terms for development or content planning.
* **Keyword auto tagging** - Assign existing taxonomy terms to published posts when configured keywords match.
* **User CSV transfer** - Export users by role, then import new accounts or update existing users' profile details. Password hashes and user meta are left out unless you tick them; a file that includes them should be stored securely.
* **Post Order add-on** - Switch it on in Add-ons to order the posts of a category: type an order number, rename titles in place, or move posts to the Trash. The post editor's Order field fills in the next number for the chosen category. Show the result with the `[taxocsie_ordered_posts]` shortcode or the Ordered Posts block. Drag and drop is Pro.
* **Data Manager overview** - Illustrated cards explain export, import, bulk edit, term ordering, and user transfers before you pick a task.
* **Dashboard and settings** - View term and activity counts, recent CSV imports, and a getting-started checklist with a sample CSV, and adjust the plugin's available options.
* **Review before delete, with restore** - Deleting a term opens an impact review first (items using it, child terms, the archive URL that stops working). Nothing is deleted until you confirm, and a deleted term can be restored from its snapshot.
* **Slug change review** - See the old and new archive URLs, clashes and redirects before a slug change is saved.
* **History with undo** - One list of term edits, bulk edits, moves, deletes, restores, merges and cleanups, with filters, a CSV download, and undo for edits and moves.
* **Header search** - Press `/` or use the search button in the plugin header to find pages, settings, Data Manager actions and terms.
* **Quality Audit add-on** - A read-only health check per taxonomy for duplicate names, broken hierarchy, unused and very large terms and more, with instant filters, a sortable table and ignore. Off by default; switch it on in Add-ons.
* **Auto Links & Term Cloud add-on** - Off by default; switch it on in Add-ons. Set it up in four guided steps (Link words, Term cloud, Related posts, Check & results) with Back and Next and a Save button in one footer. Related posts and several sets of settings are Pro.
* **Auto Links: link words** - Turn words in posts into links to their category, tag or custom term, or to keyword and URL pairs you choose. Links are added when a post is shown; post content is never rewritten. A five-step wizard groups the options (terms, content types, matching, limits, link behaviour, safe areas) and ends with a review you can edit step by step. Supports whole-word or word-beginning matching (useful for Bengali and other inflected languages), links per post and per target, minimum posts per term, new tab, nofollow, a CSS class and hover text, and links in excerpts, titles and chosen custom fields. Keep text unlinked by heading, HTML element, CSS class or ID, block or shortcode. Each post can always or never link, each term can be kept out, and terms can have extra keywords (on the term screen or in an `auto_link_keywords` CSV column).
* **Auto Links: term cloud** - Show your most used terms with the `[taxocsie_term_cloud]` shortcode, the Term Cloud block or a classic widget. A builder on the page lets you pick the taxonomy, cloud or list, order, size, colours and counts, shows a live preview, and gives you the shortcode with a Copy button. Tick "Only terms of the current post" (or add `current_post="1"`) to show just the terms the post being read has.
* **Auto Links: check & results** - See which links a post would get without changing anything, and optionally count clicks on the links (no visitor data is stored).
* **MCP Abilities add-on** - Off by default. Needs WordPress 6.9 or later and the WordPress MCP Adapter plugin (or WooCommerce with its MCP feature on). Choose any post type or taxonomy on the site, including ones from other plugins or the theme, and AI agents such as Claude or ChatGPT can read it through MCP: list and get posts with their content, terms and shared custom fields, and list and get terms. Each row shows whether another plugin already provides abilities for it.
* **AI Command** - Under MCP Abilities. Pick a shared post type or taxonomy and type a request in your own words, such as "which terms have no posts?". The AI provider connected to WordPress carries it out with that item's abilities only and shows every step it took. It only reads unless you tick "Allow changes".

= CSV fields =

The Free term CSV needs a 'name' or 'term_path' field and supports 'slug', 'description', 'parent_slug', and 'custom_link'. A parent slug can match an existing term or another row in the same file. Import accepts .csv or .txt files with CSV content.

= Pro features =

Pro features require an eligible license or trial.

* **Advanced CSV Import** - Preview row-level errors and warnings, check hierarchy, and choose create-only, update-only, or combined imports. Apply prepared rows in bounded background batches, resume paused jobs, and download row-level error reports.
* **Import presets** - Save per-user column mappings and choose which mapped fields may update existing terms.
* **XLSX and JSON transfers** - Import and export taxonomy terms in Excel and JSON formats.
* **Term images** - Add or replace Media Library images on term screens and in All Terms, import images from public URLs, include image URLs in CSV exports, and display images with a shortcode or the Term Image block. Works with WooCommerce product category thumbnails and Academy LMS course category images.
* **Term icon CSV transfer** - Export the icon of each term in an `icon` column and import it back, in the standard import, Advanced Import, dry-run preview and import presets.
* **Term ordering** - Order siblings within each parent group, browse large groups 100 terms at a time, and save in bounded batches. Optionally apply that order to frontend term queries that use WordPress's default sort; explicit query sorts are preserved. Drag a term onto a sibling or a breadcrumb to move it under another parent; the old URLs get redirects. Settings let you show the same order in admin term lists (Admin sort), limit ordering to administrators, and hide the taxonomies of chosen post types from the ordering screen. Polylang language taxonomies, WooCommerce attribute taxonomies and the Co-Authors Plus author taxonomy keep their own order.
* **Duplicate term management** - Find normalized-name duplicates and read-only similar-spelling or initials suggestions, inspect merge impact, merge with confirmation, and restore from the audit history. Scans the whole taxonomy (up to 50,000 terms) and can be narrowed with a keyword. Merge many keyword matches into one destination term in a single job, each with its own undo. Successful merges can create a redirect from the removed term's old archive URL; turn this off if another plugin manages your redirects.
* **Scheduled remote CSV sync** - Import a bounded remote CSV on a schedule with optional Basic or Bearer authentication and a recent-run log; requires Action Scheduler.
* **Custom term fields** - Define text, color, image, select, and URL fields and display saved values with a shortcode or the Term Field block.
* **Post Order drag and drop** - Drag posts into place, sort a whole category in one click (A-Z, Z-A, newest, oldest, reverse), and undo the last change.
* **Bulk Assign add-on** - Select many posts and add, remove, or replace their terms in one step, with undo for one hour.
* **Term Meta Transfer** - Preview, export, and import Pro Field Builder fields (columns named `field:key`, for example `field:icon`) and registered scalar metadata for existing terms. Add your own keys (such as the Voxel theme's `voxel_icon`) under Settings > Custom term meta keys to get `meta:<key>` columns. Empty `meta:` cells are skipped and never erase a stored value. Supported ACF taxonomy fields require active ACF and the ACF Term Fields add-on.
* **Term Maintenance** - Preview bulk term-field changes or copy and move terms between compatible taxonomies, with bounded batches and a conflict-aware restore window.
* **AI auto tagging** - Suggest existing taxonomy terms through any configured WordPress AI Client text provider. Requires WordPress 7.0 or later and a provider API key; WooCommerce is not required.
* **Quality Audit rules and report** - Naming rules (longest name, capitalization, forbidden characters, required description and fields), a CSV report, and an optional weekly email with issue counts only.
* **Site Compare add-on** - Download a taxonomy manifest on each site, upload the other site's file, and see missing, extra, renamed and moved terms. Read-only; the sites never connect.
* **Multilingual QA add-on** - A read-only check of translated terms in WPML or Polylang: terms with no language, missing translations, mismatched parents, and differing descriptions or fields. Filter by severity, issue type or search, and page through the results.
* **Auto Links: related posts** - Suggest posts that share the most terms, automatically after the content of chosen post types, or with the `[taxocsie_related_posts]` shortcode or the Related Posts block. Choose the heading, number of posts, taxonomies to match, featured image, date and excerpt length.
* **Auto Links: several sets** - Keep more than one set of Auto Links settings, each with its own terms, content types and limits. Free includes one default set.
* **Linked terms** - Link a term to other terms in the same taxonomy on its edit screen. When the term is added to a post, the linked terms are added too (A to B to C follows the chain). Links work one way, and removing a term never removes the ones it added.
* **MCP write abilities** - Let AI agents, and AI Command with "Allow changes", create, update and delete posts (to the Trash unless forced) and terms, and add, remove or replace terms on posts. Every action runs as the signed-in user and checks that post type's or taxonomy's own permissions. The default term cannot be deleted, and term edits are recorded in History.
* **WooCommerce term visuals** - Show brand logos and global attribute color or image swatches when WooCommerce is active.

= Who can use it? =

WP Taxonomy Manager is useful for site administrators moving term data between sites, content teams maintaining large term libraries, developers creating taxonomies, and WooCommerce stores organizing product terms.

== Installation ==

1. Upload the plugin folder to `/wp-content/plugins/` or install via **Plugins → Add New**
2. Activate through the **Plugins** screen
3. Open **WP Taxonomy** in the left admin menu


== Screenshots ==

1. Dashboard with term and activity totals, quick actions, and recent CSV imports.
2. Preview the categories, tags, or custom taxonomy terms before downloading the export.
3. Map CSV columns to term fields; comma, semicolon, and tab files are detected automatically.
4. Search and manage terms from the All Terms workspace.
5. Review an import before undoing it; terms now in use are kept.

== Frequently Asked Questions ==

= Which taxonomies are supported? =
Built-in categories and tags, plus custom taxonomies registered by a theme or plugin, including WooCommerce product taxonomies when WooCommerce is active. Your account must have permission to manage the selected taxonomy.

= Can I import terms with parent-child relationships? =
Yes. Include a parent_slug column, or a term_path column such as "Clothing > Men > Shirts". The Free importer creates parent rows before their children wherever they appear in the file; a term_path also creates missing parents. Pro Advanced Import also checks hierarchy during preview.

= Can I undo a CSV import? =
Yes, for the last five Free CSV imports. Open **Data Manager > Import** or the Dashboard, choose **Review undo**, and check the preview. Undo deletes only terms that import created and keeps any term that is now assigned to content, is a default term, or has child terms from elsewhere. Existing terms that the import skipped are never changed.

= My spreadsheet saved the CSV with semicolons. Will it import? =
Yes. The Free importer detects comma, semicolon, and tab separators from the header row, and converts UTF-16 ("Unicode text") and Windows-1252 files to UTF-8. Other legacy encodings should be saved as "CSV UTF-8" first.

= Does this work with large CSV files? =
CSV imports are subject to the upload, memory, and execution limits configured on your WordPress server. Pro Advanced Import enforces its configured file-size and row limits, processes prepared rows in bounded background batches, and can resume paused or stalled jobs within the job lifetime. Resume is best effort if a process stops between a term write and its saved progress.

= Can I give terms an icon and import it from CSV? =
Yes. Every term has an Icon field. Enter a Dashicons class (`dashicons-tag`) or a Font Awesome Free solid class (`fa-graduation-cap`; `fa-solid` is added for you). Showing icons, editing them and the term list column are free. Importing and exporting icons in CSV files, with an `icon` column, is a Pro feature. Font Awesome Free solid icons are bundled; Font Awesome Pro, regular or brands icons need to be loaded by your theme.

= Where do term icons show on my site? =
Use the `[taxocsie_term_icon taxonomy="category" term="news"]` shortcode anywhere. Turn on **Term icons** in Settings to add them before term names in a post's category and tag lists, the Categories widget and the Tag Cloud widget. Dropdown category lists cannot hold an icon.

= Can I import and export taxonomy term images? =
Yes, with Pro. Add an `image_source` column containing a public HTTP or HTTPS image URL. Import downloads the image into the WordPress Media Library and generates attachment metadata. Export can include the resulting Media Library source URL. WooCommerce product category thumbnails and Academy LMS course category images are supported. If an image URL cannot be downloaded, the term is still saved and the error is reported.

= Can a taxonomy term link to a custom page or external website? =
Yes. Enter a Custom Link while adding or editing any taxonomy term, or supply a `custom_link` CSV column. WordPress-generated term links then use that HTTP(S) URL. The feature can be disabled without deleting saved links from WP Taxonomy Manager Settings.

= What happens to a term's old URL after I change its slug or merge it? =
With path-based permalinks, the plugin records the old same-site archive path when a term URL changes. Pro merges also record a path from the removed term to the surviving term. The old path receives a 301 redirect only if it would otherwise return a 404. Review or remove saved rules under **WP Taxonomy > Term Redirects**. Deleting a term without merging it does not create a redirect because there is no chosen destination. Plain query-string permalinks are not supported by this redirect feature.

= How do I clean up unused categories or tags? =
Open **WP Taxonomy > Unused Terms**, select a taxonomy, and review the candidates. The scan checks 500 terms per page; you can confirm deletion of up to 50 selected terms at a time. Terms with any content relationship (including drafts), child terms, default-term IDs, or custom links are excluded. **Cleanup history** can recreate deleted terms with their metadata, but restored terms receive new IDs. A term cannot be restored if its old slug has been taken by another term.

= Does the duplicate finder merge similar names automatically? =
No. Pro Duplicate Terms shows normalized-name matches plus read-only suggestions for similar spelling or shared initials, such as WordPress and WP. Open the impact preview to review relationships, child terms, and metadata, then explicitly confirm any merge. A successful merge can add a redirect for the removed term's old archive path when path-based permalinks are in use. Untick "Create 301 redirects" on the merge form if you manage redirects in another plugin such as Yoast SEO Premium.

= Can I merge many tags into one existing tag? =
Yes, with Pro. On Duplicate Terms, choose the taxonomy and type a keyword (for example "sibling"). A "Merge many terms into one" section lists every matching term. Tick the ones to merge, choose the destination, type MERGE and submit. Large jobs run 20 terms at a time with a progress page; keep the tab open until it finishes. Each merged term can be restored from Merge history.


= Can I undo deleting a term? =
Often, yes. Deleting a term opens a review that shows the items using it, its child terms and the archive URL that will stop working. Before the term is deleted a snapshot is saved, and **Restore this term** brings it back with a new ID, puts items and child terms back where they still exist, and refuses safely if its slug is taken or its parent is gone. The latest 20 snapshots are kept.

= Where can I see what changed and undo it? =
Open **WP Taxonomy > History**. It lists term edits, bulk edits, moves, deletes, restores, merges, cleanups and import undos, with filters and a CSV download. Edits, bulk edits and moves can be undone from there, but only if nothing has changed those terms since; otherwise nothing is written and you are told what changed.

= Does Auto Links change my post content? =
No. Auto Links adds links only when a post is shown, so the saved content stays as you wrote it. Switch the add-on off, or set a single post to never link, and the links are gone. Existing links, code, buttons, captions and form fields are never changed, and you can also keep headings, chosen HTML elements, CSS classes or IDs, blocks and shortcodes unlinked. Use **Auto Links > Check & results** to see which links a post would get before anyone visits it.

= Does Multilingual QA change my translations? =
No. Multilingual QA (Pro, off by default) is read-only. It reads WPML or Polylang through their public functions and lists terms with no language, missing translations, parents that do not match, and translations that differ in description or saved fields. You can filter the list by severity, issue type or text, and choose how many rows to show per page.

= Can the custom term order show in the WordPress admin too? =
Yes, with Pro. Turn on **Admin sort** in the **Term ordering** card on the **WP Taxonomy > Settings** page. Term lists such as Posts > Categories then use the custom order for every taxonomy where you chose to use it, unless you click a column to sort by name or count. The same card limits ordering to administrators and hides the taxonomies of chosen post types from the ordering screen.

= Will term ordering break Polylang or WooCommerce attributes? =
No. The custom order is never applied to Polylang's language taxonomies, WooCommerce product attribute taxonomies (`pa_*`) or the Co-Authors Plus author taxonomy, even when one is switched on, because those plugins manage their own order. Developers can add more with the `taxocsie_frontend_ordering_protected_taxonomy` filter.

= Can AI agents work with my custom post types and taxonomies? =
Yes. Install and activate the WordPress MCP Adapter plugin, switch on **MCP Abilities** in Add-ons, then open **MCP > Abilities** and tick **Read** for each post type or taxonomy you want to share. AI agents connected to the site's MCP server can then read them. With Pro, tick **Write** to let them create, update and delete too. Agents act as the signed-in user, so they can never do more than that user is allowed to. To give commands from inside WordPress instead, connect an AI provider and use **MCP > AI Command**.

= Can I create a custom taxonomy without writing code? =
Yes. Use the **Register Taxonomy** page to create, name, and attach a taxonomy to any post type directly from the admin UI.

= How do I ask the team a question? =
Click the round **Help** button at the bottom right of any WP Taxonomy Manager screen. It links to the documentation and the [contact page](https://wp-taxonomy-manager.com/contact/), and shows your site details (plugin, WordPress and PHP versions, plan, language) with a **Copy details** button so you can paste them into your message. The team replies by email.

== External services ==

WP Taxonomy Manager connects to the services below. Nothing is sent until an administrator takes the action described.

= WP Taxonomy Manager email updates (wp-taxonomy-manager.com and SendFox) =
Only after an administrator clicks **Yes, subscribe me** in the updates notice, the plugin sends that administrator's email and the site address to `https://wp-taxonomy-manager.com/wp-json/wtmp-updates/v1/subscribe`, which adds the email to the WP Taxonomy Manager list in SendFox. [Privacy policy](https://wp-taxonomy-manager.com/privacy-policy/), [SendFox privacy policy](https://sendfox.com/privacy).

= Freemius (licensing) =
License activation, Pro updates, and the optional account connection invitation use the Freemius SDK. [Freemius terms](https://freemius.com/terms/), [Freemius privacy policy](https://freemius.com/privacy/).

= AI provider (Pro AI suggestions) =
Only when Pro AI suggestions are turned on, up to 6,000 characters from the post and up to 100 existing term names are sent to the text provider configured in the WordPress AI Client on your site. The provider's own terms and privacy policy apply.

= AI provider (AI Command) =
Only when an administrator runs a command on the **MCP > AI Command** page, the command, the list of abilities for the chosen post type or taxonomy, and the data those abilities return (such as post titles, content, terms and shared custom fields) are sent to the text provider configured in the WordPress AI Client on your site. The provider's own terms and privacy policy apply.

== Upgrade Notice ==

= 2.8.0 =
Pro: Duplicate Terms now scans the whole taxonomy, filters by keyword, merges many terms into one in a single job, and lets you skip redirects. Data Manager can move terms to a new parent and edit users. The admin screens have a new look.

= 2.7.1 =
Turns off the Black Friday banner and shows Pro-only import columns as disabled options.

= 2.7.0 =
Adds term icons (Dashicons or Font Awesome Free), with icons on the front end, in All Terms and on the Academy LMS category screen. Pro: export and import icons and Academy category images in CSV files. Pro: import your Field Builder fields (such as an icon) together with the terms, and transfer them in Term Meta Transfer. Custom taxonomies from Register Taxonomy now show their own names instead of "Category" or "Tag".

= 2.6.1 =
Fixes a fatal error on PHP 8 when the Disable Admin Notices plugin is active.

= 2.6.0 =
Adds the free MCP Abilities add-on (off by default, needs the WordPress MCP Adapter) so AI agents can work with any post type or taxonomy, and AI Command to give requests in your own words. User exports now leave out password hashes and user meta unless you tick them.

= 2.5.0 =
Adds the free Auto Links & Term Cloud add-on (off by default): link words in posts to your terms and show a term cloud, set up in four guided steps. Pro adds related posts and several sets of settings. Post content is never rewritten.

= 2.4.0 =
Deleting, renaming or moving a term now shows its impact first, and deleted terms can be restored. Adds History with undo, header search, and the Quality Audit, Site Compare and Multilingual QA add-ons (off by default). Back up term data before bulk changes.

= 2.3.0 =
Adds the free Post Order add-on, Pro Bulk Assign, drag-to-move terms under another parent, Term Image and Term Field blocks, and a getting-started checklist. Post Order and Bulk Assign start switched off; turn them on in Add-ons.

= 2.2.0 =
Imports Excel CSV files with semicolons or UTF-16 text, keeps hierarchy in name-sorted files, adds term paths and import undo, and refreshes the Dashboard.

= 2.1.3 =
Makes the Data Manager steps easier to scan side by side and reduces unused space in the export form.

= 2.1.2 =
Improves Pro term ordering for large and hierarchical taxonomies, with a clearer paging interface and safer frontend query behavior.

= 2.1.1 =
Improves the optional email updates opt-in response handling and error messages.

= 2.1.0 =
Adds safer term maintenance and transfer tools, import presets, unused-term cleanup, redirects, and a streamlined Auto Tagging workspace. Back up term data before bulk changes.

= 2.0.0 =
Adds term management and Pro workflows, refreshes translations, and strengthens CSV and permission handling.

== Changelog ==

= 2.8.0 - 18/12/2026 =
* Added (Pro): Duplicate Terms scans the whole taxonomy in batches of 1,000, up to 50,000 terms. Before, it stopped at the first 1,000.
* Added (Pro): Duplicate Terms has a Keyword field that limits the scan to terms whose name or slug contains it.
* Added (Pro): Merge many terms into one. With a keyword, Duplicate Terms lists every match with a checkbox; pick a destination from the list or by term ID and merge them all in one job. Jobs run 20 terms per request with a progress page, and each merged term gets its own entry in Merge history so it can be restored.
* Added (Pro): A "Create 301 redirects" checkbox on the merge forms. Untick it if another plugin (for example Yoast SEO Premium) manages your redirects. Developers can change its default with the `taxocsie_merge_redirects_default` filter.
* Added: Data Manager can move selected terms to a new parent, with a URL preview and undo from History.
* Added: Data Manager shows how many terms will be created, updated and skipped before an import starts.
* Added: Data Manager can sort the open level from A to Z.
* Added: Data Manager Users has an export preview, an Edit tab with role change and password reset, CSV column matching and an import check.
* Changed: The admin screens have a new design with a shared page header. Term Maintenance has a tab for each tool.
* Changed (Pro): Merge history keeps up to 1,000 undo entries instead of 50, and shows the newest 100.
* Changed: The "Ask a question" form is replaced by a Help panel with links to the documentation and the contact page, and your site details with a Copy button. The plugin no longer sends support questions to wp-taxonomy-manager.com.
* Fixed: A user import no longer clears saved first and last names when those columns are blank.

= 2.7.2 - 14/12/2026 =
* Added: Term ID and post count columns in the CSV, Excel and JSON exports and the export preview. Imports ignore them.
* Added: All Terms now has an ID column.
* Added (Pro): Settings > Custom term meta keys. List up to 20 term meta keys, one per line (for example `voxel_icon` from the Voxel theme). Keys starting with an underscore or `taxocsie_` are ignored.
* Added (Pro): Each key appears in Term Meta Transfer as `meta:<key>`.
* Added (Pro): The keys are import destinations in the Data Manager column mapper ("Custom meta: <key>", matched when a column is named `<key>` or `meta:<key>`) and in Advanced Import, including "Fields to update on existing terms", presets and the dry-run preview.
* Added (Pro): CSV, Excel and JSON export and import carry the keys. Excel and JSON import also updates these values on existing terms; other fields stay unchanged.
* Improved: The export preview now shows the Icon, Auto Link Keywords and custom meta columns.
* Improved: The import result tables now show the Auto Link Keywords, Field Builder and custom meta columns.
* Changed (Pro): An empty cell in a `meta:` or custom meta column no longer erases an existing value; it is skipped.
* Fixed: Column headings in the export preview and import result tables now line up with their values.

= 2.7.1 - 09/12/2026 =
* Changed: The Black Friday offer banner is turned off.
* Changed: Without Pro, the Icon and Image source options in the import column mapping show as disabled "(Pro)" options instead of being hidden.

= 2.7.0 - 08/12/2026 =
* Added: Term icons. Every term has an Icon field (Dashicons or Font Awesome Free solid class) on the Add and Edit Term screens, with an Icon column in the term list. Font Awesome Free solid icons are bundled and load only on screens that show an icon.
* Added: Show term icons on your site with the `[taxocsie_term_icon]` shortcode, or turn on Settings > Term icons to add them before term names in post category and tag lists, the Categories widget and the Tag Cloud widget.
* Added: All Terms now has Icon and Image columns, and the inline Edit form has Icon and Term image fields with the Media Library picker.
* Added: Icons show on the Academy LMS course category screen.
* Added (Pro): Icon CSV export and import in an `icon` column, in the standard import, Advanced Import, dry-run preview, import presets and the Fields to update list. Free keeps the icon fields but ignores the `icon` column.
* Added (Pro): Academy LMS course category images are exported and imported through the `image_source` column and stay in step with Academy's own category image.
* Changed: The `image_source` column and the Image source mapping option are now Pro only; the standard import no longer lists them without Pro.
* Added: Auvrenth Linkwise is listed under More from Auvrenth Studio on the Add-ons screen.
* Added (Pro): Your Field Builder fields (for example an icon) are now import destinations in the CSV column mapper, shown as "Custom field: Icon". A column named like the field's key or label is matched automatically. Values are checked like Term Meta Transfer (text, hex color, URL, select option, image attachment ID). A rejected value is reported and the term is still created. Values are saved for newly created terms only; use Term Meta Transfer to fill existing terms.
* Added (Pro): Term Meta Transfer and Term Maintenance now include Field Builder fields as `field:key` columns, for example `field:icon`. Text, color, URL and select fields are supported, and image fields with Pro term-image access. An empty value removes the stored value, as on the term screen.
* Fixed: Taxonomies created with Register Taxonomy showed WordPress's "Category" or "Tag" wording on their screens, such as "Add Category", "Search Categories" and "No categories found." They now use your own names (for example "Add Topic" and "Search Topics"). Taxonomies you already registered update automatically.
* Improved: The Term Maintenance field hint now lists `field:key`.

= 2.6.1 - 03/12/2026 =
* Fixed: Fatal error (TypeError) on PHP 8 when Disable Admin Notices or a similar notice manager is active.
* Changed: The dashboard Upgrade to Pro list now matches the current Pro features.

= 2.6.0 - 03/12/2026 =
* Added (Pro): Term ordering settings card with Admin sort (use the custom order in admin term lists), an administrators-only option, and per-post-type hiding of taxonomies on the ordering screen.
* Improved (Pro): Term ordering is never applied to Polylang language taxonomies, WooCommerce attribute taxonomies or the Co-Authors Plus author taxonomy. New `taxocsie_frontend_ordering_protected_taxonomy` filter to exclude more.
* Added: MCP Abilities add-on (free, off by default, needs WordPress 6.9 or later and the WordPress MCP Adapter plugin, or WooCommerce with its MCP feature on; it cannot be switched on without them). Choose any post type or taxonomy on the site, including ones registered by other plugins or the theme, and AI agents can use it through the WordPress MCP Adapter. Each row shows whether it already has abilities from another plugin. Reading (list and get posts with content, terms and shared custom fields; list and get terms) is free.
* Added: AI Command, under MCP Abilities. Pick a shared post type or taxonomy and type a request in your own words, such as "which terms have no posts?". The site's AI provider (WordPress AI Client) carries it out with that item's abilities only and shows every step it took. It reads only, unless "Allow changes" is ticked (write abilities need Pro). Needs a connected AI provider; the command and the data the abilities return are sent to it.
* Added (Pro): MCP write abilities: create, update and delete posts (to the Trash unless forced), and create, update and delete terms or add, remove and replace them on posts. Agents act as the signed-in user and every action checks that post type's or taxonomy's own permissions. The default term cannot be deleted, and term edits are recorded in History.
* Security: User export leaves out password hashes and user meta unless "Include password hashes" or "Include user meta" is ticked. Without hashes, imported users get a new random password.
* Security: User import checks protected meta keys (capabilities, user level, session tokens) after cleaning the key, so a key written in a different case can no longer get past the check.
* Changed: PHP code reformatted to WordPress coding standards with phpcbf. No change in behavior.

= 2.5.0 - 19/11/2026 =
* Added: Auto Links & Term Cloud add-on (free, off by default). Turns words in posts into links to their category, tag or custom term, or to keyword and URL pairs you choose. Links are added when a post is shown; post content is never rewritten. Existing links, code, buttons, captions and form fields are never changed.
* Added: Auto Links matching for whole words or word beginnings (for Bengali and other inflected languages), limits per post and per target, minimum posts per term, shortest term name, letter case, new tab, nofollow, an extra CSS class, hover text, and links in excerpts, titles and chosen custom fields.
* Added: Keep text unlinked by heading, HTML element, CSS class or ID, block or shortcode. Each post can follow the settings, always link or never link, and each term can be kept out.
* Added: Extra keywords per term (synonyms, plurals, another language) on the term screen and in an `auto_link_keywords` CSV column.
* Added (Pro): Several sets of Auto Links settings, each with its own terms, content types and limits. Text one set links is not linked again by the next. The free plugin keeps one default set.
* Added: Check & results shows which links a post would get without changing anything, and optional click counts list the most clicked links (no visitor data, IP addresses or cookies).
* Added: Term Cloud with the `[taxocsie_term_cloud]` shortcode, the Term Cloud block and a classic widget: cloud or list, colour gradient, size scale, counts, minimum posts, include or leave out terms, top-level or child terms, post type and last-days filters, and your saved term order.
* Added: Term Cloud option "Only terms of the current post" (`current_post="1"`, a block toggle and a widget checkbox) shows just the terms the post being read has. It still honours the term limit, minimum posts, include and leave-out options, and prints nothing outside a post.
* Added (Pro): Linked terms. Link a term to other terms in its taxonomy on the term screen; adding the term to a post adds the linked terms too, following chains such as A to B to C. Links work one way and removing a term never removes the terms it added.
* Added: Term Cloud builder in the admin: pick the options, see a live preview, and copy the matching shortcode with one click.
* Added (Pro): Related posts by shared terms, automatically after the content of chosen post types, or with the `[taxocsie_related_posts]` shortcode or the Related Posts block, with heading, number of posts, taxonomies to match, featured image, date and excerpt.
* Improved: Auto Links is set up in four steps (Link words, Term cloud, Related posts, Check & results). Every step shares one heading, a step bar that shows which features are on, and one footer with Back, the step's Save button and Next. Leaving a step with unsaved changes asks first.
* Improved: The Link words wizard has Back and Next above the steps, options grouped under clear titles (Terms, Your own keywords, Content types, Word matching, Limits, Link behaviour, Safe areas) with advanced options in collapsible groups, and a review grouped by step with an Edit button for each.
* Improved: Related Posts settings use a main switch, pill buttons for content types and taxonomies (no slugs to type), help text under each field, and a primary Save button.
* Improved: Add-on cards show a coloured icon for each add-on, and the Auvrenth Studio cards show each product's own icon.
* Improved: Documentation links on the add-on cards open the matching page on wp-taxonomy-manager.com (Duplicate Terms, Remote CSV Sync, WooCommerce Brands & Swatches, Post Order, and the Add-ons page for ACF Term Fields). Before, they pointed to sections of the docs index that do not exist.
* Fixed: If the site returns an error page while an add-on is switched on or off (for example a PHP error in another plugin), the card now says the site had an error instead of showing "Unexpected token '<' ... is not valid JSON". A network failure has its own message, and the switch stays as it was.
* Fixed: Hovering a link in a sidebar menu group (such as Auto Links) no longer shows a tall bar over the group's tree lines.
* Fixed: On phones the Auto Links footer stays at the end of the page instead of covering the screen.
* Notes: Related posts, the Term Cloud and links follow your page cache, so a cached page shows the old links until the cache is cleared. Keywords per term are not carried by Pro Advanced Import, XLSX/JSON or Term Meta Transfer.

= 2.4.0 - 14/11/2026 =
* Added: Deleting a term, or several at once, opens a review first. It shows how many posts, products and other items use the term, which items would be left without a term, what happens to child terms, which archive URL stops working, and example items. Nothing is deleted until you confirm; terms with content or child terms also need DELETE typed. The default term is protected.
* Added: Before a term is deleted, a snapshot is saved (the term, its fields, up to 1,000 assigned items and up to 200 child terms). "Restore this term" brings it back with a new ID, puts the items and child terms back where they still exist, and refuses safely if its slug is taken or its parent is gone. The latest 20 snapshots are kept.
* Added: Changing a term's slug in All Terms shows the old and new archive URLs, child term URLs, slug clashes and any redirect before you save. Name and description edits still save at once.
* Added: The bulk term editor checks slug clashes (including two rows with the same slug) and asks to confirm URL changes before saving.
* Added (Pro): Dragging a term under another parent shows what happens to its URL and asks first.
* Added: "Recent term changes" under All Terms records who deleted, restored, edited, bulk edited, moved or merged terms, cleaned up unused terms or undid an import, with a Show all option.
* Added: A search button in the plugin header (also the / key) finds pages, settings, Data Manager actions and terms.
* Added: Create Term is listed under All Terms in the sidebar menu, as in the header.
* Added (Pro): A Shortcode column on Term Fields shows each field's `[taxocsie_term_field]` shortcode and copies it with one click.
* Improved: Settings are grouped into colour-coded category cards (Dry import preview, Admin interface, Term links and Remote CSV Sync); the custom term link option has its own category. Saved values and option names are unchanged.
* Improved (Pro): The Bulk Assign panel has action cards, a searchable term list with chips, and a live summary such as "Add 2 terms to 5 posts" before you apply.
* Improved: The Term Fields table has borders on every row and column and fits its card at 1440 px.
* Improved: On phones the plugin header's Help and search buttons sit below the tabs instead of under the WordPress admin bar.
* Added: A History page lists every term edit, bulk edit, move, delete, restore, merge, cleanup and import undo, with filters by action, taxonomy and term name, and a CSV download. The newest 200 entries are kept.
* Added: Edits, bulk edits and moves can be undone from History. Undo only runs if nothing has changed those terms since; otherwise nothing is written and you are told what changed. A bulk edit is undone as a whole or not at all.
* Added: The delete review names the child terms and shows which plugin each saved term field likely belongs to (for example ACF or Rank Math).
* Added: Quality Audit add-on (free, off by default). A read-only health check per taxonomy: duplicate names, broken hierarchy, content types that do not support the taxonomy, numbered slugs, extra spaces, unused and very large terms. Issues can be ignored. A "Term fields inventory" tab lists every saved term field, its likely source and whether Term Meta Transfer can carry it.
* Added (Pro): Quality Audit naming rules (longest name, capitalization, forbidden characters, allowed names, required description and term fields), a CSV report, and an optional weekly email with issue counts (never term names).
* Improved: The Quality Audit page has summary tiles (open, high, medium, low), instant filters without a page load (search, issue type, severity by clicking a tile, open or ignored), a sortable table with rows per page, Edit term and tool links on each issue, and an Ignore button that works without a reload and can be undone. The filters are kept in the address, so a filtered view can be shared. Term fields has a search, a source filter and a "would be left behind" filter, and Rules is split into cards with a list of active rules.
* Improved: The shared data tables can now be filtered, show their own sort values, and offer custom rows-per-page lists. Existing tables behave as before.
* Added (Pro): Site Compare add-on (off by default). Download a taxonomy manifest on each site, upload the other site's file, and see missing, extra, renamed and moved terms plus description and field differences. Read-only; the sites never connect and nothing is changed on either.
* Added (Pro): Multilingual QA add-on (off by default). A read-only check of translated terms in WPML or Polylang: terms with no language, missing translations, mismatched parents and differing descriptions or fields.
* Improved: History, Quality Audit, Site Compare and Multilingual QA tables turn into labelled cards on phones, so nothing scrolls sideways. An undone move shows the parent names instead of IDs.
* Improved: The sidebar menu and the plugin header now follow one order by feature priority: Dashboard, All Terms (Create Term, Demo Generator, Auto Tagging, Term Fields), Data Manager, Register Taxonomy, Term Tools, Post Tools, More, then Add-ons, Settings and Account. Demo Generator now sits under All Terms in the sidebar.
* Improved: The plugin header stays visible under the WordPress admin bar while you scroll, and looks the same on every plugin page.
* Improved (Pro): Multilingual QA uses the same toolbar, table and pager as All Terms, with filters for severity, issue type and search, a total count, and 5, 10, 20 or 50 rows per page (10 by default).
* Improved: Quality Audit and Term fields tables show 10 rows per page by default (10, 25, 50 or 100 to choose from).
* Improved: The Demo Generator stats table has borders on every row and column.
* Improved: Added translator comments and documented the remaining Plugin Check exceptions.
* Notes: Undo in History works for edits made after this update; older entries stay record-only, as do bulk edits of more than 25 terms and descriptions over 2,000 characters. Merges, unused-term cleanups and imports are still undone on their own pages. Site Compare does not migrate or sync anything.
* Notes: Edits made on the native WordPress term screen are not reviewed or recorded. Terms with more than 1,000 items or 200 child terms are deleted without a snapshot, and the review says so. Moving a term or renaming a parent does not need a redirect, because WordPress finds a term by its own slug; a redirect is saved only when a term's own slug changes.
= 2.3.0 - 06/11/2026 =
* Added: Post Order add-on (free, off by default). Type an order number for the posts of a category, rename titles in place, and move posts to the Trash. The Order field in the post editor fills in the next number for the chosen category.
* Added: The `[taxocsie_ordered_posts]` shortcode and an Ordered Posts block list a category in its saved order.
* Added (Pro): Drag and drop, quick sort (A-Z, Z-A, newest, oldest, reverse), and undo in Post Order.
* Added (Pro): Bulk Assign add-on (off by default) to add, remove, or replace terms on many posts, with undo for one hour.
* Added (Pro): Drag a term onto a sibling or a breadcrumb in Term Ordering to move it under another parent.
* Added (Pro): Term Image and Term Field blocks.
* Added: A getting-started checklist and a sample CSV download on the Dashboard.
* Added: An illustrated overview of what the Data Manager can do, shown before you choose a task.
* Added: A new "Post Tools" group in the plugin navigation.
* Improved: Renaming or moving a parent term now also records redirects for its child terms (up to 200 per change).
* Improved: The Pro offer banner appears only on the Dashboard and Add-ons screens, only to Free sites, and can be closed.
* Improved: Pro upgrade and documentation links open in a new tab, and the documentation link points to wp-taxonomy-manager.com/docs/.
* Improved: The Data Manager step headings are easier to see, and steps 1 and 2 are equal width.
* Improved: The translation template is refreshed, and block editor text is ready for translation.
* Improved: Code follows the WordPress coding standards in the files added or changed in this release.

= 2.2.0 - 20/10/2026 =
* Added: CSV import detects comma, semicolon, and tab separators, and converts UTF-16 and Windows-1252 files to UTF-8.
* Added: A term_path (or category_path) column, such as "Clothing > Men > Shirts", creates missing parent terms.
* Added: Recent CSV imports with a previewed undo that keeps terms now in use, default terms, and terms with other children.
* Added: Search on the Add-ons page.
* Added: An "Ask a question" button on every plugin screen that sends a question to the WP Taxonomy Manager team, with optional site details.
* Improved: The readme lists the external services the plugin connects to and what each receives.
* Improved: Parent rows are created before their children wherever they appear in a CSV, so name-sorted exports keep their hierarchy on re-import.
* Improved: Equal term names can be imported under different parents.
* Improved: Redesigned Dashboard with term totals, grouped quick actions, recent imports, and a responsive layout.
* Improved: Sidebar submenu groups align and size correctly on mobile.
* Improved: Every plugin screen has the same, wider spacing on both sides, on desktop and mobile.
* Fixed: The Data Manager "Choose an action" step no longer overflows its card on tablets and phones.
* Fixed (Pro): Excel and JSON term exports failed with an "export request is invalid" error because the download link was HTML-escaped.
* Fixed: Term names and descriptions containing "&" were exported, previewed, and edited as "&amp;". Pro Advanced Import now also matches such names to existing terms.

= 2.1.3 - 12/10/2026 =
* Improved: Place Data Manager steps 1 and 2 side by side on wide screens, with a compact layout that stacks on smaller screens.
* Improved: Reduce excess spacing in the export panel so choices and actions stay closer together.

= 2.1.2 - 12/10/2026 =
* Improved (Pro): Browse and reorder direct siblings within a parent group, with page controls, keyboard-friendly move buttons, and bounded batch saves instead of a 500-term limit.
* Improved (Pro): Frontend custom ordering applies when a term query omits orderby; explicitly requested sorting remains intact.

= 2.1.1 - 11/10/2026 =
* Improved: The optional email updates opt-in accepts confirmed 2xx responses and reports server error codes when a subscription fails.
* Improved: Clear notices when the updated updates bridge reports an unsubscribed SendFox contact or an incomplete contact response.

= 2.1.0 - 09/10/2026 =
* Added: Term Redirects for changed archive paths and successful Pro merges, with an admin rule list and removal controls.
* Added: Unused Terms preview, bounded cleanup, and restore history with new term IDs.
* Added (Pro): Import mapping presets, selective field updates, background batches, progress, best-effort resume, and downloadable row-level error reports.
* Added (Pro): Term Meta Transfer for registered scalar fields and supported ACF taxonomy fields when the ACF Term Fields add-on is enabled.
* Added (Pro): Term Maintenance for previewed bulk edits and compatible-taxonomy copy or move, with bounded batches and conflict-aware restore.
* Improved: Combined Free keyword and Pro AI Auto Tagging settings in one guided workspace.
* Improved: Admin navigation, settings visibility, term management screens, and dependency-aware add-on controls.
* Improved: Free installs show a Get Pro menu linking to website pricing; Premium installs show license activation until a license is active, then account details.
* Fixed: Freemius account and license screens handle missing plan data without PHP warnings.

= 2.0.0 - 26/09/2026 =
* Fixed: Plugin Check translation, output escaping, and release package errors.
* Added: Visual CSV column mapping, inline mass term editing, and export filters for name, parent, term count, and empty terms.
* Added: A searchable All Terms workspace with inline editing and bulk deletion.
* Added (Pro): Drag-and-drop term ordering with optional frontend ordering, duplicate merge and restore, and scheduled remote CSV sync with authentication, retries, and a recent-run log.
* Added (Free): Keyword auto tagging for published posts.
* Added (Pro): Custom term fields, optional AI auto tagging, WooCommerce brand and attribute visuals, and Media Library term image controls.
* Added (Pro): Add-ons controls for Duplicate Terms, Remote CSV Sync, and WooCommerce integration.
* Improved: Advanced Import now offers create-only, update-only, and combined modes; XLSX and JSON transfers are available with Pro.
* Improved: WordPress.org descriptions now explain shipped Free and Pro features separately.
* Fixed: CSV exports protect spreadsheet formula-like values while retaining import round trips.
* Fixed: Taxonomy and user CSV actions now enforce the relevant WordPress capabilities.

= 0.1 =  
* Initial version

= 0.2 =
* Fixed: Text domain issues
* Fixed: short function naming issue.

= 1.0 =
* Fixed: Plugin Security issues.
* Fixed: Translate issues.

= 1.1 =
* Added: Display of all imported data in a structured table.
* Improved: Implementation of enhanced UI/UX design for a smoother experience.

= 1.2 =
* Fixed: Display of all imported data in a structured table not showing.
* Fixed: Not working Implementation of enhanced UI/UX design.

= 1.3 - 29/03/2026 =
* Added: Users data export/import feature.
* Improved: Plugin menu include for better experience and management.

= 1.4 - 26/05/2026 =
* Added: Register Taxonomy — create and persist custom taxonomies from the admin UI, choosing between Tags (non-hierarchical) or Categories (hierarchical) type and attaching to any post type.
* Added: Create Term — accordion list of all registered taxonomies; expand any row to add a new term with a title and optional description via AJAX (no page reload).
* Added: Export data preview — see all terms in a table before downloading the CSV.
* Added: Unified Import/Export UI with pill-style tab switcher; import and export panels toggle dynamically without a page reload.
* Improved: Full plugin UI reorganisation — consistent page header on every page, card layout with gradient header strip, and bordered/shadowed table containers.
* Improved: Users page redesigned with two side-by-side panels (Export / Import); role selection replaced with checkboxes.
* Improved: CSS rewritten with CSS custom properties for the color scheme; duplicate rules removed and responsive breakpoints consolidated.
* Fixed: `fputcsv()` and `str_getcsv()` deprecated escape-parameter warning (PHP 8.4) that was prepending error output to exported CSV files and corrupting imports.
* Fixed: `ImportLogger::log()` was called with the wrong class name (`Import_Logger`) and as a static method when it was an instance method — both now corrected.
* Fixed: Broken singleton `init()` method that silently created a second unused instance.
* Fixed: `taxocsie_admin_notice_remove()` parenthesis grouping — the third screen ID condition was outside the `isset()` guard, risking a PHP notice on screens without an ID.
* Fixed: `TAXOCSIE_VERSION` constant was mismatched with the plugin header.
* Removed: Facebook footer links from all admin pages.
* Removed: Debug `error_log()` calls left in `autoload.php` and `admin/preview.php`.

= 1.5 - 08/08/2026 =
* Added: A Demo Generator feature to quickly generate sample taxonomy terms for testing and development.
* Added: Premium dry import preview with CSV validation, create/update/skip/error summaries, hierarchy checks, and row-level diagnostics without changing taxonomy data.
* Added: Pro taxonomy image import/export through the `image_source` CSV column, including secure Media Library sideloading, attachment generation, export preview, and WooCommerce product category thumbnail compatibility.
* Added: Custom taxonomy term links with Add/Edit Term fields, Settings control, `term_link` integration, and `custom_link` CSV import/export support.
* Fixed: Plugin activation no longer triggers a fatal error when a source checkout is missing Composer's vendor directory; a fallback internal autoloader and administrator notice are used instead.
* Improved: Third-party admin notices are suppressed consistently across every WP Taxonomy Manager page, including Premium and Settings screens.
* Added: Feature settings for dry-run CSV size, preview row limits, and third-party notice visibility.
* Improved: Demo Generator redesigned with a compact responsive form, clearer option groups, and aligned quick actions.
* Fixed: Demo taxonomy statistics now render Type, Terms, and Actions in their correct table columns.
