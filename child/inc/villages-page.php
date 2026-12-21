<?php
/**
 * Retirement Village Tracker: what a reader sees. See villages.php.
 *
 * @package senior-lifestyle-business
 */

defined( 'ABSPATH' ) || exit;

/* ---------- Who is building most ---------- */

/**
 * The operators with the most schemes in the tracker, one bar each. Names and
 * counts only: this is the free summary, so nothing in it opens the list.
 */
function senior_villages_chart( $issue, $top = 6 ) {
	$leaders = array_slice( senior_villages_leaders( $issue ), 0, $top );
	if ( ! $leaders ) {
		return '';
	}

	$most = max( wp_list_pluck( $leaders, 'schemes' ) );
	$bars = '';
	foreach ( $leaders as $one ) {
		$bars .= sprintf(
			'<li><span class="vt-bar__name">%1$s</span><span class="vt-bar__track"><span class="vt-bar__fill" style="width:%2$.1f%%"></span></span><span class="vt-bar__n"><b>%3$d</b> %4$s%5$s</span></li>',
			esc_html( $one['operator'] ),
			max( 6, 100 * $one['schemes'] / $most ),
			$one['schemes'],
			1 === $one['schemes'] ? 'scheme' : 'schemes',
			$one['homes'] ? esc_html( ' · ' . number_format( $one['homes'] ) . ' homes' ) : ''
		);
	}

	$stages = '';
	foreach ( SENIOR_VILLAGES_STAGE_SHORT as $stage => $name ) {
		$stages .= '<li><b>' . senior_villages_count( $issue, $stage ) . '</b>' . esc_html( $name ) . '</li>';
	}

	return '<figure class="vt-chart"><figcaption class="vt-chart__title">Who is building most</figcaption><ol class="vt-bars">' . $bars . '</ol>'
		. '<ul class="vt-stages" aria-label="Schemes by stage">' . $stages . '</ul>'
		. '<p class="vt-chart__note">Schemes in the tracker. Homes count only schemes whose size we could confirm. Some large operators are not yet included: see the notes.</p></figure>';
}

/* ---------- The parts of the page ---------- */

function senior_villages_pick( $row, $locked = false ) {
	$show  = function ( $text ) use ( $locked ) {
		return esc_html( $locked ? cogent_leads_scramble( $text ) : $text );
	};
	$name  = $show( $row['name'] ) . '<span>' . $show( senior_villages_place( $row ) ) . '</span>';
	$about = $row['why'] ? $row['why'] : $row['type'];
	$when  = $row['opening'] ? '<span>' . ( 'opened' === $row['stage'] ? 'Opened ' : 'Opening ' ) . '<b>' . $show( $row['opening'] ) . '</b></span>' : '';

	return '<article class="leads-pick vt-pick"><p class="leads-pick__value">' . ( $row['homes'] ? $show( number_format( $row['homes'] ) ) . '<small>homes</small>' : '<small>Size not listed</small>' ) . '</p><div><h3>'
		. ( $locked ? '<span>' . $name . '</span>' : '<a href="' . esc_url( $row['url'] ) . '" target="_blank" rel="noopener">' . $name . '</a>' )
		. '</h3><p><b>' . $show( $row['operator'] ) . '</b>' . ( $about ? '. ' . $show( $about ) : '' ) . '</p></div>'
		. '<p class="leads-pick__by"><span class="vt-stage is-' . esc_attr( $row['stage'] ) . '">' . esc_html( SENIOR_VILLAGES_STAGE_SHORT[ $row['stage'] ] ) . '</span>' . $when . '</p></article>';
}

/** The other pages a row's figures came from. */
function senior_villages_more( $row ) {
	$links = array();
	foreach ( $row['more'] ?? array() as $i => $url ) {
		$links[] = '<a href="' . esc_url( $url ) . '" target="_blank" rel="noopener">source ' . ( $i + 2 ) . '</a>';
	}

	return $links ? '<span class="leads-none">Also ' . implode( ', ', $links ) . '</span>' : '';
}

