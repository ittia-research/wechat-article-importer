<?php
const ABSPATH = '/tmp/wordpress/';
const HOUR_IN_SECONDS = 3600;

function add_action( $hook_name, $callback = '', $priority = 10, $accepted_args = 1 ) {
	$GLOBALS['wai_test_actions'][] = func_get_args();
}
function add_filter( $hook_name, $callback = '', $priority = 10, $accepted_args = 1 ) {
	$GLOBALS['wai_test_filters'][] = func_get_args();
}
function register_activation_hook( $file, $callback ) {
	$GLOBALS['wai_test_activation_hooks'][] = func_get_args();
}
function apply_filters( $tag, $value ) { return $value; }
function add_menu_page() {
	$GLOBALS['wai_test_menu_page_args'] = func_get_args();
	return 'toplevel_page_wechat-article-importer';
}
function admin_url( $path = '' ) { return 'https://example.test/wp-admin/' . $path; }
function plugin_dir_url() { return 'https://example.test/wp-content/plugins/wechat-article-importer/'; }
function plugin_basename( $file ) { return basename( dirname( $file ) ) . '/' . basename( $file ); }
function load_plugin_textdomain() {
	$GLOBALS['wai_test_textdomain_args'] = func_get_args();
	return true;
}
function wp_enqueue_script() {}
function wp_localize_script() { $GLOBALS['wai_test_localized_script_args'] = func_get_args(); }
function wp_create_nonce() { return 'nonce'; }
function esc_html_e( $text ) { echo $text; }
function esc_attr_e( $text ) { echo $text; }
function esc_url( $url ) { return $url; }
function submit_button() {}
function __( $text ) { return $text; }
function get_option( $option, $default = false ) {
	return $GLOBALS['wai_test_options'][ $option ] ?? $default;
}
function update_option( $option, $value ) {
	$GLOBALS['wai_test_options'][ $option ] = $value;
	$GLOBALS['wai_test_updated_options'][] = func_get_args();
	return true;
}
class WAI_Test_Role {
	public $name;
	public $capabilities = array();

	public function __construct( $name, $capabilities = array() ) {
		$this->name         = $name;
		$this->capabilities = array_fill_keys( $capabilities, true );
	}

	public function has_cap( $capability ) {
		return ! empty( $this->capabilities[ $capability ] );
	}

	public function add_cap( $capability ) {
		$this->capabilities[ $capability ] = true;
		$GLOBALS['wai_test_added_caps'][]  = array( $this->name, $capability );
	}
}
function get_role( $role_name ) {
	return $GLOBALS['wai_test_roles'][ $role_name ] ?? null;
}
function current_time() { return '2026-04-26 00:00:00'; }
function wp_strip_all_tags( $text ) { return trim( strip_tags( $text ) ); }
function esc_url_raw( $url, $protocols = null ) { return trim( html_entity_decode( (string) $url, ENT_QUOTES ) ); }
function wp_parse_url( $url, $component = -1 ) { return -1 === $component ? parse_url( $url ) : parse_url( $url, $component ); }
function wp_kses_bad_protocol( $string, $allowed_protocols ) {
	$probe = preg_replace( '/[\x00-\x20]+/', '', (string) $string );
	if ( preg_match( '/^([a-z][a-z0-9+.-]*):/i', $probe, $matches ) && ! in_array( strtolower( $matches[1] ), $allowed_protocols, true ) ) {
		return '';
	}
	return $string;
}
function sanitize_key( $key ) { return strtolower( preg_replace( '/[^a-z0-9_\-]/', '', (string) $key ) ); }
function absint( $value ) { return abs( (int) $value ); }
function wp_unslash( $value ) { return $value; }
function is_admin() { return true; }
function get_current_user_id() { return 1; }
function get_date_from_gmt( $date ) { return $date; }
function get_post_meta( $post_id, $key, $single = false ) {
	$value = $GLOBALS['wai_test_post_meta'][ $post_id ][ $key ] ?? '';
	return $single ? $value : array( $value );
}
function update_post_meta( $post_id, $key, $value ) {
	$GLOBALS['wai_test_post_meta'][ $post_id ][ $key ] = $value;
	$GLOBALS['wai_test_updated_post_meta'][] = func_get_args();
	return true;
}
function add_post_meta( $post_id, $key, $value ) {
	$GLOBALS['wai_test_added_post_meta'][] = func_get_args();
	if ( WAI_ARTICLE_KEY_META === $key ) {
		$GLOBALS['wai_test_site_posts'][ $post_id ]['keys'][] = $value;
	}
	return true;
}
// Answers the article-key, source-URL and title lookups from $GLOBALS['wai_test_site_posts'].
function get_posts( $args ) {
	$GLOBALS['wai_test_get_posts_args'][] = $args;
	$meta_key = $args['meta_key'] ?? '';
	if ( isset( $args['title'] ) || WAI_ARTICLE_KEY_META === $meta_key || WAI_SOURCE_URL_META === $meta_key ) {
		$ids = array();
		foreach ( $GLOBALS['wai_test_site_posts'] ?? array() as $id => $post ) {
			if ( ( 'publish' === $args['post_status'] && 'publish' !== $post['status'] )
				|| ( isset( $args['title'] ) && $post['title'] !== $args['title'] )
				|| ( WAI_ARTICLE_KEY_META === $meta_key && ! in_array( $args['meta_value'], $post['keys'] ?? array(), true ) )
				|| ( WAI_SOURCE_URL_META === $meta_key && $args['meta_value'] !== ( $post['source'] ?? '' ) ) ) {
				continue;
			}
			$ids[] = $id;
		}
		return $ids;
	}
	return $GLOBALS['wai_test_get_posts_results'] ?? array();
}
function get_post() { return $GLOBALS['wai_test_current_post'] ?? null; }
function home_url() { return 'https://example.test'; }
// Translation groups: a list of language => post ID.
function pll_get_post_translations( $post_id ) {
	foreach ( $GLOBALS['wai_test_translations'] ?? array() as $group ) {
		if ( in_array( $post_id, $group, true ) ) {
			return $group;
		}
	}
	return array();
}
function pll_get_post( $post_id, $language ) { return pll_get_post_translations( $post_id )[ $language ] ?? false; }
function pll_get_post_language( $post_id ) { return array_search( $post_id, pll_get_post_translations( $post_id ), true ); }
function get_permalink( $post_id ) { return 'https://example.test/' . ( pll_get_post_language( $post_id ) ?: 'zh' ) . '/post-' . $post_id . '/'; }
function url_to_postid( $url ) { return preg_match( '#^https://example\.test/[a-z]+/post-(\d+)/$#', strtok( $url, '#' ), $match ) ? (int) $match[1] : 0; }
function get_post_status( $post_id ) { return $GLOBALS['wai_test_post_statuses'][ $post_id ] ?? 'publish'; }
function get_attached_file( $attachment_id ) {
	return $GLOBALS['wai_test_attached_files'][ $attachment_id ] ?? '';
}
function wp_upload_dir() {
	return array(
		'path'    => $GLOBALS['wai_test_upload_dir'] ?? sys_get_temp_dir(),
		'baseurl' => 'https://example.test/wp-content/uploads',
	);
}
function wp_unique_filename( $dir, $filename ) {
	$GLOBALS['wai_test_unique_filename_args'][] = func_get_args();
	return $filename;
}
function wp_check_filetype( $filename, $mimes = null ) {
	$extension = strtolower( pathinfo( $filename, PATHINFO_EXTENSION ) );
	$types     = array(
		'jpg'  => 'image/jpeg',
		'jpeg' => 'image/jpeg',
		'png'  => 'image/png',
		'gif'  => 'image/gif',
		'webp' => 'image/webp',
	);
	return array(
		'ext'  => $extension,
		'type' => $types[ $extension ] ?? '',
	);
}
function wp_delete_file( $file ) {
	$GLOBALS['wai_test_deleted_files'][] = $file;
	if ( is_file( $file ) ) {
		unlink( $file );
	}
}
function wp_insert_attachment( $attachment, $filepath, $post_id = 0 ) {
	$attachment_id = $GLOBALS['wai_test_next_attachment_id'] ?? 987;
	$GLOBALS['wai_test_inserted_attachments'][ $attachment_id ] = array(
		'attachment' => $attachment,
		'filepath'   => $filepath,
		'post_id'    => $post_id,
	);
	$GLOBALS['wai_test_attached_files'][ $attachment_id ] = $filepath;
	return $attachment_id;
}
function wp_generate_attachment_metadata( $attachment_id, $filepath ) {
	$GLOBALS['wai_test_generated_attachment_metadata'][] = func_get_args();
	return array( 'file' => basename( $filepath ) );
}
function wp_update_attachment_metadata( $attachment_id, $metadata ) {
	$GLOBALS['wai_test_updated_attachment_metadata'][] = func_get_args();
	$GLOBALS['wai_test_attachment_metadata'][ $attachment_id ] = $metadata;
	return true;
}
function wp_get_attachment_metadata( $attachment_id ) {
	return $GLOBALS['wai_test_attachment_metadata'][ $attachment_id ] ?? false;
}
function attachment_url_to_postid( $url ) {
	$prefix = wp_upload_dir()['baseurl'] . '/';
	if ( 0 !== strpos( $url, $prefix ) ) {
		return 0;
	}
	foreach ( $GLOBALS['wai_test_attached_files'] ?? array() as $attachment_id => $filepath ) {
		if ( _wp_relative_upload_path( $filepath ) === substr( $url, strlen( $prefix ) ) ) {
			return $attachment_id;
		}
	}
	return 0;
}
function _wp_relative_upload_path( $path ) {
	$basedir = $GLOBALS['wai_test_upload_basedir'] ?? '';
	return '' !== $basedir && 0 === strpos( $path, $basedir . '/' ) ? substr( $path, strlen( $basedir ) + 1 ) : $path;
}
class WP_Error {
	private $message;
	public function __construct( $code = '', $message = '' ) { $this->message = $message; }
	public function get_error_message() { return $this->message; }
}
function is_wp_error( $thing ) { return $thing instanceof WP_Error; }

require __DIR__ . '/../wechat-article-importer.php';

$failures = 0;
function assert_true( $condition, $message ) {
	global $failures;
	if ( ! $condition ) {
		$failures++;
		echo "FAIL: {$message}\n";
	} else {
		echo "PASS: {$message}\n";
	}
}
function assert_not_contains( $needle, $haystack, $message ) {
	assert_true( false === strpos( $haystack, $needle ), $message );
}
function assert_contains( $needle, $haystack, $message ) {
	assert_true( false !== strpos( $haystack, $needle ), $message );
}

$registered_callbacks = array();
foreach ( $GLOBALS['wai_test_actions'] as $action_args ) {
	$registered_callbacks[] = $action_args[0] . ':' . $action_args[1];
}
$registered_filters = array();
foreach ( $GLOBALS['wai_test_filters'] as $filter_args ) {
	$registered_filters[] = $filter_args[0] . ':' . $filter_args[1];
}
assert_true( in_array( 'plugins_loaded:wai_load_textdomain', $registered_callbacks, true ), 'textdomain loader is registered on plugins_loaded' );
assert_true( in_array( 'admin_init:wai_maybe_install_capabilities', $registered_callbacks, true ), 'capability installer is registered on admin_init for upgrades' );
assert_true( in_array( 'add_attachment:wai_update_attachment_content_md5_meta', $registered_callbacks, true ), 'attachment creation records canonical content MD5 metadata' );
assert_true( in_array( 'wp_update_attachment_metadata:wai_update_attachment_content_md5_meta_on_metadata_update', $registered_filters, true ), 'attachment metadata updates refresh canonical content MD5 metadata' );
assert_true( 'wai_activate' === $GLOBALS['wai_test_activation_hooks'][0][1], 'activation hook installs importer capability' );

$GLOBALS['wai_test_roles'] = array(
	'administrator' => new WAI_Test_Role( 'administrator' ),
	'editor'        => new WAI_Test_Role( 'editor' ),
	'author'        => new WAI_Test_Role( 'author' ),
);
wai_activate();
assert_true( $GLOBALS['wai_test_roles']['administrator']->has_cap( WAI_IMPORT_CAPABILITY ), 'activation grants importer capability to administrators' );
assert_true( $GLOBALS['wai_test_roles']['editor']->has_cap( WAI_IMPORT_CAPABILITY ), 'activation grants importer capability to editors' );
assert_true( ! $GLOBALS['wai_test_roles']['author']->has_cap( WAI_IMPORT_CAPABILITY ), 'activation does not grant importer capability to authors' );
assert_true( WAI_CAPABILITY_VERSION === $GLOBALS['wai_test_options'][ WAI_CAPABILITY_VERSION_OPTION ], 'activation records capability schema version' );

$GLOBALS['wai_test_options'][ WAI_CAPABILITY_VERSION_OPTION ] = '0';
$GLOBALS['wai_test_roles']['editor']->capabilities = array();
wai_maybe_install_capabilities();
assert_true( $GLOBALS['wai_test_roles']['editor']->has_cap( WAI_IMPORT_CAPABILITY ), 'upgrade installer restores editor importer capability' );
assert_true( WAI_CAPABILITY_VERSION === $GLOBALS['wai_test_options'][ WAI_CAPABILITY_VERSION_OPTION ], 'upgrade installer records capability schema version' );

