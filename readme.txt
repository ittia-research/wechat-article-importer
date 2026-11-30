=== WeChat Article Importer ===
Contributors: ittia, xiaozhai001
Tags: wechat, wordpress, import, 微信公众号文章, 采集, 导入
Requires at least: 5.0
Tested up to: 6.9
Stable tag: 0.4.0
Requires PHP: 7.4
License: GPLv2
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Import WeChat Official Account articles into WordPress drafts, including title, publish date, content, featured image, and inline images.

== Description ==

WeChat Article Importer imports WeChat Official Account articles into WordPress drafts.

Paste a WeChat Official Account article URL and the plugin will fetch:

* Title and original publish date
* Full article content
* Featured image
* Inline images, downloaded into the WordPress media library

The importer runs as a multi-step admin AJAX flow so large articles can be processed without a single long blocking request. Before saving, it converts WeChat source HTML into WordPress-stable HTML: layout-critical inline styles are preserved, the article font, body text size and line spacing are left to the site theme, the side padding of a plain outer wrapper is removed, paragraphs no longer pull into each other with negative margins, image/background URLs are localized, each localized image names its attachment and size so WordPress lazy-loads it and offers its smaller sizes, invalid block-wrapping image links are normalized, intentional blank spacers are rewritten into editor-stable markers, placeholder SVGs are replaced, and WeChat-only custom tags/attributes are removed. Links to other WeChat articles point at this site's copies of those articles, and on the site imported articles keep WeChat's carousels, columns and paragraph spacing. Media de-duplication is site-wide through canonical attachment content MD5 metadata, not WeChat source URL hashes.

== Installation ==

1. Upload the `wechat-article-importer` folder to `/wp-content/plugins/`.
2. Activate "WeChat Article Importer" from the WordPress Plugins screen.
3. Open the "Import WeChat" admin menu item and paste a `https://mp.weixin.qq.com/...` article URL.

On activation, the plugin grants its dedicated `wai_import_wechat_articles` capability to Administrators and Editors, so those roles can use the importer without receiving the broad `manage_options` site-settings capability.

== Frequently Asked Questions ==

= Does this work for all WeChat articles? =

It should work for many WeChat Official Account articles, but WeChat page structure and anti-hotlinking behavior can change.

= Will this slow down the public site? =

No. Work is only triggered from the WordPress admin importer page.

= Can Editor accounts use the importer? =

Yes. The plugin grants Administrators and Editors the dedicated `wai_import_wechat_articles` capability automatically on activation and after plugin updates. If a custom role should use the importer, grant that custom role `wai_import_wechat_articles`.

= How do I populate MD5 metadata for existing media? =

New and regenerated attachments get `_wai_attachment_content_md5` automatically. Existing media need a one-time WP-CLI backfill that calls `wai_update_attachment_content_md5_meta()` per attachment, or `wp media regenerate --yes` if thumbnail regeneration is acceptable.

= How can I distinguish importer-uploaded media from manual uploads? =

Media files newly uploaded by this importer get `_wai_imported_attachment=1` plus `_wai_source_image_url` with the original WeChat image URL. The `_wai_attachment_content_md5` key is source-agnostic dedupe metadata and can also exist on manual uploads.

== Changelog ==

= 0.4.0 =
* Links to other WeChat articles now point at this site's copies of those articles. An import records its article's key (`_wai_article_key`, `biz:mid:idx`); a link's article is the one published post holding the key, and a link can teach the key to the only post whose exact title it quotes. Short `/s/<token>` links are identified by the start of their page; the import screen lists those WeChat refused. On the site, links to site posts point at their published translations in the post's language.
* Carousels and side-by-side columns no longer wrap their last slide to a new line, and paragraphs no longer get the theme's margins. For imported posts and their translations, a `the_content` filter after wpautop() removes the white space between section tags and gives each paragraph `margin:0`, as WeChat does. Stored content is not changed.
* Empty decorative boxes, such as numbered-heading badges, rules and bands, no longer add a line of height. Their marker, and the marker of a floated placeholder SVG, now floats, so it makes no line box; blank paragraphs and line breaks keep their lines.
* A text box inside a box whose line height is not text spacing (such as an image wrapper with `line-height: 0`) now keeps its body font size with its line height, instead of keeping only the line height, which spaced lines far apart under the theme's size.

