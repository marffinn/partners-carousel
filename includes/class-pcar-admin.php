<?php
defined( 'ABSPATH' ) || exit;

class PCAR_Admin {

	const SLUG = 'partners-carousel';

	private $hook = '';

	public function __construct() {
		add_action( 'admin_menu', array( $this, 'menu' ) );
		add_action( 'admin_init', array( $this, 'register' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'assets' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( PCAR_FILE ), array( $this, 'action_links' ) );
		add_action( 'admin_post_pcar_export', array( $this, 'export_carousel' ) );
		add_action( 'admin_post_pcar_import', array( $this, 'import_carousel' ) );
	}

	public function menu() {
		$this->hook = add_menu_page(
			__( 'Partners Carousel', 'partners-carousel' ),
			__( 'Partners Carousel', 'partners-carousel' ),
			'manage_options',
			self::SLUG,
			array( $this, 'page' ),
			'dashicons-images-alt2',
			58
		);
	}

	public function action_links( $links ) {
		$url = admin_url( 'admin.php?page=' . self::SLUG );
		array_unshift( $links, '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Manage', 'partners-carousel' ) . '</a>' );
		return $links;
	}

	public function register() {
		register_setting(
			'pcar_group',
			'pcar_partners',
			array(
				'type'              => 'array',
				'sanitize_callback' => array( $this, 'sanitize_partners' ),
				'default'           => array(),
			)
		);
		register_setting(
			'pcar_group',
			'pcar_settings',
			array(
				'type'              => 'array',
				'sanitize_callback' => array( $this, 'sanitize_settings' ),
				'default'           => pcar_defaults(),
			)
		);
	}

	/* ---------------------------------------------------------------- Sanitising */

	public function sanitize_partners( $input ) {
		$out = array();
		if ( ! is_array( $input ) ) {
			return $out;
		}
		foreach ( $input as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$id = isset( $row['id'] ) ? absint( $row['id'] ) : 0;
			if ( ! $id || 'attachment' !== get_post_type( $id ) ) {
				continue;
			}
			$out[] = array(
				'id'       => $id,
				'name'     => isset( $row['name'] ) ? sanitize_text_field( $row['name'] ) : '',
				'url'      => isset( $row['url'] ) ? esc_url_raw( trim( $row['url'] ) ) : '',
				'new_tab'  => ! empty( $row['new_tab'] ) ? 1 : 0,
				'nofollow' => ! empty( $row['nofollow'] ) ? 1 : 0,
			);
		}
		return $out;
	}

	public function sanitize_settings( $input ) {
		$d   = pcar_defaults();
		$in  = is_array( $input ) ? $input : array();
		$out = array();

		foreach ( array( 'autoplay', 'pause_hover', 'loop', 'arrows', 'dots', 'grayscale', 'border', 'default_new_tab' ) as $k ) {
			$out[ $k ] = ! empty( $in[ $k ] ) ? 1 : 0;
		}

		$num = function ( $key, $min, $max ) use ( $in, $d ) {
			$v = isset( $in[ $key ] ) ? absint( $in[ $key ] ) : $d[ $key ];
			return max( $min, min( $max, $v ) );
		};

		$out['delay']       = $num( 'delay', 1000, 30000 );
		$out['speed']       = $num( 'speed', 100, 5000 );
		$out['per_desktop'] = $num( 'per_desktop', 1, 10 );
		$out['per_tablet']  = $num( 'per_tablet', 1, 8 );
		$out['per_mobile']  = $num( 'per_mobile', 1, 4 );
		$out['bp_tablet']   = $num( 'bp_tablet', 400, 2000 );
		$out['bp_mobile']   = $num( 'bp_mobile', 200, 1200 );
		$out['gap']         = $num( 'gap', 0, 100 );
		$out['logo_height'] = $num( 'logo_height', 20, 300 );

		if ( $out['bp_mobile'] >= $out['bp_tablet'] ) {
			$out['bp_mobile'] = max( 200, $out['bp_tablet'] - 1 );
		}

		$sizes              = get_intermediate_image_sizes();
		$sizes[]            = 'full';
		$size               = isset( $in['image_size'] ) ? sanitize_key( $in['image_size'] ) : $d['image_size'];
		$out['image_size']  = in_array( $size, $sizes, true ) ? $size : $d['image_size'];

		$accent        = isset( $in['accent'] ) ? sanitize_hex_color( $in['accent'] ) : '';
		$out['accent'] = $accent ? $accent : '';

		return $out;
	}

