<?php
/**
 * Plugin Name:       WeChat Article Importer
 * Description:       Import WeChat Official Account articles into WordPress drafts, including content, featured images, and inline images.
 * Version:           0.4.0
 * Author:            ITTIA
 * Author URI:        https://github.com/ittia-research
 * License:           GPLv2
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       wechat-article-importer
 * Domain Path:       /languages
 * Requires at least: 5.0
 * Requires PHP:      7.4
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const WAI_VERSION = '0.4.0';
const WAI_SOURCE_URL_META = '_wai_import_source_url';
const WAI_CONTENT_HASH_META = '_wai_import_content_hash';
// Identity of the WeChat article a post reproduces, "biz:mid:idx"; a post may hold several.
const WAI_ARTICLE_KEY_META = '_wai_article_key';
const WAI_ATTACHMENT_CONTENT_MD5_META = '_wai_attachment_content_md5';
const WAI_IMPORTED_ATTACHMENT_META = '_wai_imported_attachment';
const WAI_SOURCE_IMAGE_URL_META = '_wai_source_image_url';
const WAI_EDITOR_BODY_CLASS = 'wai-wechat-import-editor';
const WAI_MAX_IMAGE_BYTES = 20971520;
const WAI_IMAGE_DOWNLOAD_ATTEMPTS = 3;
const WAI_IMAGE_RETRY_DELAY_US = 500000;
const WAI_IMPORT_CAPABILITY = 'wai_import_wechat_articles';
const WAI_CAPABILITY_VERSION = '1';
const WAI_CAPABILITY_VERSION_OPTION = 'wai_capability_version';
const WAI_NO_INHERITED_TYPOGRAPHY = array(
	'font-size'         => false,
	'line-height'       => false,
	'fixed-line-height' => false,
);
// The widest horizontal padding, in pixels, that counts as an edge inset on a top-level wrapper.
const WAI_MAX_WRAPPER_SIDE_INSET = 16;
// Blank-block markers. Each is a span holding a non-breaking space, so editors keep it.
// A marker in a paragraph line sits on the baseline; one in another block sits at the top.
const WAI_PARAGRAPH_LINE_MARKER_STYLE = 'display:inline-block;width:0;height:0;line-height:0;vertical-align:baseline;overflow:hidden;';
const WAI_BLOCK_LINE_MARKER_STYLE     = 'display:inline-block;width:0;height:0;overflow:hidden;line-height:0;vertical-align:top;';
// A floated marker makes no line: it keeps an empty box, or stands in for a floated placeholder.
const WAI_NO_LINE_MARKER_STYLE = 'float:left;width:0;height:0;overflow:hidden;line-height:0;';
// Enough of a WeChat article page to hold its identity, which it states in its first few kilobytes.
const WAI_ARTICLE_HEAD_BYTES = 65536;


register_activation_hook( __FILE__, 'wai_activate' );
function wai_activate() {
	wai_grant_import_capability_to_default_roles();
	update_option( WAI_CAPABILITY_VERSION_OPTION, WAI_CAPABILITY_VERSION );
}

add_action( 'plugins_loaded', 'wai_load_textdomain' );
function wai_load_textdomain() {
	load_plugin_textdomain( 'wechat-article-importer', false, dirname( plugin_basename( __FILE__ ) ) . '/languages' );
}

add_action( 'admin_init', 'wai_maybe_install_capabilities' );
function wai_maybe_install_capabilities() {
	if ( WAI_CAPABILITY_VERSION === get_option( WAI_CAPABILITY_VERSION_OPTION ) ) {
		return;
	}

	wai_grant_import_capability_to_default_roles();
	update_option( WAI_CAPABILITY_VERSION_OPTION, WAI_CAPABILITY_VERSION );
}

function wai_grant_import_capability_to_default_roles() {
	foreach ( array( 'administrator', 'editor' ) as $role_name ) {
		$role = get_role( $role_name );

		if ( $role && ! $role->has_cap( WAI_IMPORT_CAPABILITY ) ) {
			$role->add_cap( WAI_IMPORT_CAPABILITY );
		}
	}
}

add_action( 'admin_menu', 'wai_add_admin_menu' );
function wai_add_admin_menu() {
	add_menu_page(
		__( 'WeChat Article Importer', 'wechat-article-importer' ),
		__( 'Import WeChat', 'wechat-article-importer' ),
		WAI_IMPORT_CAPABILITY,
		'wechat-article-importer',
		'wai_importer_page_html'
	);
}

add_action( 'admin_enqueue_scripts', 'wai_enqueue_admin_scripts' );
function wai_enqueue_admin_scripts( $hook ) {
	if ( 'toplevel_page_wechat-article-importer' !== $hook ) {
		return;
	}
	wp_enqueue_script( 'wai-importer-js', plugin_dir_url( __FILE__ ) . 'js/importer.js', array( 'jquery' ), WAI_VERSION, true );
	wp_localize_script(
		'wai-importer-js',
		'wai_ajax',
		array(
			'ajax_url' => admin_url( 'admin-ajax.php' ),
			'nonce'    => wp_create_nonce( 'wai_ajax_nonce' ),
			'i18n'     => array(
				'invalid_url'                   => __( 'Please enter a valid WeChat article URL.', 'wechat-article-importer' ),
				'parsing_article'               => __( 'Parsing article...', 'wechat-article-importer' ),
				'step_1_message'                => __( 'Step 1/3: Parsing the article structure. Please wait...', 'wechat-article-importer' ),
				'parse_article_failed'          => __( 'Failed to parse the article.', 'wechat-article-importer' ),
				'parse_server_error'            => __( 'A server error occurred while parsing the article.', 'wechat-article-importer' ),
				'download_and_process_image'    => __( 'Download and process image', 'wechat-article-importer' ),
				'quick_download_image'          => __( 'Fast image download', 'wechat-article-importer' ),
				/* translators: 1: Image processing status, 2: Progress count, for example "1 / 5". */
				'progress_button_label'         => __( '%1$s (%2$s)', 'wechat-article-importer' ),
				/* translators: 1: Image processing status, 2: Progress count, for example "1 / 5". */
				'step_2_message'                => __( 'Step 2/3: %1$s %2$s. Please keep this page open...', 'wechat-article-importer' ),
				'image_download_server_error'   => __( 'A server error occurred while downloading this image.', 'wechat-article-importer' ),
				'image_not_saved'               => __( 'The image was not saved with the article.', 'wechat-article-importer' ),
				'creating_post'                 => __( 'Creating post...', 'wechat-article-importer' ),
				'step_3_message'                => __( 'Step 3/3: Images are processed. Finalizing and creating the post...', 'wechat-article-importer' ),
				/* translators: %s: Linked "View or edit it here" text. */
				'imported_as_draft_template'    => __( 'The article was imported as a draft. %s', 'wechat-article-importer' ),
				/* translators: %s: Number of skipped images. */
				'imported_with_skipped_images_template' => __( 'The article was imported as a draft, but %s images could not be downloaded.', 'wechat-article-importer' ),
				'skipped_image_urls_heading'    => __( 'Skipped image URLs', 'wechat-article-importer' ),
				/* translators: %s: Number of links. */
				'site_links_template'           => __( '%s links to WeChat articles now point to their copies on this site.', 'wechat-article-importer' ),
				/* translators: %s: Number of links. */
				'unchecked_links_template'      => __( '%s short WeChat links could not be checked and still point to WeChat.', 'wechat-article-importer' ),
				'unchecked_links_heading'       => __( 'Unchecked links', 'wechat-article-importer' ),
				'view_or_edit'                  => __( 'View or edit it here', 'wechat-article-importer' ),
				'create_post_failed'            => __( 'Failed to create the post.', 'wechat-article-importer' ),
				'create_post_server_error'      => __( 'A server error occurred while creating the post.', 'wechat-article-importer' ),
				/* translators: %s: Import error message. */
				'import_failed_message'         => __( 'Import failed: %s', 'wechat-article-importer' ),
				/* translators: %s: Server debug details. */
				'server_debug_info_message'     => __( 'Server debug information: %s', 'wechat-article-importer' ),
				/* translators: %s: Partial raw server response text. */
				'partial_server_response'       => __( 'Partial server response: %s', 'wechat-article-importer' ),
				'start_import'                  => __( 'Start Import', 'wechat-article-importer' ),
			),
		)
	);
}

add_filter( 'tiny_mce_before_init', 'wai_extend_tinymce_for_imported_layouts' );
// After wpautop(), which runs at the default priority.
add_filter( 'the_content', 'wai_render_imported_article_content', 11 );
add_action( 'add_attachment', 'wai_update_attachment_content_md5_meta' );
add_filter( 'wp_update_attachment_metadata', 'wai_update_attachment_content_md5_meta_on_metadata_update', 10, 2 );

/**
 * Keeps imported posts stable in the Classic Editor.
 *
 * The importer removes WeChat-only/custom elements before storage, so this does not whitelist
 * the original WeChat source garbage. It only makes normal HTML5 layout tags predictable when
 * an imported article is opened and saved in the visual editor.
 *
 * A scoped body class is added for imported posts as an integration hook, but the importer does
 * not force a theme-specific editor width. The stored HTML keeps WeChat's spacing; where
 * WordPress's own formatting departs from it on the site, wai_apply_wechat_layout() restores it.
 *
 * @param array<string, mixed> $init TinyMCE init settings.
 * @return array<string, mixed>
 */
function wai_extend_tinymce_for_imported_layouts( $init ) {
	if ( ! wai_is_imported_post_for_editor() ) {
		return $init;
	}

	$elements = array(
		'div[style|class]',
		'section[style|class]',
		'span[style|class]',
		'p[style|class]',
		'a[href|target|rel|title|style|class]',
		'img[src|alt|title|style|class|width|height|loading|decoding]',
		'ul[style|class]',
		'ol[style|class]',
		'li[style|class]',
		'blockquote[style|class]',
		'figure[style|class]',
		'figcaption[style|class]',
		'h1[style|class]',
		'h2[style|class]',
		'h3[style|class]',
		'h4[style|class]',
		'h5[style|class]',
		'h6[style|class]',
		'strong[style|class]',
		'em[style|class]',
	);

	$existing = isset( $init['extended_valid_elements'] ) ? trim( (string) $init['extended_valid_elements'] ) : '';
	$init['extended_valid_elements'] = $existing ? $existing . ',' . implode( ',', $elements ) : implode( ',', $elements );

	$init['body_class'] = wai_append_class_name( $init['body_class'] ?? '', WAI_EDITOR_BODY_CLASS );

	return $init;
}

/**
 * @return bool
 */
function wai_is_imported_post_for_editor() {
	if ( function_exists( 'is_admin' ) && ! is_admin() ) {
		return false;
	}

	$post_id = wai_get_current_admin_post_id();
	return $post_id && wai_is_imported_article( $post_id );
}

/**
 * @param int $post_id Post ID.
 * @return bool Whether the post is an imported WeChat article or a translation of
 *     one. A translation keeps the HTML of the import it was made from.
 */
function wai_is_imported_article( $post_id ) {
	$post_ids   = function_exists( 'pll_get_post_translations' ) ? array_values( pll_get_post_translations( $post_id ) ) : array();
	$post_ids[] = $post_id;
	foreach ( array_unique( array_map( 'intval', $post_ids ) ) as $id ) {
		if ( '' !== (string) get_post_meta( $id, WAI_CONTENT_HASH_META, true ) ) {
			return true;
		}
	}
	return false;
}

/**
 * Lays out an imported article on the site as WeChat does.
 *
 * @param string $content Post content, after wpautop().
 * @return string
 */
function wai_render_imported_article_content( $content ) {
	$post = get_post();
	if ( ! $post || ! wai_is_imported_article( $post->ID ) ) {
		return $content;
	}
	$content = wai_apply_wechat_layout( $content );
	return function_exists( 'pll_get_post_language' ) ? wai_localize_site_links( $content, (string) pll_get_post_language( $post->ID ) ) : $content;
}

/**
 * Undoes what WordPress's formatting adds to imported WeChat HTML.
 *
 * - wpautop() puts a line break after every section tag. Sections side by side,
 *   such as the slides of a swipe gallery or a label and its text, are inline
 *   blocks whose widths fill the row, so the space that break makes wraps the
 *   row: the slides stack, and swiping shows blank space. WeChat's editor writes
 *   sections with nothing between them, so all of it goes.
 * - WeChat gives paragraphs no margin (its base style sets p {margin:0}): the
 *   space between them is the blank lines the import stores, and a theme's
 *   paragraph margin adds to them. Each paragraph starts its style with
 *   margin:0, before any margin of its own, which still applies.
 *
 * @param string $html Rendered article HTML.
 * @return string
 */
function wai_apply_wechat_layout( $html ) {
	$html = preg_replace( '/(<\/section>|<section\b[^>]*>)\s+(?=<\/?section\b)/i', '$1', $html );
	return preg_replace_callback( '/<p(?=[\s>])([^>]*)>/i', 'wai_reset_paragraph_margin', $html );
}

/**
 * @param string[] $matches A <p> start tag and its attributes.
 * @return string The tag, with margin:0 first in its style.
 */
function wai_reset_paragraph_margin( $matches ) {
	$attributes = $matches[1];
	if ( preg_match( '/\sstyle\s*=\s*["\']/i', $attributes, $style, PREG_OFFSET_CAPTURE ) ) {
		$value_start = $style[0][1] + strlen( $style[0][0] );
		return '<p' . substr( $attributes, 0, $value_start ) . 'margin:0;' . substr( $attributes, $value_start ) . '>';
	}
	return '<p' . $attributes . ' style="margin:0">';
}

/**
 * @return int
 */
function wai_get_current_admin_post_id() {
	if ( isset( $_GET['post'] ) ) {
		return absint( wp_unslash( $_GET['post'] ) );
	}
	if ( isset( $_POST['post_ID'] ) ) {
		return absint( wp_unslash( $_POST['post_ID'] ) );
	}

	global $post;
	if ( is_object( $post ) && isset( $post->ID ) ) {
		return absint( $post->ID );
	}

	foreach ( array( 'post_ID', 'post_id' ) as $global_key ) {
		if ( isset( $GLOBALS[ $global_key ] ) ) {
			return absint( $GLOBALS[ $global_key ] );
		}
	}

	if ( function_exists( 'get_the_ID' ) ) {
		return absint( get_the_ID() );
	}

	return 0;
}

/**
 * @param string $class_list Existing class list.
 * @param string $class_name Class to add.
 * @return string
 */
function wai_append_class_name( $class_list, $class_name ) {
	$classes = preg_split( '/\s+/', trim( (string) $class_list ) );
	$classes = array_filter( is_array( $classes ) ? $classes : array() );
	if ( ! in_array( $class_name, $classes, true ) ) {
		$classes[] = $class_name;
	}
	return implode( ' ', $classes );
}

/**
 * @param string   $url       URL to parse.
 * @param int|null $component Optional parse_url component.
 * @return mixed
 */
function wai_parse_url( $url, $component = null ) {
	if ( function_exists( 'wp_parse_url' ) ) {
		return null === $component ? wp_parse_url( $url ) : wp_parse_url( $url, $component );
	}
	return null === $component ? parse_url( $url ) : parse_url( $url, $component );
}

/**
 * @param string $host Hostname.
 * @return string
 */
function wai_normalize_host( $host ) {
	return strtolower( trim( (string) $host, ". \t\n\r\0\x0B" ) );
}

/**
 * @param string $haystack String to test.
 * @param string $needle   Prefix.
 * @return bool
 */
function wai_str_starts_with( $haystack, $needle ) {
	$haystack = (string) $haystack;
	$needle   = (string) $needle;
	return '' === $needle || 0 === strpos( $haystack, $needle );
}

/**
 * @param string $haystack String to test.
 * @param string $needle   Suffix.
 * @return bool
 */
function wai_str_ends_with( $haystack, $needle ) {
	$haystack = (string) $haystack;
	$needle   = (string) $needle;
	if ( '' === $needle ) {
		return true;
	}
	return substr( $haystack, -strlen( $needle ) ) === $needle;
}

/**
 * @param string $host   Hostname.
 * @param string $suffix Allowed suffix.
 * @return bool
 */
function wai_host_matches_suffix( $host, $suffix ) {
	$host   = wai_normalize_host( $host );
	$suffix = wai_normalize_host( $suffix );
	return $host === $suffix || wai_str_ends_with( $host, '.' . $suffix );
}

/**
 * Restrict server-side article fetches to WeChat's public article host.
 *
 * @param string $url Article URL.
 * @return bool
 */
function wai_is_allowed_article_url( $url ) {
	$url   = wai_normalize_url_attribute( $url );
	$parts = $url ? wai_parse_url( $url ) : false;
	if ( ! is_array( $parts ) ) {
		return false;
	}

	$scheme = strtolower( $parts['scheme'] ?? '' );
	$host   = wai_normalize_host( $parts['host'] ?? '' );
	$path   = (string) ( $parts['path'] ?? '' );

	return 'https' === $scheme
		&& 'mp.weixin.qq.com' === $host
		&& ( '/s' === $path || wai_str_starts_with( $path, '/s/' ) || wai_str_starts_with( $path, '/mp/' ) );
}