= 0.3.3 =
* Imported images now load lazily and at a fitting size. Each image keeps its attachment's `wp-image-{ID}` class and its width and height, as the editor writes them, so WordPress loads images only as the reader nears them, lists the smaller sizes in srcset and keeps each image's space while it loads. Before, every image of an article downloaded at full size as soon as the page opened.
* Images saved with the fast download option (no thumbnails), and existing attachments an import reuses, now get attachment metadata with the file's width and height. No smaller sizes are made, and the file stays as it is.
* Added `wai_get_attachment_image_attributes()` and `wai_record_attachment_dimensions()`, which a one-time backfill can reuse to apply the same rule to existing posts.

= 0.3.2 =
* Lines in consecutive paragraphs are no longer set closer together than the lines a paragraph wraps onto. Some WeChat templates give every paragraph `margin: 0 0 -5px`; a paragraph's negative top or bottom margin now becomes zero, while horizontal margins and the negative margins of decorative sections stay.
* Added `wai_remove_paragraph_pull()`, which a one-time backfill can reuse to apply the same rule to existing posts.

= 0.3.1 =
* Imported articles no longer keep the edge padding that WeChat puts around the whole article. A top-level section or div that paints nothing itself (no background, border, box-shadow or outline) loses its left and right padding when every side is zero or at most 16px, so the text lines up with the title and the column edge. Vertical padding, coloured or bordered boxes, wider insets and nested elements are left alone.
* Added `wai_remove_wrapper_side_inset()`, which a one-time backfill can reuse to apply the same rule to existing posts.
* Fixed images missing from imported articles, usually the first one. A download that failed once, typically on a DNS timeout for the WeChat image host, was skipped, and the article kept a bare `<img>` with no source. Downloads that fail on a name lookup, connection, dropped connection, HTTP 429 or server error are now retried, up to three attempts, before the image is skipped.
* The final import notice now lists every image the saved article shows without a local copy, including the featured image and images the importer could not look up, not only the downloads that returned an error. `wai_import_wechat_article()` raises a warning for each one.

= 0.3.0 =
* Imported articles now follow the site theme's font, body text size and line spacing: `font-family` is removed, body text sizes (14-18px) and text line spacing (1.5-2.5) are removed where the theme's value can take their place, and caption, display and layout sizes are kept.
* Added `wai_remove_site_typography()`, which a one-time backfill can reuse to apply the same rule to existing posts.
* Blank-line sections now keep an editor-stable marker, so saving the post in the classic editor no longer removes them.
* Blank paragraphs and sections with several line breaks keep all their lines on the page, instead of collapsing to one.
* Fixed the Start Import button not being disabled, and not showing progress, while an import runs.
* Imported content loads images only from WeChat media or this site's uploads. Images from other hosts are removed, and inline CSS can no longer reach another host through CSS escapes, `image-set()` and similar functions, or a URL that only looked like an uploads path.

= 0.2.3 =
* Added a plugin-specific import capability that is granted to administrators and editors automatically, so editor accounts can see and run the importer without receiving broad site settings permissions.

= 0.2.2 =
* Changed media de-duplication to use canonical site-wide attachment content MD5 metadata.
* Stopped reading or writing legacy source-hash metadata keys such as `_iafw_source_md5` and `_wai_source_md5`.
* Added automatic MD5 metadata refresh for newly added or regenerated attachments.

= 0.2.1 =
* Added bounded retry-and-skip handling for image AJAX transport failures.
* Added final import warnings that report skipped image counts and URLs.
* Added cURL connect and slow-transfer guards for article and image fetches.

= 0.2.0 =
* Added stable WordPress HTML cleanup that preserves visual WeChat styling while removing WeChat editor/source garbage.
* Added editor-stable image link normalization, intentional blank-spacer handling, placeholder SVG removal, and scoped Classic Editor integration without theme-specific editor sizing.
* Hardened imports with WeChat article/media URL allowlists, TLS verification, verified raster-only media uploads, and unsafe URL/CSS/SVG stripping.
* Replaced fragile regex body parsing with DOM-based content extraction.
* Added media dedupe compatibility with upstream `_iafw_source_md5` media metadata and new content-hash metadata for this fork.
* Added fixture-based regression tests for cleanup, parsing, editor scoping, URL validation, and security hardening.

= 0.1.0 =
* Fork scaffolded from Import Articles from WeChat 1.8.6.
* Renamed plugin slug, text domain, PHP/JS identifiers, AJAX actions, nonce, and media metadata keys for independent iteration.