wai_load_textdomain();
assert_true(
	array( 'wechat-article-importer', false, 'wechat-article-importer/languages' ) === $GLOBALS['wai_test_textdomain_args'],
	'textdomain loader points at the plugin languages directory'
);

wai_add_admin_menu();
assert_true( 'WeChat Article Importer' === $GLOBALS['wai_test_menu_page_args'][0], 'admin page title remains descriptive' );
assert_true( 'Import WeChat' === $GLOBALS['wai_test_menu_page_args'][1], 'admin menu label is Import WeChat' );
assert_true( WAI_IMPORT_CAPABILITY === $GLOBALS['wai_test_menu_page_args'][2], 'admin menu uses plugin-specific importer capability' );

wai_enqueue_admin_scripts( 'toplevel_page_wechat-article-importer' );
assert_true( isset( $GLOBALS['wai_test_localized_script_args'][2]['i18n'] ), 'admin script receives localized strings' );
assert_true( 'Start Import' === $GLOBALS['wai_test_localized_script_args'][2]['i18n']['start_import'], 'localized defaults are English source strings' );
assert_true( false !== strpos( $GLOBALS['wai_test_localized_script_args'][2]['i18n']['step_2_message'], '%1$s' ), 'localized progress message keeps status placeholder' );
assert_true( false !== strpos( $GLOBALS['wai_test_localized_script_args'][2]['i18n']['imported_as_draft_template'], '%s' ), 'localized success message keeps link placeholder' );

$source_image = 'https://mmbiz.qpic.cn/sz_mmbiz_png/example/640?wx_fmt=png&from=appmsg';
$bg_image     = 'https://mmbiz.qpic.cn/sz_mmbiz_jpg/example/bg?wx_fmt=jpeg';
$local_image  = 'https://example.test/wp-content/uploads/2026/04/640-test.png';
$local_bg     = 'https://example.test/wp-content/uploads/2026/04/bg-test.jpg';

assert_true( wai_is_allowed_article_url( 'https://mp.weixin.qq.com/s/3a0p8hyw6oqK0t2tfe2oGw' ), 'allows canonical WeChat article URL' );
assert_true( ! wai_is_allowed_article_url( 'http://mp.weixin.qq.com/s/3a0p8hyw6oqK0t2tfe2oGw' ), 'rejects non-HTTPS article URL' );
assert_true( ! wai_is_allowed_article_url( 'https://example.test/s/3a0p8hyw6oqK0t2tfe2oGw' ), 'rejects non-WeChat article host' );
assert_true( wai_is_allowed_image_url( $source_image ), 'allows WeChat qpic image URL' );
assert_true( ! wai_is_allowed_image_url( 'https://example.test/image.jpg' ), 'rejects non-WeChat image host for server-side fetch' );
assert_true( is_wp_error( wai_sideload_image( 'https://example.test/image.jpg', 0, '/tmp/no-cookie.txt' ) ), 'sideload rejects non-WeChat image URL before cURL' );
assert_true( 'image/svg+xml' === wai_detect_image_mime_type( '<svg xmlns="http://www.w3.org/2000/svg"><path d="M0 0"/></svg>' ), 'SVG bytes are detected' );
assert_true( '' === wai_extension_for_allowed_image_mime( 'image/svg+xml' ), 'SVG is not an allowed upload type' );

assert_true( WAI_ATTACHMENT_CONTENT_MD5_META === '_wai_attachment_content_md5', 'canonical attachment MD5 metadata key is source-agnostic' );
assert_true( WAI_IMPORTED_ATTACHMENT_META === '_wai_imported_attachment', 'imported attachment marker meta key identifies importer-created media' );
assert_true( WAI_SOURCE_IMAGE_URL_META === '_wai_source_image_url', 'source image URL meta key records importer-created media origin' );
assert_true( ! defined( 'WAI_LEGACY_SOURCE_MD5_META' ), 'legacy fork source MD5 metadata constant is removed' );
assert_true( ! defined( 'WAI_UPSTREAM_SOURCE_MD5_META' ), 'upstream source MD5 metadata constant is removed' );
assert_true( ! defined( 'WAI_IMAGE_CONTENT_MD5_META' ), 'importer-only content MD5 metadata constant is removed' );

$site_wide_md5 = '0123456789abcdef0123456789ABCDEF';
assert_true( '0123456789abcdef0123456789abcdef' === wai_normalize_md5_hash( ' ' . $site_wide_md5 . ' ' ), 'MD5 hashes are normalized before storage and lookup' );
assert_true( '' === wai_normalize_md5_hash( 'not-an-md5' ), 'invalid MD5 hashes are rejected' );

$GLOBALS['wai_test_post_meta'] = array();
$GLOBALS['wai_test_updated_post_meta'] = array();
assert_true( wai_record_attachment_content_md5( 456, $site_wide_md5 ), 'canonical content MD5 metadata is recorded for an attachment' );
assert_true( '0123456789abcdef0123456789abcdef' === $GLOBALS['wai_test_post_meta'][456][ WAI_ATTACHMENT_CONTENT_MD5_META ], 'canonical content MD5 metadata is lowercased in post meta' );
assert_true( ! isset( $GLOBALS['wai_test_post_meta'][456]['_wai_source_md5'] ), 'legacy fork source MD5 metadata is not written' );
assert_true( ! isset( $GLOBALS['wai_test_post_meta'][456]['_iafw_source_md5'] ), 'upstream source MD5 metadata is not written' );

$GLOBALS['wai_test_post_meta'] = array();
$GLOBALS['wai_test_updated_post_meta'] = array();
assert_true( wai_record_imported_attachment_meta( 654, $source_image ), 'importer-created attachment metadata is recorded for allowed WeChat image URLs' );
assert_true( '1' === $GLOBALS['wai_test_post_meta'][654][ WAI_IMPORTED_ATTACHMENT_META ], 'importer-created attachment marker is stored' );
assert_true( $source_image === $GLOBALS['wai_test_post_meta'][654][ WAI_SOURCE_IMAGE_URL_META ], 'source WeChat image URL is stored on importer-created attachments' );
assert_true( 2 === count( $GLOBALS['wai_test_updated_post_meta'] ), 'importer-created attachment helper writes only the two importer-specific metadata keys' );
assert_true( ! isset( $GLOBALS['wai_test_post_meta'][654][ WAI_ATTACHMENT_CONTENT_MD5_META ] ), 'importer-created marker helper does not write the source-agnostic MD5 metadata' );
assert_true( ! wai_record_imported_attachment_meta( 655, 'https://example.test/manual-upload.jpg' ), 'importer-created attachment metadata rejects non-WeChat source URLs' );
assert_true( ! isset( $GLOBALS['wai_test_post_meta'][655] ), 'rejected source URL does not mark manual uploads as importer-created media' );