/**
 * Restrict server-side image fetches to WeChat media CDNs.
 *
 * @param string $url Image URL.
 * @return bool
 */
function wai_is_allowed_image_url( $url ) {
	$url   = wai_normalize_url_attribute( $url );
	$parts = $url ? wai_parse_url( $url ) : false;
	if ( ! is_array( $parts ) ) {
		return false;
	}

	$scheme = strtolower( $parts['scheme'] ?? '' );
	$host   = wai_normalize_host( $parts['host'] ?? '' );
	if ( 'https' !== $scheme || '' === $host ) {
		return false;
	}

	foreach ( array( 'qpic.cn', 'qlogo.cn' ) as $allowed_suffix ) {
		if ( wai_host_matches_suffix( $host, $allowed_suffix ) ) {
			return true;
		}
	}

	return false;
}

/**
 * Whether a URL is in this site's uploads, on the same host and below the same path.
 *
 * @param string $url URL.
 * @return bool
 */
function wai_is_local_upload_url( $url ) {
	$upload_dir = wp_upload_dir( null, false );
	$base       = wai_parse_url( (string) ( $upload_dir['baseurl'] ?? '' ) );
	$parts      = wai_parse_url( (string) $url );
	if ( ! is_array( $base ) || ! is_array( $parts ) || empty( $base['host'] ) || empty( $parts['host'] ) ) {
		return false;
	}

	$base_path = rtrim( (string) ( $base['path'] ?? '' ), '/' ) . '/';
	return wai_normalize_host( $parts['host'] ) === wai_normalize_host( $base['host'] )
		&& ( $parts['port'] ?? null ) === ( $base['port'] ?? null )
		&& wai_str_starts_with( (string) ( $parts['path'] ?? '' ), $base_path );
}

/**
 * Whether stored content may load an image from a URL: WeChat media, which the
 * import replaces with local copies, or this site's uploads.
 *
 * @param string $url Normalized URL.
 * @return bool
 */
function wai_is_allowed_image_source( $url ) {
	return '' !== $url && ( wai_is_allowed_image_url( $url ) || wai_is_local_upload_url( $url ) );
}

function wai_importer_page_html() {
	?>
	<div class="wrap">
		<h1><?php esc_html_e( 'WeChat Article Importer', 'wechat-article-importer' ); ?></h1>
		<p><?php esc_html_e( 'Paste a WeChat Official Account article link to fetch the title, content, cover image, and inline images automatically, then save the result as a WordPress draft.', 'wechat-article-importer' ); ?></p>
		<p class="description"><?php esc_html_e( 'Imported content is converted into WordPress-stable HTML: layout styles are preserved, fonts, body text sizes and line spacing are left to the site theme, and WeChat editor markers, empty attributes, and unstable placeholder elements are removed.', 'wechat-article-importer' ); ?></p>

		<form id="wai-importer-form" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<table class="form-table">
				<tbody>
					<tr>
						<th scope="row"><label for="wechat_url"><?php esc_html_e( 'Article URL', 'wechat-article-importer' ); ?></label></th>
						<td><input type="url" id="wechat_url" name="wechat_url" style="width:100%; max-width: 600px;" placeholder="<?php esc_attr_e( 'Paste the full https://mp.weixin.qq.com/... link', 'wechat-article-importer' ); ?>" required></td>
					</tr>
					<tr>
						<th scope="row"><label for="wai_gen_thumbs"><?php esc_html_e( 'Import options', 'wechat-article-importer' ); ?></label></th>
						<td>
							<fieldset>
								<label for="wai_gen_thumbs">
									<input type="checkbox" id="wai_gen_thumbs" name="wai_gen_thumbs" checked>
									<span><?php esc_html_e( 'Generate thumbnails for imported images', 'wechat-article-importer' ); ?></span>
								</label>
								<p class="description"><?php esc_html_e( 'Recommended. Disable this only if your server is slow or fails while importing articles with very large images.', 'wechat-article-importer' ); ?></p>
							</fieldset>
						</td>
					</tr>
				</tbody>
			</table>
			<?php submit_button( __( 'Start Import', 'wechat-article-importer' ), 'primary wai-submit-button' ); ?>
		</form>

		<div id="wai-feedback" style="margin-top: 20px;"></div>
	</div>
	<?php
}

add_action( 'wp_ajax_wai_start_import', 'wai_handle_ajax_start_import' );
function wai_handle_ajax_start_import() {
	check_ajax_referer( 'wai_ajax_nonce' );
	if ( ! current_user_can( WAI_IMPORT_CAPABILITY ) ) {
		wp_send_json_error( array( 'error' => __( 'Insufficient permissions.', 'wechat-article-importer' ) ) );
	}
	$url = isset( $_POST['wechat_url'] ) ? esc_url_raw( wp_unslash( $_POST['wechat_url'] ) ) : '';
	if ( empty( $url ) ) {
		wp_send_json_error( array( 'error' => __( 'Article URL cannot be empty.', 'wechat-article-importer' ) ) );
	}
	if ( ! wai_is_allowed_article_url( $url ) ) {
		wp_send_json_error( array( 'error' => __( 'Only WeChat Official Account article links from https://mp.weixin.qq.com/ are supported.', 'wechat-article-importer' ) ) );
	}

	$cookie_jar_path = wai_create_cookie_jar_path();
	$html            = wai_fetch_remote_url( $url, $cookie_jar_path );

	if ( is_wp_error( $html ) ) {
		wp_delete_file( $cookie_jar_path );
		wp_send_json_error( array( 'error' => $html->get_error_message() ) );
	}

	$article = wai_parse_wechat_article_html( $html );
	if ( empty( $article['content_html'] ) ) {
		wp_delete_file( $cookie_jar_path );
		wp_send_json_error( array( 'error' => __( 'Could not parse the article content. The link may be invalid or the WeChat page structure may have changed.', 'wechat-article-importer' ) ) );
	}

	$task_id   = 'wai_' . md5( uniqid( 'task_', true ) );
	$task_data = array(
		'source_url'        => $url,
		'article_key'       => $article['article_key'],
		'title'             => $article['title'],
		'content_html'      => $article['content_html'],
		'post_date_gmt'     => $article['post_date_gmt'],
		'thumbnail_url'     => $article['thumbnail_url'],
		'cookie_jar_path'   => $cookie_jar_path,
		'image_urls'        => $article['image_urls'],
		'processed_images'  => array(),
	);
	set_transient( $task_id, $task_data, HOUR_IN_SECONDS );

	wp_send_json_success(
		array(
			'task_id'    => $task_id,
			'image_urls' => $article['image_urls'],
			'message'    => __( 'Article parsed successfully. Preparing to download images...', 'wechat-article-importer' ),
		)
	);
}

add_action( 'wp_ajax_wai_process_image', 'wai_handle_ajax_process_image' );
function wai_handle_ajax_process_image() {
	check_ajax_referer( 'wai_ajax_nonce' );
	if ( ! current_user_can( WAI_IMPORT_CAPABILITY ) ) {
		wp_send_json_error( array( 'error' => __( 'Insufficient permissions.', 'wechat-article-importer' ) ) );
	}
	$task_id   = isset( $_POST['task_id'] ) ? sanitize_key( $_POST['task_id'] ) : '';
	$image_url = isset( $_POST['image_url'] ) ? esc_url_raw( wp_unslash( $_POST['image_url'] ) ) : '';

	$generate_thumbnails = isset( $_POST['generate_thumbnails'] ) && 'true' === $_POST['generate_thumbnails'];

	if ( empty( $task_id ) || empty( $image_url ) ) {
		wp_send_json_error( array( 'error' => __( 'Task ID or image URL is invalid.', 'wechat-article-importer' ) ) );
	}

	$task_data = get_transient( $task_id );
	if ( false === $task_data ) {
		wp_send_json_error( array( 'error' => __( 'The task has expired or does not exist.', 'wechat-article-importer' ) ) );
	}
	$allowed_image_urls = isset( $task_data['image_urls'] ) && is_array( $task_data['image_urls'] ) ? array_map( 'wai_normalize_url_attribute', $task_data['image_urls'] ) : array();
	if ( ! wai_is_allowed_image_url( $image_url ) || ! in_array( $image_url, $allowed_image_urls, true ) ) {
		wp_send_json_error( array( 'error' => __( 'The image URL does not belong to the current import task or is not from an allowed WeChat image domain.', 'wechat-article-importer' ) ) );
	}

	require_once ABSPATH . 'wp-admin/includes/media.php';
	require_once ABSPATH . 'wp-admin/includes/file.php';
	require_once ABSPATH . 'wp-admin/includes/image.php';

	$attachment_id = wai_sideload_image( $image_url, 0, $task_data['cookie_jar_path'], null, $generate_thumbnails );

	if ( is_wp_error( $attachment_id ) ) {
		wp_send_json_error(
			array(
				/* translators: %s: Image download error message. */
				'error'     => sprintf( __( 'Image download failed: %s', 'wechat-article-importer' ), $attachment_id->get_error_message() ),
				'image_url' => $image_url,
			)
		);
	}

	$local_url = wp_get_attachment_url( $attachment_id );

	$task_data['processed_images'][ $image_url ] = $local_url;
	set_transient( $task_id, $task_data, HOUR_IN_SECONDS );

	wp_send_json_success(
		array(
			'original_url' => $image_url,
			'local_url'    => $local_url,
		)
	);
}

add_action( 'wp_ajax_wai_finish_import', 'wai_handle_ajax_finish_import' );
function wai_handle_ajax_finish_import() {
	check_ajax_referer( 'wai_ajax_nonce' );
	if ( ! current_user_can( WAI_IMPORT_CAPABILITY ) ) {
		wp_send_json_error( array( 'error' => __( 'Insufficient permissions.', 'wechat-article-importer' ) ) );
	}
	$task_id = isset( $_POST['task_id'] ) ? sanitize_key( $_POST['task_id'] ) : '';
	if ( empty( $task_id ) ) {
		wp_send_json_error( array( 'error' => __( 'Task ID is invalid.', 'wechat-article-importer' ) ) );
	}

	$task_data = get_transient( $task_id );
	if ( false === $task_data ) {
		wp_send_json_error( array( 'error' => __( 'The task has expired or does not exist.', 'wechat-article-importer' ) ) );
	}

	$link_report = array();
	$post_id     = wai_insert_imported_post( $task_data, $link_report );

	if ( is_wp_error( $post_id ) ) {
		if ( ! empty( $task_data['cookie_jar_path'] ) ) {
			wp_delete_file( $task_data['cookie_jar_path'] );
		}
		delete_transient( $task_id );
		/* translators: %s: Post creation error message. */
		wp_send_json_error( array( 'error' => sprintf( __( 'Failed to create the post: %s', 'wechat-article-importer' ), $post_id->get_error_message() ) ) );
	}

	if ( ! empty( $task_data['cookie_jar_path'] ) ) {
		wp_delete_file( $task_data['cookie_jar_path'] );
	}
	delete_transient( $task_id );

	wp_send_json_success(
		array(
			'post_id'         => $post_id,
			'edit_link'       => get_edit_post_link( $post_id, 'raw' ),
			'unsaved_images'  => wai_find_unsaved_images( $task_data ),
			'site_links'      => $link_report['linked'],
			'unchecked_links' => $link_report['unchecked'],
		)
	);
}

/**
 * Imports one article in a single request. Intended for WP-CLI/testing and small articles.
 * Each image left without a local copy raises an E_USER_WARNING, since there is no import
 * screen to list them.
 *
 * @param string              $url  WeChat article URL.
 * @param array<string,mixed> $args Options: generate_thumbnails, post_status, post_author.
 * @return int|WP_Error Post ID or error.
 */
function wai_import_wechat_article( $url, $args = array() ) {
	$url = esc_url_raw( $url );
	if ( empty( $url ) ) {
		return new WP_Error( 'wai_no_url', __( 'Article URL cannot be empty.', 'wechat-article-importer' ) );
	}
	if ( ! wai_is_allowed_article_url( $url ) ) {
		return new WP_Error( 'wai_invalid_article_url', __( 'Only WeChat Official Account article links from https://mp.weixin.qq.com/ are supported.', 'wechat-article-importer' ) );
	}

	$cookie_jar_path = wai_create_cookie_jar_path();
	$html            = wai_fetch_remote_url( $url, $cookie_jar_path );
	if ( is_wp_error( $html ) ) {
		wp_delete_file( $cookie_jar_path );
		return $html;
	}

	$article = wai_parse_wechat_article_html( $html );
	if ( empty( $article['content_html'] ) ) {
		wp_delete_file( $cookie_jar_path );
		return new WP_Error( 'wai_parse_failed', __( 'Could not parse the article content. The link may be invalid or the WeChat page structure may have changed.', 'wechat-article-importer' ) );
	}

	$processed_images    = array();
	$generate_thumbnails = isset( $args['generate_thumbnails'] ) ? (bool) $args['generate_thumbnails'] : true;

	require_once ABSPATH . 'wp-admin/includes/media.php';
	require_once ABSPATH . 'wp-admin/includes/file.php';
	require_once ABSPATH . 'wp-admin/includes/image.php';

	$image_errors = array();
	foreach ( $article['image_urls'] as $image_url ) {
		$attachment_id = wai_sideload_image( $image_url, 0, $cookie_jar_path, null, $generate_thumbnails );
		if ( is_wp_error( $attachment_id ) ) {
			$image_errors[ $image_url ] = $attachment_id->get_error_message();
			continue;
		}
		$local_url = wp_get_attachment_url( $attachment_id );
		if ( $local_url ) {
			$processed_images[ $image_url ] = $local_url;
		}
	}

	$task_data = array(
		'source_url'       => $url,
		'article_key'      => $article['article_key'],
		'title'            => $article['title'],
		'content_html'     => $article['content_html'],
		'post_date_gmt'    => $article['post_date_gmt'],
		'thumbnail_url'    => $article['thumbnail_url'],
		'cookie_jar_path'  => $cookie_jar_path,
		'processed_images' => $processed_images,
		'post_status'      => isset( $args['post_status'] ) ? sanitize_key( (string) $args['post_status'] ) : 'draft',
		'post_author'      => isset( $args['post_author'] ) ? (int) $args['post_author'] : get_current_user_id(),
	);

	$link_report = array();
	$post_id     = wai_insert_imported_post( $task_data, $link_report );
	wp_delete_file( $cookie_jar_path );

	if ( ! is_wp_error( $post_id ) ) {
		foreach ( wai_find_unsaved_images( $task_data ) as $image_url ) {
			trigger_error( sprintf( 'WeChat Article Importer: post %d has no local copy of %s (%s).', $post_id, $image_url, $image_errors[ $image_url ] ?? 'it was not downloaded' ), E_USER_WARNING );
		}
		foreach ( $link_report['unchecked'] as $link_url ) {
			trigger_error( sprintf( 'WeChat Article Importer: post %d still links to %s, since the article it opens could not be identified.', $post_id, $link_url ), E_USER_WARNING );
		}
	}

	return $post_id;
}

/**
 * @return string
 */
function wai_create_cookie_jar_path() {
	return get_temp_dir() . 'wai_cookies_' . wp_generate_password( 12, false ) . '.txt';
}

/**
 * @param string $url             URL to fetch.
 * @param string $cookie_jar_path Cookie jar path.
 * @param int    $max_bytes       Stop after this many bytes; 0 fetches the whole page.
 * @return string|WP_Error
 */
