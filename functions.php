<?php
/** Asset loading and header/footer helpers for chesperry. */
defined( 'ABSPATH' ) || exit;

function chesperry_setup() {
	add_editor_style( 'assets/css/chesperry.css' );
	register_nav_menus(
		array(
			'chesperry-footer' => __( 'Footer pages', 'tbbt' ),
		)
	);
}
add_action( 'after_setup_theme', 'chesperry_setup' );

/** Load Adobe fonts in both the front end and block-editor content. */
function chesperry_fonts() {
	wp_enqueue_style( 'chesperry-adobe-fonts', 'https://use.typekit.net/pto1oll.css', array(), null );
}
add_action( 'enqueue_block_assets', 'chesperry_fonts' );

function chesperry_styles() {
	$file = 'assets/css/chesperry.css';
	wp_enqueue_style( 'chesperry', get_theme_file_uri( $file ), array(), (string) filemtime( get_theme_file_path( $file ) ) );
}
add_action( 'wp_enqueue_scripts', 'chesperry_styles' );

function chesperry_scripts() {
	$file = 'assets/js/chesperry.js';
	wp_enqueue_script(
		'chesperry',
		get_theme_file_uri( $file ),
		array(),
		(string) filemtime( get_theme_file_path( $file ) ),
		true
	);
}
add_action( 'wp_enqueue_scripts', 'chesperry_scripts' );

/** Resolve a published page by path slug. Returns $fallback when missing (default null). */
function chesperry_page_url( $slugs, $fallback = null ) {
	foreach ( (array) $slugs as $slug ) {
		$page = get_page_by_path( $slug );
		if ( $page instanceof WP_Post ) {
			return get_permalink( $page );
		}
	}

	return $fallback;
}

function chesperry_about_url() {
	return chesperry_page_url( array( 'about' ), home_url( '/about/' ) );
}

/** Distinct publish years for the archive timeline (skips broken 0000 dates). */
function chesperry_archive_years() {
	global $wpdb;

	$years = $wpdb->get_col(
		"SELECT DISTINCT YEAR(post_date)
		FROM {$wpdb->posts}
		WHERE post_type = 'post'
			AND post_status = 'publish'
			AND post_date >= '1970-01-01'
		ORDER BY YEAR(post_date) ASC"
	);

	return array_map( 'intval', array_filter( (array) $years ) );
}

function chesperry_timeline_markup() {
	// Newest → oldest (week/month first, then years descending).
	$years = array_reverse( chesperry_archive_years() );
	$items = array();

	$items[] = array(
		'label' => 'week',
		'url'   => home_url( '/?chesperry_span=week' ),
	);
	$items[] = array(
		'label' => 'month',
		'url'   => home_url( '/?chesperry_span=month' ),
	);

	foreach ( $years as $year ) {
		$items[] = array(
			'label' => (string) $year,
			'url'   => get_year_link( $year ),
		);
	}

	$total = count( $items );
	$html  = '<nav class="chesperry-timeline" data-chesperry-timeline aria-label="Archive timeline">';

	foreach ( $items as $index => $item ) {
		// Progressively smaller type from newest (top) toward oldest (bottom).
		$t        = $total > 1 ? $index / ( $total - 1 ) : 0;
		$size_rem = round( 1.15 - ( $t * 0.7 ), 3 );
		$html    .= sprintf(
			'<a class="chesperry-timeline__link" href="%1$s" style="font-size:%2$srem">%3$s</a>',
			esc_url( $item['url'] ),
			esc_attr( (string) $size_rem ),
			esc_html( $item['label'] )
		);
	}

	$html .= '</nav>';

	return $html;
}