$png_image_data      = base64_decode( 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/p9sAAAAASUVORK5CYII=' );
$tmp_upload_dir      = sys_get_temp_dir() . '/wai-import-test-' . uniqid( '', true );
$expected_image_md5  = md5( $png_image_data );
$GLOBALS['wai_test_upload_dir'] = $tmp_upload_dir;
mkdir( $tmp_upload_dir );

$GLOBALS['wai_test_get_posts_results'] = array();
$GLOBALS['wai_test_post_meta'] = array();
$GLOBALS['wai_test_updated_post_meta'] = array();
$GLOBALS['wai_test_inserted_attachments'] = array();
$GLOBALS['wai_test_next_attachment_id'] = 987;
$new_attachment_id = wai_create_imported_attachment_from_image_data( $source_image, $png_image_data, 0, null, false );
assert_true( 987 === $new_attachment_id, 'new importer image bytes create a new attachment' );
assert_true( $expected_image_md5 === $GLOBALS['wai_test_post_meta'][987][ WAI_ATTACHMENT_CONTENT_MD5_META ], 'new importer attachment receives canonical content MD5 metadata' );
assert_true( '1' === $GLOBALS['wai_test_post_meta'][987][ WAI_IMPORTED_ATTACHMENT_META ], 'new importer attachment receives imported marker metadata' );
assert_true( $source_image === $GLOBALS['wai_test_post_meta'][987][ WAI_SOURCE_IMAGE_URL_META ], 'new importer attachment receives source image URL metadata' );
assert_true( 1 === count( $GLOBALS['wai_test_inserted_attachments'] ), 'new importer image bytes insert exactly one attachment' );
assert_true( is_file( $GLOBALS['wai_test_inserted_attachments'][987]['filepath'] ), 'new importer image bytes are written into the upload directory' );

$GLOBALS['wai_test_get_posts_results'] = array( 777 );
$GLOBALS['wai_test_post_meta'] = array();
$GLOBALS['wai_test_updated_post_meta'] = array();
$GLOBALS['wai_test_inserted_attachments'] = array();
$deduped_attachment_id = wai_create_imported_attachment_from_image_data( $source_image, $png_image_data, 0, null, false );
assert_true( 777 === $deduped_attachment_id, 'deduped importer image bytes reuse an existing attachment' );
assert_true( $expected_image_md5 === $GLOBALS['wai_test_post_meta'][777][ WAI_ATTACHMENT_CONTENT_MD5_META ], 'deduped existing attachment refreshes only canonical content MD5 metadata' );
assert_true( ! isset( $GLOBALS['wai_test_post_meta'][777][ WAI_IMPORTED_ATTACHMENT_META ] ), 'deduped existing attachment is not marked as importer-created media' );
assert_true( ! isset( $GLOBALS['wai_test_post_meta'][777][ WAI_SOURCE_IMAGE_URL_META ] ), 'deduped existing attachment does not receive source image URL metadata' );
assert_true( 0 === count( $GLOBALS['wai_test_inserted_attachments'] ), 'deduped importer image bytes do not insert another attachment' );

wp_delete_file( $GLOBALS['wai_test_attached_files'][987] );
rmdir( $tmp_upload_dir );
unset( $GLOBALS['wai_test_upload_dir'], $GLOBALS['wai_test_next_attachment_id'], $GLOBALS['wai_test_get_posts_results'] );

$GLOBALS['wai_test_get_posts_results'] = array( 789 );
$GLOBALS['wai_test_get_posts_args'] = array();
assert_true( 789 === wai_find_attachment_by_content_md5( $site_wide_md5 ), 'content MD5 lookup can find any attachment by canonical site-wide metadata' );
$last_get_posts_args = $GLOBALS['wai_test_get_posts_args'][ count( $GLOBALS['wai_test_get_posts_args'] ) - 1 ];
assert_true( WAI_ATTACHMENT_CONTENT_MD5_META === $last_get_posts_args['meta_key'], 'content MD5 lookup uses only the canonical metadata key' );
assert_true( ! isset( $last_get_posts_args['meta_query'] ), 'content MD5 lookup no longer checks source-hash compatibility metadata' );
unset( $GLOBALS['wai_test_get_posts_results'] );

$tmp_media_file = tempnam( sys_get_temp_dir(), 'wai-md5-' );
file_put_contents( $tmp_media_file, 'site-wide bytes' );
$GLOBALS['wai_test_attached_files'] = array( 321 => $tmp_media_file );
$expected_tmp_md5 = md5_file( $tmp_media_file );
assert_true( $expected_tmp_md5 === wai_update_attachment_content_md5_meta( 321 ), 'attachment file hashing fills missing canonical MD5 metadata' );
assert_true( $expected_tmp_md5 === $GLOBALS['wai_test_post_meta'][321][ WAI_ATTACHMENT_CONTENT_MD5_META ], 'attachment file hash is stored as canonical MD5 metadata' );
$metadata = array( 'sizes' => array() );
assert_true( $metadata === wai_update_attachment_content_md5_meta_on_metadata_update( $metadata, 321 ), 'attachment metadata update filter preserves WordPress metadata payload' );
unlink( $tmp_media_file );

$fixture = '<section style="line-height: 2.2; letter-spacing: 0.6px; color: rgb(62, 62, 62);" data-pm-slice="0 0 []">'
	. '<p style="margin: 0px;"><span leaf="">谷雨至，雨生百谷。</span></p>'
	. '<p style="margin: 0px;"><span leaf=""><br></span></p>'
	. '<section style="background-color: rgb(4, 116, 61); height: 1px;"><svg viewbox="0 0 1 1" style="float:left;line-height:0;width:0;vertical-align:top;"></svg></section>'
	. '<section style="display: inline-block; width: 20px; height: 55px; background-image: linear-gradient(rgba(33, 136, 45, 0.5) 13%, rgba(186, 237, 134, 0) 100%);" nodeleaf=""></section>'
	. '<mp-common-profile data-id="x">profile garbage</mp-common-profile>'
	. '<a title="" linktype="image" formlinkparm="[{&quot;href&quot;:&quot;https://mp.weixin.qq.com/s/example&quot;}]" href="https://mp.weixin.qq.com/s/example" target="_blank">'
	. '<section style="text-align: center;" nodeleaf=""><img class="rich_pages wxw-img" data-src="' . htmlspecialchars( $source_image, ENT_QUOTES ) . '" data-ratio="0.75" data-w="1080" src="" alt="" style="vertical-align: middle; max-width: 100%; width: 100%; box-sizing: border-box;"></section>'
	. '</a>'
	. '<section style="background: url(' . htmlspecialchars( $bg_image, ENT_QUOTES ) . ') center/cover no-repeat; height: 20px;"></section>'
	. '<p style="display: none;"><mp-style-type data-value="3"></mp-style-type></p>'
	. '</section>';

$clean = wai_prepare_import_content(
	$fixture,
	array(
		$source_image => $local_image,
		$bg_image     => $local_bg,
	)
);

assert_contains( $local_image, $clean, 'image data-src is replaced with local src' );
assert_contains( $local_bg, $clean, 'background image URL is replaced with local URL' );
assert_contains( 'color:rgb(62, 62, 62)', $clean, 'inline color style is preserved' );
assert_contains( 'background-image:linear-gradient', $clean, 'gradient layout style is preserved' );
assert_contains( 'height:55px', $clean, 'dimension style is preserved' );
assert_contains( 'height:0;line-height:0;vertical-align:baseline;overflow:hidden', $clean, 'blank paragraph spacers get non-inflating editor-stable markers' );
assert_contains( '<p style="margin:0px"><span style="display:inline-block;width:0;height:0;line-height:0;vertical-align:baseline;overflow:hidden', $clean, 'blank paragraph spacing is represented by a retained inline marker' );
assert_not_contains( 'min-height:1em;line-height:inherit', $clean, 'blank paragraph marker does not inflate front-end line boxes' );
assert_contains( '<a href="https://mp.weixin.qq.com/s/example"', $clean, 'standard link is preserved' );
assert_contains( '<a href="https://mp.weixin.qq.com/s/example" target="_blank" rel="noopener noreferrer"><img', $clean, 'block-wrapping image link is converted to image-only link' );
assert_not_contains( '<a href="https://mp.weixin.qq.com/s/example" target="_blank" rel="noopener noreferrer"><section', $clean, 'link no longer wraps block sections' );
assert_not_contains( '<svg', $clean, 'placeholder svg is removed' );
assert_not_contains( 'mp-common-profile', $clean, 'WeChat profile element is removed' );
assert_not_contains( 'mp-style-type', $clean, 'hidden WeChat style marker is removed' );
assert_not_contains( 'leaf=', $clean, 'leaf attributes are removed' );
assert_not_contains( 'nodeleaf=', $clean, 'nodeleaf attributes are removed' );
assert_not_contains( 'data-', $clean, 'data attributes are removed from stored content' );
assert_not_contains( 'formlinkparm', $clean, 'WeChat link payload is removed' );
assert_not_contains( 'linktype', $clean, 'WeChat link type is removed' );
assert_not_contains( 'rich_pages', $clean, 'WeChat image class is removed' );
assert_not_contains( 'wxw-img', $clean, 'WeChat image class is removed' );
assert_not_contains( $source_image, $clean, 'remote image URL is not stored in post content' );
assert_not_contains( $bg_image, $clean, 'remote background URL is not stored in post content' );

$split_text_clean = wai_prepare_import_content(
	'<p style="white-space: normal; margin: 0px; padding: 0px; box-sizing: border-box;">'
	. '<span style="box-sizing: border-box;">◉关于</span>'
	. '<span style="box-sizing: border-box;">管奇的合照很多，个人照很少。在合照里，他也总在后排和边上，安安静静，笑容温和。这张照片拍摄于2024年12月，杭州千岛湖，东部网络的年会，他站在那里看着大家交换种子。</span>'
	. '</p>'
);
$expected_split_text_clean = '<p style="white-space:normal;margin:0px;padding:0px;box-sizing:border-box">'
	. '◉关于管奇的合照很多，个人照很少。在合照里，他也总在后排和边上，安安静静，笑容温和。这张照片拍摄于2024年12月，杭州千岛湖，东部网络的年会，他站在那里看着大家交换种子。'
	. '</p>';
assert_true(
	$expected_split_text_clean === $split_text_clean,
	'adjacent text-only box-sizing spans are unwrapped into one clean text run'
);

$styled_split_clean = wai_prepare_import_content(
	'<p><span style="font-size: 13px; color: red;">Hello </span><span style="font-size:13px;color:red">world</span></p>'
);
assert_contains( '<span style="font-size:13px;color:red">Hello world</span>', $styled_split_clean, 'adjacent equivalent styled spans are merged' );
assert_not_contains( '</span><span style="font-size:13px;color:red">', $styled_split_clean, 'equivalent styled spans are not left split' );

$box_sizing_noise_clean = wai_prepare_import_content(
	'<p><span style="color: #04743d; box-sizing: border-box;">官方网站</span><span style="color:#04743d;box-sizing:border-box">www.foodthink.cn</span></p>'
);
assert_contains( '<span style="color:#04743d">官方网站www.foodthink.cn</span>', $box_sizing_noise_clean, 'ineffective inline box-sizing declarations are removed before equivalent spans merge' );

$box_sizing_dependency_clean = wai_prepare_import_content(
	'<p><span style="box-sizing: border-box; width: 10px;">wide</span><span style="box-sizing:border-box;width:10px">text</span></p>'
);
assert_contains( '<span style="box-sizing:border-box;width:10px">widetext</span>', $box_sizing_dependency_clean, 'inline box-sizing is retained when the same style has box-size dependencies' );

$strong_split_clean = wai_prepare_import_content(
	'<p><strong style="box-sizing:border-box">《寻找管奇》</strong><strong style="box-sizing:border-box">《管奇，再会啊》</strong></p>'
);
assert_contains( '<strong>《寻找管奇》《管奇，再会啊》</strong>', $strong_split_clean, 'equivalent semantic inline elements merge after ineffective style cleanup' );

$distinct_split_clean = wai_prepare_import_content(
	'<p><span style="color:red">red</span><span style="color:blue">blue</span></p>'
);
assert_contains( '</span><span style="color:blue">', $distinct_split_clean, 'adjacent spans with different styles stay separate' );

$linked_split_clean = wai_prepare_import_content(
	'<p><a href="https://mp.weixin.qq.com/s/example" target="_blank">first</a><a href="https://mp.weixin.qq.com/s/example" target="_blank">second</a></p>'
);
assert_contains( '</a><a href="https://mp.weixin.qq.com/s/example" target="_blank" rel="noopener noreferrer">second</a>', $linked_split_clean, 'adjacent links keep separate editor boundaries' );

$redundant_anchor_title_clean = wai_prepare_import_content(
	'<p><a href="https://mp.weixin.qq.com/s/example?foo=1&amp;bar=2" title="https://mp.weixin.qq.com/s/example?foo=1&amp;bar=2" target="_blank">image link</a></p>'
);
assert_contains( '<a href="https://mp.weixin.qq.com/s/example?foo=1&amp;bar=2" target="_blank" rel="noopener noreferrer">image link</a>', $redundant_anchor_title_clean, 'redundant URL-only anchor title is removed' );
assert_not_contains( 'title=', $redundant_anchor_title_clean, 'anchor title is removed only when it duplicates href' );

$meaningful_anchor_title_clean = wai_prepare_import_content(
	'<p><a href="https://example.test/article" title="Read the original article">article</a></p>'
);
assert_contains( 'title="Read the original article"', $meaningful_anchor_title_clean, 'meaningful anchor title is preserved' );

$empty_inline_break_clean = wai_prepare_import_content( '<p style="margin:0px"><span style="letter-spacing:0.6px"><br></span></p>' );
assert_contains( 'height:0;line-height:0;vertical-align:baseline;overflow:hidden', $empty_inline_break_clean, 'non-visual empty inline wrappers around line breaks are normalized as blank paragraph spacing' );
assert_not_contains( 'letter-spacing:0.6px"><br', $empty_inline_break_clean, 'non-visual empty inline styles are not retained around bare line breaks' );

$empty_inline_space_clean = wai_prepare_import_content( '<p>视频来源：泽恩<span style="color:rgb(111, 56, 0)"> </span></p>' );
assert_contains( '<p>视频来源：泽恩 </p>', $empty_inline_space_clean, 'non-visual styled wrappers around spacing are unwrapped' );
assert_not_contains( 'color:rgb(111, 56, 0)', $empty_inline_space_clean, 'color-only spacing wrappers are not retained' );

$painted_empty_inline_clean = wai_prepare_import_content( '<p>before<span style="background-color:red"><br></span>after</p>' );
assert_contains( '<span style="background-color:red"><br></span>', $painted_empty_inline_clean, 'empty inline wrappers that may paint a visual box are preserved inside non-empty text blocks' );

$painted_empty_paragraph_clean = wai_prepare_import_content( '<p><span style="background-color:red"><strong><span style="color:white"><br></span></strong></span></p>' );
assert_contains( 'height:0;line-height:0;vertical-align:baseline;overflow:hidden', $painted_empty_paragraph_clean, 'paragraphs containing only empty inline wrappers are normalized as blank spacing' );
assert_not_contains( 'background-color:red', $painted_empty_paragraph_clean, 'empty painted inline wrappers are not retained when the whole paragraph is blank' );

$unsafe = wai_prepare_import_content(
	'<p style="color:red;position:fixed;background:url(javascript:alert(1));filter:expression(alert(1));width:10px"><a href="javascript:alert(1)" target="_blank">bad</a><svg xmlns="http://www.w3.org/2000/svg"><path d="M0 0"></path></svg></p>'
);
assert_contains( 'color:red', $unsafe, 'safe style declarations are retained when unsafe declarations are removed' );
assert_not_contains( 'javascript', strtolower( $unsafe ), 'javascript URLs are removed from href/style attributes' );
assert_not_contains( 'expression', strtolower( $unsafe ), 'CSS expression payload is removed' );
assert_not_contains( 'position:fixed', strtolower( $unsafe ), 'unsupported positioning CSS is removed' );
assert_not_contains( '<svg', strtolower( $unsafe ), 'inline SVG source is removed from stored content' );
assert_not_contains( '<path', strtolower( $unsafe ), 'inline SVG child source is removed from stored content' );

$safe_style = wai_clean_style_attribute( 'background-image: url(' . $source_image . '); color: red; width: 10px;' );
assert_contains( 'background-image:url(' . $source_image . ')', $safe_style, 'safe WeChat CSS image URLs are retained for replacement' );
assert_contains( 'color:red', $safe_style, 'safe color style survives CSS sanitizer' );

$remote_styles = array(
	'background-image:url(https://tracker.example/p.gif)',
	'background-image:url("https://tracker.example/p.gif")',
	'background-image:URL( https://tracker.example/p.gif )',
	'background-image:url(https://tracker.example/p.gif',
	'background:linear-gradient(red, blue), url(https://tracker.example/p.gif)',
	'background-image:url(https://tracker.example/wp-content/uploads/p.gif)',
	'background-image:url(//tracker.example/p.gif)',
	'background-image:\75 rl(https://tracker.example/p.gif)',
	'background-image:\000075rl(https://tracker.example/p.gif)',
	'background-image:u\72l(https://tracker.example/p.gif)',
	'background-image:image-set("https://tracker.example/p.gif" 1x)',
	'background-image:-webkit-image-set("https://tracker.example/p.gif" 1x)',
	'background-image:cross-fade(url(' . $source_image . '), "https://tracker.example/p.gif", 50%)',
	'background-image:image("https://tracker.example/p.gif")',
	'width:expression(alert(1))',
);
foreach ( $remote_styles as $remote_style ) {
	assert_true( 'color:red' === wai_clean_style_attribute( $remote_style . ';color:red' ), 'style that may load a remote resource is dropped: ' . $remote_style );
}
$kept_functions = 'color:rgba(0, 0, 0, 0.5);transform:translate3d(0px, 0px, 0px) rotateY(180deg) perspective(0px);-webkit-transform:scale(1.2);width:calc(100% - 20px);background-image:-webkit-linear-gradient(top, rgb(255, 0, 0), transparent);background:url(' . $local_bg . ') center/cover;color:var(--weui-FG-0)';
assert_true( $kept_functions === wai_clean_style_attribute( $kept_functions ), 'colour, size, gradient and transform functions and local url() are kept' );

$remote_images = wai_prepare_import_content(
	'<p>a<img src="https://tracker.example/q.gif" alt="">b<img src="https://tracker.example/wp-content/uploads/q.gif">c<img src="//tracker.example/q.gif">d</p>'
	. '<p><img src="' . $local_image . '" alt="local"><img src="' . $source_image . '" alt="wechat"><img data-src="https://mmbiz.qpic.cn/unprocessed/0" src="" alt="failed"></p>'
);
assert_not_contains( 'tracker.example', $remote_images, 'images from other hosts are not stored' );
assert_contains( '<p>abcd</p>', $remote_images, 'images from other hosts are removed, with the text around them kept' );
assert_contains( '<img alt="failed">', $remote_images, 'an image that could not be downloaded keeps its placeholder' );
assert_contains( '<img src="' . $local_image . '" alt="local">', $remote_images, 'local upload images are kept' );
assert_contains( '<img src="' . htmlspecialchars( $source_image, ENT_QUOTES ) . '" alt="wechat">', $remote_images, 'unprocessed WeChat images are kept' );

$urls = wai_collect_image_urls( $fixture, 'https://mmbiz.qpic.cn/cover/0?wx_fmt=jpeg' );
assert_true( in_array( $source_image, $urls, true ), 'collector finds img data-src URL' );
assert_true( in_array( $bg_image, $urls, true ), 'collector finds background image URL' );
assert_true( in_array( 'https://mmbiz.qpic.cn/cover/0?wx_fmt=jpeg', $urls, true ), 'collector includes thumbnail URL' );
assert_true( count( $urls ) === count( array_unique( $urls ) ), 'collector deduplicates image URLs' );
assert_true( ! in_array( 'https://example.test/not-allowed.jpg', wai_collect_image_urls( '<p><img data-src="https://example.test/not-allowed.jpg"></p>' ), true ), 'collector ignores non-WeChat image URLs' );

// Production lost the header GIF of some articles: its download failed once on a DNS timeout, so the
// processed-image map had no entry for it and its <img> kept neither a src nor a failure report.
$dns_timeout = array( 'body' => '', 'http_code' => 0, 'errno' => 28, 'error' => 'Resolving timed out after 10000 milliseconds', 'connected' => false );
$gif_bytes   = 'GIF89a' . str_repeat( "\0", 20 );
$ok_download = array( 'body' => $gif_bytes, 'http_code' => 200, 'errno' => 0, 'error' => '', 'connected' => true );
$fetch_calls = 0;
$fetch_in    = function ( array $results ) use ( &$fetch_calls ) {
	$fetch_calls = 0;
	return function () use ( $results, &$fetch_calls ) {
		return $results[ min( $fetch_calls++, count( $results ) - 1 ) ];
	};
};
$gif_url = 'https://mmbiz.qpic.cn/mmbiz_gif/example/640?wx_fmt=gif';

assert_true( $gif_bytes === wai_download_image( $gif_url, '/tmp/no-cookie.txt', $fetch_in( array( $dns_timeout, $ok_download ) ) ), 'an image whose first download attempt hits a DNS timeout is downloaded by the next attempt' );
assert_true( 2 === $fetch_calls, 'a download that succeeds on the second attempt stops there' );
$exhausted = wai_download_image( $gif_url, '/tmp/no-cookie.txt', $fetch_in( array( $dns_timeout ) ) );
assert_true( is_wp_error( $exhausted ) && WAI_IMAGE_DOWNLOAD_ATTEMPTS === $fetch_calls, 'a download that keeps failing transiently gives up after the attempt limit' );
assert_contains( 'Resolving timed out after 10000 milliseconds (after ' . WAI_IMAGE_DOWNLOAD_ATTEMPTS . ' attempts)', $exhausted->get_error_message(), 'the final download error names the cause and the attempts made' );
$not_found = wai_download_image( $gif_url, '/tmp/no-cookie.txt', $fetch_in( array( array( 'body' => 'Not found', 'http_code' => 404, 'errno' => 0, 'error' => '', 'connected' => true ) ) ) );
assert_true( is_wp_error( $not_found ) && 1 === $fetch_calls, 'a missing image is not downloaded again' );
assert_contains( 'HTTP Code: 404', $not_found->get_error_message(), 'a failed download without a cURL error reports the HTTP code' );
assert_true( is_wp_error( wai_download_image( 'https://example.test/image.jpg', '/tmp/no-cookie.txt', $fetch_in( array( $ok_download ) ) ) ) && 0 === $fetch_calls, 'a non-WeChat image URL is rejected before any download attempt' );
foreach (
	array(
		'DNS timeout'              => array( $dns_timeout, true ),
		'host not resolved'        => array( array( 'http_code' => 0, 'errno' => 6, 'connected' => false ), true ),
		'connection refused'       => array( array( 'http_code' => 0, 'errno' => 7, 'connected' => false ), true ),
		'connection dropped'       => array( array( 'http_code' => 0, 'errno' => 56, 'connected' => true ), true ),
		'CDN busy'                 => array( array( 'http_code' => 429, 'errno' => 0, 'connected' => true ), true ),
		'CDN server error'         => array( array( 'http_code' => 503, 'errno' => 0, 'connected' => true ), true ),
		'stalled transfer'         => array( array( 'http_code' => 0, 'errno' => 28, 'connected' => true ), false ),
		'image forbidden'          => array( array( 'http_code' => 403, 'errno' => 0, 'connected' => true ), false ),
		'image missing'            => array( array( 'http_code' => 404, 'errno' => 0, 'connected' => true ), false ),
		'image over the size limit' => array( array( 'http_code' => 200, 'errno' => 63, 'connected' => true ), false ),
	) as $failure_name => $failure_case
) {
	assert_true( $failure_case[1] === wai_is_transient_download_failure( $failure_case[0] ), 'download failure is ' . ( $failure_case[1] ? '' : 'not ' ) . 'transient: ' . $failure_name );
}

$article_html = '<section><section><img data-src="' . $gif_url . '" class="raw-image" data-w="900" style="max-width: 100%;"></section>'
	. '<section><img data-src="' . $source_image . '" class="raw-image"></section>'
	. '<section><img data-src="' . $source_image . '" class="raw-image"></section>'
	. '<section><img data-src="https://example.test/elsewhere.png" class="raw-image"></section>'
	. '<section><img src="data:image/gif;base64,R0lGODlhAQABAAAAACw=" class="raw-image"></section></section>';
$cover_url    = 'https://mmbiz.qpic.cn/cover/0?wx_fmt=jpeg';
$article_task = array( 'content_html' => $article_html, 'thumbnail_url' => $cover_url, 'processed_images' => array( $source_image => $local_image, $cover_url => $local_image ) );
assert_true( array( $gif_url, 'https://example.test/elsewhere.png' ) === wai_find_unsaved_images( $article_task ), 'images without a local copy are listed once each: the missed GIF and the image from another host, not the saved ones or an image with no URL' );
$gif_missing_content = wai_prepare_import_content( $article_html, $article_task['processed_images'] );
assert_true( 1 === preg_match( '~<img class="raw-image"[^>]*>~', $gif_missing_content ), 'an image missing from the processed map is stored without a src, which is why it has to be reported' );
$article_task['processed_images'][ $gif_url ] = $local_bg;
assert_true( array( 'https://example.test/elsewhere.png' ) === wai_find_unsaved_images( $article_task ), 'an image in the processed map is no longer listed' );
assert_contains( 'src="' . $local_bg . '"', wai_prepare_import_content( $article_html, $article_task['processed_images'] ), 'an image in the processed map is stored with its local src' );
$article_task['processed_images'][ $gif_url ] = false;
assert_true( in_array( $gif_url, wai_find_unsaved_images( $article_task ), true ), 'a processed entry without a local URL counts as unsaved' );
assert_not_contains( 'src=""', wai_prepare_import_content( $article_html, $article_task['processed_images'] ), 'a processed entry without a local URL does not store an empty src' );
unset( $article_task['processed_images'][ $cover_url ] );
assert_true( in_array( $cover_url, wai_find_unsaved_images( $article_task ), true ), 'a featured image without a local copy is listed' );
assert_true( array() === wai_find_unsaved_images( array( 'content_html' => '', 'thumbnail_url' => '', 'processed_images' => array() ) ), 'an article without images has none unsaved' );

$legacy_marker_clean = wai_prepare_import_content( '<p style="margin:0px"><span style="display:inline-block;width:0;min-height:1em;line-height:inherit;vertical-align:baseline;overflow:hidden;">&nbsp;</span></p>' );
assert_contains( 'height:0;line-height:0;vertical-align:baseline;overflow:hidden', $legacy_marker_clean, 'legacy spacer markers are normalized to non-inflating markers' );
assert_not_contains( 'min-height:1em', $legacy_marker_clean, 'legacy spacer marker min-height is removed' );

$empty_box_sizing_span_clean = wai_prepare_import_content( '<p style="margin:0px"><span style="box-sizing:border-box"><br></span></p>' );
assert_contains( 'height:0;line-height:0;vertical-align:baseline;overflow:hidden', $empty_box_sizing_span_clean, 'empty box-sizing spans are unwrapped before blank paragraph normalization' );
assert_not_contains( 'box-sizing:border-box"><br', $empty_box_sizing_span_clean, 'empty box-sizing spans are not stored as split spacer markup' );

$nested_visual_section = wai_prepare_import_content( '<section style="text-align:right;margin:-15px 0px 0px"><section style="display:inline-block;width:55px;height:15px;vertical-align:top;overflow:hidden;background-image:linear-gradient(red, blue)">&nbsp;</section></section>' );
assert_contains( '<section style="text-align:right;margin:-15px 0px 0px"><section style="display:inline-block;width:55px;height:15px;vertical-align:top;overflow:hidden;background-image:linear-gradient(red, blue)">', $nested_visual_section, 'visual child sections are not collapsed into their parent spacer' );
assert_contains( 'height:0;overflow:hidden;line-height:0;vertical-align:top', $nested_visual_section, 'visual child sections keep a zero-size marker' );

foreach ( array( '<section><br></section>', '<section style="line-height:2;font-size:16px"><br></section>', '<section><span><br></span></section>' ) as $blank_line ) {
	assert_contains( '<section><span style="display:inline-block;width:0;height:0;overflow:hidden;line-height:0;vertical-align:top;">', wai_prepare_import_content( '<section>a</section>' . $blank_line . '<section>b</section>' ), 'a blank line section keeps a marker, since TinyMCE saves a lone line break as an empty block: ' . $blank_line );
}

// A blank block keeps its number of lines, as one marker per line with line breaks only between them.
$section_line   = '<span style="display:inline-block;width:0;height:0;overflow:hidden;line-height:0;vertical-align:top;">' . "\u{a0}</span>";
$paragraph_line = '<span style="display:inline-block;width:0;height:0;line-height:0;vertical-align:baseline;overflow:hidden;">' . "\u{a0}</span>";
$blank_lines    = array(
	'<section><br><br><br></section>'                                             => '<section>' . $section_line . '<br>' . $section_line . '<br>' . $section_line . '</section>',
	'<section style="line-height:2"><span><br></span><br></section>'            => '<section>' . $section_line . '<br>' . $section_line . '</section>',
	'<p><br><br></p>'                                                             => '<p>' . $paragraph_line . '<br>' . $paragraph_line . '</p>',
	'<p style="margin:0px"><span style="letter-spacing:1px"><br><br></span></p>' => '<p style="margin:0px">' . $paragraph_line . '<br>' . $paragraph_line . '</p>',
	'<p>&nbsp;</p>'                                                               => '<p>' . $paragraph_line . '</p>',
	'<p>&nbsp;<br></p>'                                                           => '<p>' . $paragraph_line . '</p>',
	'<p><br>&nbsp;</p>'                                                           => '<p>' . $paragraph_line . '<br>' . $paragraph_line . '</p>',
	"<section>\n<br>\n</section>"                                                 => '<section>' . $section_line . '</section>',
);
foreach ( $blank_lines as $blank_block => $expected ) {
	assert_contains( '<p>a</p>' . $expected . '<p>b</p>', wai_prepare_import_content( '<p>a</p>' . $blank_block . '<p>b</p>' ), 'a blank block keeps its number of lines: ' . json_encode( $blank_block ) );
}

// Site typography: the theme owns font, body size and line spacing.
$no_inherited = WAI_NO_INHERITED_TYPOGRAPHY;
$typography   = wai_remove_site_typography( 'font-family:Optima-Regular, PingFangTC-light;color:red', $no_inherited );
assert_true( 'color:red' === $typography['style'], 'font-family is always removed' );

$typography = wai_remove_site_typography( 'font-size:16px;letter-spacing:0.6px;text-align:justify', $no_inherited );
assert_true( 'letter-spacing:0.6px;text-align:justify' === $typography['style'], 'body font size is removed while Chinese letter spacing and justification stay' );
assert_true( ! $typography['inherited']['font-size'], 'a removed body size is not passed on as a kept ancestor size' );

assert_true( '' === wai_remove_site_typography( 'font-size:12pt', $no_inherited )['style'], 'body size in points is removed' );
assert_true( '' === wai_remove_site_typography( 'font-size:14px', $no_inherited )['style'], 'the smallest body size is removed' );
assert_true( '' === wai_remove_site_typography( 'font-size:18px', $no_inherited )['style'], 'the largest body size is removed' );
assert_true( 'font-size:19px' === wai_remove_site_typography( 'font-size:19px', $no_inherited )['style'], 'a size above body text stays' );
assert_true( 'font-size:13px' === wai_remove_site_typography( 'font-size:13px', $no_inherited )['style'], 'caption size stays' );
assert_true( 'font-size:10pt' === wai_remove_site_typography( 'font-size:10pt', $no_inherited )['style'], 'small size in points stays' );
assert_true( 'font-size:24px' === wai_remove_site_typography( 'font-size:24px', $no_inherited )['style'], 'display size stays' );
assert_true( wai_remove_site_typography( 'font-size:13px', $no_inherited )['inherited']['font-size'], 'a kept size is passed on to children' );

$inside_caption = array( 'font-size' => true, 'line-height' => false, 'fixed-line-height' => false );
assert_true( 'font-size:15px' === wai_remove_site_typography( 'font-size:15px', $inside_caption )['style'], 'body size stays inside an ancestor that keeps a different size' );

assert_true( 'color:red' === wai_remove_site_typography( 'line-height:2.2;color:red', $no_inherited )['style'], 'text line spacing is removed' );
assert_true( '' === wai_remove_site_typography( 'line-height:2em', $no_inherited )['style'], 'text line spacing in em is removed' );
assert_true( 'line-height:2em;height:2em' === wai_remove_site_typography( 'line-height:2em;height:2em', $no_inherited )['style'], 'line spacing that centres text in a fixed height stays' );
assert_true( 'line-height:2;min-height:40px' === wai_remove_site_typography( 'line-height:2;min-height:40px', $no_inherited )['style'], 'line spacing that centres text in a minimum height stays' );
assert_true( '' === wai_remove_site_typography( 'line-height:1.5', $no_inherited )['style'], 'the tightest text line spacing is removed' );
assert_true( '' === wai_remove_site_typography( 'line-height:2.5', $no_inherited )['style'], 'the loosest text line spacing is removed' );
assert_true( 'line-height:1;padding:2px 8px;background-color:#eee' === wai_remove_site_typography( 'line-height:1;padding:2px 8px;background-color:#eee', $no_inherited )['style'], 'tight badge line spacing stays' );
assert_true( 'line-height:1.4' === wai_remove_site_typography( 'line-height:1.4', $no_inherited )['style'], 'line spacing below the text range stays' );
assert_true( 'line-height:4' === wai_remove_site_typography( 'line-height:4', $no_inherited )['style'], 'band line spacing outside the text range stays' );
assert_true( 'font-size:12px;line-height:1.5' === wai_remove_site_typography( 'font-size:12px;line-height:1.5', $no_inherited )['style'], 'line spacing paired with a kept size stays' );
assert_true( 'line-height:1.6' === wai_remove_site_typography( 'line-height:1.6', $inside_caption )['style'], 'line spacing under an ancestor that keeps a size stays' );

$image_wrapper = wai_remove_site_typography( 'line-height:0', $no_inherited );
assert_true( 'line-height:0' === $image_wrapper['style'], 'zero line-height of an image wrapper stays' );
assert_true( $image_wrapper['inherited']['line-height'], 'a kept line-height is passed on to children' );
assert_true( 'line-height:1.75' === wai_remove_site_typography( 'line-height:1.75', $image_wrapper['inherited'] )['style'], 'text line spacing under a kept line-height stays, so it does not inherit zero' );

$untouched = 'color: red; letter-spacing: 1px';
assert_true( $untouched === wai_remove_site_typography( $untouched, $no_inherited )['style'], 'a style with nothing to remove is returned unchanged' );
assert_true( 'color:red' === wai_remove_site_typography( "font-family:'A;B', serif;color:red", $no_inherited )['style'], 'a semicolon inside a quoted font name does not split the declaration' );
assert_true( array( 'background:url("a;b")', 'color:red' ) === wai_split_style_declarations( 'background:url("a;b");color:red' ), 'a semicolon inside url() does not split the declaration' );
assert_true( array( 'color:red/*(";*/', 'font-family:x' ) === wai_split_style_declarations( 'color:red/*(";*/;font-family:x' ), 'quotes, parentheses and semicolons inside a comment do not hide the next declaration' );
assert_true( array( 'font-family:a\;b', 'color:red' ) === wai_split_style_declarations( 'font-family:a\;b;color:red' ), 'an escaped semicolon does not split the declaration' );
assert_true( array( 'font-family:x[;width:9999px;height:9999px]' ) === wai_split_style_declarations( 'font-family:x[;width:9999px;height:9999px]' ), 'semicolons inside a [] block do not split the declaration' );
assert_true( array( 'color:red', 'font-family:a{;width:9999px;}' ) === wai_split_style_declarations( 'color:red;font-family:a{;width:9999px;}' ), 'semicolons inside a {} block do not split the declaration' );
assert_true( array( 'color:x(];width:1px' ) === wai_split_style_declarations( 'color:x(];width:1px' ), 'a bracket of another kind does not close a parenthesis' );
assert_true( array( 'color:red)', 'width:1px' ) === wai_split_style_declarations( 'color:red);width:1px' ), 'a bracket that closes no block is plain text' );
assert_true(
	array( "background-image:url(https://mmbiz.qpic.cn/a'b)", 'font-size:16px', 'line-height:2' ) === wai_split_style_declarations( "background-image:url(https://mmbiz.qpic.cn/a'b);font-size:16px;line-height:2" ),
	'a quote inside an unquoted url() does not start a string'
);
assert_true( array( 'background:url(a/*)', 'color:red' ) === wai_split_style_declarations( 'background:url(a/*);color:red' ), 'a comment marker inside an unquoted url() does not start a comment' );
assert_true( array( 'background:myurl(a"b);color:red' ) === wai_split_style_declarations( 'background:myurl(a"b);color:red' ), 'only url() itself holds an unquoted URL' );
assert_true( '' === wai_remove_site_typography( 'font-family:x[;width:9999px;height:9999px]', $no_inherited )['style'], 'a declaration that hides others in a block is removed whole, so none of it starts to apply' );
assert_true( 'background:x[;font-family:a];width:100px' === wai_remove_site_typography( 'background:x[;font-family:a];width:100px', $no_inherited )['style'], 'a font family inside another declaration\'s block is not a declaration' );
assert_true( "background-image:url(https://mmbiz.qpic.cn/a'b)" === wai_remove_site_typography( "background-image:url(https://mmbiz.qpic.cn/a'b);font-size:16px;line-height:2", $no_inherited )['style'], 'a quote inside an unquoted url() does not hide the body size and line spacing' );

foreach ( array( 'font:13px serif;font-size:16px', 'font:13px Georgia;font-family:Optima-Regular', 'font-family:x;font:13px/1.6 serif;line-height:2' ) as $font_style ) {
	assert_true( $font_style === wai_remove_site_typography( $font_style, $no_inherited )['style'], 'a style with a font shorthand keeps its typography: ' . $font_style );
}
$font_shorthand = wai_remove_site_typography( 'font:13px/1.6 serif', $no_inherited );
assert_true( $font_shorthand['inherited']['font-size'] && $font_shorthand['inherited']['line-height'], 'the font shorthand counts as a kept size and line spacing' );
assert_true( 'font-size:16px;line-height:2' === wai_remove_site_typography( 'font-size:16px;line-height:2', $font_shorthand['inherited'] )['style'], 'body size and line spacing under a font shorthand stay' );
assert_true( 'line-height:0;line-height:1.75' === wai_remove_site_typography( 'line-height:0;line-height:1.75', $no_inherited )['style'], 'a repeated line-height stays' );
assert_true( 'font-size:13px;font-size:16px' === wai_remove_site_typography( 'font-size:13px;font-size:16px', $no_inherited )['style'], 'a repeated font size stays' );

$smuggled = wai_prepare_import_content(
	'<p style="color:red/*(*/;position:fixed;top:0;z-index:99999">overlay</p>'
	. '<p style="color:red/*&quot;*/;position:fixed">overlay</p>'
	. '<p style="background-image:url(https://mmbiz.qpic.cn/a&quot;b);position:fixed">overlay</p>'
	. '<p style="background-image:url(https://mmbiz.qpic.cn/a/*);position:fixed;z-index:99999;*/">overlay</p>'
);
assert_not_contains( 'position', $smuggled, 'comments, quotes and parentheses cannot carry a disallowed property past the style allowlist' );
assert_not_contains( 'z-index', $smuggled, 'a comment cannot carry a disallowed stacking order past the style allowlist' );

$typography_clean = wai_prepare_import_content(
	'<section style="line-height: 2.2; letter-spacing: 0.6px; font-size: 16px; font-family: Optima-Regular, PingFangTC-light; text-align: justify;">'
	. '<p style="margin: 0px;"><span style="font-family: Optima-Regular, PingFangTC-light;">body text</span></p>'
	. '<section style="line-height: 0;"><span style="line-height: 1.75; font-size: 15px;">over image</span></section>'
	. '<p style="font-size: 13px; line-height: 1.6; color: rgb(128, 128, 128);">caption</p>'
	. '</section>'
);
assert_contains( '<section style="letter-spacing:0.6px;text-align:justify"><p style="margin:0px">body text</p>', $typography_clean, 'imports drop WeChat font, body size and line spacing, and unwrap spans left without styles' );
assert_contains( '<section style="line-height:0"><span style="line-height:1.75;font-size:15px">over image</span></section>', $typography_clean, 'imports keep line spacing under an image wrapper, and the size it spaces' );

// Inside a box whose kept line-height is not text spacing, such as an image wrapper's
// line-height:0, the theme's spacing cannot reach the text, so a body size stays with
// WeChat's spacing; under the article size that spacing would set lines wider than
// either design. Where the nearest kept line-height is text spacing, the size goes.
assert_true( $image_wrapper['inherited']['fixed-line-height'] && ! $no_inherited['fixed-line-height'], 'a kept line-height that is not text spacing makes a box for the children' );
assert_true( 'font-size:15px;line-height:2.2' === wai_remove_site_typography( 'font-size:15px;line-height:2.2', $image_wrapper['inherited'] )['style'], 'a body size stays with its line spacing inside a box' );
assert_true( 'font-size:16px' === wai_remove_site_typography( 'font-size:16px', $image_wrapper['inherited'] )['style'], 'a body size stays inside a box' );
$text_box = wai_remove_site_typography( 'line-height:2.2', $image_wrapper['inherited'] );
assert_true( ! $text_box['inherited']['fixed-line-height'], 'text spacing kept inside a box makes text again' );
assert_true( '' === wai_remove_site_typography( 'font-size:15px', $text_box['inherited'] )['style'], 'the nearest kept line-height decides: a body size under kept text spacing goes' );
$wechat_paragraph = wai_remove_site_typography( 'min-height:1em;font-size:16px;line-height:1.75em', $no_inherited );
assert_true( 'min-height:1em;line-height:1.75em' === $wechat_paragraph['style'] && ! $wechat_paragraph['inherited']['fixed-line-height'], 'a paragraph that keeps its text spacing for a minimum height loses its body size' );
assert_true( '' === wai_remove_site_typography( 'font-size:16px', $wechat_paragraph['inherited'] )['style'], 'a body size under a paragraph that keeps text spacing goes' );
assert_true( 'line-height:2em;height:2em' === wai_remove_site_typography( 'font-size:16px;line-height:2em;height:2em', $no_inherited )['style'], 'a body size goes from a box that centres text in a fixed height' );
assert_true( '' === wai_remove_site_typography( 'font-size:16px;line-height:2', $no_inherited )['style'], 'a body size and text line spacing go together' );
// The intro box of a WeChat template: its text box restores line spacing under a line-height:0 wrapper.
assert_contains(
	'<section style="padding:0px 15px;font-size:15px;line-height:2.2">',
	wai_prepare_import_content( '<section style="font-size: 16px; line-height: 1.8;"><section style="text-align: center; line-height: 0;"><section style="padding: 0px 15px; font-size: 15px; line-height: 2.2;"><p style="margin: 0px;">intro</p></section></section></section>' ),
	'an import keeps a text box\'s size with the line spacing it restores under a line-height:0 wrapper'
);
assert_contains( '<p style="font-size:13px;line-height:1.6;color:rgb(128, 128, 128)">caption</p>', $typography_clean, 'imports keep caption typography' );

// Wrapper side inset: a top-level wrapper that paints nothing loses its horizontal padding.
$inset_cases = array(
	// The padding shorthand, one to four values: left and right go, top and bottom stay.
	'padding:10px'                           => 'padding:10px 0',
	'padding:0px 10px'                       => '',
	'padding: 0 10px'                        => '',
	'padding:24px 10px'                      => 'padding:24px 0',
	'padding:5px 10px 7px'                   => 'padding:5px 0 7px 0',
	'padding:5px 8px 7px 9px'                => 'padding:5px 0 7px 0',
	'padding:5px 8px 5px 9px'                => 'padding:5px 0',
	'padding:0 0 4px 12px'                   => 'padding:0 0 4px 0',
	'padding:0 10px;color:red'               => 'color:red',
	'color:red;padding:24px 10px;width:90%'  => 'color:red;padding:24px 0;width:90%',
	// Longhands, including the logical ones; vertical longhands stay.
	'padding-left:10px;color:red'            => 'color:red',
	'padding-right:10px'                     => '',
	'padding-left:10px;padding-right:12px;padding-top:3px;padding-bottom:4px' => 'padding-top:3px;padding-bottom:4px',
	'padding-inline:10px'                    => '',
	'padding-inline:10px 12px;margin:0'      => 'margin:0',
	'padding-inline-start:10px;padding-inline-end:6px' => '',
	// Declarations that set the same side twice all go, whichever wins.
	'padding:0 10px;padding-left:5px'        => '',
	'padding-left:5px;padding:4px 10px'      => 'padding:4px 0',
	// Case, spacing and a trailing semicolon do not matter.
	'LETTER-SPACING: 1px; Padding: 0PX 10PX;' => 'letter-spacing:1px',
);
foreach ( $inset_cases as $style => $expected ) {
	assert_true( $expected === wai_remove_wrapper_side_inset( 'section', $style ), 'wrapper side inset: [' . $style . '] becomes [' . $expected . ']' );
}

// The threshold: zero, or a pixel length up to 16px on every side; anything wider may be a narrow column.
assert_true( 16 === WAI_MAX_WRAPPER_SIDE_INSET, 'an edge inset is at most 16px' );
assert_true( '' === wai_remove_wrapper_side_inset( 'section', 'padding:0 16px' ), 'a 16px inset goes' );
assert_true( '' === wai_remove_wrapper_side_inset( 'section', 'padding:0 15.5px' ), 'a fractional inset below the limit goes' );
assert_true( '' === wai_remove_wrapper_side_inset( 'section', 'padding:0 0.5px' ), 'a sub-pixel inset goes' );
assert_true( 'padding:0 17px' === wai_remove_wrapper_side_inset( 'section', 'padding:0 17px' ), 'a 17px inset stays' );
assert_true( 'padding:0 16.01px' === wai_remove_wrapper_side_inset( 'section', 'padding:0 16.01px' ), 'an inset just above the limit stays' );
assert_true( 'padding:0 16px 0 17px' === wai_remove_wrapper_side_inset( 'section', 'padding:0 16px 0 17px' ), 'one side above the limit keeps both sides, since the wrapper is not a plain edge inset' );
assert_true( 'padding-left:10px;padding-right:40px' === wai_remove_wrapper_side_inset( 'section', 'padding-left:10px;padding-right:40px' ), 'longhands with one side above the limit stay' );
assert_true( 'padding-inline:10px 40px' === wai_remove_wrapper_side_inset( 'section', 'padding-inline:10px 40px' ), 'padding-inline with one side above the limit stays' );
assert_true( 'padding:0 10px;padding-left:40px' === wai_remove_wrapper_side_inset( 'section', 'padding:0 10px;padding-left:40px' ), 'a wide side declared by another property keeps the whole style' );
assert_true( 'padding:0 100px;padding-left:5px;padding-right:5px' === wai_remove_wrapper_side_inset( 'section', 'padding:0 100px;padding-left:5px;padding-right:5px' ), 'a wide value that a later longhand overrides still keeps the style, which is the cautious side' );
foreach ( array( 'padding:0 1em', 'padding:0 5%', 'padding:0 1rem', 'padding:0 10pt', 'padding:0 calc(5px + 2px)', 'padding:0 var(--inset)', 'padding:0 10px !important', 'padding-left:10px!important', 'padding:0 10', 'padding:0 inherit', 'padding:0 1px 2px 3px 4px', 'padding-inline:1px 2px 3px' ) as $unjudged ) {
	assert_true( $unjudged === wai_remove_wrapper_side_inset( 'section', $unjudged ), 'a padding that is not a plain pixel inset stays: ' . $unjudged );
}
foreach ( array( 'padding:24px 0', 'padding:0', 'padding-top:4px', 'padding-left:0', 'letter-spacing: 1px; color: red', '' ) as $nothing_to_remove ) {
	assert_true( $nothing_to_remove === wai_remove_wrapper_side_inset( 'section', $nothing_to_remove ), 'a style without a side inset is returned as given: [' . $nothing_to_remove . ']' );
}

// Only a wrapper that paints nothing, judged by property name: box-sizing: border-box is not a border.
assert_true( 'box-sizing:border-box;color:red' === wai_remove_wrapper_side_inset( 'section', 'padding:0 10px;box-sizing:border-box;color:red' ), 'box-sizing: border-box does not make a wrapper a box' );
foreach ( array(
	'background-color:#fbfaf7',
	'background:#fbfaf7',
	'background-image:linear-gradient(red, blue)',
	'border:1px solid red',
	'border-top:2px solid #b08a4a',
	'border-left-color:red',
	'box-shadow:0 0 4px red',
	'-webkit-box-shadow:0 0 4px red',
	'outline:1px solid red',
) as $painted ) {
	$box_style = 'padding:24px 10px;' . $painted;
	assert_true( $box_style === wai_remove_wrapper_side_inset( 'section', $box_style ), 'a wrapper that paints keeps its padding: ' . $painted );
	$box_style = $painted . ';padding:24px 10px';
	assert_true( $box_style === wai_remove_wrapper_side_inset( 'div', $box_style ), 'the paint check does not depend on declaration order: ' . $painted );
}

// Only sections and divs are wrappers.
foreach ( array( 'p', 'span', 'h2', 'ul', 'li', 'blockquote', 'img', 'a' ) as $not_a_wrapper ) {
	assert_true( 'padding:0 10px' === wai_remove_wrapper_side_inset( $not_a_wrapper, 'padding:0 10px' ), 'a ' . $not_a_wrapper . ' is not a wrapper, so its padding stays' );
}
assert_true( '' === wai_remove_wrapper_side_inset( 'div', 'padding:0 10px' ), 'a div is a wrapper' );
assert_true( '' === wai_remove_wrapper_side_inset( 'DIV', 'padding:0 10px' ), 'the tag name is not case sensitive' );

$wrapper_import = wai_prepare_import_content(
	'<section style="letter-spacing: 0.6px; padding: 0px 10px; box-sizing: border-box; font-size: 16px; text-align: justify;">'
	. '<p style="margin: 0px;">body text</p>'
	. '<section style="padding: 0px 10px; text-align: center;"><section style="padding: 0px 10px;">nested</section></section>'
	. '<section style="padding: 8px 12px; background-color: rgb(251, 250, 247);">coloured box</section>'
	. '<p style="padding: 0px 10px;">padded paragraph</p>'
	. '</section>'
	. '<div style="padding: 20px 10px 4px;"><p>second wrapper</p></div>'
	. '<section style="padding: 0px 10px; border-left: 3px solid red;">bordered top-level box</section>'
	. '<p style="padding: 0px 10px;">top-level paragraph</p>'
	. '<section style="padding: 0px 24px;">narrow column</section>'
);
assert_contains( '<section style="letter-spacing:0.6px;box-sizing:border-box;text-align:justify"><p style="margin:0px">body text</p>', $wrapper_import, 'an import drops the top-level wrapper\'s side padding and keeps its other styles' );
assert_contains( '<section style="padding:0px 10px;text-align:center"><section style="padding:0px 10px">nested</section></section>', $wrapper_import, 'wrappers inside the top-level wrapper keep their padding, including a single nested child' );
assert_contains( '<section style="padding:8px 12px;background-color:rgb(251, 250, 247)">coloured box</section>', $wrapper_import, 'a coloured box inside the wrapper keeps its padding' );
assert_contains( '<p style="padding:0px 10px">padded paragraph</p>', $wrapper_import, 'a paragraph inside the wrapper keeps its padding' );
assert_contains( '<div style="padding:20px 0 4px 0"><p>second wrapper</p></div>', $wrapper_import, 'every top-level wrapper is handled, and vertical padding stays' );
assert_contains( '<section style="padding:0px 10px;border-left:3px solid red">bordered top-level box</section>', $wrapper_import, 'a bordered top-level box keeps its padding' );
assert_contains( '<p style="padding:0px 10px">top-level paragraph</p>', $wrapper_import, 'a top-level paragraph is not a wrapper' );
assert_contains( '<section style="padding:0px 24px">narrow column</section>', $wrapper_import, 'a top-level wrapper with a wider inset keeps it' );
assert_true( 'body text' . 'nested' . 'coloured box' . 'padded paragraph' . 'second wrapper' . 'bordered top-level box' . 'top-level paragraph' . 'narrow column' === strip_tags( $wrapper_import ), 'the visible text is unchanged' );
assert_contains( '<section>text</section>', wai_prepare_import_content( '<section style="padding: 0px 10px;">text</section>' ), 'a wrapper left without styles loses its style attribute' );
assert_true( '<p style="padding:0px 10px">a</p>' === wai_prepare_import_content( '<p style="padding: 0px 10px;">a</p>' ), 'a lone top-level paragraph keeps its padding' );
assert_true( '<section><section style="padding:0px 10px">a</section></section>' === wai_prepare_import_content( '<section style="padding: 0px 10px;"><section style="padding: 0px 10px;">a</section></section>' ), 'only the top-level wrapper changes' );

// Paragraph pull: a negative top or bottom margin on a paragraph becomes zero.
$pull_cases = array(
	// The margin shorthand, one to four values: top and bottom go to zero, left and right stay.
	'margin:0px 0px -5px'                                              => 'margin:0px 0px 0',
	'margin: 0px 0px -5px; white-space: normal; padding: 0px;'         => 'margin:0px 0px 0;white-space:normal;padding:0px',
	'margin:-5px'                                                      => 'margin:0 -5px',
	'margin:-5px 10px'                                                 => 'margin:0 10px',
	'margin:-5px auto'                                                 => 'margin:0 auto',
	'margin:5px 0 -5px'                                                => 'margin:5px 0 0',
	'margin:-1px 2px -3px 4px'                                         => 'margin:0 2px 0 4px',
	'margin:-.5em 0 0'                                                 => 'margin:0 0',
	// Longhands.
	'margin-bottom:-5px'                                               => 'margin-bottom:0',
	'color:red;margin-top:-0.5em'                                      => 'color:red;margin-top:0',
	'margin-top:-2%;margin-bottom:-10px;margin-left:-3px'              => 'margin-top:0;margin-bottom:0;margin-left:-3px',
	// Case and spacing do not matter.
	'MARGIN: 0PX 0PX -5PX'                                             => 'margin:0PX 0PX 0',
);
foreach ( $pull_cases as $style => $expected ) {
	assert_true( $expected === wai_remove_paragraph_pull( 'p', $style ), 'paragraph pull: [' . $style . '] becomes [' . $expected . ']' );
}
foreach ( array( 'margin:0 0 -5px !important', 'margin-bottom:-5px!important', 'margin-bottom:calc(0px - 5px)', 'margin:0 0 calc(0px - 5px)', 'margin:0 0 var(--pull)', 'margin:0 0 -5px 0 1px', 'margin-bottom:-webkit-calc(-5px)', 'margin-bottom:-5', 'margin:0 0 -5', 'margin-bottom:-5foo', 'margin-bottom:-5deg', 'margin:5 0 -5px' ) as $unjudged ) {
	assert_true( $unjudged === wai_remove_paragraph_pull( 'p', $unjudged ), 'a margin that is not a plain length stays: ' . $unjudged );
}
foreach ( array( 'margin:0', 'margin:0 -5px', 'margin-left:-5px', 'margin-right:-1em', 'margin-bottom:5px', 'margin:-0px 0', 'margin-top:-0', 'letter-spacing: 1px; color: red', '' ) as $nothing_to_remove ) {
	assert_true( $nothing_to_remove === wai_remove_paragraph_pull( 'p', $nothing_to_remove ), 'a style that pulls nothing is returned as given: [' . $nothing_to_remove . ']' );
}
foreach ( array( 'section', 'div', 'span', 'h2', 'li', 'img' ) as $not_a_paragraph ) {
	assert_true( 'margin-top:-1em' === wai_remove_paragraph_pull( $not_a_paragraph, 'margin-top:-1em' ), 'a ' . $not_a_paragraph . ' is not a paragraph, so its negative margin stays' );
}
assert_true( 'margin:0px 0px 0' === wai_remove_paragraph_pull( 'P', 'margin:0px 0px -5px' ), 'the tag name is not case sensitive' );

$pull_import = wai_prepare_import_content(
	'<section style="text-align: justify;">'
	. '<p style="margin: 0px 0px -5px; padding: 0px;"><span style="letter-spacing: 0.6px;">first line</span></p>'
	. '<p style="margin: 0px 0px -5px; padding: 0px;"><span style="letter-spacing: 0.6px;">second line</span></p>'
	. '<p style="margin: 0px 0px -5px;"><span style="display: inline-block; width: 0; height: 0; overflow: hidden; line-height: 0; vertical-align: top;"> </span></p>'
	. '<section style="margin-top: -1em; border-top: 1px solid #04743d;"><span style="display: inline-block; width: 0; height: 0; overflow: hidden; line-height: 0; vertical-align: top;"> </span></section>'
	. '</section>'
);
assert_contains( '<p style="margin:0px 0px 0;padding:0px"><span style="letter-spacing:0.6px">first line</span></p><p style="margin:0px 0px 0;padding:0px"><span style="letter-spacing:0.6px">second line</span></p>', $pull_import, 'an import stops paragraphs from pulling into each other' );
assert_contains( '<p style="margin:0px 0px 0">', $pull_import, 'a blank-line paragraph stops pulling too' );
assert_contains( 'margin-top:-1em', $pull_import, 'a decorative section keeps its negative margin' );

// Attachment image attributes: an image names its attachment and size, so WordPress can lazy-load it and offer smaller sizes.
$media_dir = sys_get_temp_dir() . '/wai-media-test-' . uniqid( '', true );
mkdir( $media_dir . '/2026/04', 0777, true );
file_put_contents( $media_dir . '/2026/04/measured.gif', 'GIF89a' . pack( 'vv', 640, 480 ) . "\0\0\0;" );
file_put_contents( $media_dir . '/2026/04/broken.gif', 'not an image' );
$GLOBALS['wai_test_upload_basedir']      = $media_dir;
$GLOBALS['wai_test_attached_files']      = array(
	501 => $media_dir . '/2026/04/with-meta.jpg',
	502 => $media_dir . '/2026/04/measured.gif',
	503 => $media_dir . '/2026/04/broken.gif',
);
$GLOBALS['wai_test_attachment_metadata'] = array(
	501 => array( 'width' => 1080, 'height' => 720, 'file' => '2026/04/with-meta.jpg', 'sizes' => array( 'medium' => array() ) ),
);
$with_meta_url = 'https://example.test/wp-content/uploads/2026/04/with-meta.jpg';
$measured_url  = 'https://example.test/wp-content/uploads/2026/04/measured.gif';

assert_true( array( 'class' => 'raw-image wp-image-501', 'width' => '1080', 'height' => '720' ) === wai_get_attachment_image_attributes( $with_meta_url, 'raw-image', false ), 'an attachment image gets its wp-image class and the size from its metadata' );
assert_true( array( 'class' => 'wp-image-501', 'width' => '1080', 'height' => '720' ) === wai_get_attachment_image_attributes( $with_meta_url, null, false ), 'an image without a class gets only the wp-image class' );
assert_true( array( 'class' => 'raw-image wp-image-501' ) === wai_get_attachment_image_attributes( $with_meta_url, 'raw-image', true ), 'an image that has a width or height keeps it' );
assert_true( array() === wai_get_attachment_image_attributes( $with_meta_url, 'alignnone wp-image-77', false ), 'an image that already names an attachment stays as it is' );
assert_true( array() === wai_get_attachment_image_attributes( 'https://example.test/wp-content/uploads/2026/04/with-meta-300x200.jpg', '', false ), 'a smaller size is not the attachment file, so its image stays as it is' );
assert_true( array() === wai_get_attachment_image_attributes( $source_image, '', false ), 'an image from another host stays as it is' );
assert_true( array() === wai_get_attachment_image_attributes( '', '', false ), 'an image without a src stays as it is' );

assert_true( array( 'class' => 'wp-image-502', 'width' => '640', 'height' => '480' ) === wai_get_attachment_image_attributes( $measured_url, '', false ), 'an attachment without metadata is measured from its file' );
assert_true( ! isset( $GLOBALS['wai_test_attachment_metadata'][502] ), 'measuring an image does not write its metadata' );
assert_true( wai_record_attachment_dimensions( 502 ), 'the dimensions of an attachment without metadata are recorded' );
assert_true( array( 'sizes' => array(), 'width' => 640, 'height' => 480, 'file' => '2026/04/measured.gif' ) === $GLOBALS['wai_test_attachment_metadata'][502], 'recorded metadata holds the file and its size, and no smaller sizes' );
$GLOBALS['wai_test_updated_attachment_metadata'] = array();
assert_true( wai_record_attachment_dimensions( 501 ) && array() === $GLOBALS['wai_test_updated_attachment_metadata'], 'metadata that has the dimensions is not written again' );
assert_true( ! wai_record_attachment_dimensions( 503 ) && ! isset( $GLOBALS['wai_test_attachment_metadata'][503] ), 'a file that is not a readable image records nothing' );
assert_true( array() === wai_get_attachment_image_attributes( 'https://example.test/wp-content/uploads/2026/04/broken.gif', '', false ), 'an image whose size is unknown stays as it is' );

$attached_import = wai_prepare_import_content(
	'<section><img class="rich_pages wxw-img" data-src="' . htmlspecialchars( $source_image, ENT_QUOTES ) . '" data-w="1080" src="" style="max-width: 100%; width: 100%;"></section>'
	. '<section><img class="raw-image" data-src="' . $gif_url . '"></section>',
	array( $source_image => $with_meta_url, $gif_url => $measured_url )
);
assert_contains( '<img src="' . $with_meta_url . '" style="max-width:100%;width:100%" class="wp-image-501" width="1080" height="720">', $attached_import, 'an import ties each downloaded image to its attachment' );
assert_contains( '<img class="raw-image wp-image-502" src="' . $measured_url . '" width="640" height="480">', $attached_import, 'an import ties a fast-downloaded image to its attachment too' );

$GLOBALS['wai_test_upload_dir']          = $media_dir . '/2026/04';
$GLOBALS['wai_test_next_attachment_id']  = 504;
$GLOBALS['wai_test_get_posts_results']   = array();
$GLOBALS['wai_test_attachment_metadata'] = array();
assert_true( 504 === wai_create_imported_attachment_from_image_data( $gif_url, 'GIF89a' . pack( 'vv', 320, 200 ) . "\0\0\0;", 0, null, false ), 'a fast download creates its attachment' );
assert_true( 320 === $GLOBALS['wai_test_attachment_metadata'][504]['width'] && 200 === $GLOBALS['wai_test_attachment_metadata'][504]['height'] && array() === $GLOBALS['wai_test_attachment_metadata'][504]['sizes'], 'a fast download records the image size without smaller sizes' );
$GLOBALS['wai_test_get_posts_results'] = array( 502 );
assert_true( 502 === wai_create_imported_attachment_from_image_data( $gif_url, file_get_contents( $media_dir . '/2026/04/measured.gif' ), 0, null, false ) && 640 === $GLOBALS['wai_test_attachment_metadata'][502]['width'], 'reusing an attachment without metadata records its size' );
foreach ( array_merge( glob( $media_dir . '/2026/04/*' ), array( $media_dir . '/2026/04', $media_dir . '/2026', $media_dir ) ) as $media_path ) {
	is_dir( $media_path ) ? rmdir( $media_path ) : unlink( $media_path );
}
unset( $GLOBALS['wai_test_upload_basedir'], $GLOBALS['wai_test_upload_dir'], $GLOBALS['wai_test_next_attachment_id'], $GLOBALS['wai_test_get_posts_results'] );
$GLOBALS['wai_test_attached_files']      = array();
$GLOBALS['wai_test_attachment_metadata'] = array();

$html = '<html><head><meta property="og:image" content="https://mmbiz.qpic.cn/cover/0?wx_fmt=jpeg" /></head><body><h1 id="activity-name"> 今日谷雨，宜开封 </h1><div class="rich_media_content" id="js_content">' . $fixture . '</div><script>var ct = "1713625275";</script></body></html>';
$article = wai_parse_wechat_article_html( $html );
assert_true( '今日谷雨，宜开封' === $article['title'], 'parser extracts title' );
assert_true( '2024-04-20 15:01:15' === $article['post_date_gmt'], 'parser extracts GMT publish date' );
assert_true( ! empty( $article['content_html'] ), 'parser extracts content HTML' );

$untitled_article = wai_parse_wechat_article_html( '<html><body><div id="js_content"><p>body</p></div></body></html>' );
assert_true( 'Untitled - 2026-04-26 00:00:00' === $untitled_article['title'], 'parser fallback title uses a localized date placeholder' );

// The page states its article's key near its start (reportOpt) and again later (var …).
$page_head = "reportOpt: {\n uin: '',\n biz: \"MzI0NDk2NTM2MQ==\" || \"\",\n mid: \"2247548711\" || \"\" || \"\",\n idx: \"1\" || \"\" || \"\",\n mid: 'mmbizwap:csp_report'";
assert_true( 'MzI0NDk2NTM2MQ==:2247548711:1' === wai_get_wechat_article_key_from_html( $page_head ), 'the article key is read from the start of a WeChat page' );
assert_true( 'MzI0NDk2NTM2MQ==:2247548711:1' === wai_get_wechat_article_key_from_html( 'var biz = "MzI0NDk2NTM2MQ==" || "";var sn = "a";var mid = "2247548711" || "";var idx = "1" || "";' ), 'the article key is read from the page variables' );
assert_true( '' === wai_get_wechat_article_key_from_html( '<title>未知错误</title>' ), 'a page that is not an article has no key' );
assert_true( 'MzI0NDk2NTM2MQ==:2247548711:1' === wai_parse_wechat_article_html( '<html><body><h1 id="activity-name">T</h1><div id="js_content"><p>x</p></div><script>' . $page_head . '</script></body></html>' )['article_key'], 'the parser returns the article key' );
assert_true( 'MzI0NDk2NTM2MQ==:2247534129:1' === wai_get_wechat_article_key_from_url( 'https://mp.weixin.qq.com/s?__biz=MzI0NDk2NTM2MQ==&mid=2247534129&idx=1&sn=4b7a&scene=21#wechat_redirect' ), 'a long-form link names its article key' );
assert_true( 'Mz+a/b==:1:2' === wai_get_wechat_article_key_from_url( 'https://mp.weixin.qq.com/s?__biz=Mz+a/b==&mid=1&idx=2' ), 'a plus sign in the account stays a plus sign' );
assert_true( 'MzI0NDk2NTM2MQ==:2247534129:1' === wai_get_wechat_article_key_from_url( 'https://mp.weixin.qq.com/s?__biz=MzI0NDk2NTM2MQ%3D%3D&mid=2247534129&idx=1' ), 'an encoded account is decoded' );
foreach ( array( 'https://mp.weixin.qq.com/s?__biz=MzI0NDk2NTM2MQ==&mid=2247534129', 'https://mp.weixin.qq.com/s/Ag0fgsuf9pgotMcXdVAhFQ', 'https://mp.weixin.qq.com/mp/appmsgalbum?__biz=MzI0NDk2NTM2MQ==&action=getalbum', 'https://example.test/s?__biz=MzI0NDk2NTM2MQ==&mid=1&idx=1', 'https://mp.weixin.qq.com/s?__biz=MzI0NDk2NTM2MQ==&mid=x1&idx=1' ) as $keyless_url ) {
	assert_true( '' === wai_get_wechat_article_key_from_url( $keyless_url ), 'a link without a full article key has none: ' . $keyless_url );
}
assert_true( wai_is_short_wechat_article_url( 'https://mp.weixin.qq.com/s/Ag0fgsuf9pgotMcXdVAhFQ' ), 'a short article link is recognized' );
assert_true( ! wai_is_short_wechat_article_url( 'https://mp.weixin.qq.com/s/Ag0f/extra' ) && ! wai_is_short_wechat_article_url( 'https://example.test/s/Ag0fgsuf9pgotMcXdVAhFQ' ), 'other paths and hosts are not short article links' );
assert_true( '谁逼走了菜市场？' === wai_get_link_title( '<span>往期推荐：</span>《谁逼走了菜市场？》' ), 'a link names the title it quotes' );
assert_true( '马兰在深圳， 没有饭搭子' === wai_get_link_title( "\n<strong>马兰在深圳，\u{a0}\n没有饭搭子</strong> " ), 'a link without a quoted title names its text, with its spacing collapsed' );

// Links to WeChat articles point at this site's copies.
$GLOBALS['wai_test_site_posts']      = array(
	501 => array( 'status' => 'publish', 'title' => '谁逼走了菜市场？' ),
	502 => array( 'status' => 'publish', 'title' => '西瓜保甜，种西瓜保苦', 'keys' => array( 'MzA3MzYzNjMyMA==:2650270805:1' ) ),
	503 => array( 'status' => 'draft', 'title' => '还在草稿里', 'keys' => array( 'MzI0NDk2NTM2MQ==:2247500003:1' ) ),
	504 => array( 'status' => 'publish', 'title' => '同名文章' ),
	505 => array( 'status' => 'publish', 'title' => '同名文章' ),
	506 => array( 'status' => 'publish', 'title' => '侨批里的卤鹅，十万元一只', 'keys' => array( 'MzI0NDk2NTM2MQ==:2247544412:1' ), 'source' => 'https://mp.weixin.qq.com/s/shortToken1' ),
	507 => array( 'status' => 'publish', 'title' => '一篇', 'keys' => array( 'MzI0NDk2NTM2MQ==:2247500007:1' ) ),
	508 => array( 'status' => 'publish', 'title' => '另一篇', 'keys' => array( 'MzI0NDk2NTM2MQ==:2247500007:1' ) ),
);
$GLOBALS['wai_test_post_meta'][506]  = array( WAI_ARTICLE_KEY_META => 'MzI0NDk2NTM2MQ==:2247544412:1' );
$GLOBALS['wai_test_added_post_meta'] = array();
$long = 'https://mp.weixin.qq.com/s?__biz=MzI0NDk2NTM2MQ==&amp;mid=';
$linked_html = '<p><a href="' . $long . '2247534129&amp;idx=1&amp;sn=4b7a&amp;scene=21#wechat_redirect" target="_blank" rel="noopener noreferrer">《谁逼走了菜市场？》</a></p>'
	. '<p><a href="' . $long . '2247534129&amp;idx=1&amp;sn=4b7a" target="_blank"><img src="https://example.test/wp-content/uploads/card.jpg"></a></p>'
	. '<p><a href="https://mp.weixin.qq.com/s?__biz=MzA3MzYzNjMyMA==&amp;mid=2650270805&amp;idx=1&amp;sn=y">西瓜</a></p>'
	. '<p><a href="' . $long . '2247500003&amp;idx=1">draft</a></p>'
	. '<p><a href="' . $long . '2247500004&amp;idx=1">《同名文章》</a></p>'
	. '<p><a href="' . $long . '2247500007&amp;idx=1">two copies</a></p>'
	. '<p><a href="https://mp.weixin.qq.com/s/shortToken1">short</a></p>'
	. '<p><a href="https://mp.weixin.qq.com/mp/appmsgalbum?__biz=MzI0NDk2NTM2MQ==&amp;action=getalbum">album</a></p>'
	. '<p><a href="' . $long . '2247599999&amp;idx=1">itself</a></p>'
	. '<p><a href="https://example.test/elsewhere">elsewhere</a></p>';
$link_result = wai_link_site_articles( $linked_html, 'MzI0NDk2NTM2MQ==:2247599999:1', '/tmp/no-cookie.txt' );
assert_true( 4 === $link_result['linked'] && array() === $link_result['unchecked'], 'an import points four links at site copies and has no short link left to check' );
assert_contains( '<a href="https://example.test/zh/post-501/" target="_blank" rel="noopener noreferrer">《谁逼走了菜市场？》</a>', $link_result['html'], 'a link whose text quotes a post\'s exact title points at that post, keeping its other attributes' );
assert_contains( '<a href="https://example.test/zh/post-501/" target="_blank"><img', $link_result['html'], 'an image link to the same article points at the post too' );
assert_true( array( array( 501, WAI_ARTICLE_KEY_META, 'MzI0NDk2NTM2MQ==:2247534129:1' ) ) === $GLOBALS['wai_test_added_post_meta'], 'the post learns the article key, and no other key is learned' );
assert_contains( '<a href="https://example.test/zh/post-502/">西瓜</a>', $link_result['html'], 'a link to an article whose key a post holds points at that post, from another account too' );
assert_contains( '<a href="https://example.test/zh/post-506/">short</a>', $link_result['html'], 'a short link that is an imported post\'s source points at that post' );
foreach ( array( '2247500003&amp;idx=1">draft', '2247500004&amp;idx=1">《同名文章》', '2247500007&amp;idx=1">two copies', 'getalbum">album', '2247599999&amp;idx=1">itself', '"https://example.test/elsewhere"' ) as $unchanged_link ) {
	assert_contains( $unchanged_link, $link_result['html'], 'a link stays: ' . $unchanged_link );
}
$short_links = array(
	array( 'url' => 'https://mp.weixin.qq.com/s/shortToken2', 'key' => '', 'title' => '' ),
	array( 'url' => 'https://mp.weixin.qq.com/s/refused', 'key' => '', 'title' => '' ),
	array( 'url' => 'https://mp.weixin.qq.com/s/refused', 'key' => '', 'title' => '' ),
);
$fetched = array();
$unchecked_links = wai_identify_short_wechat_links(
	$short_links,
	'/tmp/no-cookie.txt',
	function ( $url, $cookie_jar_path, $max_bytes ) use ( $page_head, &$fetched ) {
		$fetched[] = array( $url, $max_bytes );
		return false !== strpos( $url, 'refused' ) ? '<title>未知错误</title>' : $page_head;
	}
);
assert_true( 'MzI0NDk2NTM2MQ==:2247548711:1' === $short_links[0]['key'], 'a short link gets the key its page states' );
assert_true( array( 'https://mp.weixin.qq.com/s/refused' ) === $unchecked_links && '' === $short_links[2]['key'], 'a short link whose page is refused is reported once' );
assert_true( array( array( 'https://mp.weixin.qq.com/s/shortToken2', WAI_ARTICLE_HEAD_BYTES ), array( 'https://mp.weixin.qq.com/s/refused', WAI_ARTICLE_HEAD_BYTES ) ) === $fetched, 'each short page is fetched once, and only its start' );
unset( $GLOBALS['wai_test_site_posts'] );
$GLOBALS['wai_test_post_meta'] = array();

// On the site, an imported article is laid out as WeChat lays it out.
$wpautop_output = "<section style=\"overflow-x:auto\">\n<section style=\"width:200%\">\n<section style=\"display:inline-block;width:50%\">\n<p>one</p>\n</section>\n<section style=\"display:inline-block;width:50%\"><p style=\"text-align:center\">two</p></section>\n</section>\n</section>\n<p>text <a href=\"#\">link</a></p>\n<pre>code</pre>\n<p class=\"x\" style='color:red'>y</p>\n<p\tclass=\"z\">z</p>";
$laid_out       = wai_apply_wechat_layout( $wpautop_output );
assert_contains( '<section style="overflow-x:auto"><section style="width:200%"><section style="display:inline-block;width:50%">', $laid_out, 'white space between section tags goes' );
assert_contains( '</section><section style="display:inline-block;width:50%">', $laid_out, 'slides side by side keep no space between them' );
assert_contains( '</section></section></section>', $laid_out, 'white space between closing section tags goes' );
assert_contains( "<section style=\"display:inline-block;width:50%\">\n<p style=\"margin:0\">one</p>", $laid_out, 'white space before other tags stays, and a plain paragraph gets no margin' );
assert_contains( '<p style="margin:0;text-align:center">two</p>', $laid_out, 'a styled paragraph gets no margin before its own style' );
assert_contains( "<p class=\"x\" style='margin:0;color:red'>y</p>", $laid_out, 'a single-quoted style gets no margin too' );
assert_contains( "<p\tclass=\"z\" style=\"margin:0\">z</p>", $laid_out, 'a paragraph with other attributes gets a style' );
assert_contains( '<pre>code</pre>', $laid_out, 'other tags starting with p stay' );

$GLOBALS['wai_test_post_meta']   = array( 601 => array( WAI_CONTENT_HASH_META => 'hash' ) );
$GLOBALS['wai_test_translations'] = array( array( 'zh' => 601, 'en' => 602 ) );
foreach ( array( 601 => true, 602 => true, 603 => false ) as $rendered_post_id => $is_imported ) {
	$GLOBALS['wai_test_current_post'] = (object) array( 'ID' => $rendered_post_id );
	assert_true( $is_imported === ( wai_render_imported_article_content( $wpautop_output ) !== $wpautop_output ), 'the layout applies ' . ( $is_imported ? '' : 'only ' ) . 'to an imported article or its translation: post ' . $rendered_post_id );
}
unset( $GLOBALS['wai_test_current_post'] );
assert_true( '<p>x</p>' === wai_render_imported_article_content( '<p>x</p>' ), 'content outside a post is left as it is' );

// A translation's links to site posts point at those posts' translations in its language.
$GLOBALS['wai_test_translations'][] = array( 'zh' => 611, 'en' => 612 );
$GLOBALS['wai_test_translations'][] = array( 'zh' => 613, 'en' => 614 );
$GLOBALS['wai_test_translations'][] = array( 'zh' => 615 );
$GLOBALS['wai_test_post_statuses']  = array( 614 => 'draft' );
$translated_links = '<p><a href="https://example.test/zh/post-611/" target="_blank">a</a> <a href="https://example.test/zh/post-611/#part">b</a> <a href=\'https://example.test/zh/post-613/\'>c</a> <a href="https://example.test/zh/post-615/">d</a> <a href="https://example.test/zh/post-611/?replytocom=1">e</a> <a href="https://elsewhere.test/zh/post-611/">f</a> <a href="https://example.test/en/post-612/">g</a> <a href="https://example.test/zh/about/">h</a></p>';
$localized_links  = wai_localize_site_links( $translated_links, 'en' );
assert_contains( '<a href="https://example.test/en/post-612/" target="_blank">a</a>', $localized_links, 'a link to a post points at its translation' );
assert_contains( '<a href="https://example.test/en/post-612/#part">b</a>', $localized_links, 'a link to part of a post keeps the part' );
foreach ( array( "'https://example.test/zh/post-613/'>c", 'post-615/">d', '?replytocom=1">e', 'https://elsewhere.test/zh/post-611/">f', 'https://example.test/en/post-612/">g', 'about/">h' ) as $kept_link ) {
	assert_contains( $kept_link, $localized_links, 'a link without a published translation to point at stays: ' . $kept_link );
}
assert_true( '<a href="https://example.test/zh/post-611/">a</a><a href="https://example.test/zh/post-611/">g</a>' === wai_localize_site_links( '<a href="https://example.test/zh/post-611/">a</a><a href="https://example.test/en/post-612/">g</a>', 'zh' ), 'a link in the language already stays, and one in another points at its translation' );
$GLOBALS['wai_test_post_meta'][611] = array( WAI_CONTENT_HASH_META => 'hash' );
$GLOBALS['wai_test_current_post']   = (object) array( 'ID' => 612 );
assert_contains( 'href="https://example.test/en/post-612/"', wai_render_imported_article_content( $translated_links ), 'an imported article\'s translation shows its links localized' );
unset( $GLOBALS['wai_test_current_post'], $GLOBALS['wai_test_translations'], $GLOBALS['wai_test_post_statuses'] );
$registered_content_filters = array_filter( $GLOBALS['wai_test_filters'], function ( $filter ) { return 'the_content' === $filter[0]; } );
assert_true( array( array( 'the_content', 'wai_render_imported_article_content', 11 ) ) === array_values( $registered_content_filters ), 'the layout runs after wpautop()' );

// Empty boxes and floated placeholders make no line, as in WeChat, where only the box itself shows.
$no_line = '<span style="' . WAI_NO_LINE_MARKER_STYLE . '">' . "\u{a0}</span>";
$section_line_marker   = '<span style="' . WAI_BLOCK_LINE_MARKER_STYLE . '">' . "\u{a0}</span>";
$paragraph_line_marker = '<span style="' . WAI_PARAGRAPH_LINE_MARKER_STYLE . '">' . "\u{a0}</span>";
$floated_svg = '<svg viewbox="0 0 1 1" style="float:left;line-height:0;width:0;vertical-align:top;"></svg>';
$empty_boxes = array(
	'<section style="border-top:1px solid red;margin:8px 0"></section>' => '<section style="border-top:1px solid red;margin:8px 0">' . $no_line . '</section>',
	'<section style="background-color:red;height:4px">' . $floated_svg . '</section>' => '<section style="background-color:red;height:4px">' . $no_line . '</section>',
	'<section style="margin:0 0 10px"><svg viewbox="0 0 1 1" style="float: right !important; width: 0;"></svg></section>' => '<section style="margin:0 0 10px">' . $no_line . '</section>',
	// A placeholder's marker goes through style cleaning, which drops the closing semicolon.
	'<section>' . $floated_svg . '</section>' => '<section><span style="' . rtrim( WAI_NO_LINE_MARKER_STYLE, ';' ) . "\">\u{a0}</span></section>",
	'<section>' . $floated_svg . 'text</section>' => '<section><span style="' . rtrim( WAI_NO_LINE_MARKER_STYLE, ';' ) . "\">\u{a0}</span>text</section>",
	'<section style="height:10px"><svg viewbox="0 0 1 1" style="width:0"></svg></section>' => '<section style="height:10px">' . $section_line_marker . '</section>',
	'<section style="margin:5px 0"><br>' . $floated_svg . '</section>' => '<section style="margin:5px 0">' . $section_line_marker . '</section>',
	'<p>' . $floated_svg . '</p>' => '<p>' . $paragraph_line_marker . '</p>',
);
foreach ( $empty_boxes as $box => $expected ) {
	assert_contains( '<p>a</p>' . $expected . '<p>b</p>', wai_prepare_import_content( '<p>a</p>' . $box . '<p>b</p>' ), 'an empty box shows only what WeChat shows: ' . $box );
}

$nested_html = '<html><body><h1 id="activity-name">Nested</h1><div class="rich_media_content" id="js_content"><div><p>inner</p></div><p>after nested div</p></div></body></html>';
$nested_article = wai_parse_wechat_article_html( $nested_html );
assert_contains( '<p>inner</p>', $nested_article['content_html'], 'DOM parser keeps nested child content' );
assert_contains( '<p>after nested div</p>', $nested_article['content_html'], 'DOM parser does not truncate after first nested div' );

$GLOBALS['wai_test_post_meta'] = array(
	123 => array(
		WAI_CONTENT_HASH_META => 'stored-import-hash',
	),
);
$_GET['post'] = '123';
$tinymce = wai_extend_tinymce_for_imported_layouts(
	array(
		'body_class'    => 'content post-type-post',
		'content_style' => 'body{color:#111;}',
	)
);
assert_contains( WAI_EDITOR_BODY_CLASS, $tinymce['body_class'], 'imported post editor gets scoped body class' );
assert_true( 'body{color:#111;}' === $tinymce['content_style'], 'existing TinyMCE content style is not rewritten' );
assert_not_contains( 'width:630px!important', $tinymce['content_style'], 'plugin does not force a theme-specific editor canvas width' );
unset( $_GET['post'] );

$GLOBALS['post_ID'] = 123;
$tinymce = wai_extend_tinymce_for_imported_layouts(
	array(
		'body_class' => 'content post-type-post',
	)
);
assert_contains( WAI_EDITOR_BODY_CLASS, $tinymce['body_class'], 'imported post editor is detected from WordPress post_ID global' );
unset( $GLOBALS['post_ID'] );

$_GET['post'] = '124';
$tinymce = wai_extend_tinymce_for_imported_layouts(
	array(
		'body_class' => 'content post-type-post',
	)
);
assert_not_contains( WAI_EDITOR_BODY_CLASS, $tinymce['body_class'], 'non-imported post editor is not scoped' );
assert_true( ! isset( $tinymce['extended_valid_elements'] ), 'non-imported post editor does not get global TinyMCE element extensions' );
unset( $_GET['post'] );

if ( $failures > 0 ) {
	exit( 1 );
}

echo "All tests passed.\n";
