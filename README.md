# WeChat Article Importer

WordPress plugin fork for importing WeChat Official Account articles into WordPress drafts.

## Structure

```text
VERSION                      Canonical release version
wechat-article-importer.php  WordPress plugin entry point and importer logic
js/importer.js               Admin AJAX importer UI flow
readme.txt                   WordPress.org-style plugin readme
languages/                   Translation template and English/Chinese catalogs
scripts/version.js           Version sync, validation, and release notes helper
.github/workflows/           CI and direct GitHub Release automation
```

## Development notes

- Plugin slug/text domain: `wechat-article-importer`
- PHP/JS prefix: `wai`
- Admin menu slug: `wechat-article-importer`
- AJAX actions: `wai_start_import`, `wai_process_image`, `wai_finish_import`
- Admin access capability: `wai_import_wechat_articles`, granted automatically to Administrators and Editors on activation and versioned capability updates.

## Created metadata

The plugin writes these custom WordPress post-meta keys:

| Object | Meta key | Value | Purpose |
| --- | --- | --- | --- |
| Imported post | `_wai_import_source_url` | Sanitized source WeChat article URL, when available | Preserves where the imported draft came from. |
| Imported post | `_wai_import_content_hash` | MD5 hash of the cleaned HTML stored in `post_content` | Marks the post as a WeChat import, so the Classic Editor integration and the site layout apply only to imported posts and their translations. |
| Post | `_wai_article_key` | `biz:mid:idx`, the account, message and position that name a WeChat article; one row per article | Names the WeChat articles a post reproduces, so links to them can point at the post. An import records its own article's key; a link can teach a key to an existing post (see [Links to other articles](#links-to-other-articles)). |
| Attachment | `_wai_attachment_content_md5` | Lowercase MD5 hash of the attachment file bytes | Enables site-wide media dedupe across imports and regenerated attachments. |
| Attachment | `_wai_imported_attachment` | `1` | Marks media files newly uploaded by this importer so they can be distinguished from manual uploads. |
| Attachment | `_wai_source_image_url` | Sanitized source WeChat image URL | Preserves the remote WeChat image URL for media files newly uploaded by this importer. |

When an imported image becomes the featured image, WordPress also stores the
standard `_thumbnail_id` relationship for the imported post. Every imported
attachment gets WordPress's normal attachment metadata: with thumbnail
generation, WordPress makes it with the smaller sizes; without, the importer
records only the file's width and height and leaves the file as it is. The
custom plugin-specific attachment hash remains `_wai_attachment_content_md5`.

## Import cleanup strategy

The importer stores a WordPress-stable version of the WeChat article HTML rather than the raw source. It keeps layout-critical inline styles, localizes image/background URLs, ties each localized image to its attachment with the `wp-image-{ID}` class and the file's width and height (`wai_get_attachment_image_attributes()`) so WordPress lazy-loads it and lists its smaller sizes in srcset, converts invalid block-wrapping image links to editor-stable image links, rewrites intentional blank spacers, including blank-line sections that TinyMCE would save empty, into retained markers that keep the spacer's number of lines, replaces WeChat placeholder SVGs with hidden standard spans, and removes WeChat-only/editor-only attributes and custom tags.

Typography that the site theme owns is removed by `wai_remove_site_typography()`, so imported articles follow the theme's font, body size and line spacing for each language instead of WeChat's phone layout:

- `font-family` is always removed.
- `font-size` is removed when it is a body text size (14-18px, or the same in pt), no ancestor keeps a size, and the nearest ancestor that keeps a `line-height`, if any, keeps text spacing. Inside a box whose line-height is not text spacing, such as an image wrapper with `line-height: 0`, the theme's spacing cannot reach the text, which keeps WeChat's spacing and so keeps the size that spacing was set for; under the theme's size it would space lines further apart than either WeChat or the theme does. Caption, credit and display sizes stay.
- `line-height` is removed when it is text spacing (1.5-2.5, unitless or em), the element sets no `height` or `min-height`, and neither the element nor an ancestor keeps a size or a line-height. Image wrappers with `line-height: 0`, tight badges, centred labels and tall bands keep theirs, and so does the text box inside such a wrapper, with its size.
- A style with a `font` shorthand keeps all of its typography, because the shorthand sets the family, size and line-height itself; its children count as keeping a size and line-height. A size or line-height declared twice in one style stays.

Letter spacing and justified alignment stay, because they suit Chinese text; a theme can override them for other languages with `!important` rules. The function works on one style attribute plus what its ancestors keep, so a one-time backfill of existing posts can reuse it with an HTML walker that tracks ancestors.

WeChat also wraps most articles in one top-level section with `padding: 0 10px` (sometimes 15px), an edge margin for its phone layout that pushes the text in from the title and the column edge on the site. `wai_remove_wrapper_side_inset()` removes the horizontal padding of such a wrapper:

