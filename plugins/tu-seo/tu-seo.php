<?php
/**
 * Plugin Name: Tutorial Uncinetto – SEO Italia
 * Description: Complète Rank Math : données structurées pour l'Italie, livraison et retours, FAQ, liens internes entre articles, catégories et guides. Désactiver l'extension retire tout.
 * Version:     1.1.0
 * License:     GPL-2.0-or-later
 */

defined( 'ABSPATH' ) || exit;

final class TU_Seo {

	const FAQ_PAGE    = 1002;
	const RETURN_PAGE = 13;
	const INDEX_KEY   = 'tu_seo_index';

	/** Mot du titre de l'article => catégorie de produits (la première qui correspond gagne). */
	const COLLECTIONS = array(
		'rafia'                                => 'borse-in-rafia',
		'mare|spiaggia'                        => 'borsa-mare-uncinetto',
		'pochette|clutch|busta|clic clac|sera' => 'pochette-uncinetto',
		'zain'                                 => 'zaino-alluncinetto',
		'estiv|estate'                         => 'borse-alluncinetto-estive',
		'invern|lana|pelliccia'                => 'borse-alluncinetto-invernali',
		'bors'                                 => 'borse-uncinetto',
	);

	/** Mots trop fréquents pour rapprocher deux articles. */
	const STOP = 'come fare una uno del della delle degli dei con per all alla alle allo dal dalla che non nel nella tuo tua tuoi tue piu passo dopo uncinetto tutorial guida segreto trucco metodo perfetto perfetta perfetti facile facili risultato creare crea realizzare subito ora lavoro lavori minuti principianti ecco';

	public function __construct() {
		add_filter( 'rank_math/json_ld', array( $this, 'json_ld' ), 99 );
		add_filter( 'the_content', array( $this, 'post_content' ), 100000 );
		add_action( 'woocommerce_after_shop_loop', array( $this, 'category_guides' ), 50 );
		add_action( 'wp_head', array( $this, 'css' ), 101 );
		add_action( 'save_post_post', array( $this, 'flush' ) );
	}

	public function flush() {
		delete_transient( self::INDEX_KEY );
	}

	/* ---------- Données structurées ---------- */

	public function json_ld( $data ) {
		if ( ! empty( $data['publisher'] ) && is_array( $data['publisher'] ) ) {
			$data['publisher']['areaServed']    = array(
				'@type' => 'Country',
				'name'  => 'Italia',
			);
			$data['publisher']['knowsLanguage'] = 'it-IT';
			$data['publisher']['contactPoint']  = array(
				'@type'             => 'ContactPoint',
				'contactType'       => 'customer support',
				'email'             => 'contatto@tutorial-uncinetto.co',
				'areaServed'        => 'IT',
				'availableLanguage' => 'it',
			);
		}
		if ( function_exists( 'is_product' ) && is_product() ) {
			$data = $this->offer_policies( $data );
		}
		if ( is_page( self::FAQ_PAGE ) ) {
			$faq = $this->faq_entities( self::FAQ_PAGE );
			if ( $faq ) {
				$data['tuFaq'] = array(
					'@type'      => 'FAQPage',
					'@id'        => get_permalink( self::FAQ_PAGE ) . '#faq',
					'inLanguage' => 'it-IT',
					'mainEntity' => $faq,
				);
			}
		}
		return $data;
	}