function wai_fetch_remote_url( $url, $cookie_jar_path, $max_bytes = 0 ) {
	$url = wai_normalize_url_attribute( $url );
	if ( ! wai_is_allowed_article_url( $url ) ) {
		return new WP_Error( 'wai_invalid_article_url', __( 'Only WeChat Official Account article links from https://mp.weixin.qq.com/ are supported.', 'wechat-article-importer' ) );
	}

	$ch = curl_init();
	$options = array(
		CURLOPT_URL            => $url,
		CURLOPT_RETURNTRANSFER => true,
		CURLOPT_TIMEOUT        => 30,
		CURLOPT_CONNECTTIMEOUT => 10,
		CURLOPT_COOKIEJAR      => $cookie_jar_path,
		CURLOPT_USERAGENT      => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/108.0.0.0 Safari/537.36',
		CURLOPT_SSL_VERIFYPEER => true,
		CURLOPT_SSL_VERIFYHOST => 2,
		CURLOPT_FOLLOWLOCATION => false,
	);
	if ( defined( 'CURLOPT_PROTOCOLS' ) && defined( 'CURLPROTO_HTTPS' ) ) {
		$options[ CURLOPT_PROTOCOLS ] = CURLPROTO_HTTPS;
	}
	if ( defined( 'CURLOPT_REDIR_PROTOCOLS' ) && defined( 'CURLPROTO_HTTPS' ) ) {
		$options[ CURLOPT_REDIR_PROTOCOLS ] = CURLPROTO_HTTPS;
	}
	if ( defined( 'CURLOPT_LOW_SPEED_LIMIT' ) && defined( 'CURLOPT_LOW_SPEED_TIME' ) ) {
		$options[ CURLOPT_LOW_SPEED_LIMIT ] = 1024;
		$options[ CURLOPT_LOW_SPEED_TIME ]  = 20;
	}
	$head = '';
	if ( $max_bytes > 0 ) {
		// Returning less than it was given makes cURL stop with a write error.
		$options[ CURLOPT_WRITEFUNCTION ] = static function ( $handle, $data ) use ( &$head, $max_bytes ) {
			$head .= $data;
			return strlen( $head ) >= $max_bytes ? 0 : strlen( $data );
		};
	}
	curl_setopt_array( $ch, $options );
	$html      = curl_exec( $ch );
	$http_code = curl_getinfo( $ch, CURLINFO_HTTP_CODE );
	$errno     = curl_errno( $ch );
	$error     = curl_error( $ch );
	curl_close( $ch );
	if ( $max_bytes > 0 ) {
		$stopped = CURLE_WRITE_ERROR === $errno && strlen( $head ) >= $max_bytes;
		$html    = 0 === $errno || $stopped ? $head : '';
		$error   = $stopped ? '' : $error;
	}

	if ( empty( $html ) || ( $http_code && $http_code >= 400 ) ) {
		$message = $error ? $error : sprintf( 'HTTP Code: %s', $http_code );
		/* translators: %s: HTTP or cURL error message. */
		return new WP_Error( 'wai_fetch_failed', sprintf( __( 'Could not fetch article content. The link may be invalid or the server may have a network problem. %s', 'wechat-article-importer' ), $message ) );
	}

	return $html;
}

/**
 * @param string $html Full WeChat page HTML.
 * @return array<string,mixed>
 */
function wai_parse_wechat_article_html( $html ) {
	$doc   = wai_load_html_document( $html );
	$xpath = new DOMXPath( $doc );

	$title = '';
	foreach ( array( '//*[@id="activity-name"]', '//*[contains(concat(" ", normalize-space(@class), " "), " rich_media_title ")]' ) as $query ) {
		$title_node = $xpath->query( $query )->item( 0 );
		if ( $title_node ) {
			$title = trim( wp_strip_all_tags( $title_node->textContent ) );
			if ( '' !== $title ) {
				break;
			}
		}
	}
	if ( empty( $title ) ) {
		/* translators: %s: Current date and time. */
		$title = sprintf( __( 'Untitled - %s', 'wechat-article-importer' ), current_time( 'mysql' ) );
	}

	$content_html = '';
	foreach ( array( '//*[@id="js_content"]', '//*[contains(concat(" ", normalize-space(@class), " "), " rich_media_content ")]' ) as $query ) {
		$content_node = $xpath->query( $query )->item( 0 );
		if ( $content_node ) {
			$content_html = wai_get_node_inner_html( $content_node );
			break;
		}
	}

	$thumbnail_url  = '';
	$thumbnail_node = $xpath->query( '//meta[translate(@property, "ABCDEFGHIJKLMNOPQRSTUVWXYZ", "abcdefghijklmnopqrstuvwxyz") = "og:image"]/@content' )->item( 0 );
	if ( $thumbnail_node ) {
		$thumbnail_url = wai_normalize_url_attribute( $thumbnail_node->nodeValue );
	}

	$post_date_gmt = '';
	if ( preg_match( '/var\s+ct\s*=\s*"(\d+)"/', $html, $time_matches ) ) {
		$publish_timestamp = (int) $time_matches[1];
		$post_date_gmt     = gmdate( 'Y-m-d H:i:s', $publish_timestamp );
	}

	return array(
		'title'         => $title,
		'article_key'   => wai_get_wechat_article_key_from_html( $html ),
		'content_html'  => $content_html,
		'post_date_gmt' => $post_date_gmt,
		'thumbnail_url' => $thumbnail_url,
		'image_urls'    => wai_collect_image_urls( $content_html, $thumbnail_url ),
	);
}

/**
 * @param string $content_html  Article body fragment.
 * @param string $thumbnail_url Featured image URL.
 * @return string[]
 */
function wai_collect_image_urls( $content_html, $thumbnail_url = '' ) {
	$image_urls = array();
	if ( ! empty( $content_html ) ) {
		$doc = wai_load_html_fragment( $content_html );
		$xpath = new DOMXPath( $doc );

		$imgs = $doc->getElementsByTagName( 'img' );
		foreach ( iterator_to_array( $imgs ) as $img ) {
			$img_url = $img->getAttribute( 'data-src' ) ?: $img->getAttribute( 'src' );
			$img_url = wai_normalize_url_attribute( $img_url );
			if ( $img_url && wai_is_allowed_image_url( $img_url ) ) {
				$image_urls[] = $img_url;
			}
		}

		$elements_with_bg = $xpath->query( '//*[contains(@style, "background")]' );
		foreach ( $elements_with_bg as $element ) {
			foreach ( wai_extract_background_urls( $element->getAttribute( 'style' ) ) as $bg_img_url ) {
				if ( wai_is_allowed_image_url( $bg_img_url ) ) {
					$image_urls[] = $bg_img_url;
				}
			}
		}
	}

	if ( $thumbnail_url && wai_is_allowed_image_url( $thumbnail_url ) ) {
		$image_urls[] = $thumbnail_url;
	}

	$image_urls = array_filter( array_map( 'wai_normalize_url_attribute', $image_urls ) );
	return array_values( array_unique( $image_urls ) );
}

/**
 * @param string $content_html     Article body fragment.
 * @param array<string,string> $processed_images Original URL => local URL map.
 * @return string
 */
function wai_prepare_import_content( $content_html, $processed_images = array() ) {
	if ( '' === trim( $content_html ) ) {
		return '';
	}

	$doc   = wai_load_html_fragment( $content_html );
	$xpath = new DOMXPath( $doc );

	wai_replace_processed_image_urls( $doc, $xpath, $processed_images );
	wai_move_block_anchor_links_to_images( $doc );
	wai_remove_wechat_only_elements( $doc, $xpath );
	wai_replace_placeholder_svgs( $doc );
	wai_clean_dom_tree( $doc );
	wai_remove_site_typography_from_tree( $doc, WAI_NO_INHERITED_TYPOGRAPHY );
	wai_simplify_inline_element_styles( $doc );
	wai_unwrap_non_visual_empty_inline_wrappers( $doc );
	wai_unwrap_redundant_spans( $doc );
	wai_merge_adjacent_equivalent_inline_elements( $doc );
	wai_normalize_blank_blocks( $doc );
	wai_remove_wrapper_side_inset_from_tree( $doc );
	wai_remove_paragraph_pull_from_tree( $doc );
	wai_add_attachment_image_attributes_to_tree( $doc );

	$content = wai_get_body_inner_html( $doc );
	if ( ! empty( $processed_images ) ) {
		$content = str_replace( array_keys( $processed_images ), array_values( $processed_images ), $content );
	}

	return trim( $content );
}

/**
 * @param array<string,mixed>                      $task_data   Parsed task data.
 * @param array{linked:int,unchecked:string[]}|null $link_report Receives what wai_link_site_articles() reports.
 * @return int|WP_Error
 */
function wai_insert_imported_post( $task_data, &$link_report = null ) {
	$content     = wai_prepare_import_content( $task_data['content_html'] ?? '', $task_data['processed_images'] ?? array() );
	$article_key = (string) ( $task_data['article_key'] ?? '' );
	$link_report = wai_link_site_articles( $content, $article_key, (string) $task_data['cookie_jar_path'] );
	$content     = $link_report['html'];
	unset( $link_report['html'] );

	$post_data = array(
		'post_title'   => $task_data['title'] ?? '',
		'post_content' => $content,
		'post_status'  => ! empty( $task_data['post_status'] ) ? sanitize_key( (string) $task_data['post_status'] ) : 'draft',
		'post_author'  => ! empty( $task_data['post_author'] ) ? (int) $task_data['post_author'] : get_current_user_id(),
	);
	if ( ! empty( $task_data['post_date_gmt'] ) ) {
		$post_data['post_date_gmt'] = $task_data['post_date_gmt'];
		$post_data['post_date']     = get_date_from_gmt( $task_data['post_date_gmt'] );
	}
	$post_id = wp_insert_post( $post_data, true );

	if ( is_wp_error( $post_id ) ) {
		return $post_id;
	}

	if ( ! empty( $task_data['source_url'] ) ) {
		update_post_meta( $post_id, WAI_SOURCE_URL_META, esc_url_raw( $task_data['source_url'] ) );
	}
	if ( '' !== $article_key ) {
		add_post_meta( $post_id, WAI_ARTICLE_KEY_META, $article_key );
	}
	update_post_meta( $post_id, WAI_CONTENT_HASH_META, md5( $content ) );

	$thumbnail_url    = $task_data['thumbnail_url'] ?? '';
	$processed_images = $task_data['processed_images'] ?? array();
	if ( ! empty( $thumbnail_url ) && isset( $processed_images[ $thumbnail_url ] ) ) {
		$thumb_local_url = $processed_images[ $thumbnail_url ];
		$attachment_id   = attachment_url_to_postid( $thumb_local_url );
		if ( $attachment_id ) {
			set_post_thumbnail( $post_id, $attachment_id );
		}
	}

	return $post_id;
}

/**
 * Points the links of imported HTML to WeChat articles at this site's copies of
 * those articles.
 *
 * The site's copy of an article is the one published post that holds the
 * article's key (see wai_get_article_post_id()). Each import records its own
 * article's key; a link also teaches a key, see wai_match_article_keys().
 *
 * @param string $html            Article HTML.
 * @param string $own_key         Key of the article the HTML is, whose links to itself stay.
 * @param string $cookie_jar_path Cookie jar for the pages of short links.
 * @return array{html:string,linked:int,unchecked:string[]} The HTML, how many links now point
 *     at this site, and the short links whose article could not be read.
 */
function wai_link_site_articles( $html, $own_key, $cookie_jar_path ) {
	$links     = wai_collect_wechat_article_links( $html );
	$unchecked = wai_identify_short_wechat_links( $links, $cookie_jar_path );
	foreach ( wai_match_article_keys( $links ) as $key => $post_id ) {
		add_post_meta( $post_id, WAI_ARTICLE_KEY_META, $key );
	}

	$urls = array();
	foreach ( $links as $link ) {
		$post_id = '' !== $link['key'] && $own_key !== $link['key'] ? wai_get_article_post_id( $link['key'] ) : 0;
		if ( $post_id ) {
			$urls[ $link['url'] ] = get_permalink( $post_id );
		}
	}
	$rewritten = wai_replace_link_urls( $html, $urls );
	return array(
		'html'      => $rewritten['html'],
		'linked'    => $rewritten['replaced'],
		'unchecked' => $unchecked,
	);
}

/**
 * @param string $html HTML.
 * @return array<int,array{url:string,key:string,title:string}> Each link to a WeChat article, in order:
 *     its normalized URL, the article key a long-form URL names ('' for a short link), and
 *     the title its text names (see wai_get_link_title()).
 */
function wai_collect_wechat_article_links( $html ) {
	$links = array();
	preg_match_all( '#<a\b([^>]*)>(.*?)</a>#is', $html, $anchors, PREG_SET_ORDER );
	foreach ( $anchors as $anchor ) {
		$url = wai_get_tag_href( $anchor[1] );
		$key = wai_get_wechat_article_key_from_url( $url );
		if ( '' !== $key || wai_is_short_wechat_article_url( $url ) ) {
			$links[] = array(
				'url'   => $url,
				'key'   => $key,
				'title' => wai_get_link_title( $anchor[2] ),
			);
		}
	}
	return $links;
}

/**
 * @param string $attributes Attributes of an <a> start tag.
 * @return string Its normalized href, or ''.
 */
function wai_get_tag_href( $attributes ) {
	return preg_match( '/\shref\s*=\s*(["\'])(.*?)\1/is', $attributes, $href ) ? wai_normalize_url_attribute( $href[2] ) : '';
}

/**
 * @param string $inner_html Content of a link.
 * @return string The title the link names: a title it quotes in 《》, or else its whole text.
 */
function wai_get_link_title( $inner_html ) {
	$text = trim( preg_replace( '/[\s\x{a0}]+/u', ' ', html_entity_decode( wp_strip_all_tags( $inner_html ), ENT_QUOTES, 'UTF-8' ) ) );
	return preg_match( '/《([^》]+)》/u', $text, $quoted ) ? trim( $quoted[1] ) : $text;
}

/**
 * The key of a WeChat article, which names it by its account, its message and
 * its place in the message: "biz:mid:idx".
 *
 * @param string $biz Account.
 * @param string $mid Message.
 * @param string $idx Place in the message.
 * @return string The key, or '' when a part is not well formed.
 */
function wai_format_wechat_article_key( $biz, $mid, $idx ) {
	$biz = (string) $biz;
	$mid = (string) $mid;
	$idx = (string) $idx;
	return preg_match( '/^[A-Za-z0-9+\/]+=*$/', $biz ) && ctype_digit( $mid ) && ctype_digit( $idx ) ? $biz . ':' . $mid . ':' . $idx : '';
}

/**
 * @param string $url Normalized URL.
 * @return string The key of the article a long-form link names, /s?__biz=…&mid=…&idx=…, or ''.
 */
function wai_get_wechat_article_key_from_url( $url ) {
	$parts = wai_parse_url( $url );
	if ( ! is_array( $parts ) || 'mp.weixin.qq.com' !== wai_normalize_host( $parts['host'] ?? '' ) || '/s' !== ( $parts['path'] ?? '' ) ) {
		return '';
	}
	// Not parse_str(), which would read a "+" in the account as a space.
	$query = array();
	foreach ( explode( '&', (string) ( $parts['query'] ?? '' ) ) as $pair ) {
		$pair = explode( '=', $pair, 2 );
		$query[ rawurldecode( $pair[0] ) ] = rawurldecode( $pair[1] ?? '' );
	}
	return wai_format_wechat_article_key( $query['__biz'] ?? '', $query['mid'] ?? '', $query['idx'] ?? '' );
}

/**
 * @param string $url Normalized URL.
 * @return bool Whether the URL is a short WeChat article link, /s/<token>.
 */
function wai_is_short_wechat_article_url( $url ) {
	$parts = wai_parse_url( $url );
	return is_array( $parts )
		&& 'mp.weixin.qq.com' === wai_normalize_host( $parts['host'] ?? '' )
		&& 1 === preg_match( '#^/s/[A-Za-z0-9_-]+$#', (string) ( $parts['path'] ?? '' ) );
}

/**
 * @param string $html A WeChat article page, or its first WAI_ARTICLE_HEAD_BYTES.
 * @return string The key of the article the page shows, or ''. The page states it
 *     in its first few kilobytes (biz: "…", mid: "…", idx: "…") and again later.
 */
function wai_get_wechat_article_key_from_html( $html ) {
	$parts = array();
	foreach ( array( 'biz' => '[A-Za-z0-9+\/]+=*', 'mid' => '\d+', 'idx' => '\d+' ) as $name => $pattern ) {
		if ( ! preg_match( '/\b' . $name . '\s*[:=]\s*"(' . $pattern . ')"/', (string) $html, $match ) ) {
			return '';
		}
		$parts[] = $match[1];
	}
	return wai_format_wechat_article_key( $parts[0], $parts[1], $parts[2] );
}

/**
 * Gives each short link the key of the article it opens: the key of the
 * imported post whose source it is, or else the key its page states. A page is
 * fetched once per request.
 *
 * @param array<int,array{url:string,key:string,title:string}> $links           Links; short ones get their key.
 * @param string                                                $cookie_jar_path Cookie jar.
 * @param callable                                              $fetch           Fetches a page, as wai_fetch_remote_url() does.
 * @return string[] Short links whose article could not be read; WeChat may refuse the page.
 */
function wai_identify_short_wechat_links( array &$links, $cookie_jar_path, $fetch = 'wai_fetch_remote_url' ) {
	static $keys = array();
	$unchecked   = array();
	foreach ( $links as $index => $link ) {
		if ( '' !== $link['key'] ) {
			continue;
		}
		$url = $link['url'];
		if ( ! isset( $keys[ $url ] ) ) {
			$keys[ $url ] = '';
			$sources      = get_posts(
				array(
					'post_type'      => 'any',
					'post_status'    => 'any',
					'meta_key'       => WAI_SOURCE_URL_META,
					'meta_value'     => $url,
					'fields'         => 'ids',
					'posts_per_page' => 1,
					'lang'           => '',
				)
			);
			if ( $sources ) {
				$keys[ $url ] = (string) get_post_meta( $sources[0], WAI_ARTICLE_KEY_META, true );
			}
			if ( '' === $keys[ $url ] ) {
				$head = call_user_func( $fetch, $url, $cookie_jar_path, WAI_ARTICLE_HEAD_BYTES );
				$keys[ $url ] = is_wp_error( $head ) ? '' : wai_get_wechat_article_key_from_html( $head );
			}
		}
		$links[ $index ]['key'] = $keys[ $url ];
		if ( '' === $keys[ $url ] ) {
			$unchecked[ $url ] = $url;
		}
	}
	return array_values( $unchecked );
}

