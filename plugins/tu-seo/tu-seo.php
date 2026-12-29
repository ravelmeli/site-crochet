<?php
/**
 * Plugin Name: Tutorial Uncinetto – SEO Italia
 * Description: Complète Rank Math : données structurées pour l'Italie, livraison et retours, FAQ, liens internes entre articles, catégories et guides, page auteur, crédits des vidéos, date de mise à jour, taille des titres, article suivant et question aux lectrices. Désactiver l'extension retire tout.
 * Version:     1.7.1
 * License:     GPL-2.0-or-later
 */

defined( 'ABSPATH' ) || exit;

final class TU_Seo {

	const FAQ_PAGE    = 1002;
	const RETURN_PAGE = 13;
	const INDEX_KEY   = 'tu_seo_index';
	/** Option : identifiant de vidéo YouTube => [ nom de la chaîne, adresse ]. */
	const CREDITS     = 'tu_seo_video_credits';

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

	/** Guides mis en avant sur la page auteur : thème => article => libellé. */
	const AUTHOR_GUIDES = array(
		'Per iniziare'           => array(
			12634 => 'Imparare da zero',
			12413 => 'Lavorare il punto basso',
			12755 => 'Fare il cerchio magico',
			13089 => 'Creare la prima borsa',
		),
		'Modelli di borse'       => array(
			13539 => 'Borsa a secchiello',
			12661 => 'Borsa a tracolla',
			12691 => 'Borsa in rafia',
			12863 => 'Borsa granny',
		),
		'Rifiniture e assemblaggio' => array(
			12392 => 'Cucire la fodera',
			12425 => 'Chiudere il lavoro',
			12431 => 'Attaccare i manici',
			12537 => 'Irrigidire la borsa',
		),
	);

	/** Mots trop fréquents pour rapprocher deux articles. */
	const STOP = 'come fare una uno del della delle degli dei con per all alla alle allo dal dalla che non nel nella tuo tua tuoi tue piu passo dopo uncinetto tutorial guida segreto trucco metodo perfetto perfetta perfetti facile facili risultato creare crea realizzare subito ora lavoro lavori minuti principianti ecco segui trend nuovo nuova anno questo questa questi veloce originale super completo completa semplice schema schemi misura misure gratis';

	/** Date (AAAA-MM-JJ) de la dernière vraie réécriture, saisie à la main : une retouche mineure ne compte pas. */
	const UPDATED = 'tu_seo_updated';

	/** Article conseillé à la fin : [ 'id' => article, 'text' => phrase d'accroche ]. */
	const NEXT = 'tu_seo_next';

	/** Question posée au-dessus du formulaire de commentaire. */
	const QUESTION = 'tu_seo_question';

	public function __construct() {
		add_filter( 'rank_math/json_ld', array( $this, 'json_ld' ), 99 );
		add_filter( 'the_content', array( $this, 'post_content' ), 100000 );
		add_action( 'woocommerce_after_shop_loop', array( $this, 'category_guides' ), 50 );
		add_filter( 'get_the_archive_description', array( $this, 'author_profile' ), 100 );
		add_filter( 'the_content', array( $this, 'video_credits' ), 100001 );
		add_action( 'wp_head', array( $this, 'css' ), 101 );
		add_action( 'save_post_post', array( $this, 'flush' ) );
		add_filter( 'shoptimizer_single_post_posted_on_html', array( $this, 'updated_date' ) );
		add_filter( 'comment_form_defaults', array( $this, 'comment_question' ), 20 );
		add_action( 'pre_ping', array( $this, 'no_self_ping' ) );
	}

	/** Remplace « Lascia un commento » par une question liée à l'article. */
	public function comment_question( $defaults ) {
		$question = is_singular( 'post' ) ? get_post_meta( get_the_ID(), self::QUESTION, true ) : '';
		if ( $question ) {
			$defaults['title_reply'] = esc_html( $question );
		}
		return $defaults;
	}