	/** Livraison et retours, tels qu'annoncés dans les pages « Politica di Spedizione » et « Politica di Rimborso e Reso ». */
	private function offer_policies( $data ) {
		$product = wc_get_product( get_queried_object_id() );
		if ( ! $product || $product->is_virtual() || $product->is_downloadable() ) {
			return $data;
		}
		$days  = function ( $min, $max ) {
			return array(
				'@type'    => 'QuantitativeValue',
				'minValue' => $min,
				'maxValue' => $max,
				'unitCode' => 'DAY',
			);
		};
		$extra = array(
			'shippingDetails' => array(
				'@type'               => 'OfferShippingDetails',
				'shippingRate'        => array(
					'@type'    => 'MonetaryAmount',
					'value'    => 0,
					'currency' => get_woocommerce_currency(),
				),
				'shippingDestination' => array(
					'@type'          => 'DefinedRegion',
					'addressCountry' => 'IT',
				),
				'deliveryTime'        => array(
					'@type'        => 'ShippingDeliveryTime',
					'handlingTime' => $days( 1, 2 ),
					'transitTime'  => $days( 6, 8 ),
				),
			),
		);
		// La politique de retour exclut les articles en promotion.
		if ( ! $product->is_on_sale() ) {
			$extra['hasMerchantReturnPolicy'] = array(
				'@type'                => 'MerchantReturnPolicy',
				'applicableCountry'    => 'IT',
				'returnPolicyCategory' => 'https://schema.org/MerchantReturnFiniteReturnWindow',
				'merchantReturnDays'   => 30,
				'returnMethod'         => 'https://schema.org/ReturnByMail',
				'merchantReturnLink'   => get_permalink( self::RETURN_PAGE ),
			);
		}
		foreach ( $data as $key => $node ) {
			if ( is_array( $node ) && isset( $node['@type'], $node['offers']['@type'] ) && 'Product' === $node['@type'] ) {
				$data[ $key ]['offers'] += $extra;
			}
		}
		return $data;
	}

	private function faq_entities( $page_id ) {
		$elements = json_decode( (string) get_post_meta( $page_id, '_elementor_data', true ), true );
		$out      = array();
		$walk     = function ( $nodes ) use ( &$walk, &$out ) {
			foreach ( (array) $nodes as $node ) {
				if ( 'accordion' === ( $node['widgetType'] ?? '' ) ) {
					foreach ( (array) ( $node['settings']['tabs'] ?? array() ) as $tab ) {
						$q = trim( wp_strip_all_tags( $tab['tab_title'] ?? '' ) );
						$a = str_replace( '<', ' <', do_shortcode( $tab['tab_content'] ?? '' ) );
						$a = trim( preg_replace( '/\s+/u', ' ', html_entity_decode( wp_strip_all_tags( $a ), ENT_QUOTES, 'UTF-8' ) ) );
						if ( $q && $a ) {
							$out[] = array(
								'@type'          => 'Question',
								'name'           => $q,
								'acceptedAnswer' => array(
									'@type' => 'Answer',
									'text'  => $a,
								),
							);
						}
					}
				}
				if ( ! empty( $node['elements'] ) ) {
					$walk( $node['elements'] );
				}
			}
		};
		$walk( $elements );
		return $out;
	}

	/* ---------- Liens internes ---------- */

	private function tokens( $title ) {
		$title = strtolower( remove_accents( html_entity_decode( $title, ENT_QUOTES, 'UTF-8' ) ) );
		preg_match_all( '/[a-z]{3,}/', $title, $m );
		$words = array_diff( $m[0], explode( ' ', self::STOP ) );
		// Singulier et pluriel réunis : borsa / borse, manico / manici.
		return array_values(
			array_unique(
				array_map(
					function ( $w ) {
						return preg_replace( '/h?[aeiou]$/', '', $w );
					},
					$words
				)
			)
		);
	}

	/** @return array<int,array{0:string,1:string[]}> */
	private function index() {
		$index = get_transient( self::INDEX_KEY );
		if ( ! is_array( $index ) ) {
			$index = array();
			$posts = get_posts(
				array(
					'post_type'              => 'post',
					'post_status'            => 'publish',
					'numberposts'            => -1,
					'orderby'                => 'ID',
					'order'                  => 'ASC',
					'update_post_meta_cache' => false,
					'update_post_term_cache' => false,
				)
			);
			foreach ( $posts as $p ) {
				$index[ $p->ID ] = array( $p->post_title, $this->tokens( $p->post_title ) );
			}
			set_transient( self::INDEX_KEY, $index, DAY_IN_SECONDS );
		}
		return $index;
	}

