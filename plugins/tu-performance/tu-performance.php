<?php
/**
 * Plugin Name: Tutorial Uncinetto – Performance
 * Description: Images WebP, image principale prioritaire, polices locales, ShareThis différé, CSS inutile retiré et corrections d'accessibilité. Désactiver l'extension annule ces réglages.
 * Version:     1.0.2
 * Requires PHP: 7.4
 * License:     GPL-2.0-or-later
 */

defined( 'ABSPATH' ) || exit;

final class TU_Performance {

	/** Image principale de la page d'accueil. */
	const HERO_ID    = 12249;
	const HERO_SIZES = '(max-width: 767px) 250px, 500px';

	/** Polices Google d'Elementor remplacées par les copies locales de fonts.css. */
	const LOCAL_FONTS = array( 'elementor-gf-roboto', 'elementor-gf-robotoslab', 'elementor-gf-archivo' );

	/** @var array<string,string> */
	private $webp_cache = array();

	public function __construct() {
		add_action( 'wp_enqueue_scripts', array( $this, 'drop_admin_styles' ), 9999 );
		add_filter( 'style_loader_tag', array( $this, 'drop_remote_fonts' ), 10, 2 );
		add_filter( 'script_loader_tag', array( $this, 'defer_sharethis' ), 10, 2 );
		add_action( 'wp_head', array( $this, 'inline_css' ), 100 );
		add_action( 'wp_footer', array( $this, 'accordion_script' ), 100 );
		add_action( 'template_redirect', array( $this, 'start_buffer' ), 0 );
	}

	/** « All 404 Redirect » charge la feuille de la barre d'administration pour tout le monde. */
	public function drop_admin_styles() {
		if ( ! is_admin_bar_showing() ) {
			wp_dequeue_style( 'admin-bar' );
		}
	}

	private function has_local_fonts() {
		return is_file( __DIR__ . '/fonts/fonts.css' );
	}

	public function drop_remote_fonts( $tag, $handle ) {
		return ( ! is_admin() && $this->has_local_fonts() && in_array( $handle, self::LOCAL_FONTS, true ) ) ? '' : $tag;
	}

	public function defer_sharethis( $tag, $handle ) {
		if ( 'share-this-share-buttons-mu' === $handle && false === strpos( $tag, ' defer' ) ) {
			$tag = str_replace( '<script ', '<script defer ', $tag );
		}
		return $tag;
	}

	public function inline_css() {
		$css = '';
		if ( $this->has_local_fonts() ) {
			$css .= str_replace( '{base}', plugins_url( 'fonts', __FILE__ ), (string) file_get_contents( __DIR__ . '/fonts/fonts.css' ) );
		}
		$css .= (string) file_get_contents( __DIR__ . '/a11y.css' );
		echo '<style id="tu-performance">' . $css . "</style>\n"; // phpcs:ignore WordPress.Security.EscapeOutput
	}

	/** Le script d'Elementor remet aria-selected sur les titres d'accordéon : on le retire à chaque fois. */
	public function accordion_script() {
		?>
<script>
(function(){var s='.elementor-tab-title[role="button"][aria-selected]';function c(r){r.querySelectorAll(s).forEach(function(e){e.removeAttribute('aria-selected')})}
document.querySelectorAll('.elementor-accordion').forEach(function(a){c(a);new MutationObserver(function(){c(a)}).observe(a,{subtree:true,attributes:true,attributeFilter:['aria-selected']})})})();
</script>
		<?php
	}

	public function start_buffer() {
		if ( is_admin() || is_feed() || is_robots() || is_customize_preview() || wp_doing_ajax() || isset( $_GET['elementor-preview'] ) ) {
			return;
		}
		ob_start( array( $this, 'filter_html' ) );
	}

	public function filter_html( $html ) {
		if ( false === stripos( $html, '</html>' ) ) {
			return $html;
		}

		$out = preg_replace_callback( '/<img\b[^>]*>/i', array( $this, 'filter_img' ), $html );
		$out = null === $out ? $html : $out;

		// Images de fond posées en attribut style (blocs « call to action »).
		$bg = preg_replace_callback(
			'/(background-image:\s*url\((?:&quot;|&#039;|\')?)([^)\'"&]+)/i',
			function ( $m ) {
				return $m[1] . $this->to_webp( $m[2] );
			},
			$out
		);
		$out = null === $bg ? $out : $bg;

		// aria-selected n'est pas permis sur role="button" (accordéon Elementor).
		$aria = preg_replace_callback(
			'/<div\b[^>]*\belementor-tab-title\b[^>]*role="button"[^>]*>/i',
			function ( $m ) {
				return preg_replace( '/\saria-selected="[^"]*"/i', '', $m[0] );
			},
			$out
		);
		$out = null === $aria ? $out : $aria;

		if ( is_front_page() ) {
			$out = $this->preload_hero( $out );
		}
		return $out;
	}

	public function filter_img( $m ) {
		$tag = $m[0];

		if ( is_front_page() && preg_match( '/\bwp-image-' . self::HERO_ID . '\b/', $tag ) ) {
			$tag = preg_replace( '/\s(?:loading|fetchpriority|sizes)="[^"]*"/i', '', $tag );
			$tag = preg_replace( '/^<img/i', '<img fetchpriority="high" loading="eager" sizes="' . self::HERO_SIZES . '"', $tag );
		}

		return preg_replace_callback(
			'/(\s(?:data-)?(?:src|srcset)=")([^"]+)"/i',
			function ( $a ) {
				$parts = array_map(
					function ( $part ) {
						$bits    = preg_split( '/\s+/', trim( $part ), 2 );
						$bits[0] = $this->to_webp( $bits[0] );
						return implode( ' ', $bits );
					},
					preg_split( '/,\s+/', $a[2] )
				);
				return $a[1] . implode( ', ', $parts ) . '"';
			},
			$tag
		);
	}

	/** Renvoie l'adresse de la copie .webp si elle existe et qu'elle est plus légère. */
	private function to_webp( $url ) {
		if ( isset( $this->webp_cache[ $url ] ) ) {
			return $this->webp_cache[ $url ];
		}
		$result  = $url;
		$uploads = wp_get_upload_dir();
		if ( preg_match( '/\.(?:jpe?g|png)$/i', $url ) && 0 === strpos( $url, $uploads['baseurl'] . '/' ) ) {
			$file = $uploads['basedir'] . rawurldecode( substr( $url, strlen( $uploads['baseurl'] ) ) );
			if ( false === strpos( $file, '..' ) && is_file( $file ) && is_file( $file . '.webp' ) && filesize( $file . '.webp' ) < filesize( $file ) ) {
				$result = $url . '.webp';
			}
		}
		$this->webp_cache[ $url ] = $result;
		return $result;
	}

	private function preload_hero( $html ) {
		if ( ! preg_match( '/<img\b[^>]*\bwp-image-' . self::HERO_ID . '\b[^>]*>/i', $html, $img )
			|| ! preg_match( '/\ssrcset="([^"]+)"/i', $img[0], $set ) ) {
			return $html;
		}
		$link = '<link rel="preload" as="image" fetchpriority="high" imagesrcset="' . $set[1] . '" imagesizes="' . self::HERO_SIZES . '">';
		// Après la balise viewport : avant elle, le navigateur choisirait une image trop grande sur mobile.
		$new  = preg_replace_callback(
			'/<meta name="viewport"[^>]*>/i',
			function ( $m ) use ( $link ) {
				return $m[0] . "\n" . $link;
			},
			$html,
			1
		);
		return null === $new ? $html : $new;
	}
}

new TU_Performance();