/** Page links from Appearance → Menus (footer location), with sensible fallbacks. */
function chesperry_footer_pages_markup() {
	$menu_html = wp_nav_menu(
		array(
			'theme_location' => 'chesperry-footer',
			'container'      => false,
			'menu_class'     => 'chesperry-footer__links-list',
			'fallback_cb'    => false,
			'echo'           => false,
			'depth'          => 1,
			'items_wrap'     => '%3$s',
			'link_before'    => '',
			'link_after'     => '',
		)
	);

	if ( ! $menu_html ) {
		$menus = wp_get_nav_menus();
		foreach ( $menus as $menu ) {
			if ( 'Main Pages' === $menu->name || 'main-pages' === $menu->slug ) {
				$menu_html = wp_nav_menu(
					array(
						'menu'        => $menu->term_id,
						'container'   => false,
						'fallback_cb' => false,
						'echo'        => false,
						'depth'       => 1,
						'items_wrap'  => '%3$s',
					)
				);
				break;
			}
		}
	}

	$links = array();
	if ( $menu_html ) {
		if ( preg_match_all( '/<a\b[^>]*>.*?<\/a>/is', $menu_html, $matches ) ) {
			$links = $matches[0];
		}
	}

	if ( empty( $links ) ) {
		$pages = get_pages(
			array(
				'sort_column' => 'menu_order,post_title',
				'number'      => 12,
			)
		);
		foreach ( $pages as $page ) {
			$links[] = sprintf(
				'<a href="%1$s">%2$s</a>',
				esc_url( get_permalink( $page ) ),
				esc_html( strtolower( $page->post_title ) )
			);
		}
	}

	$html = '<nav class="chesperry-footer__links" aria-label="Footer pages">';
	foreach ( $links as $link ) {
		// Prefer lowercase labels to match the site’s informal footer voice.
		$html .= preg_replace_callback(
			'/>([^<]+)</',
			static function ( $m ) {
				return '>' . esc_html( strtolower( html_entity_decode( $m[1], ENT_QUOTES, 'UTF-8' ) ) ) . '<';
			},
			$link,
			1
		);
	}
	$html .= '</nav>';

	return $html;
}

/** Jetpack newsletter email signup when subscriptions are available. */
function chesperry_subscribe_markup() {
	$html = '<div class="chesperry-footer__subscribe" data-chesperry-subscribe>';

	$has_jetpack = class_exists( 'Jetpack' )
		&& method_exists( 'Jetpack', 'is_module_active' )
		&& Jetpack::is_module_active( 'subscriptions' );

	if ( $has_jetpack ) {
		// Prefer the Jetpack Subscriptions block (newsletter email signup).
		$registry = WP_Block_Type_Registry::get_instance();
		if ( $registry->is_registered( 'jetpack/subscriptions' ) ) {
			$block = do_blocks(
				'<!-- wp:jetpack/subscriptions {"showSubscribersTotal":false,"buttonOnNewLine":false,"submitButtonText":"Subscribe","placeholder":"Email address"} /-->'
			);
			$block = trim( (string) $block );
			if ( $block && ! str_contains( $block, 'jetpack-subscriptions-placeholder' ) ) {
				$html .= '<div class="chesperry-subscribe-widget">' . $block . '</div>';
				$html .= '</div>';
				return $html;
			}
		}

		$views = WP_PLUGIN_DIR . '/jetpack/modules/subscriptions/views.php';
		if ( ! class_exists( 'Jetpack_Subscriptions_Widget' ) && is_readable( $views ) ) {
			require_once $views;
		}

		if ( class_exists( 'Jetpack_Subscriptions_Widget' ) ) {
			$widget = new Jetpack_Subscriptions_Widget();
			ob_start();
			$widget->widget(
				array(
					'before_widget' => '<div class="chesperry-subscribe-widget">',
					'after_widget'  => '</div>',
					'before_title'  => '',
					'after_title'   => '',
				),
				array(
					'title'                      => '',
					'show_only_email_and_button' => true,
					'show_subscribers_total'     => false,
					'subscribe_text'             => '',
					'subscribe_button'           => __( 'Subscribe', 'tbbt' ),
					'subscribe_placeholder'      => __( 'Email address', 'tbbt' ),
				)
			);
			$form = trim( (string) ob_get_clean() );
			if ( $form ) {
				$html .= $form;
				$html .= '</div>';
				return $html;
			}
		}

		// Module on, but form markup unavailable (often needs a WordPress.com connection).
		$html .= '<p class="chesperry-footer__subscribe-note">' . esc_html__( 'Newsletter signup needs a connected Jetpack account.', 'tbbt' ) . '</p>';
		$html .= '</div>';
		return $html;
	}

	// Closest fallback when Jetpack subscriptions are off: RSS.
	$html .= sprintf(
		'<a class="chesperry-footer__subscribe-fallback" href="%1$s">%2$s</a>',
		esc_url( home_url( '/feed/' ) ),
		esc_html__( 'subscribe via rss', 'tbbt' )
	);
	$html .= '</div>';

	return $html;
}

/** Register week/month archive query var used by the timeline. */
function chesperry_query_vars( $vars ) {
	$vars[] = 'chesperry_span';
	return $vars;
}
add_filter( 'query_vars', 'chesperry_query_vars' );