	/** Articles les plus proches ; un mot rare compte plus qu'un mot courant. */
	private function closest( $tokens, $limit, $exclude = 0 ) {
		$index = $this->index();
		$freq  = array_count_values( array_merge( array(), ...array_values( array_column( $index, 1 ) ) ) );
		$score = array();
		foreach ( $index as $id => $row ) {
			if ( $id === $exclude ) {
				continue;
			}
			$s = 0;
			foreach ( array_intersect( $tokens, $row[1] ) as $w ) {
				$s += log( ( count( $index ) + 1 ) / $freq[ $w ] );
			}
			if ( $s > 0 ) {
				$score[ $id ] = $s / sqrt( count( $row[1] ) + 1 );
			}
		}
		arsort( $score );
		return array_slice( array_keys( $score ), 0, $limit );
	}

	private function links( $ids ) {
		$index = $this->index();
		$html  = '';
		foreach ( $ids as $id ) {
			$html .= '<li><a href="' . esc_url( get_permalink( $id ) ) . '">' . esc_html( html_entity_decode( $index[ $id ][0], ENT_QUOTES, 'UTF-8' ) ) . '</a></li>';
		}
		return '<ul>' . $html . '</ul>';
	}

	public function post_content( $content ) {
		if ( ! is_singular( 'post' ) || ! in_the_loop() || ! is_main_query() ) {
			return $content;
		}

		// Certaines vidéos sont insérées deux fois de suite.
		$clean   = preg_replace( '~(<iframe\b[^>]*></iframe>)(?:\s|<p>|</p>|<br\s*/?>)*\1~i', '$1', $content );
		$content = null === $clean ? $content : $clean;

		$id  = get_the_ID();
		$ids = $this->closest( $this->tokens( get_the_title() ), 4, $id );

		// Un lien « en chaîne » garantit que chaque article en reçoit au moins un.
		$all  = array_keys( $this->index() );
		$pos  = array_search( $id, $all, true );
		$next = false === $pos ? 0 : $all[ ( $pos + 1 ) % count( $all ) ];
		if ( $next && $next !== $id && ! in_array( $next, $ids, true ) ) {
			$ids[] = $next;
		}
		if ( ! $ids ) {
			return $content;
		}

		$html = '<section class="tu-links"><h2>Altri tutorial che potrebbero piacerti</h2>' . $this->links( $ids );
		$term = $this->collection_for( get_the_title() );
		if ( $term ) {
			$html .= '<p>Preferisci una borsa già pronta? Scopri la collezione <a href="' . esc_url( get_term_link( $term ) ) . '">' . esc_html( $term->name ) . '</a>.</p>';
		}
		return $content . $html . '</section>';
	}

	private function collection_for( $title ) {
		if ( ! preg_match( '/bors|pochette|clutch|zain|sacca/i', $title ) ) {
			return null;
		}
		foreach ( self::COLLECTIONS as $pattern => $slug ) {
			if ( preg_match( '/' . $pattern . '/i', $title ) ) {
				$term = get_term_by( 'slug', $slug, 'product_cat' );
				return $term ? $term : null;
			}
		}
		return null;
	}

	/** Sous la liste de produits d'une catégorie : les tutoriels sur le même thème. */
	public function category_guides() {
		if ( ! is_product_category() || is_paged() ) {
			return;
		}
		$ids = $this->closest( $this->tokens( single_term_title( '', false ) ), 4 );
		if ( $ids ) {
			echo '<section class="tu-links"><h2>Guide e tutorial</h2>' . $this->links( $ids ) . '</section>'; // phpcs:ignore WordPress.Security.EscapeOutput
		}
	}

	public function css() {
		if ( is_singular( 'post' ) || ( function_exists( 'is_product_category' ) && is_product_category() ) ) {
			echo "<style id=\"tu-seo\">.tu-links{clear:both;margin:2.5em 0 1.5em;padding:1.25em 1.5em;background:#f9f4ee;border-radius:8px}.tu-links h2{margin:0 0 .6em;font-size:1.25em}.tu-links ul{margin:0 0 0 1.2em}.tu-links li{margin:0 0 .5em}.tu-links p{margin:1em 0 0}.tu-links a{text-decoration:underline}</style>\n";
		}
	}
}

new TU_Seo();