	/** Un lien vers un autre article du site ne doit pas y créer un faux commentaire. */
	public function no_self_ping( &$links ) {
		foreach ( $links as $key => $link ) {
			if ( 0 === strpos( $link, home_url( '/' ) ) ) {
				unset( $links[ $key ] );
			}
		}
	}

	/** Grand lien avec image vers l'étape suivante. */
	private function next_card( $next ) {
		return '<a class="tu-next" href="' . esc_url( get_permalink( $next['id'] ) ) . '">' . get_the_post_thumbnail( $next['id'], 'medium_large', array( 'alt' => '', 'loading' => 'lazy' ) )
			. '<span><small>' . esc_html( $next['text'] ) . '</small><strong>' . esc_html( html_entity_decode( get_the_title( $next['id'] ), ENT_QUOTES, 'UTF-8' ) ) . ' →</strong></span></a>';
	}

	/** Ajoute « Aggiornato il … » aux seuls articles réellement réécrits. */
	public function updated_date( $html ) {
		$time = strtotime( (string) get_post_meta( get_the_ID(), self::UPDATED, true ) );
		if ( ! $time || ! is_singular( 'post' ) ) {
			return $html;
		}
		return $html . '<span class="tu-updated">Aggiornato il ' . esc_html( date_i18n( get_option( 'date_format' ), $time ) ) . '</span>';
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
		if ( is_author() ) {
			$data = $this->author_schema( $data );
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

	/** Relie la page de profil à la personne et indique les sujets de ses articles. */
	private function author_schema( $data ) {
		$person = null;
		foreach ( $data as $key => $node ) {
			if ( is_array( $node ) && 'Person' === ( $node['@type'] ?? '' ) && isset( $node['@id'] ) ) {
				$person                    = $node['@id'];
				$data[ $key ]['jobTitle']   = 'Autrice dei tutorial';
				$data[ $key ]['knowsAbout'] = array( 'Uncinetto', 'Borse all\'uncinetto', 'Punti base dell\'uncinetto', 'Filati e rafia' );
			}
		}
		foreach ( $data as $key => $node ) {
			if ( $person && is_array( $node ) && 'ProfilePage' === ( $node['@type'] ?? '' ) ) {
				$data[ $key ]['mainEntity'] = array( '@id' => $person );
			}
		}
		return $data;
	}

	/** Sous chaque vidéo YouTube : le nom de la créatrice et un lien vers sa chaîne. */
	public function video_credits( $content ) {
		if ( ! is_singular( 'post' ) || ! in_the_loop() || ! is_main_query() ) {
			return $content;
		}
		$credits = get_option( self::CREDITS, array() );
		$credit  = function ( $id ) use ( $credits ) {
			return empty( $credits[ $id ][1] ) ? '' : 'Video di <a href="' . esc_url( $credits[ $id ][1] ) . '" target="_blank" rel="noopener">' . esc_html( $credits[ $id ][0] ) . '</a>';
		};
		$out     = preg_replace_callback(
			'~<iframe\b[^>]*youtube(?:-nocookie)?\.com/embed/([\w-]{11})[^>]*>\s*</iframe>(?:\s*</div>\s*</figure>)?~i',
			function ( $m ) use ( $credit ) {
				$c = $credit( $m[1] );
				return $m[0] . ( $c ? '<span class="tu-credit">' . $c . '</span>' : '' );
			},
			$content
		);
		$out     = null === $out ? $content : $out;
		$links   = preg_replace_callback(
			'~<a href="https://www\.youtube\.com/watch\?v=([\w-]{11})"[^>]*>Guarda il video tutorial su YouTube</a>~',
			function ( $m ) use ( $credit ) {
				$c = $credit( $m[1] );
				return $m[0] . ( $c ? '<span class="tu-credit">' . $c . '</span>' : '' );
			},
			$out
		);
		return null === $links ? $out : $links;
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
		$card = get_post_meta( $id, self::NEXT, true );
		$card = is_array( $card ) && 'publish' === get_post_status( $card['id'] ?? 0 ) ? $card : null;
		if ( $card ) {
			$ids = array_values( array_diff( $ids, array( (int) $card['id'] ) ) );
		}
		if ( ! $ids ) {
			return $content . ( $card ? $this->next_card( $card ) : '' );
		}

		// Un seul encadré dans le texte, vers l'article le plus proche ; la liste de fin garde les autres.
		if ( count( $ids ) > 2 ) {
			$parts = preg_split( '~(?=<h2\b)~i', $content );
			if ( count( $parts ) >= 5 ) {
				$near = array_shift( $ids );
				array_splice( $parts, (int) ceil( count( $parts ) / 2 ), 0, '<p class="tu-near">Leggi anche: <a href="' . esc_url( get_permalink( $near ) ) . '">' . esc_html( get_the_title( $near ) ) . '</a></p>' );
				$content = implode( '', $parts );
			}
		}

		$html = ( $card ? $this->next_card( $card ) : '' ) . '<section class="tu-links"><h2>Altri tutorial che potrebbero piacerti</h2>' . $this->links( $ids );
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

	/** Page auteur : photo, présentation, guides par thème et contact. */
	public function author_profile( $description ) {
		if ( ! is_author() || is_paged() || ! is_main_query() ) {
			return $description;
		}
		$user  = get_queried_object();
		$count = (int) count_user_posts( $user->ID, 'post', true );
		$html  = '<div class="tu-author"><div class="tu-author-top">' . get_avatar( $user->ID, 192, '', $user->display_name );
		$html .= '<div><p class="tu-author-role">Autrice dei tutorial di ' . esc_html( get_bloginfo( 'name' ) ) . '</p>';
		$html .= '<p class="tu-author-count">' . esc_html( number_format_i18n( $count ) ) . ' guide pubblicate</p></div></div>';
		$html .= wpautop( wp_kses_post( $user->description ) ) . $this->author_works( $user ) . '<div class="tu-author-guides">';
		foreach ( self::AUTHOR_GUIDES as $theme => $guides ) {
			$items = '';
			foreach ( $guides as $id => $label ) {
				if ( 'publish' === get_post_status( $id ) ) {
					$items .= '<li><a href="' . esc_url( get_permalink( $id ) ) . '">' . esc_html( $label ) . '</a></li>';
				}
			}
			if ( $items ) {
				$html .= '<div><h2>' . esc_html( $theme ) . '</h2><ul>' . $items . '</ul></div>';
			}
		}
		$html .= '</div><p>Hai una domanda su un tutorial? <a href="' . esc_url( home_url( '/contattaci/' ) ) . '">Scrivici</a> oppure scopri <a href="' . esc_url( home_url( '/chi-siamo/' ) ) . '">chi siamo</a>.</p>';
		return $html . '<h2 class="tu-author-last">Gli ultimi tutorial</h2></div>';
	}

	/** Photos des créations : identifiants de médias dans la méta utilisateur « tu_author_works ». */
	private function author_works( $user ) {
		$html = '';
		foreach ( (array) get_user_meta( $user->ID, 'tu_author_works', true ) as $id ) {
			$img = $id ? wp_get_attachment_image( (int) $id, 'full', false, array( 'sizes' => '(max-width: 600px) 45vw, 320px' ) ) : '';
			if ( $img ) {
				$html .= '<figure>' . $img . '<figcaption>' . esc_html( wp_get_attachment_caption( (int) $id ) ) . '</figcaption></figure>';
			}
		}
		return $html ? '<h2 class="tu-author-last">Alcune creazioni di ' . esc_html( $user->first_name ? $user->first_name : $user->display_name ) . '</h2><div class="tu-author-works">' . $html . '</div>' : '';
	}

	public function css() {
		if ( is_author() ) {
			echo "<style id=\"tu-seo-author\">.tu-author-top{display:flex;align-items:center;gap:1.1em;margin:.6em 0 1.2em}.tu-author .tu-author-top img{width:96px;max-width:none;height:96px;object-fit:cover;border-radius:50%;flex:none}.tu-author p{margin:0 0 1em}.tu-author .tu-author-role{margin:0;font-weight:600;color:#111}.tu-author .tu-author-count{margin:.2em 0 0}.tu-author-works{display:grid;grid-template-columns:repeat(2,minmax(0,320px));gap:1em}.tu-author-works figure{margin:0}.tu-author-works img{display:block;width:100%;height:auto;aspect-ratio:1;object-fit:cover;border-radius:8px}.tu-author-works figcaption{margin-top:.5em;font-size:.9em}.tu-author-guides{display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:1.2em;margin:1.5em 0;padding:1.25em 1.5em;background:#f9f4ee;border-radius:8px}.tu-author-guides h2{margin:0 0 .5em;font-size:1.1em}.tu-author-guides ul{margin:0 0 0 1.2em}.tu-author-guides li{margin:0 0 .4em}.tu-author a{text-decoration:underline}.tu-author .tu-author-last{margin:1.5em 0 .5em;font-size:1.5em}</style>\n";
		}
		if ( is_singular( 'post' ) ) {
			echo "<style id=\"tu-seo-credit\">.tu-credit{display:block;margin:.4em 0 1.2em;font-size:.9em}.tu-credit a,.tu-near a{text-decoration:underline}.tu-updated{display:block;font-size:13px;color:#6b5a47}.tu-near{margin:1.5em 0;padding:.8em 1.1em;background:#f9f4ee;border-left:4px solid #7a4b1e}"
				. '.single-post .entry-content h2{font-size:clamp(1.5rem,1.4rem + .4vw,1.75rem);line-height:1.25}.single-post .entry-content h3{font-size:clamp(1.1875rem,1.14rem + .2vw,1.3125rem);line-height:1.35}.single-post .entry-content h4{font-size:1.0625rem;line-height:1.4}.single-post .entry-content .tu-links h2{font-size:1.25rem}.single-post .entry-content :is(h2,h3)[id]{scroll-margin-top:90px}'
				. '.single-post .entry-content table{border-collapse:collapse}.single-post .entry-content :is(th,td){padding:.55em .7em .55em 0;border-bottom:1px solid #e3d5c2;vertical-align:top}.tu-brief{margin:1.2em 0 1.5em;padding:1.1em 1.25em;background:#f9f4ee;border-radius:8px}.tu-brief ul{margin:0 0 0 1.2em}.tu-brief li{margin:0 0 .35em}.tu-brief .tu-brief-t{margin:0 0 .5em;font-size:1.15em;font-weight:600;color:#111}.tu-jump{display:flex;flex-wrap:wrap;gap:8px;margin:1em 0 0}.tu-jump a{display:inline-flex;align-items:center;min-height:44px;padding:0 14px;background:#fff;border:1px solid #7a4b1e;border-radius:22px;color:#7a4b1e;font-weight:600;font-size:.95em;text-decoration:none}.tu-jump a:hover,.tu-jump a:focus-visible{background:#7a4b1e;color:#fff}'
				. '.tu-next{display:block;clear:both;margin:2em 0 0;border:1px solid #e3d5c2;border-radius:8px;overflow:hidden;background:#fff}.tu-next img{display:block;width:100%;height:auto;margin:0;border-radius:0}.tu-next span{display:block;padding:1em 1.25em 1.1em}.tu-next small{display:block;font-size:.95em;color:#6b5a47}.tu-next strong{display:block;margin-top:.2em;font-size:1.2em;line-height:1.35;color:#7a4b1e;text-decoration:underline}@media(min-width:600px){.tu-next{display:flex;align-items:center}.tu-next img{width:44%;flex:none}}'
				. "</style>\n";
		}
		if ( is_singular( 'post' ) || ( function_exists( 'is_product_category' ) && is_product_category() ) ) {
			echo "<style id=\"tu-seo\">.tu-links{clear:both;margin:2.5em 0 1.5em;padding:1.25em 1.5em;background:#f9f4ee;border-radius:8px}.tu-links h2{margin:0 0 .6em;font-size:1.25em}.tu-links ul{margin:0 0 0 1.2em}.tu-links li{margin:0 0 .5em}.tu-links p{margin:1em 0 0}.tu-links a{text-decoration:underline}</style>\n";
		}
	}
}

new TU_Seo();