	/* ---------------------------------------------------------------- Assets */

	public function assets( $hook ) {
		if ( $hook !== $this->hook ) {
			return;
		}
		wp_enqueue_media();
		wp_enqueue_style( 'pcar-admin', PCAR_URL . 'assets/css/admin.css', array(), PCAR_VERSION );
		wp_enqueue_script( 'pcar-admin', PCAR_URL . 'assets/js/admin.js', array( 'jquery', 'jquery-ui-sortable' ), PCAR_VERSION, true );

		$s = pcar_get_settings();
		wp_localize_script(
			'pcar-admin',
			'pcarAdmin',
			array(
				'defaultNewTab' => (bool) $s['default_new_tab'],
				'i18n'          => array(
					'title'  => __( 'Select partner logos', 'partners-carousel' ),
					'button' => __( 'Add to carousel', 'partners-carousel' ),
				),
			)
		);
	}


	/* ---------------------------------------------------------- Import / export */

	public function export_carousel() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to export this carousel.', 'partners-carousel' ) );
		}
		check_admin_referer( 'pcar_export' );

		$partners = get_option( 'pcar_partners', array() );
		$exported = array();
		foreach ( is_array( $partners ) ? $partners : array() as $partner ) {
			$id = isset( $partner['id'] ) ? absint( $partner['id'] ) : 0;
			if ( ! $id || ! wp_attachment_is_image( $id ) ) {
				continue;
			}
			$file = get_attached_file( $id );
			if ( ! $file || ! is_readable( $file ) ) {
				continue;
			}
			$contents = file_get_contents( $file );
			if ( false === $contents ) {
				continue;
			}
			$exported[] = array(
				'name'       => isset( $partner['name'] ) ? sanitize_text_field( $partner['name'] ) : '',
				'url'        => isset( $partner['url'] ) ? esc_url_raw( $partner['url'] ) : '',
				'new_tab'    => ! empty( $partner['new_tab'] ) ? 1 : 0,
				'nofollow'   => ! empty( $partner['nofollow'] ) ? 1 : 0,
				'image_name' => sanitize_file_name( basename( $file ) ),
				'image_mime' => get_post_mime_type( $id ),
				'image_data' => base64_encode( $contents ),
			);
		}

		$payload = array(
			'format'   => 'partners-carousel',
			'version'  => PCAR_VERSION,
			'exported' => gmdate( 'c' ),
			'settings' => pcar_get_settings(),
			'partners' => $exported,
		);
		nocache_headers();
		header( 'Content-Type: application/json; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="partners-carousel-' . gmdate( 'Y-m-d-His' ) . '.json"' );
		echo wp_json_encode( $payload );
		exit;
	}

	public function import_carousel() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to import a carousel.', 'partners-carousel' ) );
		}
		check_admin_referer( 'pcar_import', 'pcar_import_nonce' );

		if ( empty( $_FILES['pcar_import_file']['tmp_name'] ) || ! is_uploaded_file( $_FILES['pcar_import_file']['tmp_name'] ) ) {
			$this->import_redirect( 'missing' );
		}
		$raw = file_get_contents( $_FILES['pcar_import_file']['tmp_name'] );
		$data = json_decode( $raw, true );
		if ( ! is_array( $data ) || 'partners-carousel' !== ( isset( $data['format'] ) ? $data['format'] : '' ) || empty( $data['partners'] ) || ! is_array( $data['partners'] ) ) {
			$this->import_redirect( 'invalid' );
		}

		require_once ABSPATH . 'wp-admin/includes/image.php';
		require_once ABSPATH . 'wp-admin/includes/file.php';

		$new_partners = array();
		foreach ( $data['partners'] as $partner ) {
			if ( ! is_array( $partner ) || empty( $partner['image_data'] ) || empty( $partner['image_name'] ) ) {
				continue;
			}
			$binary = base64_decode( $partner['image_data'], true );
			if ( false === $binary ) {
				continue;
			}
			$filename = sanitize_file_name( $partner['image_name'] );
			$upload = wp_upload_bits( $filename, null, $binary );
			if ( ! empty( $upload['error'] ) ) {
				continue;
			}
			$mime = wp_check_filetype( $filename );
			if ( empty( $mime['type'] ) || 0 !== strpos( $mime['type'], 'image/' ) ) {
				@unlink( $upload['file'] );
				continue;
			}
			$attachment = array(
				'post_mime_type' => $mime['type'],
				'post_title'     => sanitize_text_field( pathinfo( $filename, PATHINFO_FILENAME ) ),
				'post_content'   => '',
				'post_status'    => 'inherit',
			);
			$attachment_id = wp_insert_attachment( $attachment, $upload['file'] );
			if ( is_wp_error( $attachment_id ) ) {
				@unlink( $upload['file'] );
				continue;
			}
			$metadata = wp_generate_attachment_metadata( $attachment_id, $upload['file'] );
			if ( ! is_wp_error( $metadata ) && $metadata ) {
				wp_update_attachment_metadata( $attachment_id, $metadata );
			}
			$name = isset( $partner['name'] ) ? sanitize_text_field( $partner['name'] ) : '';
			if ( $name ) {
				update_post_meta( $attachment_id, '_wp_attachment_image_alt', $name );
			}
			$new_partners[] = array(
				'id'       => (int) $attachment_id,
				'name'     => $name,
				'url'      => isset( $partner['url'] ) ? esc_url_raw( $partner['url'] ) : '',
				'new_tab'  => ! empty( $partner['new_tab'] ) ? 1 : 0,
				'nofollow' => ! empty( $partner['nofollow'] ) ? 1 : 0,
			);
		}

		if ( ! $new_partners ) {
			$this->import_redirect( 'noimages' );
		}
		// Import as a replacement set, keeping the carousel's order from the file.
		update_option( 'pcar_partners', $new_partners );
		if ( ! empty( $data['settings'] ) && is_array( $data['settings'] ) ) {
			update_option( 'pcar_settings', $this->sanitize_settings( $data['settings'] ) );
		}
		$this->import_redirect( 'success' );
	}

	private function import_redirect( $status ) {
		wp_safe_redirect( add_query_arg( array( 'page' => self::SLUG, 'pcar_import' => $status ), admin_url( 'admin.php' ) ) );
		exit;
	}

	/* ---------------------------------------------------------------- Page */

	private function row( $i, $p = array() ) {
		$p     = wp_parse_args(
			$p,
			array(
				'id'       => '',
				'name'     => '',
				'url'      => '',
				'new_tab'  => 0,
				'nofollow' => 0,
			)
		);
		$thumb = $p['id'] ? wp_get_attachment_image_url( (int) $p['id'], 'thumbnail' ) : '';
		$base  = 'pcar_partners[' . $i . ']';
		?>
		<li class="pcar-row">
			<span class="pcar-handle dashicons dashicons-move" title="<?php esc_attr_e( 'Drag to reorder', 'partners-carousel' ); ?>"></span>
			<div class="pcar-thumb"><img src="<?php echo esc_url( $thumb ); ?>" alt=""></div>
			<div class="pcar-fields">
				<input type="hidden" class="pcar-id" name="<?php echo esc_attr( $base ); ?>[id]" value="<?php echo esc_attr( $p['id'] ); ?>">
				<p>
					<label><?php esc_html_e( 'Company name', 'partners-carousel' ); ?></label>
					<input type="text" class="pcar-name regular-text" name="<?php echo esc_attr( $base ); ?>[name]" value="<?php echo esc_attr( $p['name'] ); ?>" placeholder="<?php esc_attr_e( 'Used as the logo\'s alt text', 'partners-carousel' ); ?>">
				</p>
				<p>
					<label><?php esc_html_e( 'Link URL', 'partners-carousel' ); ?></label>
					<input type="url" class="pcar-url regular-text" name="<?php echo esc_attr( $base ); ?>[url]" value="<?php echo esc_attr( $p['url'] ); ?>" placeholder="https://example.com">
				</p>
				<p class="pcar-flags">
					<label><input type="checkbox" class="pcar-newtab" name="<?php echo esc_attr( $base ); ?>[new_tab]" value="1" <?php checked( $p['new_tab'], 1 ); ?>> <?php esc_html_e( 'Open in a new tab', 'partners-carousel' ); ?></label>
					<label><input type="checkbox" name="<?php echo esc_attr( $base ); ?>[nofollow]" value="1" <?php checked( $p['nofollow'], 1 ); ?>> <?php esc_html_e( 'Add nofollow', 'partners-carousel' ); ?></label>
				</p>
			</div>
			<button type="button" class="button-link button-link-delete pcar-remove"><?php esc_html_e( 'Remove', 'partners-carousel' ); ?></button>
		</li>
		<?php
	}

	private function number( $s, $key, $label, $min, $max, $suffix = '', $desc = '' ) {
		?>
		<tr>
			<th scope="row"><label for="pcar-<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $label ); ?></label></th>
			<td>
				<input type="number" id="pcar-<?php echo esc_attr( $key ); ?>" name="pcar_settings[<?php echo esc_attr( $key ); ?>]" value="<?php echo esc_attr( $s[ $key ] ); ?>" min="<?php echo esc_attr( $min ); ?>" max="<?php echo esc_attr( $max ); ?>" class="small-text">
				<?php echo esc_html( $suffix ); ?>
				<?php if ( $desc ) : ?>
					<p class="description"><?php echo esc_html( $desc ); ?></p>
				<?php endif; ?>
			</td>
		</tr>
		<?php
	}

	private function check( $s, $key, $label, $desc = '' ) {
		?>
		<tr>
			<th scope="row"><?php echo esc_html( $label ); ?></th>
			<td>
				<label>
					<input type="checkbox" name="pcar_settings[<?php echo esc_attr( $key ); ?>]" value="1" <?php checked( ! empty( $s[ $key ] ) ); ?>>
					<?php echo esc_html( $desc ? $desc : __( 'Enabled', 'partners-carousel' ) ); ?>
				</label>
			</td>
		</tr>
		<?php
	}

	public function page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$s        = pcar_get_settings();
		$partners = get_option( 'pcar_partners', array() );
		$partners = is_array( $partners ) ? $partners : array();
		$sizes    = get_intermediate_image_sizes();
		$sizes[]  = 'full';
		?>
		<div class="wrap pcar-admin">
			<h1><?php esc_html_e( 'Partners Carousel', 'partners-carousel' ); ?></h1>

			<?php settings_errors(); ?>
			<?php if ( isset( $_GET['pcar_import'] ) ) : ?>
				<div class="notice notice-<?php echo 'success' === sanitize_key( $_GET['pcar_import'] ) ? 'success' : 'warning'; ?> is-dismissible"><p>
					<?php
					$status = sanitize_key( $_GET['pcar_import'] );
					$messages = array(
						'success'  => __( 'Carousel imported successfully, including its logo images.', 'partners-carousel' ),
						'missing'  => __( 'Please choose an export file to import.', 'partners-carousel' ),
						'invalid'  => __( 'The selected file is not a valid Partners Carousel export.', 'partners-carousel' ),
						'noimages' => __( 'No usable logo images could be imported from that file.', 'partners-carousel' ),
					);
					echo esc_html( isset( $messages[ $status ] ) ? $messages[ $status ] : __( 'Import could not be completed.', 'partners-carousel' ) );
					?>
				</p></div>
			<?php endif; ?>

			<div class="pcar-transfer" style="background:#fff;border:1px solid #c3c4c7;padding:14px 16px;margin:16px 0;max-width:900px;">
				<h2 style="margin-top:0;"><?php esc_html_e( 'Import / Export', 'partners-carousel' ); ?></h2>
				<p><?php esc_html_e( 'Export your complete carousel, including the logo image files and their links. Importing replaces the current carousel and uploads fresh copies of its images to this site.', 'partners-carousel' ); ?></p>
				<p><a class="button button-secondary" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=pcar_export' ), 'pcar_export' ) ); ?>"><?php esc_html_e( 'Export carousel with pictures', 'partners-carousel' ); ?></a></p>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" enctype="multipart/form-data">
					<input type="hidden" name="action" value="pcar_import">
					<?php wp_nonce_field( 'pcar_import', 'pcar_import_nonce' ); ?>
					<label for="pcar-import-file"><strong><?php esc_html_e( 'Import carousel file', 'partners-carousel' ); ?></strong></label>
					<input type="file" id="pcar-import-file" name="pcar_import_file" accept=".json,application/json" required>
					<?php submit_button( __( 'Import carousel', 'partners-carousel' ), 'secondary', 'submit', false ); ?>
				</form>
			</div>

			<h2 class="nav-tab-wrapper pcar-tabs">
				<a href="#partners" class="nav-tab nav-tab-active" data-tab="partners"><?php esc_html_e( 'Partners', 'partners-carousel' ); ?></a>
				<a href="#layout" class="nav-tab" data-tab="layout"><?php esc_html_e( 'Layout', 'partners-carousel' ); ?></a>
				<a href="#behaviour" class="nav-tab" data-tab="behaviour"><?php esc_html_e( 'Autoplay & controls', 'partners-carousel' ); ?></a>
				<a href="#usage" class="nav-tab" data-tab="usage"><?php esc_html_e( 'How to display', 'partners-carousel' ); ?></a>
			</h2>

			<form method="post" action="options.php">
				<?php settings_fields( 'pcar_group' ); ?>

				<!-- Partners -->
				<div class="pcar-panel" data-panel="partners">
					<p>
						<button type="button" class="button button-primary" id="pcar-add"><span class="dashicons dashicons-plus-alt2"></span> <?php esc_html_e( 'Add logos', 'partners-carousel' ); ?></button>
						<span class="description"><?php esc_html_e( 'Select one or several images from the media library. Drag rows to change the order.', 'partners-carousel' ); ?></span>
					</p>

					<p class="pcar-empty" <?php echo $partners ? 'hidden' : ''; ?>><?php esc_html_e( 'No logos yet. Choose "Add logos" to upload or pick your first partners.', 'partners-carousel' ); ?></p>

					<ul id="pcar-list">
						<?php
						foreach ( $partners as $i => $p ) {
							if ( ! is_array( $p ) ) {
								continue;
							}
							$this->row( (int) $i, $p );
						}
						?>
					</ul>

					<script type="text/html" id="pcar-row-tpl">
						<?php $this->row( '__INDEX__' ); ?>
					</script>
				</div>

				<!-- Layout -->
				<div class="pcar-panel" data-panel="layout" hidden>
					<table class="form-table" role="presentation">
						<?php
						$this->number( $s, 'per_desktop', __( 'Logos per view: desktop', 'partners-carousel' ), 1, 10, '', __( 'Used when the carousel\'s container is wider than the tablet breakpoint.', 'partners-carousel' ) );
						$this->number( $s, 'per_tablet', __( 'Logos per view: tablet', 'partners-carousel' ), 1, 8 );
						$this->number( $s, 'per_mobile', __( 'Logos per view: mobile', 'partners-carousel' ), 1, 4 );
						$this->number( $s, 'bp_tablet', __( 'Tablet breakpoint', 'partners-carousel' ), 400, 2000, 'px', __( 'Measured on the width of the area the carousel sits in, so it adapts correctly inside narrow columns and sidebars.', 'partners-carousel' ) );
						$this->number( $s, 'bp_mobile', __( 'Mobile breakpoint', 'partners-carousel' ), 200, 1200, 'px' );
						$this->number( $s, 'gap', __( 'Space between logos', 'partners-carousel' ), 0, 100, 'px' );
						$this->number( $s, 'logo_height', __( 'Maximum logo height', 'partners-carousel' ), 20, 300, 'px' );
						?>
						<tr>
							<th scope="row"><label for="pcar-image_size"><?php esc_html_e( 'Image size', 'partners-carousel' ); ?></label></th>
							<td>
								<select id="pcar-image_size" name="pcar_settings[image_size]">
									<?php foreach ( $sizes as $size ) : ?>
										<option value="<?php echo esc_attr( $size ); ?>" <?php selected( $s['image_size'], $size ); ?>><?php echo esc_html( $size ); ?></option>
									<?php endforeach; ?>
								</select>
								<p class="description"><?php esc_html_e( 'Larger sizes look sharper on high-density screens but load more data.', 'partners-carousel' ); ?></p>
							</td>
						</tr>
						<?php
						$this->check( $s, 'grayscale', __( 'Grayscale logos', 'partners-carousel' ), __( 'Show logos in grayscale, full colour on hover', 'partners-carousel' ) );
						$this->check( $s, 'border', __( 'Border', 'partners-carousel' ), __( 'Draw a light border around each logo', 'partners-carousel' ) );
						?>
						<tr>
							<th scope="row"><label for="pcar-accent"><?php esc_html_e( 'Arrow & dot colour', 'partners-carousel' ); ?></label></th>
							<td>
								<input type="color" id="pcar-accent" value="<?php echo esc_attr( $s['accent'] ? $s['accent'] : '#2271b1' ); ?>" data-target="pcar-accent-val">
								<input type="hidden" id="pcar-accent-val" name="pcar_settings[accent]" value="<?php echo esc_attr( $s['accent'] ); ?>">
								<button type="button" class="button-link" id="pcar-accent-reset"><?php esc_html_e( 'Use theme text colour', 'partners-carousel' ); ?></button>
								<p class="description"><?php echo $s['accent'] ? '' : esc_html__( 'Currently inheriting the theme\'s text colour.', 'partners-carousel' ); ?></p>
							</td>
						</tr>
					</table>
				</div>

				<!-- Behaviour -->
				<div class="pcar-panel" data-panel="behaviour" hidden>
					<table class="form-table" role="presentation">
						<?php
						$this->check( $s, 'autoplay', __( 'Autoplay', 'partners-carousel' ), __( 'Advance automatically', 'partners-carousel' ) );
						$this->number( $s, 'delay', __( 'Time between slides', 'partners-carousel' ), 1000, 30000, 'ms', __( '3000 ms = 3 seconds.', 'partners-carousel' ) );
						$this->number( $s, 'speed', __( 'Transition speed', 'partners-carousel' ), 100, 5000, 'ms' );
						$this->check( $s, 'pause_hover', __( 'Pause on hover', 'partners-carousel' ), __( 'Pause while the pointer or keyboard focus is on the carousel', 'partners-carousel' ) );
						$this->check( $s, 'loop', __( 'Infinite loop', 'partners-carousel' ), __( 'Wrap around seamlessly instead of rewinding', 'partners-carousel' ) );
						$this->check( $s, 'arrows', __( 'Arrows', 'partners-carousel' ), __( 'Show previous / next buttons', 'partners-carousel' ) );
						$this->check( $s, 'dots', __( 'Dots', 'partners-carousel' ), __( 'Show pagination dots', 'partners-carousel' ) );
						$this->check( $s, 'default_new_tab', __( 'New logos open in a new tab', 'partners-carousel' ), __( 'Pre-tick "Open in a new tab" for logos you add', 'partners-carousel' ) );
						?>
					</table>
					<p class="description"><?php esc_html_e( 'Autoplay is automatically disabled for visitors whose device is set to reduce motion.', 'partners-carousel' ); ?></p>
				</div>

				<!-- Usage -->
				<div class="pcar-panel" data-panel="usage" hidden>
					<h3><?php esc_html_e( 'Shortcode', 'partners-carousel' ); ?></h3>
					<p><code>[partners_carousel]</code> &mdash; <?php esc_html_e( 'paste into any page, post, widget or block (Shortcode block).', 'partners-carousel' ); ?></p>
					<h3><?php esc_html_e( 'Per-instance overrides', 'partners-carousel' ); ?></h3>
					<p><code>[partners_carousel autoplay="false" delay="5000" desktop="4" tablet="3" mobile="1" arrows="true" dots="true" loop="false" grayscale="true" gap="16" height="60"]</code></p>
					<h3><?php esc_html_e( 'In a theme template', 'partners-carousel' ); ?></h3>
					<p><code>&lt;?php echo do_shortcode( '[partners_carousel]' ); ?&gt;</code></p>
				</div>

				<?php submit_button( __( 'Save changes', 'partners-carousel' ) ); ?>
			</form>
		</div>
		<?php
	}
}