/**
 * Learns article keys from links: a link to an article whose key no post holds
 * teaches that key to the published post whose title is exactly the link's
 * title, when it is the only post with that title and the other links to the
 * article name no other post.
 *
 * @param array<int,array{url:string,key:string,title:string}> $links Links.
 * @return array<string,int> Key => post that may record it.
 */
function wai_match_article_keys( array $links ) {
	$named = array();
	foreach ( $links as $link ) {
		if ( '' === $link['key'] || '' === $link['title'] ) {
			continue;
		}
		$post_id = wai_get_post_id_by_title( $link['title'] );
		if ( $post_id ) {
			$named[ $link['key'] ][ $post_id ] = true;
		}
	}

	$matches = array();
	foreach ( $named as $key => $post_ids ) {
		if ( 1 === count( $post_ids ) && array() === wai_get_article_post_ids( $key, 'any' ) ) {
			$matches[ $key ] = (int) key( $post_ids );
		}
	}
	return $matches;
}

/**
 * @param string $title Title.
 * @return int The only published post with exactly this title, or 0.
 */
function wai_get_post_id_by_title( $title ) {
	static $post_ids = array();
	if ( ! isset( $post_ids[ $title ] ) ) {
		$matches            = get_posts(
			array(
				'post_type'      => 'post',
				'post_status'    => 'publish',
				'title'          => $title,
				'fields'         => 'ids',
				'posts_per_page' => 2,
				'lang'           => '',
			)
		);
		$post_ids[ $title ] = 1 === count( $matches ) ? (int) $matches[0] : 0;
	}
	return $post_ids[ $title ];
}

/**
 * @param string $key         Article key.
 * @param string $post_status Status to look for.
 * @return int[] Posts that hold the key.
 */
function wai_get_article_post_ids( $key, $post_status ) {
	return array_map(
		'intval',
		get_posts(
			array(
				'post_type'      => 'any',
				'post_status'    => $post_status,
				'meta_key'       => WAI_ARTICLE_KEY_META,
				'meta_value'     => $key,
				'fields'         => 'ids',
				'posts_per_page' => -1,
				'lang'           => '',
			)
		)
	);
}

/**
 * @param string $key Article key.
 * @return int This site's copy of the article: the one published post that holds its key, or 0.
 *     Two published posts that hold one key are two copies of an article, and neither is chosen.
 */
function wai_get_article_post_id( $key ) {
	$post_ids = wai_get_article_post_ids( $key, 'publish' );
	return 1 === count( $post_ids ) ? $post_ids[0] : 0;
}

/**
 * @param string               $html HTML.
 * @param array<string,string> $urls Normalized link URL => URL it now points to.
 * @return array{html:string,replaced:int} The HTML, and how many hrefs changed.
 */
function wai_replace_link_urls( $html, array $urls ) {
	$replaced = 0;
	if ( $urls ) {
		$html = preg_replace_callback(
			'/<a\b[^>]*>/i',
			static function ( $tag ) use ( $urls, &$replaced ) {
				$url = wai_get_tag_href( $tag[0] );
				if ( ! isset( $urls[ $url ] ) ) {
					return $tag[0];
				}
				++$replaced;
				return preg_replace( '/(\shref\s*=\s*)(["\']).*?\2/is', '$1"' . str_replace( array( '\\', '$' ), array( '\\\\', '\\$' ), esc_url( $urls[ $url ] ) ) . '"', $tag[0], 1 );
			},
			$html
		);
	}
	return array(
		'html'     => $html,
		'replaced' => $replaced,
	);
}

/**
 * Points links to this site's posts at their published translations in a
 * language. A translation keeps its original's links, which point at posts in
 * the original's language.
 *
 * @param string $html     HTML.
 * @param string $language Polylang language slug.
 * @return string
 */
function wai_localize_site_links( $html, $language ) {
	if ( '' === $language || ! function_exists( 'pll_get_post' ) ) {
		return $html;
	}
	$site_host = wai_normalize_host( (string) wai_parse_url( home_url(), PHP_URL_HOST ) );
	preg_match_all( '/<a\b([^>]*)>/i', $html, $tags );
	$urls = array();
	foreach ( array_unique( array_map( 'wai_get_tag_href', $tags[1] ) ) as $url ) {
		$parts = wai_parse_url( $url );
		// A query may name something other than the post, so only plain post links change.
		if ( ! is_array( $parts ) || $site_host !== wai_normalize_host( $parts['host'] ?? '' ) || isset( $parts['query'] ) ) {
			continue;
		}
		$post_id     = url_to_postid( $url );
		$translation = $post_id ? (int) pll_get_post( $post_id, $language ) : 0;
		if ( $translation && $translation !== $post_id && 'publish' === get_post_status( $translation ) ) {
			$urls[ $url ] = get_permalink( $translation ) . ( isset( $parts['fragment'] ) ? '#' . $parts['fragment'] : '' );
		}
	}
	return wai_replace_link_urls( $html, $urls )['html'];
}

/**
 * @param string $html Full HTML document.
 * @return DOMDocument
 */
function wai_load_html_document( $html ) {
	libxml_use_internal_errors( true );
	$doc = new DOMDocument();
	$doc->loadHTML( '<?xml encoding="utf-8" ?>' . $html );
	libxml_clear_errors();
	return $doc;
}

/**
 * @param string $html HTML fragment.
 * @return DOMDocument
 */
function wai_load_html_fragment( $html ) {
	libxml_use_internal_errors( true );
	$doc = new DOMDocument();
	$doc->loadHTML( '<?xml encoding="utf-8" ?><!DOCTYPE html><html><body>' . $html . '</body></html>', LIBXML_HTML_NODEFDTD | LIBXML_HTML_NOIMPLIED );
	libxml_clear_errors();
	return $doc;
}

/**
 * @param DOMNode $node Node.
 * @return string
 */
function wai_get_node_inner_html( DOMNode $node ) {
	$doc     = $node instanceof DOMDocument ? $node : $node->ownerDocument;
	$content = '';
	if ( ! $doc ) {
		return $content;
	}
	foreach ( $node->childNodes as $child_node ) {
		$content .= $doc->saveHTML( $child_node );
	}
	return $content;
}

/**
 * @param DOMDocument $doc Document.
 * @return string
 */
function wai_get_body_inner_html( DOMDocument $doc ) {
	$body_node = $doc->getElementsByTagName( 'body' )->item( 0 );
	$content   = '';
	if ( $body_node ) {
		foreach ( $body_node->childNodes as $childNode ) {
			$content .= $doc->saveHTML( $childNode );
		}
	}
	return $content;
}

/**
 * The URLs an image may be downloaded from, in the order the importer tries them:
 * WeChat lazy-loads images from data-src and keeps a placeholder in src.
 *
 * @param DOMElement $img Image element.
 * @return string[] Normalized, non-empty URLs.
 */
function wai_get_image_source_urls( DOMElement $img ) {
	$urls = array();
	foreach ( array( 'data-src', 'src' ) as $attribute ) {
		$url = wai_normalize_url_attribute( $img->getAttribute( $attribute ) );
		if ( '' !== $url ) {
			$urls[] = $url;
		}
	}
	return $urls;
}

/**
 * The local copy of an image's source, or an empty string when the source was not
 * downloaded. An image without a local copy has no src once the content is cleaned.
 *
 * @param DOMElement           $img              Image element.
 * @param array<string,string> $processed_images Original URL => local URL map.
 * @return string
 */
function wai_get_processed_image_url( DOMElement $img, $processed_images ) {
	foreach ( wai_get_image_source_urls( $img ) as $url ) {
		if ( ! empty( $processed_images[ $url ] ) ) {
			return $processed_images[ $url ];
		}
	}
	return '';
}

/**
 * The source URL of every image that the stored article will not show: those in the
 * content that have no local copy, and the featured image if it has none. This is the
 * list an import must report, so none of them is lost silently.
 *
 * @param array<string,mixed> $task_data Task data: content_html, thumbnail_url, processed_images.
 * @return string[]
 */
function wai_find_unsaved_images( $task_data ) {
	$processed_images = $task_data['processed_images'] ?? array();
	$unsaved          = array();

	if ( ! empty( $task_data['content_html'] ) ) {
		$doc = wai_load_html_fragment( $task_data['content_html'] );
		foreach ( $doc->getElementsByTagName( 'img' ) as $img ) {
			$urls = wai_get_image_source_urls( $img );
			if ( $urls && '' === wai_get_processed_image_url( $img, $processed_images ) ) {
				$unsaved[] = $urls[0];
			}
		}
	}

	$thumbnail_url = $task_data['thumbnail_url'] ?? '';
	if ( '' !== $thumbnail_url && empty( $processed_images[ $thumbnail_url ] ) ) {
		$unsaved[] = $thumbnail_url;
	}

	return array_values( array_unique( $unsaved ) );
}

/**
 * @param DOMDocument $doc Document.
 * @param DOMXPath    $xpath XPath.
 * @param array<string,string> $processed_images URL map.
 * @return void
 */
function wai_replace_processed_image_urls( DOMDocument $doc, DOMXPath $xpath, $processed_images ) {
	$imgs = $doc->getElementsByTagName( 'img' );
	foreach ( iterator_to_array( $imgs ) as $img ) {
		$local_url = wai_get_processed_image_url( $img, $processed_images );
		if ( '' !== $local_url ) {
			$img->setAttribute( 'src', $local_url );
		}
	}

	$elements_with_bg = $xpath->query( '//*[contains(@style, "background")]' );
	foreach ( $elements_with_bg as $element ) {
		$style = $element->getAttribute( 'style' );
		foreach ( wai_extract_background_urls( $style ) as $bg_img_url ) {
			if ( isset( $processed_images[ $bg_img_url ] ) ) {
				$style = str_replace( $bg_img_url, $processed_images[ $bg_img_url ], $style );
			}
		}
		$element->setAttribute( 'style', $style );
	}
}

/**
 * @param string $style Inline style.
 * @return string[]
 */
function wai_extract_background_urls( $style ) {
	$urls = array();
	if ( preg_match_all( '/background(?:-image)?\s*:\s*[^;]*url\(([^)]*)\)/i', $style, $matches ) ) {
		foreach ( $matches[1] as $raw_url ) {
			$url = trim( $raw_url, " \t\n\r\0\x0B'\"" );
			$url = wai_normalize_url_attribute( $url );
			if ( $url ) {
				$urls[] = $url;
			}
		}
	}
	return $urls;
}

/**
 * Moves invalid block-wrapping anchors down to their images before TinyMCE can discard them.
 *
 * @param DOMDocument $doc Document.
 * @return void
 */
function wai_move_block_anchor_links_to_images( DOMDocument $doc ) {
	$anchors = iterator_to_array( $doc->getElementsByTagName( 'a' ) );
	$block_tags = array( 'address', 'article', 'aside', 'blockquote', 'div', 'figure', 'figcaption', 'footer', 'header', 'main', 'nav', 'ol', 'p', 'section', 'table', 'ul' );

	foreach ( $anchors as $anchor ) {
		$has_block_child = false;
		foreach ( $block_tags as $tag ) {
			if ( $anchor->getElementsByTagName( $tag )->length > 0 ) {
				$has_block_child = true;
				break;
			}
		}
		if ( ! $has_block_child ) {
			continue;
		}

		$imgs = iterator_to_array( $anchor->getElementsByTagName( 'img' ) );
		if ( empty( $imgs ) ) {
			continue;
		}

		foreach ( $imgs as $img ) {
			if ( 'a' === strtolower( $img->parentNode->nodeName ) ) {
				continue;
			}
			$new_anchor = $doc->createElement( 'a' );
			foreach ( array( 'href', 'target', 'rel', 'title', 'style', 'class' ) as $attr ) {
				if ( $anchor->hasAttribute( $attr ) ) {
					$new_anchor->setAttribute( $attr, $anchor->getAttribute( $attr ) );
				}
			}
			$img->parentNode->insertBefore( $new_anchor, $img );
			$new_anchor->appendChild( $img );
		}
		wai_unwrap_element( $anchor );
	}
}

/**
 * @param DOMDocument $doc Document.
 * @param DOMXPath    $xpath XPath.
 * @return void
 */
function wai_remove_wechat_only_elements( DOMDocument $doc, DOMXPath $xpath ) {
	foreach ( array( 'script', 'style', 'iframe', 'mp-common-profile', 'mp-style-type' ) as $tag_name ) {
		$nodes = iterator_to_array( $doc->getElementsByTagName( $tag_name ) );
		foreach ( $nodes as $node ) {
			if ( $node->parentNode ) {
				$node->parentNode->removeChild( $node );
			}
		}
	}

	$hidden_nodes = $xpath->query( '//*[contains(translate(@style, "ABCDEFGHIJKLMNOPQRSTUVWXYZ", "abcdefghijklmnopqrstuvwxyz"), "display: none")]' );
	foreach ( iterator_to_array( $hidden_nodes ) as $node ) {
		if ( $node->parentNode && '' === trim( $node->textContent ) ) {
			$node->parentNode->removeChild( $node );
		}
	}
}

/**
 * Replaces each empty SVG with a marker that takes its place in the layout.
 *
 * WeChat templates hold an empty box open with an SVG such as
 * float:left;width:0;line-height:0. A floated one makes no line, so its marker
 * makes none either; an inline one makes a line box, and so does its marker.
 *
 * @param DOMDocument $doc Document.
 * @return void
 */
function wai_replace_placeholder_svgs( DOMDocument $doc ) {
	$svgs = iterator_to_array( $doc->getElementsByTagName( 'svg' ) );
	foreach ( $svgs as $svg ) {
		if ( ! wai_is_placeholder_svg( $svg ) ) {
			continue;
		}
		$floats = false;
		foreach ( wai_parse_style_declarations( $svg->getAttribute( 'style' ) ) as $declaration ) {
			if ( 'float' === $declaration['property'] ) {
				$floats = in_array( strtolower( trim( preg_replace( '/!\s*important$/i', '', $declaration['value'] ) ) ), array( 'left', 'right' ), true );
			}
		}
		$svg->parentNode->replaceChild( wai_create_blank_marker( $doc, $floats ? WAI_NO_LINE_MARKER_STYLE : WAI_BLOCK_LINE_MARKER_STYLE ), $svg );
	}
}

/**
 * @param DOMDocument $doc   Document.
 * @param string      $style One of the marker styles.
 * @return DOMElement A marker: a span holding a non-breaking space.
 */
function wai_create_blank_marker( DOMDocument $doc, $style ) {
	$marker = $doc->createElement( 'span', html_entity_decode( '&nbsp;', ENT_QUOTES, 'UTF-8' ) );
	$marker->setAttribute( 'style', $style );
	return $marker;
}

/**
 * @param DOMElement $svg SVG node.
 * @return bool
 */
function wai_is_placeholder_svg( DOMElement $svg ) {
	if ( '' !== trim( $svg->textContent ) ) {
		return false;
	}
	foreach ( array( 'path', 'circle', 'rect', 'line', 'polygon', 'polyline', 'use', 'image' ) as $visible_tag ) {
		if ( $svg->getElementsByTagName( $visible_tag )->length > 0 ) {
			return false;
		}
	}
	return true;
}

/**
 * @param DOMDocument $doc Document.
 * @return void
 */
function wai_clean_dom_tree( DOMDocument $doc ) {
	$xpath = new DOMXPath( $doc );

	// An article's own images are WeChat media, which the import copies, so an
	// image from any other host is removed. One without a usable source stays as
	// the placeholder of an image that could not be downloaded.
	foreach ( iterator_to_array( $xpath->query( '//img[@src]' ) ) as $img ) {
		$src = wai_normalize_url_attribute( $img->getAttribute( 'src' ) );
		if ( '' !== $src && ! wai_is_allowed_image_source( $src ) ) {
			$img->parentNode->removeChild( $img );
		}
	}

	$nodes = $xpath->query( '//*' );
	foreach ( iterator_to_array( $nodes ) as $node ) {
		wai_clean_element_attributes( $node );
	}
}

/**
 * Removes theme-owned typography from every inline style, top down, so each element
 * knows which inheritable properties its ancestors keep.
 *
 * @param DOMNode                                                        $node      Parent node.
 * @param array{font-size:bool,line-height:bool,fixed-line-height:bool} $inherited What the node's
 *     ancestors keep, see wai_remove_site_typography().
 * @return void
 */
function wai_remove_site_typography_from_tree( DOMNode $node, array $inherited ) {
	foreach ( iterator_to_array( $node->childNodes ) as $child ) {
		if ( ! $child instanceof DOMElement ) {
			continue;
		}
		$child_inherited = $inherited;
		if ( $child->hasAttribute( 'style' ) ) {
			$result = wai_remove_site_typography( $child->getAttribute( 'style' ), $inherited );
			if ( '' === $result['style'] ) {
				$child->removeAttribute( 'style' );
			} else {
				$child->setAttribute( 'style', $result['style'] );
			}
			$child_inherited = $result['inherited'];
		}
		wai_remove_site_typography_from_tree( $child, $child_inherited );
	}
}