/** Everything the gate protects. Only ever called with a valid pass. */
function senior_villages_full( $issue ) {
	$none = '<span class="leads-none">Not listed</span>';

	$html = '<section class="leads-part"><h2>Who is building most</h2><p class="leads-lead">Every operator in the tracker, by schemes and then homes.</p>'
		. cogent_leads_table(
			'Operators',
			senior_villages_leaders( $issue ),
			array(
				'Operator'      => function ( $one ) {
					return '<b>' . esc_html( $one['operator'] ) . '</b>';
				},
				'Schemes'       => function ( $one ) {
					return (string) $one['schemes'];
				},
				'Homes'         => function ( $one ) {
					return $one['homes'] ? number_format( $one['homes'] ) : '';
				},
				'Being built'   => function ( $one ) {
					return $one['stages']['building'] ? (string) $one['stages']['building'] : '';
				},
				'Approved'      => function ( $one ) {
					return $one['stages']['approved'] ? (string) $one['stages']['approved'] : '';
				},
				'Planned'   => function ( $one ) {
					return $one['stages']['planning'] ? (string) $one['stages']['planning'] : '';
				},
				'Opened'        => function ( $one ) {
					return $one['stages']['opened'] ? (string) $one['stages']['opened'] : '';
				},
			),
			array( 'Schemes', 'Homes', 'Being built', 'Approved', 'Planned', 'Opened' )
		)
		. '<p class="vt-small">Homes count only the schemes whose size we could confirm.</p></section>';

	$html .= '<section class="leads-part"><h2>Every scheme</h2><p class="leads-lead">By stage, largest first. Each name links to the page we read it on, with any second source under it.</p>';

	foreach ( SENIOR_VILLAGES_STAGES as $stage => $caption ) {
		$rows = array_values( wp_list_filter( $issue['rows'], array( 'stage' => $stage ) ) );
		if ( ! $rows ) {
			continue;
		}
		usort(
			$rows,
			function ( $a, $b ) {
				return array( $b['homes'], $a['name'] ) <=> array( $a['homes'], $b['name'] );
			}
		);

		$html .= cogent_leads_table(
			$caption . ' (' . count( $rows ) . ')',
			$rows,
			array(
				'Scheme'         => function ( $row ) {
					return '<a href="' . esc_url( $row['url'] ) . '" target="_blank" rel="noopener">' . esc_html( $row['name'] ) . '</a>'
						. ( $row['type'] ? '<span class="leads-none">' . esc_html( ucfirst( $row['type'] ) ) . '</span>' : '' )
						. senior_villages_more( $row );
				},
				'Operator'       => function ( $row ) {
					return esc_html( $row['operator'] );
				},
				'Where'          => function ( $row ) {
					return esc_html( senior_villages_place( $row ) );
				},
				'Homes'          => function ( $row ) use ( $none ) {
					return $row['homes'] ? number_format( $row['homes'] ) : $none;
				},
				'Opening'        => function ( $row ) use ( $none ) {
					return $row['opening'] ? esc_html( $row['opening'] ) : $none;
				},
				'From'           => function ( $row ) use ( $none ) {
					return $row['price']
						? '<b>' . esc_html( senior_villages_price( $row ) ) . '</b>' . ( $row['price_for'] ? '<span class="leads-none">' . esc_html( $row['price_for'] ) . '</span>' : '' )
						: $none;
				},
				'Service charge' => function ( $row ) use ( $none ) {
					return $row['charge'] ? esc_html( $row['charge'] ) : $none;
				},
				'Model'          => function ( $row ) use ( $none ) {
					return $row['model'] ? esc_html( $row['model'] ) : $none;
				},
			),
			array( 'Homes', 'From' )
		);
	}

	return $html . '</section>';
}

