<?php
defined( 'ABSPATH' ) || exit;

class PCAR_Frontend {

	public function __construct() {
		add_action( 'wp_enqueue_scripts', array( $this, 'register_assets' ) );
		add_shortcode( 'partners_carousel', array( $this, 'shortcode' ) );
	}

	public function register_assets() {
		wp_register_style( 'pcar', PCAR_URL . 'assets/css/carousel.css', array(), PCAR_VERSION );
		wp_register_script( 'pcar', PCAR_URL . 'assets/js/carousel.js', array(), PCAR_VERSION, true );
	}

	private function bool( $value, $default ) {
		if ( '' === $value || null === $value ) {
			return (bool) $default;
		}
		return filter_var( $value, FILTER_VALIDATE_BOOLEAN );
	}

	private function int( $value, $default, $min, $max ) {
		$v = ( '' === $value || null === $value ) ? $default : absint( $value );
		return max( $min, min( $max, (int) $v ) );
	}

	public function shortcode( $atts ) {
		$s = pcar_get_settings();

		$a = shortcode_atts(
			array(
				'autoplay'    => '',
				'delay'       => '',
				'speed'       => '',
				'pause_hover' => '',
				'loop'        => '',
				'arrows'      => '',
				'dots'        => '',
				'desktop'     => '',
				'tablet'      => '',
				'mobile'      => '',
				'gap'         => '',
				'height'      => '',
				'grayscale'   => '',
				'border'      => '',
				'class'       => '',
			),
			$atts,
			'partners_carousel'
		);

		$partners = get_option( 'pcar_partners', array() );
		$items    = array();
		if ( is_array( $partners ) ) {
			foreach ( $partners as $p ) {
				if ( ! empty( $p['id'] ) && wp_attachment_is_image( (int) $p['id'] ) ) {
					$items[] = $p;
				}
			}
		}

		if ( ! $items ) {
			if ( current_user_can( 'manage_options' ) ) {
				$url = esc_url( admin_url( 'admin.php?page=' . PCAR_Admin::SLUG ) );
				return '<p class="pcar-notice"><em>' . sprintf(
					/* translators: %s: link to the admin page */
					wp_kses( __( 'Partners Carousel: no logos yet. <a href="%s">Add some</a> (only admins see this message).', 'partners-carousel' ), array( 'a' => array( 'href' => array() ) ) ),
					$url
				) . '</em></p>';
			}
			return '';
		}

		wp_enqueue_style( 'pcar' );
		wp_enqueue_script( 'pcar' );

		$config = array(
			'autoplay'   => $this->bool( $a['autoplay'], $s['autoplay'] ),
			'delay'      => $this->int( $a['delay'], $s['delay'], 1000, 30000 ),
			'speed'      => $this->int( $a['speed'], $s['speed'], 100, 5000 ),
			'pauseHover' => $this->bool( $a['pause_hover'], $s['pause_hover'] ),
			'loop'       => $this->bool( $a['loop'], $s['loop'] ),
			'gap'        => $this->int( $a['gap'], $s['gap'], 0, 100 ),
			'perView'    => array(
				'desktop' => $this->int( $a['desktop'], $s['per_desktop'], 1, 10 ),
				'tablet'  => $this->int( $a['tablet'], $s['per_tablet'], 1, 8 ),
				'mobile'  => $this->int( $a['mobile'], $s['per_mobile'], 1, 4 ),
			),
			'bp'         => array(
				'tablet' => (int) $s['bp_tablet'],
				'mobile' => (int) $s['bp_mobile'],
			),
		);

		$arrows = $this->bool( $a['arrows'], $s['arrows'] );
		$dots   = $this->bool( $a['dots'], $s['dots'] );
		$height = $this->int( $a['height'], $s['logo_height'], 20, 300 );

		$classes = array( 'pcar' );
		if ( $arrows ) {
			$classes[] = 'pcar--arrows';
		}
		if ( $this->bool( $a['grayscale'], $s['grayscale'] ) ) {
			$classes[] = 'pcar--gray';
		}
		if ( $this->bool( $a['border'], $s['border'] ) ) {
			$classes[] = 'pcar--border';
		}
		if ( $a['class'] ) {
			foreach ( explode( ' ', $a['class'] ) as $c ) {
				$c = sanitize_html_class( $c );
				if ( $c ) {
					$classes[] = $c;
				}
			}
		}

		$style = '--pcar-gap:' . (int) $config['gap'] . 'px;--pcar-logo-h:' . $height . 'px;';
		if ( ! empty( $s['accent'] ) ) {
			$style .= '--pcar-accent:' . $s['accent'] . ';'; // Validated hex on save.
		}

		ob_start();
		?>
		<div class="<?php echo esc_attr( implode( ' ', $classes ) ); ?>" style="<?php echo esc_attr( $style ); ?>" data-config="<?php echo esc_attr( wp_json_encode( $config ) ); ?>" role="region" aria-roledescription="carousel" aria-label="<?php esc_attr_e( 'Our partners', 'partners-carousel' ); ?>">
			<?php if ( $arrows ) : ?>
				<button type="button" class="pcar-btn pcar-prev" aria-label="<?php esc_attr_e( 'Previous', 'partners-carousel' ); ?>">
					<svg viewBox="0 0 24 24" width="20" height="20" aria-hidden="true" focusable="false"><path d="M15 5l-7 7 7 7" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"/></svg>
				</button>
			<?php endif; ?>

			<div class="pcar-viewport">
				<ul class="pcar-track">
					<?php
					foreach ( $items as $p ) :
						$id   = (int) $p['id'];
						$name = $p['name'] ? $p['name'] : get_post_meta( $id, '_wp_attachment_image_alt', true );
						$name = $name ? $name : get_the_title( $id );
						$img  = wp_get_attachment_image(
							$id,
							$s['image_size'],
							false,
							array(
								'class'     => 'pcar-logo',
								'alt'       => $name,
								'loading'   => 'eager',
								'decoding'  => 'async',
								'draggable' => 'false',
							)
						);
						if ( ! $img ) {
							continue;
						}
						?>
						<li class="pcar-slide">
							<?php if ( ! empty( $p['url'] ) ) : ?>
								<?php
								$rel = array();
								if ( ! empty( $p['new_tab'] ) ) {
									$rel[] = 'noopener';
									$rel[] = 'noreferrer';
								}
								if ( ! empty( $p['nofollow'] ) ) {
									$rel[] = 'nofollow';
								}
								?>
								<a class="pcar-item" href="<?php echo esc_url( $p['url'] ); ?>"<?php echo ! empty( $p['new_tab'] ) ? ' target="_blank"' : ''; ?><?php echo $rel ? ' rel="' . esc_attr( implode( ' ', $rel ) ) . '"' : ''; ?> draggable="false">
									<?php echo $img; // phpcs:ignore WordPress.Security.EscapeOutput -- core-generated markup. ?>
								</a>
							<?php else : ?>
								<span class="pcar-item"><?php echo $img; // phpcs:ignore WordPress.Security.EscapeOutput ?></span>
							<?php endif; ?>
						</li>
					<?php endforeach; ?>
				</ul>
			</div>

			<?php if ( $arrows ) : ?>
				<button type="button" class="pcar-btn pcar-next" aria-label="<?php esc_attr_e( 'Next', 'partners-carousel' ); ?>">
					<svg viewBox="0 0 24 24" width="20" height="20" aria-hidden="true" focusable="false"><path d="M9 5l7 7-7 7" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"/></svg>
				</button>
			<?php endif; ?>

			<?php if ( $dots ) : ?>
				<div class="pcar-dots" role="tablist" aria-label="<?php esc_attr_e( 'Choose slide', 'partners-carousel' ); ?>"></div>
			<?php endif; ?>
		</div>
		<?php
		return ob_get_clean();
	}
}