/**
 * Removes the typography that the site theme owns from one element's inline CSS.
 *
 * The theme sets the article font, body text size and line spacing for each
 * language, and WeChat's copies of them would override it. A declaration is
 * removed only where the inherited theme value can take its place:
 *
 * - font-family, always.
 * - font-size, when it is a body text size (14-18px), no ancestor keeps a
 *   size, and the nearest ancestor that keeps a line-height keeps text
 *   spacing, if any does. The text then gets the article size rather than a
 *   caption size. Inside a box whose line-height is not text spacing, such as
 *   an image wrapper's line-height:0, the theme's spacing cannot reach the
 *   text, which keeps WeChat's spacing; it keeps the size that spacing was set
 *   for too, or the lines under the article size would be spaced further apart
 *   than either WeChat or the theme spaces them.
 * - line-height, when it is text spacing (1.5-2.5, unitless or em), the
 *   element keeps no height that the spacing centres text in, and neither the
 *   element nor an ancestor keeps a size or a line-height (such as an image
 *   wrapper's line-height:0, which a removed child value would then inherit).
 *
 * A style with a `font` shorthand keeps all of its typography, and its
 * children count as keeping a size and line-height. A size or line-height
 * declared more than once stays, since which one applies depends on order and
 * priority. Letter spacing and justified alignment stay: they suit Chinese
 * text, and a theme can override them for other languages with !important.
 *
 * @param string                                                         $style     Inline CSS.
 * @param array{font-size:bool,line-height:bool,fixed-line-height:bool} $inherited Whether an ancestor keeps
 *     each property, and whether the nearest one that keeps a line-height keeps one that is not text spacing.
 * @return array{style:string,inherited:array{font-size:bool,line-height:bool,fixed-line-height:bool}}
 *     The remaining CSS, unchanged when nothing is removed, and what the element's children inherit.
 */
function wai_remove_site_typography( $style, array $inherited ) {
	$declarations = wai_parse_style_declarations( $style );
	$counts       = array_count_values( array_column( $declarations, 'property' ) );
	$sets_height  = isset( $counts['height'] ) || isset( $counts['min-height'] );

	// A font shorthand sets the family, size and line spacing itself: a longhand
	// removed after it would fall back to the shorthand's value, not the theme's.
	if ( isset( $counts['font'] ) ) {
		return array(
			'style'     => $style,
			'inherited' => array(
				'font-size'         => true,
				'line-height'       => true,
				'fixed-line-height' => false,
			),
		);
	}

	$removed         = array();
	$keeps_font_size = false;
	foreach ( $declarations as $index => $declaration ) {
		if ( 'font-family' === $declaration['property'] ) {
			$removed[ $index ] = true;
		} elseif ( 'font-size' === $declaration['property'] ) {
			if ( 1 === $counts['font-size'] && ! $inherited['font-size'] && ! $inherited['fixed-line-height'] && wai_is_body_font_size( $declaration['value'] ) ) {
				$removed[ $index ] = true;
			} else {
				$keeps_font_size = true;
			}
		}
	}

	$keeps_line_height = false;
	$fixed_line_height = $inherited['fixed-line-height'];
	foreach ( $declarations as $index => $declaration ) {
		if ( 'line-height' !== $declaration['property'] ) {
			continue;
		}
		if (
			1 === $counts['line-height']
			&& ! $sets_height
			&& ! $keeps_font_size
			&& ! $inherited['font-size']
			&& ! $inherited['line-height']
			&& wai_is_text_line_height( $declaration['value'] )
		) {
			$removed[ $index ] = true;
		} else {
			$keeps_line_height = true;
			$fixed_line_height = ! wai_is_text_line_height( $declaration['value'] );
		}
	}

	$children_inherit = array(
		'font-size'         => $inherited['font-size'] || $keeps_font_size,
		'line-height'       => $inherited['line-height'] || $keeps_line_height,
		'fixed-line-height' => $fixed_line_height,
	);
	if ( empty( $removed ) ) {
		return array(
			'style'     => $style,
			'inherited' => $children_inherit,
		);
	}

	$kept = array();
	foreach ( $declarations as $index => $declaration ) {
		if ( ! isset( $removed[ $index ] ) ) {
			$kept[] = $declaration['property'] . ':' . $declaration['value'];
		}
	}
	return array(
		'style'     => implode( ';', $kept ),
		'inherited' => $children_inherit,
	);
}

/**
 * @param string $value CSS font-size value.
 * @return bool Whether the value is a body text size, 14-18px.
 */
function wai_is_body_font_size( $value ) {
	if ( ! preg_match( '/^(\d+(?:\.\d+)?|\.\d+)(px|pt)$/i', trim( $value ), $matches ) ) {
		return false;
	}
	$pixels = (float) $matches[1] * ( 'pt' === strtolower( $matches[2] ) ? 4 / 3 : 1 );
	return $pixels >= 14 && $pixels <= 18;
}

/**
 * @param string $value CSS line-height value.
 * @return bool Whether the value is a text line spacing, 1.5-2.5 unitless or em.
 *     Tighter values set badges and labels, not paragraphs.
 */
function wai_is_text_line_height( $value ) {
	if ( ! preg_match( '/^(\d+(?:\.\d+)?|\.\d+)(em)?$/i', trim( $value ), $matches ) ) {
		return false;
	}
	$ratio = (float) $matches[1];
	return $ratio >= 1.5 && $ratio <= 2.5;
}

/**
 * Removes the side inset from the top-level wrappers of an article, the direct
 * children of the content root.
 *
 * @param DOMDocument $doc Document whose body holds the article.
 * @return void
 */
function wai_remove_wrapper_side_inset_from_tree( DOMDocument $doc ) {
	$body = $doc->getElementsByTagName( 'body' )->item( 0 );
	if ( ! $body ) {
		return;
	}
	foreach ( $body->childNodes as $child ) {
		if ( ! $child instanceof DOMElement ) {
			continue;
		}
		$style     = $child->getAttribute( 'style' );
		$new_style = wai_remove_wrapper_side_inset( $child->tagName, $style );
		if ( $new_style === $style ) {
			continue;
		}
		if ( '' === $new_style ) {
			$child->removeAttribute( 'style' );
		} else {
			$child->setAttribute( 'style', $new_style );
		}
	}
}

/**
 * Removes the horizontal padding that insets a top-level wrapper from the article's edge.
 *
 * WeChat often wraps a whole article in one section with `padding: 0 10px`, an
 * edge margin for its phone layout. On the site it pushes the text in from the
 * title and the column edge for no visible reason. The caller decides that an
 * element is top level, a direct child of the content root, since the rule is
 * shared by a DOM walk at import time and an HTML processor walk over stored posts.
 *
 * The wrapper must be a section or div that paints nothing itself: no property
 * named background*, border*, box-shadow or outline*, vendor-prefixed or not.
 * A coloured or bordered box keeps its padding, which is part of its look. The
 * test is by property name, so `box-sizing: border-box` does not count but
 * `border: none` does.
 *
 * Only a plain edge inset goes: every horizontal padding value in the style (the
 * padding shorthand's sides, padding-left, padding-right and the logical
 * padding-inline longhands) must be zero or a pixel length up to
 * WAI_MAX_WRAPPER_SIDE_INSET. Wider values may be an intentional narrow column,
 * and em, %, calc(), var() or !important values cannot be judged, so the style
 * then stays as it is. Vertical padding stays, so `padding: 24px 10px` becomes
 * `padding: 24px 0`.
 *
 * @param string $tag   Tag name of the top-level element.
 * @param string $style Inline CSS of the element.
 * @return string The remaining CSS, or the style as given when nothing is removed.
 */
function wai_remove_wrapper_side_inset( $tag, $style ) {
	if ( ! in_array( strtolower( $tag ), array( 'section', 'div' ), true ) ) {
		return $style;
	}

	$declarations = wai_parse_style_declarations( $style );
	$kept         = array();
	$insets       = array();
	foreach ( $declarations as $declaration ) {
		$property = $declaration['property'];
		$value    = $declaration['value'];

		if ( preg_match( '/^(?:-(?:webkit|moz|ms|o)-)?(?:background|border|box-shadow|outline)/', $property ) ) {
			return $style;
		}

		if ( 'padding' === $property ) {
			// Top, right, bottom and left; a missing side copies the opposite one.
			$sides = preg_split( '/\s+/', $value );
			if ( count( $sides ) > 4 || preg_grep( '/^[a-z0-9.%+-]+$/i', $sides, PREG_GREP_INVERT ) ) {
				return $style;
			}
			$top      = $sides[0];
			$right    = $sides[1] ?? $top;
			$bottom   = $sides[2] ?? $top;
			$left     = $sides[3] ?? $right;
			$insets[] = wai_parse_pixel_length( $right );
			$insets[] = wai_parse_pixel_length( $left );
			if ( 0.0 !== wai_parse_pixel_length( $top ) || 0.0 !== wai_parse_pixel_length( $bottom ) ) {
				$kept[] = 'padding:' . ( $top === $bottom ? $top : $top . ' 0 ' . $bottom ) . ' 0';
			}
		} elseif ( in_array( $property, array( 'padding-left', 'padding-right', 'padding-inline-start', 'padding-inline-end' ), true ) ) {
			$insets[] = wai_parse_pixel_length( $value );
		} elseif ( 'padding-inline' === $property ) {
			$sides = preg_split( '/\s+/', $value );
			if ( count( $sides ) > 2 ) {
				return $style;
			}
			foreach ( $sides as $side ) {
				$insets[] = wai_parse_pixel_length( $side );
			}
		} else {
			$kept[] = $property . ':' . $value;
		}
	}

	foreach ( $insets as $inset ) {
		if ( null === $inset || $inset > WAI_MAX_WRAPPER_SIDE_INSET ) {
			return $style;
		}
	}
	// Nothing to remove when no inset is declared, or all of them are zero already.
	if ( ! $insets || 0.0 === max( $insets ) ) {
		return $style;
	}
	return implode( ';', $kept );
}

/**
 * Removes the negative vertical margins that pull paragraphs into each other.
 *
 * @param DOMDocument $doc Document.
 * @return void
 */
function wai_remove_paragraph_pull_from_tree( DOMDocument $doc ) {
	foreach ( iterator_to_array( $doc->getElementsByTagName( 'p' ) ) as $paragraph ) {
		$style     = $paragraph->getAttribute( 'style' );
		$new_style = wai_remove_paragraph_pull( $paragraph->tagName, $style );
		if ( $new_style !== $style ) {
			$paragraph->setAttribute( 'style', $new_style );
		}
	}
}

/**
 * Removes a negative top or bottom margin from a paragraph.
 *
 * A WeChat template gives every paragraph, blank-line markers included,
 * `margin: 0 0 -5px` to tighten its rhythm. On the site that sets lines in
 * consecutive paragraphs closer together than the lines a paragraph wraps onto,
 * which reads as a mistake. A paragraph holds lines of text, so pulling it into
 * a neighbour always sets lines closer than their spacing. WeChat overlaps
 * decorations with sections, not paragraphs, so other elements keep their
 * negative margins. The caller decides which element is a paragraph, since the
 * rule is shared by a DOM walk at import time and a tag processor walk over
 * stored posts.
 *
 * A negative top or bottom margin becomes zero, in the margin shorthand or a
 * longhand. Horizontal margins stay. Only plain lengths can be judged, so a
 * declaration with calc(), var() or !important stays as it is.
 *
 * @param string $tag   Tag name of the element.
 * @param string $style Inline CSS of the element.
 * @return string The CSS with those margins at zero, or the style as given when none is negative.
 */
function wai_remove_paragraph_pull( $tag, $style ) {
	if ( 'p' !== strtolower( $tag ) ) {
		return $style;
	}

	$changed = false;
	$kept    = array();
	foreach ( wai_parse_style_declarations( $style ) as $declaration ) {
		$property = $declaration['property'];
		$value    = $declaration['value'];

		if ( in_array( $property, array( 'margin-top', 'margin-bottom' ), true ) && wai_is_negative_length( $value ) ) {
			$value   = '0';
			$changed = true;
		} elseif ( 'margin' === $property ) {
			// Top, right, bottom and left; a missing side copies the opposite one.
			$sides     = preg_split( '/\s+/', $value );
			$judgeable = count( $sides ) <= 4;
			foreach ( $sides as $side ) {
				$judgeable = $judgeable && ( wai_is_plain_length( $side ) || 'auto' === strtolower( $side ) );
			}
			if ( $judgeable ) {
				$top    = $sides[0];
				$right  = $sides[1] ?? $top;
				$bottom = $sides[2] ?? $top;
				$left   = $sides[3] ?? $right;
				if ( wai_is_negative_length( $top ) || wai_is_negative_length( $bottom ) ) {
					$top     = wai_is_negative_length( $top ) ? '0' : $top;
					$bottom  = wai_is_negative_length( $bottom ) ? '0' : $bottom;
					$value   = implode( ' ', $left === $right ? ( $top === $bottom ? array( $top, $right ) : array( $top, $right, $bottom ) ) : array( $top, $right, $bottom, $left ) );
					$changed = true;
				}
			}
		}

		$kept[] = $property . ':' . $value;
	}

	return $changed ? implode( ';', $kept ) : $style;
}

/**
 * @param string $value CSS value.
 * @return bool Whether the value is a plain length: a number with a length unit or
 *     a percentage, or a unitless zero. A browser ignores a margin of `-5` or `-5deg`,
 *     so those are not lengths to correct.
 */
function wai_is_plain_length( $value ) {
	return 1 === preg_match( '/^[-+]?(?:(?:\d+(?:\.\d+)?|\.\d+)(?:px|em|rem|ex|ch|vw|vh|vmin|vmax|pt|pc|cm|mm|in|q|%)|0+(?:\.0+)?)$/i', $value );
}

/**
 * @param string $value CSS value.
 * @return bool Whether the value is a plain negative length, such as -5px or -.5em.
 */
function wai_is_negative_length( $value ) {
	return wai_is_plain_length( $value ) && (float) $value < 0;
}

/**
 * @param string $value CSS length.
 * @return float|null The length in pixels when it is a plain pixel length or a
 *     unitless zero, and null for any other value.
 */
function wai_parse_pixel_length( $value ) {
	if ( ! preg_match( '/^(\d+(?:\.\d+)?|\.\d+)(px)?$/i', $value, $matches ) ) {
		return null;
	}
	$length = (float) $matches[1];
	return ( 0.0 === $length || ! empty( $matches[2] ) ) ? $length : null;
}

/**
 * Ties each image to its media library attachment.
 *
 * @param DOMDocument $doc Document.
 * @return void
 */
function wai_add_attachment_image_attributes_to_tree( DOMDocument $doc ) {
	foreach ( iterator_to_array( $doc->getElementsByTagName( 'img' ) ) as $img ) {
		$attributes = wai_get_attachment_image_attributes(
			$img->getAttribute( 'src' ),
			$img->getAttribute( 'class' ),
			$img->hasAttribute( 'width' ) || $img->hasAttribute( 'height' )
		);
		foreach ( $attributes as $name => $value ) {
			$img->setAttribute( $name, $value );
		}
	}
}

/**
 * The attributes that tie an image to its media library attachment: the
 * `wp-image-{ID}` class and the file's width and height, as the editor writes
 * them for an inserted image.
 *
 * WordPress reads them when it shows a post. With them it lazy-loads the images
 * below the first screen, lists the attachment's smaller sizes in srcset and
 * keeps each image's space before it loads. Without them every image of an
 * article downloads in full as soon as the page opens.
 *
 * Only an image whose src is the full-size file of an attachment with known
 * dimensions changes. An image that already names an attachment stays as it is,
 * and one that has a width or height keeps it. The caller reads and writes the
 * attributes, since the rule is shared by a DOM walk at import time and a tag
 * processor walk over stored posts.
 *
 * @param string|null $src            The image's src.
 * @param string|null $class          The image's class attribute.
 * @param bool        $has_dimensions Whether the image has a width or height attribute.
 * @return array<string,string> Attribute values to set; empty when the image stays as it is.
 */
function wai_get_attachment_image_attributes( $src, $class, $has_dimensions ) {
	$class = (string) $class;
	if ( ! is_string( $src ) || '' === $src || preg_match( '/(?:^|\s)wp-image-\d+(?:\s|$)/i', $class ) ) {
		return array();
	}

	$attachment_id = (int) attachment_url_to_postid( $src );
	$size          = $attachment_id > 0 ? wai_get_attachment_image_size( $attachment_id ) : null;
	if ( null === $size ) {
		return array();
	}

	$attributes = array( 'class' => wai_append_class_name( $class, 'wp-image-' . $attachment_id ) );
	if ( ! $has_dimensions ) {
		$attributes['width']  = (string) $size[0];
		$attributes['height'] = (string) $size[1];
	}
	return $attributes;
}