/** The next schemes, scrambled and blurred, with the form over the top. */
function senior_villages_gate( $issue ) {
	$privacy = get_page_by_path( 'privacy-policy' );
	$privacy = ( $privacy && 'publish' === $privacy->post_status ) ? get_permalink( $privacy ) : '';
	$behind  = array_slice( array_values( wp_list_filter( $issue['rows'], array( 'free' => false ) ) ), 0, 7 );

	ob_start();
	?>
	<section class="leads-lock" id="get-the-list" aria-labelledby="leads-lock-title">
		<div class="leads-lock__behind" aria-hidden="true">
			<?php
			foreach ( $behind as $row ) {
				echo senior_villages_pick( $row, true ); // phpcs:ignore WordPress.Security.EscapeOutput
			}
			?>
		</div>
		<div class="leads-lock__card">
			<svg class="leads-lock__icon" viewBox="0 0 48 48" width="48" height="48" fill="none" aria-hidden="true">
				<path class="leads-lock__shackle" d="M15 22v-7a9 9 0 0 1 18 0v7" stroke="currentColor" stroke-width="4" stroke-linecap="round"/>
				<rect x="9" y="21" width="30" height="21" rx="5" fill="currentColor"/>
				<path class="leads-lock__hole" d="M24 29v5" stroke-width="4" stroke-linecap="round"/>
			</svg>
			<h2 id="leads-lock-title">See all <?php echo count( $issue['rows'] ); ?> schemes</h2>
			<p class="leads-lock__lead">Operator, place and stage for each, with homes, opening date, tenure and price where published. It is free.</p>
			<form class="leads-form" novalidate>
				<label class="screen-reader-text" for="leads-email">Your work email</label>
				<div class="leads-form__row">
					<input id="leads-email" type="email" name="email" placeholder="Your work email" required autocomplete="email" spellcheck="false" aria-describedby="leads-msg leads-how leads-note">
					<button type="submit">Unlock the tracker</button>
				</div>
				<div class="nl-form__hp" aria-hidden="true"><label>Website<input type="text" name="website" tabindex="-1" autocomplete="off"></label></div>
				<p class="leads-form__msg" id="leads-msg" role="status" aria-live="polite"></p>
				<p class="leads-form__how" id="leads-how">We will email you a link. You only need to do this once in this browser.</p>
				<p class="leads-form__note" id="leads-note">Opening the tracker also signs you up to the free weekly email from <?php echo esc_html( cogent_brand( 'name' ) ); ?>. Unsubscribe in one click.<?php if ( $privacy ) : ?> <a href="<?php echo esc_url( $privacy ); ?>">Privacy policy</a><?php endif; ?></p>
			</form>
		</div>
	</section>
	<?php
	return trim( ob_get_clean() );
}

function senior_villages_lead( $issue ) {
	return sprintf(
		'%d retirement villages, retirement communities and later-living schemes being planned, approved, built or just opened across the UK. Who is building them, where, and how far along they are, with homes, opening dates and prices where published.',
		count( $issue['rows'] )
	);
}