- Top level means a direct child of the content root (WeChat's `#js_content`, which is not stored itself), so wrappers inside other elements are not touched, and neither is a nested single child of a top-level wrapper.
- The wrapper is a `section` or `div` that paints nothing itself: no property named `background*`, `border*`, `box-shadow` or `outline*`, vendor-prefixed or not. The test is by property name, so `box-sizing: border-box` does not count as a border, and a coloured or bordered box keeps its padding.
- Only a plain edge inset goes: every horizontal padding value in the style (the sides of the `padding` shorthand, `padding-left`, `padding-right` and the logical `padding-inline` longhands) must be zero or a pixel length of at most 16px. Wider values may be intentional narrow columns, and `em`, `%`, `calc()`, `var()` and `!important` values cannot be judged, so the style stays as it is.
- Vertical padding stays: `padding: 24px 10px` becomes `padding: 24px 0`.

The function works on one element's tag and style, so the importer applies it to the direct children of its parsed fragment, and a one-time backfill of existing posts can apply it to the direct children of a stored post with an HTML processor.

Some WeChat templates give every paragraph, blank-line markers included, `margin: 0 0 -5px`. On the site that sets lines in consecutive paragraphs closer together than the lines a paragraph wraps onto. `wai_remove_paragraph_pull()` sets a paragraph's negative top or bottom margin to zero:

- Only `p` elements change. A paragraph holds lines of text, so pulling it into a neighbour always sets lines closer than their spacing. WeChat overlaps decorations with sections, which keep their negative margins.
- The `margin` shorthand and the `margin-top` and `margin-bottom` longhands are read; horizontal margins stay, so `margin: -5px 10px` becomes `margin: 0 10px`. Only plain lengths can be judged, so a declaration with `calc()`, `var()` or `!important` stays as it is.

Like the inset rule, it works on one element's tag and style, so a one-time backfill can apply it to every paragraph of a stored post.

The style allowlist splits inline CSS on every semicolon, so quotes, parentheses or comments cannot hide a disallowed declaration inside an allowed one. Later steps split the cleaned CSS into the declarations a browser sees, keeping strings, comments, unquoted `url()` values and `()`, `[]` and `{}` blocks whole, so the typography rule removes only whole declarations.

Stored content loads images only from WeChat media, which the import replaces with local copies, or from this site's uploads, on the same host and below the uploads path. An `<img>` with any other source is removed. In inline CSS, `url()` with such a URL is the only way to load an image: a value with a CSS escape is dropped, because an escape can spell any function name, and so is a call to any function other than `url()` and the colour, size, gradient and transform functions, because `image-set()` and similar functions take URLs as plain strings.

Image downloads are repeated, up to three attempts, when an attempt fails before the CDN answers (name lookup, connection or connect timeout), when the connection drops, or when the CDN answers HTTP 429 or a server error. A DNS timeout on the image host fails an attempt after 10 seconds, and the next lookup normally succeeds; a missing image (4xx) or a stalled transfer is not repeated. An image that still fails keeps the placeholder `<img>` that `wai_clean_dom_tree()` leaves for an image without a source. When the post is created, `wai_find_unsaved_images()` lists every image the article shows without a local copy, the featured image included, whatever the reason, and the import screen reports each one; `wai_import_wechat_article()` raises an `E_USER_WARNING` for each.

Media dedupe now uses source-agnostic attachment content hashes stored in `_wai_attachment_content_md5`. WeChat imports download and verify image bytes, compute the MD5, then reuse any existing attachment with the same canonical hash before creating a new media file. New or regenerated attachments also receive the same canonical MD5 metadata; legacy source-hash keys such as `_iafw_source_md5` and `_wai_source_md5` are no longer read or written. Because the MD5 metadata can exist on manual uploads too, newly uploaded importer media are additionally marked with `_wai_imported_attachment` and `_wai_source_image_url`. Existing attachments reused by dedupe are not marked as importer-created media.

Existing attachments are not scanned automatically. To populate old media, run a one-time WP-CLI backfill that calls `wai_update_attachment_content_md5_meta( $attachment_id )` for each attachment, or use `wp media regenerate --yes` when thumbnail regeneration is acceptable.

Each marker is a span holding a non-breaking space, so editors keep it. A zero-size inline-block makes a line box as tall as its parent's line height, so a marker that stands for a line is an inline-block, and one that must make no line floats:

- A blank paragraph keeps one line, and a blank block keeps the lines its `<br>` breaks make; an empty styled box such as a rule or a coloured band makes none, since WeChat shows only the box (`WAI_NO_LINE_MARKER_STYLE`).
- A placeholder SVG becomes a floated marker when the SVG floats, as WeChat's empty decoration SVGs do, and an inline-block marker otherwise.

## Site layout

WordPress formats stored content for the site in ways WeChat does not: `wpautop()` puts line breaks between block tags, and the theme gives paragraphs margins. For an imported post and its translations, `wai_render_imported_article_content()` runs on `the_content` after `wpautop()` and `wai_apply_wechat_layout()` undoes both:

- White space between `section` tags goes. Carousel slides and side-by-side columns are inline-block sections whose widths add up to their row, so a space between them wraps the last one to a new line.
- Every paragraph gets `margin:0` before its own style, as WeChat's base CSS gives it, so blank-line paragraphs make the spacing the article was written with.

The stored HTML is not changed, so editing and translating see the same content as before.

## Links to other articles

An article's links to other WeChat articles point at this site's copies of those articles, so readers stay on the site. `wai_link_site_articles()` runs when the post is created:

- A long-form link, `/s?__biz=…&mid=…&idx=…`, names its article's key. A short link, `/s/<token>`, does not: its key is the one recorded on the imported post whose source it is, or else the one the article's page states in its first few kilobytes (`WAI_ARTICLE_HEAD_BYTES`), which the importer fetches. WeChat refuses some page requests; the import screen lists the short links it could not check, and they keep pointing at WeChat.
- The site's copy of an article is the one published post that holds its key in `_wai_article_key`. Two published posts holding one key are two copies, and neither is chosen; a link to a draft, to the article itself or to an album stays.
- Posts made before keys were recorded have none. A link teaches its article's key to the published post whose title is exactly the link's title (a title quoted in 《》, or else the link's whole text), when it is the only post with that title, no other link to the article names another post, and no post holds the key yet.

On the site, `wai_localize_site_links()` points links to site posts at their published translations in the post's language, since a translation keeps its original's links. A link with a query stays, and a fragment is kept.

Links in posts made before an article was imported still point at WeChat; a backfill can run the same functions over existing posts.

Imported posts get a scoped Classic Editor body class as an integration hook, but the plugin does not force theme-specific editor dimensions. Visual consistency should come from stable imported HTML that can survive WordPress editor preprocessing.

## Verification

Run checks after edits:

```bash
npm run check
```

This wraps the project validation commands:

```bash
php -l wechat-article-importer.php
node --check js/importer.js
msgfmt --check --check-format --output-file=/dev/null languages/wechat-article-importer-en_US.po
msgfmt --check --check-format --output-file=/dev/null languages/wechat-article-importer-zh_CN.po
php tests/run.php
```

## Versioning

`VERSION` is the canonical version source. WordPress and tooling still require
mirrored copies in `package.json`, the plugin header, `WAI_VERSION`,
`readme.txt`'s `Stable tag`, translation catalog `Project-Id-Version` headers,
and the translation command examples in this README, so keep them synchronized
with:

```bash
npm run version:check
npm run version:set -- 0.2.3 --changelog-file /tmp/release-changelog.txt
npm run release:notes -- 0.2.3
```

`version:set` accepts an optional leading `v` (for example `v0.2.3`). When the
target version does not already have a `readme.txt` changelog section, pass a
non-empty changelog file; each non-empty line is normalized to a WordPress
readme bullet.

## Packaging

Build a WordPress-ready ZIP at `./wechat-article-importer.zip`:

```bash
npm run build
```

The package build runs the verification suite first, checks version metadata
for drift, derives distributable files from tracked source files, excludes
development-only paths such as `tests/` and `scripts/`, and validates the ZIP
contents. Add new runtime files to git before packaging so they are included in
the release artifact.

## Release workflow

Releases do not require a release PR. Use either path:

1. Update version metadata locally with `npm run version:set -- X.Y.Z
   --changelog-file /tmp/release-changelog.txt`, review the diff, and push to
   `main`.
2. Or run the **Release** workflow manually with an optional target version and
   changelog. When a version is provided, the workflow commits the synchronized
   version metadata directly to `main`.

The **Release** workflow verifies all mirrored metadata, runs the full
check/build suite, extracts release notes from `readme.txt`, force-refreshes the
`vX.Y.Z` tag at the current `main` commit, deletes any existing GitHub Release
for that tag, and recreates it with a fresh `wechat-article-importer.zip`.

## Translation workflow

JavaScript UI strings are localized through the PHP `wai_ajax.i18n` map so one
gettext catalog covers the classic admin UI. When source strings change,
regenerate the template, update the `.po` catalogs, and compile the `.mo`
binaries:

```bash
xgettext --from-code=UTF-8 --language=PHP \
  --keyword=__ --keyword=_e --keyword=esc_html_e --keyword=esc_attr_e \
  --add-comments=translators: \
  --package-name='WeChat Article Importer' --package-version='0.4.0' \
  --msgid-bugs-address='https://github.com/ittia-research' \
  --copyright-holder='ITTIA' \
  --output=languages/wechat-article-importer.pot \
  wechat-article-importer.php

msgfmt --check --check-format --output-file=languages/wechat-article-importer-en_US.mo languages/wechat-article-importer-en_US.po
msgfmt --check --check-format --output-file=languages/wechat-article-importer-zh_CN.mo languages/wechat-article-importer-zh_CN.po
```

## Acknowledgment

This project acknowledges the WordPress.org plugin "Import Articles from WeChat": https://wordpress.org/plugins/import-articles-from-wechat/.