/**
 * The width and height of an attachment's full-size file: from its metadata, or
 * from the file itself when the metadata has none. Attachments saved without
 * thumbnails before 0.3.3 have no metadata.
 *
 * @param int $attachment_id Attachment ID.
 * @return int[]|null Width and height in pixels, or null when the file is not a readable image.
 */
function wai_get_attachment_image_size( $attachment_id ) {
	$metadata = wp_get_attachment_metadata( $attachment_id );
	if ( ! empty( $metadata['width'] ) && ! empty( $metadata['height'] ) ) {
		return array( (int) $metadata['width'], (int) $metadata['height'] );
	}

	$filepath = get_attached_file( $attachment_id );
	$size     = is_string( $filepath ) && is_file( $filepath ) ? getimagesize( $filepath ) : false;
	return $size && $size[0] > 0 && $size[1] > 0 ? array( (int) $size[0], (int) $size[1] ) : null;
}

/**
 * Records the dimensions of an attachment whose metadata has none, as WordPress
 * records them before it makes smaller sizes: no size is added and the file
 * stays as it is, so its content MD5 still finds it.
 *
 * @param int $attachment_id Attachment ID.
 * @return bool Whether the attachment's metadata now has its width and height.
 */
function wai_record_attachment_dimensions( $attachment_id ) {
	$metadata = wp_get_attachment_metadata( $attachment_id );
	if ( ! empty( $metadata['width'] ) && ! empty( $metadata['height'] ) ) {
		return true;
	}

	$size = wai_get_attachment_image_size( $attachment_id );
	if ( null === $size ) {
		return false;
	}

	$metadata = array_merge(
		array( 'sizes' => array() ),
		is_array( $metadata ) ? $metadata : array(),
		array(
			'width'  => $size[0],
			'height' => $size[1],
			'file'   => _wp_relative_upload_path( get_attached_file( $attachment_id ) ),
		)
	);
	return false !== wp_update_attachment_metadata( $attachment_id, $metadata );
}

/**
 * @param DOMElement $element Element.
 * @return void
 */
function wai_clean_element_attributes( DOMElement $element ) {
	$allowed_attrs = array(
		'a'          => array( 'href', 'target', 'rel', 'title', 'style', 'class' ),
		'div'        => array( 'style', 'class' ),
		'img'        => array( 'src', 'alt', 'title', 'style', 'class', 'width', 'height', 'loading', 'decoding' ),
		'section'    => array( 'style', 'class' ),
		'p'          => array( 'style', 'class' ),
		'span'       => array( 'style', 'class' ),
		'h1'         => array( 'style', 'class' ),
		'h2'         => array( 'style', 'class' ),
		'h3'         => array( 'style', 'class' ),
		'h4'         => array( 'style', 'class' ),
		'h5'         => array( 'style', 'class' ),
		'h6'         => array( 'style', 'class' ),
		'blockquote' => array( 'style', 'class' ),
		'figure'     => array( 'style', 'class' ),
		'figcaption' => array( 'style', 'class' ),
		'strong'     => array( 'style', 'class' ),
		'em'         => array( 'style', 'class' ),
		'ul'         => array( 'style', 'class' ),
		'ol'         => array( 'style', 'class' ),
		'li'         => array( 'style', 'class' ),
		'br'         => array(),
	);

	$tag = strtolower( $element->tagName );
	if ( ! isset( $allowed_attrs[ $tag ] ) ) {
		if ( ! in_array( $tag, array( 'html', 'body' ), true ) ) {
			wai_unwrap_element( $element );
		}
		return;
	}
	$allowed_for_tag = $allowed_attrs[ $tag ];

	foreach ( iterator_to_array( $element->attributes ) as $attr ) {
		$name  = strtolower( $attr->name );
		$value = trim( $attr->value );

		if ( '' === $value ) {
			$element->removeAttribute( $attr->name );
			continue;
		}

		if ( 0 === strpos( $name, 'data-' ) || in_array( $name, array( 'leaf', 'nodeleaf', 'linktype', 'formlinkparm', 'align', 'border', 'hspace', 'vspace', 'ismap', 'opacity', 'sizes', 'type', 'usemap', 'aria-label', 'aria-braillelabel', 'aria-description' ), true ) ) {
			$element->removeAttribute( $attr->name );
			continue;
		}

		if ( ! in_array( $name, $allowed_for_tag, true ) ) {
			$element->removeAttribute( $attr->name );
			continue;
		}

		if ( 'style' === $name ) {
			$clean_style = wai_clean_style_attribute( $value );
			if ( '' === $clean_style ) {
				$element->removeAttribute( $attr->name );
			} else {
				$element->setAttribute( 'style', $clean_style );
			}
			continue;
		}

		if ( 'class' === $name ) {
			$clean_class = wai_clean_class_attribute( $value );
			if ( '' === $clean_class ) {
				$element->removeAttribute( $attr->name );
			} else {
				$element->setAttribute( 'class', $clean_class );
			}
			continue;
		}

		if ( in_array( $name, array( 'href', 'src' ), true ) ) {
			$clean_url = wai_normalize_url_attribute( $value );
			if ( '' === $clean_url ) {
				$element->removeAttribute( $attr->name );
			} else {
				$element->setAttribute( $attr->name, $clean_url );
			}
			continue;
		}

		if ( in_array( $name, array( 'width', 'height' ), true ) && ! preg_match( '/^\d{1,5}$/', $value ) ) {
			$element->removeAttribute( $attr->name );
			continue;
		}

		if ( 'target' === $name && ! in_array( strtolower( $value ), array( '_blank', '_self', '_parent', '_top' ), true ) ) {
			$element->removeAttribute( $attr->name );
			continue;
		}

		if ( 'loading' === $name && ! in_array( strtolower( $value ), array( 'lazy', 'eager' ), true ) ) {
			$element->removeAttribute( $attr->name );
			continue;
		}

		if ( 'decoding' === $name && ! in_array( strtolower( $value ), array( 'async', 'sync', 'auto' ), true ) ) {
			$element->removeAttribute( $attr->name );
			continue;
		}
	}

	if ( 'a' === $tag && $element->hasAttribute( 'target' ) && '_blank' === strtolower( $element->getAttribute( 'target' ) ) ) {
		$rel = preg_split( '/\s+/', strtolower( $element->getAttribute( 'rel' ) ) );
		$rel = array_filter( array_unique( array_merge( $rel, array( 'noopener', 'noreferrer' ) ) ) );
		$element->setAttribute( 'rel', implode( ' ', $rel ) );
	}

	if ( 'a' === $tag ) {
		wai_remove_redundant_anchor_title( $element );
	}
}

/**
 * Removes tooltip noise when a WeChat link stores the destination URL as title.
 *
 * @param DOMElement $anchor Anchor element.
 * @return void
 */
function wai_remove_redundant_anchor_title( DOMElement $anchor ) {
	if ( ! $anchor->hasAttribute( 'title' ) || ! $anchor->hasAttribute( 'href' ) ) {
		return;
	}

	$normalized_href  = wai_normalize_url_attribute( $anchor->getAttribute( 'href' ) );
	$normalized_title = wai_normalize_url_attribute( $anchor->getAttribute( 'title' ) );
	if ( '' !== $normalized_href && $normalized_href === $normalized_title ) {
		$anchor->removeAttribute( 'title' );
	}
}

/**
 * @param string $style Inline CSS.
 * @return string
 */
function wai_clean_style_attribute( $style ) {
	$declarations = array();
	// Split on every semicolon, even inside quotes, parentheses or comments, so
	// no declaration can carry another one past the property allowlist.
	foreach ( wai_parse_raw_style_declarations( explode( ';', (string) $style ) ) as $declaration ) {
		$property = $declaration['property'];
		if ( ! wai_is_allowed_style_property( $property ) ) {
			continue;
		}

		$value = wai_clean_style_value( $declaration['value'] );
		if ( '' === $value ) {
			continue;
		}

		if ( function_exists( 'safecss_filter_attr' ) ) {
			$wp_filtered = trim( (string) safecss_filter_attr( $property . ':' . $value ) );
			if ( '' === $wp_filtered && wai_style_value_has_url( $value ) ) {
				continue;
			}
		}

		$declarations[] = $property . ':' . $value;
	}
	return implode( ';', $declarations );
}

/**
 * @param string $property CSS property.
 * @return bool
 */
function wai_is_allowed_style_property( $property ) {
	$allowed = array(
		'align-items',
		'align-self',
		'background',
		'background-clip',
		'background-color',
		'background-image',
		'background-position',
		'background-position-x',
		'background-position-y',
		'background-repeat',
		'background-size',
		'border',
		'border-bottom',
		'border-bottom-color',
		'border-bottom-left-radius',
		'border-bottom-right-radius',
		'border-bottom-style',
		'border-bottom-width',
		'border-color',
		'border-left',
		'border-left-color',
		'border-left-style',
		'border-left-width',
		'border-radius',
		'border-right',
		'border-right-color',
		'border-right-style',
		'border-right-width',
		'border-style',
		'border-top',
		'border-top-color',
		'border-top-left-radius',
		'border-top-right-radius',
		'border-top-style',
		'border-top-width',
		'border-width',
		'box-sizing',
		'clear',
		'color',
		'display',
		'flex',
		'flex-basis',
		'flex-direction',
		'flex-flow',
		'flex-grow',
		'flex-shrink',
		'flex-wrap',
		'float',
		'font',
		'font-family',
		'font-size',
		'font-style',
		'font-weight',
		'height',
		'justify-content',
		'letter-spacing',
		'line-height',
		'margin',
		'margin-bottom',
		'margin-left',
		'margin-right',
		'margin-top',
		'max-height',
		'max-width',
		'min-height',
		'min-width',
		'object-fit',
		'object-position',
		'opacity',
		'overflow',
		'overflow-wrap',
		'overflow-x',
		'overflow-y',
		'padding',
		'padding-bottom',
		'padding-left',
		'padding-right',
		'padding-top',
		'text-align',
		'text-decoration',
		'text-indent',
		'transform',
		'transform-origin',
		'vertical-align',
		'white-space',
		'width',
		'word-break',
		'-moz-transform',
		'-ms-transform',
		'-o-transform',
		'-webkit-background-clip',
		'-webkit-text-fill-color',
		'-webkit-transform',
		'-webkit-transform-origin',
	);

	return in_array( $property, $allowed, true );
}

/**
 * Cleans one CSS value, or returns an empty string to drop the declaration.
 *
 * A value may only load an image through url(), from WeChat media or this site's
 * uploads. CSS escapes can spell any function name, url( included, so a value
 * with a backslash is dropped, and so is a call to any function outside
 * wai_is_allowed_style_function(), since image-set() and its kind load URLs
 * without url().
 *
 * @param string $value CSS value.
 * @return string
 */
function wai_clean_style_value( $value ) {
	$value = trim( preg_replace( '/\s+/', ' ', (string) $value ) );
	if ( '' === $value || preg_match( '/[\\\\<>]/', $value ) ) {
		return '';
	}

	// A function name is the run of name characters, ASCII or not, right before "(".
	preg_match_all( '/((?:[a-z0-9_-]|[^\x00-\x7f])*)\(/i', $value, $calls );
	foreach ( $calls[1] as $name ) {
		if ( '' !== $name && ! wai_is_allowed_style_function( $name ) ) {
			return '';
		}
	}

	// The closing parenthesis is optional: an unclosed url( runs to the end of the value.
	if ( preg_match_all( '/url\(([^)]*)\)?/i', $value, $matches ) ) {
		foreach ( $matches[1] as $index => $raw_url ) {
			$clean_url = wai_normalize_url_attribute( trim( $raw_url, " \t\n\r\0\x0B'\"" ) );
			if ( ! wai_is_allowed_image_source( $clean_url ) ) {
				return '';
			}
			$value = str_replace( $matches[0][ $index ], 'url(' . $clean_url . ')', $value );
		}
	}

	return $value;
}

/**
 * Whether a CSS function only computes a colour, size, gradient or transform, or is
 * url(), whose URL wai_clean_style_value() checks.
 *
 * @param string $name Function name, with or without a vendor prefix.
 * @return bool
 */
function wai_is_allowed_style_function( $name ) {
	$allowed = array(
		'url',
		'var',
		'calc',
		'min',
		'max',
		'clamp',
		'rgb',
		'rgba',
		'hsl',
		'hsla',
		'hwb',
		'lab',
		'lch',
		'oklab',
		'oklch',
		'color',
		'color-mix',
		'linear-gradient',
		'radial-gradient',
		'conic-gradient',
		'repeating-linear-gradient',
		'repeating-radial-gradient',
		'repeating-conic-gradient',
		'matrix',
		'matrix3d',
		'perspective',
		'rotate',
		'rotate3d',
		'rotatex',
		'rotatey',
		'rotatez',
		'scale',
		'scale3d',
		'scalex',
		'scaley',
		'scalez',
		'skew',
		'skewx',
		'skewy',
		'translate',
		'translate3d',
		'translatex',
		'translatey',
		'translatez',
	);

	$name = preg_replace( '/^-(?:webkit|moz|ms|o)-/', '', strtolower( (string) $name ) );
	return in_array( $name, $allowed, true );
}

/**
 * @param string $value CSS value.
 * @return bool
 */
function wai_style_value_has_url( $value ) {
	return (bool) preg_match( '/url\s*\(/i', (string) $value );
}

/**
 * @param string $class Class attribute.
 * @return string
 */
function wai_clean_class_attribute( $class ) {
	$classes = preg_split( '/\s+/', trim( $class ) );
	$classes = array_filter(
		$classes,
		static function ( $class_name ) {
			return ! in_array( $class_name, array( 'rich_pages', 'wxw-img', 'js_insertlocalimg' ), true );
		}
	);
	return implode( ' ', array_unique( $classes ) );
}

/**
 * Replaces the content of blank blocks with editor-stable markers, one per
 * line, so they keep their number of lines.
 *
 * WeChat layouts use blank paragraphs and sections as vertical rhythm, and
 * empty styled sections as rules, bars and spacers. An editor discards an empty
 * block, or a block of breaks alone, so each blank block gets a zero-size span
 * holding a non-breaking space. A line marker sits in a line box, so the block
 * keeps its lines; a block that shows no line, a box whose own height, border
 * or background is all it shows, gets one floated marker, which makes no line.
 *
 * Line breaks go only between markers. wpautop() turns two breaks in a row
 * into a paragraph break and drops a break right after a block tag, and
 * editors drop a trailing break, so a block of breaks alone loses its lines.
 *
 * @param DOMDocument $doc Document.
 * @return void
 */
function wai_normalize_blank_blocks( DOMDocument $doc ) {
	foreach ( array( 'p', 'section' ) as $tag_name ) {
		$nodes = iterator_to_array( $doc->getElementsByTagName( $tag_name ) );
		foreach ( $nodes as $node ) {
			if ( ! wai_is_visually_empty_element( $node ) ) {
				continue;
			}
			$lines = wai_blank_block_line_count( $node );
			while ( $node->firstChild ) {
				$node->removeChild( $node->firstChild );
			}
			if ( 0 === $lines ) {
				$node->appendChild( wai_create_blank_marker( $doc, WAI_NO_LINE_MARKER_STYLE ) );
				continue;
			}
			$line_style = 'p' === strtolower( $node->tagName ) ? WAI_PARAGRAPH_LINE_MARKER_STYLE : WAI_BLOCK_LINE_MARKER_STYLE;
			for ( $i = 0; $i < $lines; $i++ ) {
				if ( $i > 0 ) {
					$node->appendChild( $doc->createElement( 'br' ) );
				}
				$node->appendChild( wai_create_blank_marker( $doc, $line_style ) );
			}
		}
	}
}

/**
 * @param DOMElement $element A blank block: line breaks, white space and markers.
 * @return int Lines the block shows: one per line break, and one more when a
 *     non-breaking space or a line marker follows the last break. A paragraph
 *     shows at least one, since WeChat gives every paragraph a height of at
 *     least 1em; another block shows none when it holds no break or space.
 */
function wai_blank_block_line_count( DOMElement $element ) {
	$breaks    = 0;
	$open_line = false;
	$xpath     = new DOMXPath( $element->ownerDocument );
	foreach ( $xpath->query( './/br | .//text()', $element ) as $node ) {
		if ( XML_ELEMENT_NODE === $node->nodeType ) {
			++$breaks;
			$open_line = false;
		} elseif ( '' !== trim( $node->nodeValue ) && ! wai_is_no_line_marker_span( $node->parentNode ) ) {
			// Collapsible white space makes no line; a non-breaking space does,
			// unless it is inside a floated marker.
			$open_line = true;
		}
	}
	return max( 'p' === strtolower( $element->tagName ) ? 1 : 0, $breaks + ( $open_line ? 1 : 0 ) );
}

/**
 * @param DOMElement $element Element.
 * @return bool Whether the element is blank space that an editor could discard:
 *     a blank paragraph, a blank block that holds a line break (one blank
 *     line, which TinyMCE saves as an empty block), or a blank styled box.
 */