function chesperry_span_query( $query ) {
	if ( is_admin() || ! $query->is_main_query() ) {
		return;
	}

	$span = get_query_var( 'chesperry_span' );
	if ( 'week' === $span ) {
		$query->set(
			'date_query',
			array(
				array(
					'after' => '1 week ago',
				),
			)
		);
	} elseif ( 'month' === $span ) {
		$query->set(
			'date_query',
			array(
				array(
					'after' => '1 month ago',
				),
			)
		);
	}
}
add_action( 'pre_get_posts', 'chesperry_span_query' );

/**
 * Header brand: sleepy-baby logo + WP blogname/blogdescription, both linking to About.
 */
function chesperry_header_logo( $block_content, $block ) {
	$class = $block['attrs']['className'] ?? '';
	if ( ! str_contains( $class, 'chesperry-logo' ) ) {
		return $block_content;
	}

	$home    = esc_url( home_url( '/' ) );
	$about   = esc_url( chesperry_about_url() );
	$src     = esc_url( get_theme_file_uri( 'assets/images/bruce-sleepy-baby-icon.svg' ) );
	$name    = get_bloginfo( 'name', 'display' );
	$tagline = get_bloginfo( 'description', 'display' );

	return sprintf(
		'<div class="wp-block-site-title chesperry-logo">
			<a class="chesperry-logo__mark" href="%1$s" rel="home">
				<img src="%2$s" alt="%3$s" width="72" height="72" decoding="async" />
			</a>
			<div class="chesperry-logo__text">
				<a class="chesperry-logo__name" href="%4$s">%3$s</a>
				<a class="chesperry-logo__tag" href="%4$s">%5$s</a>
			</div>
		</div>',
		$home,
		$src,
		esc_html( $name ),
		$about,
		esc_html( $tagline )
	);
}
add_filter( 'render_block_core/site-title', 'chesperry_header_logo', 10, 2 );

/** Point search form at home_url. */
function chesperry_header_html( $block_content, $block ) {
	if ( ( $block['blockName'] ?? '' ) !== 'core/html' ) {
		return $block_content;
	}

	if ( str_contains( $block_content, 'data-chesperry-search' ) ) {
		$action = esc_url( home_url( '/' ) );
		return preg_replace(
			'/action="[^"]*"/',
			'action="' . $action . '"',
			$block_content,
			1
		);
	}

	return $block_content;
}
add_filter( 'render_block_core/html', 'chesperry_header_html', 10, 2 );

/** Fill footer placeholders: years rail, menu pages, Jetpack subscribe. */
function chesperry_footer_html( $block_content, $block ) {
	if ( ( $block['blockName'] ?? '' ) !== 'core/html' || ! str_contains( $block_content, 'data-chesperry-footer-nav' ) ) {
		return $block_content;
	}

	$block_content = preg_replace(
		'/<nav class="chesperry-timeline"[^>]*>.*?<\/nav>/s',
		chesperry_timeline_markup(),
		$block_content,
		1
	);

	$block_content = preg_replace(
		'/<nav class="chesperry-footer__links"[^>]*>.*?<\/nav>/s',
		chesperry_footer_pages_markup(),
		$block_content,
		1
	);

	$block_content = preg_replace(
		'/<div class="chesperry-footer__subscribe"[^>]*>.*?<\/div>/s',
		chesperry_subscribe_markup(),
		$block_content,
		1
	);

	return $block_content;
}
add_filter( 'render_block_core/html', 'chesperry_footer_html', 10, 2 );

/** Theme favicon from sleepy-baby assets; skips if a Site Icon is set in WP. */
function chesperry_favicon() {
	if ( has_site_icon() ) {
		return;
	}

	$svg   = esc_url( get_theme_file_uri( 'assets/images/bruce-sleepy-baby-icon.svg' ) );
	$png   = esc_url( get_theme_file_uri( 'assets/images/bruce-sleepy-baby-icon-32.png' ) );
	$touch = esc_url( get_theme_file_uri( 'assets/images/bruce-sleepy-baby-icon-64.png' ) );

	printf( '<link rel="icon" href="%s" sizes="32x32" />' . "\n", $png );
	printf( '<link rel="icon" href="%s" type="image/svg+xml" />' . "\n", $svg );
	printf( '<link rel="apple-touch-icon" href="%s" />' . "\n", $touch );
}
add_action( 'wp_head', 'chesperry_favicon', 2 );