/** The page. $open is true for a remembered browser, which has no link. */
function senior_villages_page( $open = false ) {
	$issue = senior_villages_issue();
	if ( ! $issue ) {
		return '<main id="wp--skip-link--target" class="leads"><div class="leads-hero"><div class="leads-in"><h1>Retirement Village <b>Tracker</b></h1><p>The next tracker is being put together.</p></div></div></main>';
	}

	$pass    = $open || senior_villages_pass( $issue );
	$checked = wp_date( 'j F Y', strtotime( $issue['issue'] . ' 12:00 UTC' ) );

	// A remembered browser never sees the lock flash up first.
	$html = $pass ? '' : '<script>try{if(localStorage.getItem("cogentLeads"))document.documentElement.classList.add("leads-returning")}catch(e){}</script>';

	$html .= '<main id="wp--skip-link--target" class="leads vt"><div class="leads-hero"><div class="leads-in leads-hero__in"><div class="leads-hero__copy">'
		. '<p class="leads-hero__date">' . esc_html( 'Updated ' . $checked ) . '</p>'
		. '<h1>Retirement Village <b>Tracker</b></h1><p>' . esc_html( senior_villages_lead( $issue ) ) . '</p>'
		. ( $pass ? '' : '<a class="leads-hero__go" href="#get-the-list">Unlock every scheme</a>' )
		. '</div>' . senior_villages_chart( $issue ) . '</div></div><div class="leads-in leads-body">';

	if ( ! $pass && isset( $_GET['pass'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
		$html .= '<p class="leads-old">That link has expired. Enter your email below and we will send you the latest tracker.</p>';
	}

	$html .= '<section class="leads-part leads-picks"><h2>Five to start with</h2>' . implode( '', array_map( 'senior_villages_pick', senior_villages_free( $issue ) ) ) . '</section>'
		. ( $pass ? senior_villages_full( $issue ) : senior_villages_gate( $issue ) );

	return $html . '<div class="leads-notes"><p>Each scheme is taken from the operator\'s own pages, council pages or published news, and every figure shown is on a page we link to in the full list. Where a page gives no clear figure, or two pages disagree, we say "Not listed" rather than guess. We list only homes with their own front door, sold or let on a lease, licence or tenancy. Care homes are not included. Planned means a site the developer has announced, whether or not planning permission has been applied for. Opened means the operator says it is open or residents have moved in. Some operators, among them McCarthy Stone, Inspired Villages and Birchgrove, do not publish their pipelines in a form we can check, so their new schemes are not yet in the tracker.</p>'
		. '<p>Prices are the lowest "from" price the operator published for that scheme when we read it, and change often, so check with the operator. Service charges are as published; event and deferred fees are not covered, so ask the operator.</p>'
		. '<p>' . esc_html( sprintf( 'Pages read and checked on or before %s. We update the tracker every month. Spotted a scheme we have missed, or one that has moved on? Write to %s.', $checked, cogent_brand( 'contact_email' ) ) ) . '</p></div></div></main>';
}

// Drawn at render time, as on Fleet's prices page.
add_filter( 'render_block_core/html', function ( $html ) {
	return false !== strpos( $html, 'senior-villages-landing' ) && is_page( SENIOR_VILLAGES_SLUG ) ? senior_villages_page() : $html;
} );

/** An opened list is never cached, indexed, or named to the sites it links to. */
add_action( 'template_redirect', function () {
	if ( ! is_page( SENIOR_VILLAGES_SLUG ) || ! isset( $_GET['pass'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
		return;
	}

	if ( ! defined( 'DONOTCACHEPAGE' ) ) {
		define( 'DONOTCACHEPAGE', true );
	}
	nocache_headers();
	header( 'Cache-Control: no-store, private', true );
	header( 'Referrer-Policy: no-referrer' );
	header( 'X-Robots-Tag: noindex, nofollow' );

	$pass = senior_villages_pass( senior_villages_issue() );
	if ( $pass ) {
		// After the page has gone out, so a slow Mailchimp never holds it up.
		add_action( 'shutdown', function () use ( $pass ) {
			if ( function_exists( 'fastcgi_finish_request' ) ) {
				fastcgi_finish_request();
			}
			senior_villages_join( $pass );
		} );
	}
} );

/** Somebody here for the tracker does not need a sign-up banner down each side. */
add_filter( 'cogent_takeover_should_render', function ( $show ) {
	return $show && ! is_page( SENIOR_VILLAGES_SLUG );
} );

/* ---------- The homepage ---------- */

/** A full-width band straight under the lead stories. The whole band is a link. */
function senior_villages_band() {
	$issue = senior_villages_issue();

	return $issue
		? '<div class="alignfull"><section class="leads-band vt-band" aria-labelledby="leads-band-title"><div class="leads-band__in"><div class="leads-band__copy">'
			. '<h2 id="leads-band-title">Retirement Village <b>Tracker</b></h2><p>' . esc_html( senior_villages_lead( $issue ) ) . '</p>'
			. '<a class="leads-hero__go" href="' . esc_url( senior_villages_url() ) . '">See the tracker</a></div>' . senior_villages_chart( $issue, 5 ) . '</div></section></div>'
		: '';
}

add_filter(
	'render_block_core/group',
	function ( $html, $block ) {
		$classes = explode( ' ', $block['attrs']['className'] ?? '' );

		return in_array( 'hero', $classes, true ) && is_front_page() ? $html . senior_villages_band() : $html;
	},
	10,
	2
);

add_action( 'wp_enqueue_scripts', function () {
	$page = is_page( SENIOR_VILLAGES_SLUG );

	if ( ! function_exists( 'cogent_leads_find' ) || ! ( $page || ( is_front_page() && senior_villages_issue() ) ) ) {
		return;
	}

	$parent = array( get_template_directory(), get_template_directory_uri() );
	$child  = array( get_stylesheet_directory(), get_stylesheet_directory_uri() );
	$ver    = function ( $theme, $file ) {
		return (string) filemtime( $theme[0] . $file );
	};

	wp_enqueue_style( 'cogent-leads', $parent[1] . '/assets/css/leads.css', array(), $ver( $parent, '/assets/css/leads.css' ) );
	wp_enqueue_style( 'senior-villages', $child[1] . '/assets/css/villages.css', array( 'cogent-leads' ), $ver( $child, '/assets/css/villages.css' ) );

	if ( $page ) {
		wp_enqueue_script( 'cogent-leads', $parent[1] . '/assets/js/leads.js', array(), $ver( $parent, '/assets/js/leads.js' ), true );
		// leads.js posts to whatever address it is given here.
		wp_localize_script(
			'cogent-leads',
			'cogentLeads',
			array(
				'url'   => rest_url( 'senior/v1/villages/' ),
				'email' => cogent_brand( 'contact_email' ),
			)
		);
	}
}, 21 );