function wai_is_visually_empty_element( DOMElement $element ) {
	$text = trim( str_replace( html_entity_decode( '&nbsp;', ENT_QUOTES, 'UTF-8' ), '', $element->textContent ) );
	if ( '' !== $text ) {
		return false;
	}
	foreach ( array( 'img', 'a', 'ul', 'ol', 'li' ) as $tag_name ) {
		if ( $element->getElementsByTagName( $tag_name )->length > 0 ) {
			return false;
		}
	}

	foreach ( $element->childNodes as $child ) {
		if ( XML_ELEMENT_NODE !== $child->nodeType ) {
			continue;
		}
		$child_tag = strtolower( $child->nodeName );
		if ( 'br' === $child_tag ) {
			continue;
		}
		if ( 'span' === $child_tag && wai_is_blank_block_marker_span( $child ) ) {
			continue;
		}
		if (
			'p' === strtolower( $element->tagName )
			&& wai_is_inline_formatting_tag( $child_tag )
			&& wai_inline_wrapper_has_no_visible_content( $child )
		) {
			continue;
		}
		if ( 'span' === $child_tag && '' === trim( str_replace( html_entity_decode( '&nbsp;', ENT_QUOTES, 'UTF-8' ), '', $child->textContent ) ) && ! $child->hasAttributes() ) {
			continue;
		}
			return false;
	}

	if ( 'p' === strtolower( $element->tagName ) || $element->getElementsByTagName( 'br' )->length > 0 ) {
		return true;
	}
	$style = strtolower( $element->getAttribute( 'style' ) );
	return (bool) preg_match( '/(?:height|background|border|margin|padding)\s*:/', $style );
}

/**
 * @param DOMElement $span Span element.
 * @return bool
 */
function wai_is_blank_block_marker_span( DOMElement $span ) {
	if ( 'span' !== strtolower( $span->tagName ) ) {
		return false;
	}
	$text = trim(
		str_replace(
			array( html_entity_decode( '&nbsp;', ENT_QUOTES, 'UTF-8' ), html_entity_decode( '&#8203;', ENT_QUOTES, 'UTF-8' ) ),
			'',
			$span->textContent
		)
	);
	if ( '' !== $text ) {
		return false;
	}

	$style = strtolower( preg_replace( '/\s+/', '', $span->getAttribute( 'style' ) ) );
	return ( false !== strpos( $style, 'display:inline-block' ) || false !== strpos( $style, 'float:left' ) )
		&& false !== strpos( $style, 'width:0' )
		&& false !== strpos( $style, 'overflow:hidden' )
		&& ( false !== strpos( $style, 'height:0' ) || false !== strpos( $style, 'min-height:1em' ) );
}

/**
 * @param DOMNode|null $node Node.
 * @return bool Whether the node is a floated marker, which makes no line.
 */
function wai_is_no_line_marker_span( $node ) {
	return $node instanceof DOMElement
		&& wai_is_blank_block_marker_span( $node )
		&& false !== strpos( strtolower( preg_replace( '/\s+/', '', $node->getAttribute( 'style' ) ) ), 'float:left' );
}

/**
 * @param DOMElement $element Element.
 * @return bool
 */
function wai_inline_wrapper_has_no_visible_content( DOMElement $element ) {
	$tag = strtolower( $element->tagName );
	if ( ! wai_is_inline_formatting_tag( $tag ) ) {
		return false;
	}

	$text = trim(
		str_replace(
			array( html_entity_decode( '&nbsp;', ENT_QUOTES, 'UTF-8' ), html_entity_decode( '&#8203;', ENT_QUOTES, 'UTF-8' ) ),
			'',
			$element->textContent
		)
	);
	if ( '' !== $text ) {
		return false;
	}

	foreach ( $element->childNodes as $child ) {
		if ( XML_TEXT_NODE === $child->nodeType ) {
			continue;
		}
		if ( XML_ELEMENT_NODE !== $child->nodeType ) {
			return false;
		}
		$child_tag = strtolower( $child->nodeName );
		if ( 'br' === $child_tag ) {
			continue;
		}
		if ( ! wai_is_inline_formatting_tag( $child_tag ) || ! wai_inline_wrapper_has_no_visible_content( $child ) ) {
			return false;
		}
	}

	return true;
}

/**
 * @param DOMDocument $doc Document.
 * @return void
 */
function wai_unwrap_redundant_spans( DOMDocument $doc ) {
	$changed = true;
	while ( $changed ) {
		$changed = false;
		$spans = iterator_to_array( $doc->getElementsByTagName( 'span' ) );
		foreach ( $spans as $span ) {
			if ( $span->attributes->length > 0 ) {
				continue;
			}
			wai_unwrap_element( $span );
			$changed = true;
		}
	}
}

/**
 * Removes declarations that cannot change a default inline text wrapper.
 *
 * This is intentionally property-semantics based rather than source-pattern based: after
 * sanitization, presentational inline nodes frequently retain CSS such as box-sizing even
 * when that declaration has no local box-size dependency. Dropping those no-op fragments
 * lets the existing span unwrapping and equivalent-inline merging produce cleaner output
 * without targeting individual articles or text strings.
 *
 * @param DOMDocument $doc Document.
 * @return void
 */
function wai_simplify_inline_element_styles( DOMDocument $doc ) {
	foreach ( array( 'a', 'em', 'span', 'strong' ) as $tag_name ) {
		$nodes = iterator_to_array( $doc->getElementsByTagName( $tag_name ) );
		foreach ( $nodes as $node ) {
			if ( ! $node->hasAttribute( 'style' ) ) {
				continue;
			}
			$clean_style = wai_remove_ineffective_inline_style_declarations( $node->getAttribute( 'style' ) );
			if ( '' === $clean_style ) {
				$node->removeAttribute( 'style' );
			} else {
				$node->setAttribute( 'style', $clean_style );
			}
		}
	}
}

/**
 * @param string $style Cleaned inline CSS.
 * @return string
 */
function wai_remove_ineffective_inline_style_declarations( $style ) {
	$declarations = wai_parse_style_declarations( $style );
	if ( empty( $declarations ) ) {
		return '';
	}

	$has_box_size_dependency = false;
	foreach ( $declarations as $declaration ) {
		if ( wai_is_box_sizing_dependent_style_property( $declaration['property'] ) ) {
			$has_box_size_dependency = true;
			break;
		}
	}

	$kept = array();
	foreach ( $declarations as $declaration ) {
		if ( 'box-sizing' === $declaration['property'] && ! $has_box_size_dependency ) {
			continue;
		}
		$kept[] = $declaration['property'] . ':' . $declaration['value'];
	}

	return implode( ';', $kept );
}

/**
 * Parses inline CSS into the declarations a browser sees. Not for sanitizing:
 * wai_clean_style_attribute() splits on every semicolon instead.
 *
 * @param string $style Inline CSS.
 * @return array<int,array{property:string,value:string}>
 */
function wai_parse_style_declarations( $style ) {
	return wai_parse_raw_style_declarations( wai_split_style_declarations( (string) $style ) );
}

/**
 * @param string[] $raw_declarations Declarations as "property: value" text.
 * @return array<int,array{property:string,value:string}>
 */
function wai_parse_raw_style_declarations( array $raw_declarations ) {
	$declarations = array();
	foreach ( $raw_declarations as $declaration ) {
		$declaration = trim( preg_replace( '/\s+/', ' ', $declaration ) );
		if ( '' === $declaration || false === strpos( $declaration, ':' ) ) {
			continue;
		}
		list( $property, $value ) = array_map( 'trim', explode( ':', $declaration, 2 ) );
		if ( '' === $property || '' === $value ) {
			continue;
		}
		$declarations[] = array(
			'property' => strtolower( $property ),
			'value'    => $value,
		);
	}
	return $declarations;
}

/**
 * Splits inline CSS on the semicolons that end declarations, as a browser's
 * CSS tokenizer does: not those inside quotes, comments, an unquoted url(), or
 * a (), [] or {} block. Comments stay in the declaration text.
 *
 * @param string $style Inline CSS.
 * @return string[] Raw declarations.
 */
function wai_split_style_declarations( $style ) {
	$declarations = array();
	$current      = '';
	$quote        = '';
	$block_closer = array(
		'(' => ')',
		'[' => ']',
		'{' => '}',
	);
	$closers      = array(); // What closes each block the scan is inside, innermost last.
	$length       = strlen( $style );
	for ( $i = 0; $i < $length; $i++ ) {
		$char = $style[ $i ];
		if ( '\\' === $char && $i + 1 < $length ) {
			$current .= $char . $style[ ++$i ];
			continue;
		}
		if ( '' !== $quote ) {
			// A line break ends an unterminated string.
			if ( $char === $quote || "\n" === $char ) {
				$quote = '';
			}
			$current .= $char;
			continue;
		}

		$end = null;
		if ( '/' === $char && '*' === ( $style[ $i + 1 ] ?? '' ) ) {
			$end = strpos( $style, '*/', $i + 2 );
			$end = false === $end ? $length : $end + 2;
		} elseif ( '(' === $char && wai_starts_unquoted_url( $style, $current, $i ) ) {
			// Quotes and brackets in an unquoted url() are part of the URL.
			$end = $i + 1;
			while ( $end < $length && ')' !== $style[ $end ] ) {
				$end += '\\' === $style[ $end ] ? 2 : 1;
			}
			$end = min( $end + 1, $length );
		}
		if ( null !== $end ) {
			$current .= substr( $style, $i, $end - $i );
			$i        = $end - 1;
			continue;
		}

		if ( '"' === $char || "'" === $char ) {
			$quote = $char;
		} elseif ( isset( $block_closer[ $char ] ) ) {
			$closers[] = $block_closer[ $char ];
		} elseif ( $closers && end( $closers ) === $char ) {
			array_pop( $closers );
		} elseif ( ';' === $char && ! $closers ) {
			$declarations[] = $current;
			$current        = '';
			continue;
		}
		$current .= $char;
	}
	$declarations[] = $current;
	return $declarations;
}

/**
 * @param string $style   Inline CSS.
 * @param string $current The declaration text before the parenthesis.
 * @param int    $offset  Offset of an opening parenthesis in $style.
 * @return bool Whether the parenthesis opens a url() whose URL is not quoted.
 */
function wai_starts_unquoted_url( $style, $current, $offset ) {
	return preg_match( '/(?<![\w\-\\\\\x80-\xff])url$/i', $current )
		&& ! preg_match( '/\G\s*+["\']/', $style, $unused, 0, $offset + 1 );
}

/**
 * @param string $property CSS property.
 * @return bool
 */
function wai_is_box_sizing_dependent_style_property( $property ) {
	return in_array(
		$property,
		array(
			'border',
			'border-bottom',
			'border-bottom-width',
			'border-left',
			'border-left-width',
			'border-right',
			'border-right-width',
			'border-top',
			'border-top-width',
			'border-width',
			'height',
			'max-height',
			'max-width',
			'min-height',
			'min-width',
			'padding',
			'padding-bottom',
			'padding-left',
			'padding-right',
			'padding-top',
			'width',
		),
		true
	);
}

/**
 * Removes inline formatting wrappers that contain no visible text and cannot paint a box.
 *
 * Examples include spans around a bare <br> or a colored non-breaking space. Wrappers with
 * background, border, dimensions, padding, margins, or non-inline display are preserved
 * because they may be intentional visual material even when text is blank.
 *
 * @param DOMDocument $doc Document.
 * @return void
 */
function wai_unwrap_non_visual_empty_inline_wrappers( DOMDocument $doc ) {
	$changed = true;
	while ( $changed ) {
		$changed = false;
		foreach ( array( 'em', 'span', 'strong' ) as $tag_name ) {
			$nodes = iterator_to_array( $doc->getElementsByTagName( $tag_name ) );
			foreach ( $nodes as $node ) {
				if ( wai_is_non_visual_empty_inline_wrapper( $node ) ) {
					wai_unwrap_element( $node );
					$changed = true;
				}
			}
		}
	}
}

/**
 * @param DOMElement $element Element.
 * @return bool
 */
function wai_is_non_visual_empty_inline_wrapper( DOMElement $element ) {
	$tag = strtolower( $element->tagName );
	if ( ! wai_is_inline_formatting_tag( $tag ) ) {
		return false;
	}
	if ( 'span' === $tag && wai_is_blank_block_marker_span( $element ) ) {
		return false;
	}
	if ( $element->hasAttribute( 'style' ) && wai_inline_style_can_paint_empty_wrapper( $element->getAttribute( 'style' ) ) ) {
		return false;
	}
	return wai_inline_wrapper_has_no_visible_content( $element );
}

/**
 * @param string $style Cleaned inline CSS.
 * @return bool
 */
function wai_inline_style_can_paint_empty_wrapper( $style ) {
	foreach ( wai_parse_style_declarations( $style ) as $declaration ) {
		$property = $declaration['property'];
		$value    = strtolower( $declaration['value'] );
		if (
			'display' === $property
			&& ! in_array( $value, array( 'inline', 'initial', 'inherit', 'unset' ), true )
		) {
			return true;
		}
		if ( 0 === strpos( $property, 'background' ) || 0 === strpos( $property, 'border' ) ) {
			return true;
		}
		if ( preg_match( '/^(height|width|min-height|min-width|max-height|max-width|margin|margin-|padding|padding-)/', $property ) ) {
			return true;
		}
	}
	return false;
}

/**
 * Coalesces needless boundaries that WeChat often inserts within one text run.
 *
 * The sanitizer can turn two adjacent source spans into equivalent safe inline elements
 * with identical attributes. Keeping the split is noisy in WordPress and makes future
 * editing harder, so merge only non-interactive phrasing elements where the tag and
 * cleaned attributes are exactly the same. Block elements and anchors are intentionally
 * excluded because their sibling boundaries can carry layout or editor meaning even when
 * attributes match.
 *
 * @param DOMDocument $doc Document.
 * @return void
 */
function wai_merge_adjacent_equivalent_inline_elements( DOMDocument $doc ) {
	wai_merge_adjacent_equivalent_inline_children( $doc->documentElement );
	$doc->normalizeDocument();
}

/**
 * @param DOMNode|null $parent Parent node.
 * @return void
 */
function wai_merge_adjacent_equivalent_inline_children( $parent ) {
	if ( ! $parent ) {
		return;
	}

	$child = $parent->firstChild;
	while ( $child ) {
		$next = $child->nextSibling;
		if (
			$next
			&& XML_ELEMENT_NODE === $child->nodeType
			&& XML_ELEMENT_NODE === $next->nodeType
			&& wai_are_mergeable_inline_elements( $child, $next )
		) {
			while ( $next->firstChild ) {
				$child->appendChild( $next->firstChild );
			}
			$parent->removeChild( $next );
			continue;
		}
		$child = $child->nextSibling;
	}

	$children = iterator_to_array( $parent->childNodes );
	foreach ( $children as $child ) {
		wai_merge_adjacent_equivalent_inline_children( $child );
	}
}

/**
 * @param DOMElement $left  Left element.
 * @param DOMElement $right Right element.
 * @return bool
 */
function wai_are_mergeable_inline_elements( DOMElement $left, DOMElement $right ) {
	$tag = strtolower( $left->tagName );
	if ( $tag !== strtolower( $right->tagName ) ) {
		return false;
	}
	if ( ! wai_is_inline_formatting_tag( $tag ) ) {
		return false;
	}

	return wai_get_element_attribute_signature( $left ) === wai_get_element_attribute_signature( $right );
}

/**
 * @param string $tag Tag name.
 * @return bool
 */
function wai_is_inline_formatting_tag( $tag ) {
	return in_array( strtolower( $tag ), array( 'em', 'span', 'strong' ), true );
}

/**
 * @param DOMElement $element Element.
 * @return array<string,string>
 */
function wai_get_element_attribute_signature( DOMElement $element ) {
	$attributes = array();
	foreach ( iterator_to_array( $element->attributes ) as $attribute ) {
		$attributes[ strtolower( $attribute->name ) ] = $attribute->value;
	}
	ksort( $attributes );
	return $attributes;
}

/**
 * @param DOMElement $element Element.
 * @return void
 */
function wai_unwrap_element( DOMElement $element ) {
	$parent = $element->parentNode;
	if ( ! $parent ) {
		return;
	}
	while ( $element->firstChild ) {
		$parent->insertBefore( $element->firstChild, $element );
	}
	$parent->removeChild( $element );
}

/**
 * @param string $url URL attribute.
 * @return string
 */
function wai_normalize_url_attribute( $url ) {
	$url = html_entity_decode( trim( (string) $url ), ENT_QUOTES, 'UTF-8' );
	if ( '' === $url ) {
		return '';
	}

	$protocol_probe = preg_replace( '/[\x00-\x20]+/', '', $url );
	if ( preg_match( '/^([a-z][a-z0-9+.-]*):/i', $protocol_probe, $matches ) ) {
		$scheme = strtolower( $matches[1] );
		if ( ! in_array( $scheme, array( 'http', 'https' ), true ) ) {
			return '';
		}
	}

	if ( function_exists( 'wp_kses_bad_protocol' ) ) {
		$url = wp_kses_bad_protocol( $url, array( 'http', 'https' ) );
		if ( '' === $url ) {
			return '';
		}
	}

	if ( function_exists( 'esc_url_raw' ) ) {
		return esc_url_raw( $url, array( 'http', 'https' ) );
	}

	return filter_var( $url, FILTER_SANITIZE_URL );
}

/**
 * @param string $image_data Raw image bytes.
 * @return string
 */
function wai_detect_image_mime_type( $image_data ) {
	$probe = ltrim( substr( (string) $image_data, 0, 512 ) );
	if ( preg_match( '/^(?:<\?xml\s|<svg[\s>])/i', $probe ) ) {
		return 'image/svg+xml';
	}

	if ( function_exists( 'finfo_open' ) ) {
		$finfo = finfo_open( FILEINFO_MIME_TYPE );
		if ( $finfo ) {
			$mime_type = finfo_buffer( $finfo, $image_data );
			if ( PHP_VERSION_ID < 80500 ) {
				finfo_close( $finfo );
			}
			if ( is_string( $mime_type ) && '' !== $mime_type ) {
				return strtolower( $mime_type );
			}
		}
	}

	if ( function_exists( 'getimagesizefromstring' ) ) {
		$size = getimagesizefromstring( $image_data );
		if ( is_array( $size ) && ! empty( $size['mime'] ) ) {
			return strtolower( $size['mime'] );
		}
	}

	return '';
}

/**
 * @param string $mime_type MIME type.
 * @return string
 */
function wai_extension_for_allowed_image_mime( $mime_type ) {
	$mime_map = array(
		'image/jpeg' => '.jpg',
		'image/png'  => '.png',
		'image/gif'  => '.gif',
		'image/webp' => '.webp',
	);
	return $mime_map[ strtolower( (string) $mime_type ) ] ?? '';
}

/**
 * @param string $filename Candidate filename.
 * @return string
 */
function wai_sanitize_file_name( $filename ) {
	if ( function_exists( 'sanitize_file_name' ) ) {
		return sanitize_file_name( $filename );
	}
	$filename = preg_replace( '/[^A-Za-z0-9_.-]+/', '-', (string) $filename );
	return trim( $filename, '.-' );
}

/**
 * One attempt to download an image from the WeChat media CDN.
 *
 * @param string $image_url       Normalized, allowed image URL.
 * @param string $cookie_jar_path Cookie jar of the article fetch.
 * @return array{body:string,http_code:int,errno:int,error:string,connected:bool}
 */
function wai_fetch_image_once( $image_url, $cookie_jar_path ) {
	$ch      = curl_init();
	$options = array(
		CURLOPT_URL            => $image_url,
		CURLOPT_RETURNTRANSFER => true,
		CURLOPT_HEADER         => false,
		CURLOPT_TIMEOUT        => 60,
		CURLOPT_CONNECTTIMEOUT => 10,
		CURLOPT_SSL_VERIFYPEER => true,
		CURLOPT_SSL_VERIFYHOST => 2,
		CURLOPT_FOLLOWLOCATION => false,
		CURLOPT_REFERER        => 'https://mp.weixin.qq.com/',
		CURLOPT_USERAGENT      => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/108.0.0.0 Safari/537.36',
		CURLOPT_COOKIEFILE     => $cookie_jar_path,
	);
	if ( defined( 'CURLOPT_PROTOCOLS' ) && defined( 'CURLPROTO_HTTPS' ) ) {
		$options[ CURLOPT_PROTOCOLS ] = CURLPROTO_HTTPS;
	}
	if ( defined( 'CURLOPT_REDIR_PROTOCOLS' ) && defined( 'CURLPROTO_HTTPS' ) ) {
		$options[ CURLOPT_REDIR_PROTOCOLS ] = CURLPROTO_HTTPS;
	}
	if ( defined( 'CURLOPT_MAXFILESIZE' ) ) {
		$options[ CURLOPT_MAXFILESIZE ] = WAI_MAX_IMAGE_BYTES;
	}
	if ( defined( 'CURLOPT_LOW_SPEED_LIMIT' ) && defined( 'CURLOPT_LOW_SPEED_TIME' ) ) {
		$options[ CURLOPT_LOW_SPEED_LIMIT ] = 1024;
		$options[ CURLOPT_LOW_SPEED_TIME ]  = 20;
	}
	curl_setopt_array( $ch, $options );
	$body   = curl_exec( $ch );
	$result = array(
		'body'      => is_string( $body ) ? $body : '',
		'http_code' => (int) curl_getinfo( $ch, CURLINFO_HTTP_CODE ),
		'errno'     => curl_errno( $ch ),
		'error'     => curl_error( $ch ),
		'connected' => curl_getinfo( $ch, CURLINFO_CONNECT_TIME ) > 0,
	);
	curl_close( $ch );

	return $result;
}

/**
 * Whether a failed download attempt is worth repeating: the request never reached the
 * CDN (name resolution or connection failed or timed out), the connection dropped, or
 * the CDN answered "try again later" or with a server error. A timeout after the
 * connection was made is a stalled transfer, which a repeat would only stall again.
 *
 * @param array{http_code:int,errno:int,connected:bool} $attempt Result of wai_fetch_image_once().
 * @return bool
 */
function wai_is_transient_download_failure( array $attempt ) {
	$errno = $attempt['errno'];
	if ( 28 === $errno ) { // CURLE_OPERATION_TIMEDOUT.
		return ! $attempt['connected'];
	}
	// CURLE_COULDNT_RESOLVE_HOST, CURLE_COULDNT_CONNECT, CURLE_PARTIAL_FILE, CURLE_GOT_NOTHING, CURLE_SEND_ERROR, CURLE_RECV_ERROR.
	if ( in_array( $errno, array( 6, 7, 18, 52, 55, 56 ), true ) ) {
		return true;
	}
	return 429 === $attempt['http_code'] || $attempt['http_code'] >= 500;
}

/**
 * Downloads an image from the WeChat media CDN, repeating attempts that fail for a
 * transient reason. A DNS timeout on the CDN host is the usual one: it fails an attempt
 * after the 10 second connect timeout, and the next lookup normally succeeds.
 *
 * @param string   $image_url       Image URL.
 * @param string   $cookie_jar_path Cookie jar of the article fetch.
 * @param callable $fetch           Makes one attempt; replaceable for tests.
 * @return string|WP_Error Image bytes, or the error of the last attempt.
 */
function wai_download_image( $image_url, $cookie_jar_path, $fetch = 'wai_fetch_image_once' ) {
	$image_url = wai_normalize_url_attribute( $image_url );
	if ( empty( $image_url ) ) {
		return new WP_Error( 'no_url', __( 'Image URL cannot be empty.', 'wechat-article-importer' ) );
	}
	if ( ! wai_is_allowed_image_url( $image_url ) ) {
		return new WP_Error( 'invalid_image_url', __( 'The image URL is not from an allowed WeChat image domain.', 'wechat-article-importer' ) );
	}

	for ( $attempt = 1; ; ++$attempt ) {
		$result = $fetch( $image_url, $cookie_jar_path );
		if ( 200 === $result['http_code'] && '' !== $result['body'] ) {
			break;
		}
		if ( $attempt >= WAI_IMAGE_DOWNLOAD_ATTEMPTS || ! wai_is_transient_download_failure( $result ) ) {
			$message = $result['error'] ? $result['error'] : sprintf( 'HTTP Code: %s', $result['http_code'] );
			if ( $attempt > 1 ) {
				$message .= sprintf( ' (after %d attempts)', $attempt );
			}
			/* translators: %s: HTTP or cURL error message. */
			return new WP_Error( 'download_failed', sprintf( __( 'cURL image download failed. %s', 'wechat-article-importer' ), $message ) );
		}
		usleep( WAI_IMAGE_RETRY_DELAY_US );
	}
	if ( strlen( $result['body'] ) > WAI_MAX_IMAGE_BYTES ) {
		return new WP_Error( 'image_too_large', __( 'The image file exceeds the allowed size.', 'wechat-article-importer' ) );
	}

	return $result['body'];
}

function wai_sideload_image( $image_url, $post_id, $cookie_jar_path, $desc = null, $generate_thumbnails = false ) {
	$image_url = wai_normalize_url_attribute( $image_url );

	static $sideload_cache = array();
	$source_url_md5 = md5( $image_url );

	if ( isset( $sideload_cache[ $source_url_md5 ] ) ) {
		return $sideload_cache[ $source_url_md5 ];
	}

	$image_data = wai_download_image( $image_url, $cookie_jar_path );
	if ( is_wp_error( $image_data ) ) {
		return $image_data;
	}

	$attachment_id = wai_create_imported_attachment_from_image_data( $image_url, $image_data, $post_id, $desc, $generate_thumbnails );
	if ( is_wp_error( $attachment_id ) ) {
		return $attachment_id;
	}

	$sideload_cache[ $source_url_md5 ] = $attachment_id;

	return $attachment_id;
}

/**
 * Creates a WordPress attachment from already downloaded importer image bytes.
 *
 * @param string      $image_url           Source WeChat image URL.
 * @param string      $image_data          Raw image bytes.
 * @param int         $post_id             Parent post ID.
 * @param string|null $desc                Attachment title override.
 * @param bool        $generate_thumbnails Whether WordPress makes the smaller sizes. The dimensions are recorded either way.
 * @return int|WP_Error
 */
function wai_create_imported_attachment_from_image_data( $image_url, $image_data, $post_id, $desc = null, $generate_thumbnails = false ) {
	$image_url = wai_normalize_url_attribute( $image_url );
	if ( empty( $image_url ) ) {
		return new WP_Error( 'no_url', __( 'Image URL cannot be empty.', 'wechat-article-importer' ) );
	}
	if ( ! wai_is_allowed_image_url( $image_url ) ) {
		return new WP_Error( 'invalid_image_url', __( 'The image URL is not from an allowed WeChat image domain.', 'wechat-article-importer' ) );
	}
	if ( strlen( $image_data ) > WAI_MAX_IMAGE_BYTES ) {
		return new WP_Error( 'image_too_large', __( 'The image file exceeds the allowed size.', 'wechat-article-importer' ) );
	}

	$source_url_md5 = md5( $image_url );
	$mime_type      = wai_detect_image_mime_type( $image_data );
	$extension      = wai_extension_for_allowed_image_mime( $mime_type );
	if ( '' === $extension ) {
		return new WP_Error( 'unsupported_image_type', __( 'The image format is unsupported or cannot be verified.', 'wechat-article-importer' ) );
	}

	$content_md5            = md5( $image_data );
	$existing_attachment_id = wai_find_attachment_by_content_md5( $content_md5 );
	if ( $existing_attachment_id ) {
		wai_record_attachment_content_md5( $existing_attachment_id, $content_md5 );
		wai_record_attachment_dimensions( $existing_attachment_id );
		return $existing_attachment_id;
	}

	$path          = wai_parse_url( $image_url, PHP_URL_PATH );
	$filename_base = $path ? pathinfo( basename( $path ), PATHINFO_FILENAME ) : 'image';
	$filename_base = '' !== $filename_base ? $filename_base : 'image';
	$unique_part   = substr( $source_url_md5, 0, 8 );
	$filename      = wai_sanitize_file_name( $filename_base . '-' . $unique_part . $extension );

	$upload_dir      = wp_upload_dir();
	$unique_filename = wp_unique_filename( $upload_dir['path'], $filename );
	$filepath        = $upload_dir['path'] . '/' . $unique_filename;

	if ( ! file_put_contents( $filepath, $image_data ) ) {
		return new WP_Error( 'write_failed', __( 'Could not write image data to the file.', 'wechat-article-importer' ) );
	}

	$filetype = wp_check_filetype( $unique_filename, null );
	if ( empty( $filetype['type'] ) || strtolower( $filetype['type'] ) !== $mime_type ) {
		wp_delete_file( $filepath );
		return new WP_Error( 'filetype_mismatch', __( 'The image extension does not match the detected file type.', 'wechat-article-importer' ) );
	}

	$attachment    = array(
		'post_mime_type' => $mime_type,
		'post_title'     => $desc ?: preg_replace( '/\.[^.]+$/', '', $unique_filename ),
		'post_content'   => '',
		'post_status'    => 'inherit',
	);
	$attachment_id = wp_insert_attachment( $attachment, $filepath, $post_id );

	if ( is_wp_error( $attachment_id ) ) {
		wp_delete_file( $filepath );
		return $attachment_id;
	}

	wai_record_attachment_content_md5( $attachment_id, $content_md5 );
	wai_record_imported_attachment_meta( $attachment_id, $image_url );

	if ( $generate_thumbnails ) {
		require_once ABSPATH . 'wp-admin/includes/image.php';
		$attachment_data = wp_generate_attachment_metadata( $attachment_id, $filepath );
		wp_update_attachment_metadata( $attachment_id, $attachment_data );
	}
	// The content names the image's size, so even a fast download needs it.
	wai_record_attachment_dimensions( $attachment_id );

	return $attachment_id;
}

/**
 * @param string $content_md5 MD5 of attachment file bytes.
 * @return int
 */
function wai_find_attachment_by_content_md5( $content_md5 ) {
	$content_md5 = wai_normalize_md5_hash( $content_md5 );
	if ( '' === $content_md5 ) {
		return 0;
	}

	$found = get_posts(
		array(
			'fields'         => 'ids',
			'post_type'      => 'attachment',
			'post_status'    => 'inherit',
			'posts_per_page' => 1,
			'meta_key'       => WAI_ATTACHMENT_CONTENT_MD5_META,
			'meta_value'     => $content_md5,
		)
	);
	return ! empty( $found ) ? (int) $found[0] : 0;
}

/**
 * @param int    $attachment_id Attachment ID.
 * @param string $content_md5   MD5 of attachment file bytes.
 * @return bool
 */
function wai_record_attachment_content_md5( $attachment_id, $content_md5 ) {
	$attachment_id = (int) $attachment_id;
	$content_md5   = wai_normalize_md5_hash( $content_md5 );
	if ( $attachment_id <= 0 || '' === $content_md5 || ! function_exists( 'update_post_meta' ) ) {
		return false;
	}

	update_post_meta( $attachment_id, WAI_ATTACHMENT_CONTENT_MD5_META, $content_md5 );
	return true;
}

/**
 * Records markers that identify attachments newly uploaded by this importer.
 *
 * The site-wide content MD5 metadata can exist on manual uploads too, so these
 * importer-specific keys are only written after this plugin creates a new
 * attachment. Reused existing attachments are intentionally not marked here.
 *
 * @param int    $attachment_id    Attachment ID.
 * @param string $source_image_url Source WeChat image URL.
 * @return bool
 */
function wai_record_imported_attachment_meta( $attachment_id, $source_image_url ) {
	$attachment_id    = (int) $attachment_id;
	$source_image_url = wai_normalize_url_attribute( $source_image_url );

	if ( $attachment_id <= 0 || '' === $source_image_url || ! wai_is_allowed_image_url( $source_image_url ) || ! function_exists( 'update_post_meta' ) ) {
		return false;
	}

	update_post_meta( $attachment_id, WAI_IMPORTED_ATTACHMENT_META, '1' );
	update_post_meta( $attachment_id, WAI_SOURCE_IMAGE_URL_META, $source_image_url );
	return true;
}

/**
 * Ensures a WordPress attachment has the canonical site-wide content MD5 metadata.
 *
 * @param int $attachment_id Attachment ID.
 * @return string Stored MD5 hash, or an empty string when the file cannot be hashed.
 */
function wai_update_attachment_content_md5_meta( $attachment_id ) {
	$attachment_id = (int) $attachment_id;
	if ( $attachment_id <= 0 || ! function_exists( 'get_attached_file' ) ) {
		return '';
	}

	$filepath = get_attached_file( $attachment_id );
	if ( ! is_string( $filepath ) || '' === $filepath || ! is_file( $filepath ) || ! is_readable( $filepath ) ) {
		return '';
	}

	$content_md5 = hash_file( 'md5', $filepath );
	if ( ! is_string( $content_md5 ) ) {
		return '';
	}

	$content_md5 = wai_normalize_md5_hash( $content_md5 );
	if ( '' === $content_md5 ) {
		return '';
	}

	wai_record_attachment_content_md5( $attachment_id, $content_md5 );
	return $content_md5;
}

/**
 * @param mixed $metadata      Attachment metadata.
 * @param int   $attachment_id Attachment ID.
 * @return mixed
 */
function wai_update_attachment_content_md5_meta_on_metadata_update( $metadata, $attachment_id ) {
	wai_update_attachment_content_md5_meta( $attachment_id );
	return $metadata;
}

/**
 * @param string $content_md5 Candidate MD5 hash.
 * @return string Lowercase MD5 hash, or an empty string when invalid.
 */
function wai_normalize_md5_hash( $content_md5 ) {
	$content_md5 = strtolower( trim( (string) $content_md5 ) );
	return preg_match( '/^[a-f0-9]{32}$/', $content_md5 ) ? $content_md5 : '';
}
