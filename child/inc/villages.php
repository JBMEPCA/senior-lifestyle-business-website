<?php
/**
 * Retirement Village Tracker: the list, its email lock and its emails.
 *
 * Every UK retirement village, retirement community and later-living scheme
 * we can prove is being planned, approved, built or has just opened. Five are
 * open to anyone, with the "who is building most" chart; the rest is for
 * readers who give an email address. The list is posted in by
 * scripts/village-tracker.mjs in cogent-incubator, which checks every row
 * against the page it came from first. What a reader sees is drawn in
 * villages-page.php.
 *
 * Links, remembered browsers, the form script and the styles are the parent's
 * (inc/leads.php), as on Fleet's prices page. Only what differs is here, so
 * nothing happens on a parent too old to have them. The keys carry their own
 * marks, "villages:" and "villages-browser", so one of these can never open
 * another list, or the other way round.
 *
 * Care homes are never listed: the title's front-door rule.
 *
 * @package senior-lifestyle-business
 */

defined( 'ABSPATH' ) || exit;

const SENIOR_VILLAGES_OPTION  = 'senior_villages';
const SENIOR_VILLAGES_SLUG    = 'retirement-village-tracker';
const SENIOR_VILLAGES_TAG     = 'village-tracker';
const SENIOR_VILLAGES_BROWSER = 'villages-browser';
const SENIOR_VILLAGES_FREE    = 5;
const SENIOR_VILLAGES_FEWEST  = 40;

/** The stages, in the order the full list shows them. */
const SENIOR_VILLAGES_STAGES = array(
	'building' => 'Being built',
	'approved' => 'Approved, not started',
	'planning' => 'Planned',
	'opened'   => 'Opened since January 2025',
);

/** What a stage is called on one row. */
const SENIOR_VILLAGES_STAGE_SHORT = array(
	'building' => 'Being built',
	'approved' => 'Approved',
	'planning' => 'Planned',
	'opened'   => 'Opened',
);

require_once __DIR__ . '/villages-page.php';

/* ---------- The list ---------- */

/** One scheme, cleaned, or a WP_Error. Anything not proven is refused. */
function senior_villages_row( $in ) {
	$in  = is_array( $in ) ? $in : array();
	$row = array();

	foreach ( array( 'name', 'operator', 'town', 'county', 'nation', 'type', 'stage', 'opening', 'price_for', 'charge', 'model', 'read', 'why' ) as $key ) {
		$row[ $key ] = sanitize_text_field( $in[ $key ] ?? '' );
	}
	foreach ( array( 'homes', 'price' ) as $key ) {
		$row[ $key ] = absint( $in[ $key ] ?? 0 );
	}
	$row['free'] = ! empty( $in['free'] );
	$row['url']  = esc_url_raw( $in['url'] ?? '', array( 'https' ) );
	$row['more'] = array();
	foreach ( is_array( $in['more'] ?? null ) ? $in['more'] : array() as $more ) {
		$row['more'][] = esc_url_raw( $more, array( 'https' ) );
	}
	$row['more'] = array_values( array_filter( $row['more'] ) );

	$fault = '';
	if ( ! isset( SENIOR_VILLAGES_STAGES[ $row['stage'] ] ) ) {
		$fault = 'has no known stage';
	} elseif ( ! $row['name'] || ! $row['operator'] || ! $row['town'] ) {
		$fault = 'is missing its name, operator or place';
	} elseif ( ! $row['url'] ) {
		$fault = 'has no source';
	} elseif ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $row['read'] ) || $row['read'] > wp_date( 'Y-m-d' ) ) {
		$fault = 'has no date it was read';
	} elseif ( $row['price'] && $row['price'] < 50000 ) {
		$fault = 'has a starting price too low to be a home';
	} elseif ( preg_match( '/\b(care|nursing) home\b/i', $row['type'] ) ) {
		$fault = 'is a care home';
	}

	return $fault
		? new WP_Error( 'bad_row', sprintf( '"%s, %s" %s', $row['name'], $row['town'], $fault ), array( 'status' => 400 ) )
		: $row;
}

function senior_villages_clean( $in ) {
	$in  = is_array( $in ) ? $in : array();
	$out = array(
		'issue' => sanitize_text_field( $in['issue'] ?? '' ),
		'rows'  => array(),
	);

	if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $out['issue'] ) ) {
		return new WP_Error( 'bad_issue', 'The list needs its date', array( 'status' => 400 ) );
	}

	foreach ( is_array( $in['rows'] ?? null ) ? $in['rows'] : array() as $one ) {
		$row = senior_villages_row( $one );
		if ( is_wp_error( $row ) ) {
			return $row;
		}
		$out['rows'][] = $row;
	}

	$names = array_map(
		function ( $row ) {
			return strtolower( $row['operator'] . '|' . $row['name'] . '|' . $row['town'] );
		},
		$out['rows']
	);
	if ( count( array_unique( $names ) ) !== count( $names ) ) {
		return new WP_Error( 'twice', 'The same scheme is listed twice', array( 'status' => 400 ) );
	}
	if ( count( $out['rows'] ) < SENIOR_VILLAGES_FEWEST || count( senior_villages_free( $out ) ) !== SENIOR_VILLAGES_FREE ) {
		return new WP_Error( 'thin', sprintf( 'The list needs at least %d schemes, %d of them marked free', SENIOR_VILLAGES_FEWEST, SENIOR_VILLAGES_FREE ), array( 'status' => 400 ) );
	}

	return $out;
}

function senior_villages_issue() {
	$issue = function_exists( 'cogent_leads_find' ) ? get_option( SENIOR_VILLAGES_OPTION ) : null;

	return is_array( $issue ) && ! empty( $issue['rows'] ) ? $issue : null;
}

function senior_villages_free( $issue ) {
	return array_values( wp_list_filter( $issue['rows'], array( 'free' => true ) ) );
}

/* ---------- Figures ---------- */

function senior_villages_place( $row ) {
	return $row['county'] && false === stripos( $row['town'], $row['county'] ) ? $row['town'] . ', ' . $row['county'] : $row['town'];
}

function senior_villages_price( $row ) {
	return $row['price'] ? '£' . number_format( $row['price'] ) : '';
}

function senior_villages_homes( $row ) {
	return $row['homes'] ? number_format( $row['homes'] ) : '';
}

/**
 * Operators by schemes in the list, then by homes. Homes count only the
 * schemes whose size is published, so the chart says so.
 */
function senior_villages_leaders( $issue ) {
	$by = array();
	foreach ( $issue['rows'] as $row ) {
		$key = $row['operator'];
		if ( ! isset( $by[ $key ] ) ) {
			$by[ $key ] = array(
				'operator' => $key,
				'schemes'  => 0,
				'homes'    => 0,
				'stages'   => array_fill_keys( array_keys( SENIOR_VILLAGES_STAGES ), 0 ),
			);
		}
		++$by[ $key ]['schemes'];
		$by[ $key ]['homes'] += $row['homes'];
		++$by[ $key ]['stages'][ $row['stage'] ];
	}

	usort(
		$by,
		function ( $a, $b ) {
			return array( $b['schemes'], $b['homes'], $a['operator'] ) <=> array( $a['schemes'], $a['homes'], $b['operator'] );
		}
	);

	return $by;
}

function senior_villages_count( $issue, $stage ) {
	return count( wp_list_filter( $issue['rows'], array( 'stage' => $stage ) ) );
}

function senior_villages_total_homes( $issue ) {
	return array_sum( wp_list_pluck( $issue['rows'], 'homes' ) );
}

/* ---------- The email ---------- */

function senior_villages_url( $key = '' ) {
	$url = home_url( '/' . SENIOR_VILLAGES_SLUG . '/' );

	return $key ? add_query_arg( 'pass', $key, $url ) : $url;
}

/** One free scheme as a line of the email. */
function senior_villages_email_line( $row ) {
	$bits = array_filter(
		array(
			$row['homes'] ? number_format( $row['homes'] ) . ' homes' : '',
			$row['opening'] ? ( 'opened' === $row['stage'] ? 'opened ' : 'opening ' ) . $row['opening'] : '',
		)
	);

	return implode( ', ', $bits );
}

/** Tables and bgcolor for desktop Outlook, as in the parent's email. */
function senior_villages_email( $link, $issue, $html ) {
	$name  = cogent_brand( 'name' );
	$intro = sprintf( 'Here is your link to all %d schemes: who is building them, where, and how far along they are, with homes, opening dates and prices where published.', count( $issue['rows'] ) );
	$why   = sprintf( 'You asked for this at %1$s. Opening the tracker also signs you up to the free weekly email from %2$s, which you can leave at any time. If it was not you, ignore this and you will not be signed up.', wp_parse_url( home_url(), PHP_URL_HOST ), $name );
	$keep  = 'Open it once and that browser is remembered, so you can go back whenever you like. We update it every month.';

	if ( ! $html ) {
		$lines = array( $name, '', 'Retirement Village Tracker', $intro, '', 'See every scheme:', $link, '' );
		foreach ( senior_villages_free( $issue ) as $row ) {
			$lines[] = $row['name'] . ', ' . senior_villages_place( $row ) . ' (' . $row['operator'] . '): ' . implode( ', ', array_filter( array( SENIOR_VILLAGES_STAGE_SHORT[ $row['stage'] ], senior_villages_email_line( $row ) ) ) );
		}
		return implode( "\n", array_merge( $lines, array( '', $keep, '', $why ) ) );
	}

	$brand = cogent_leads_colour( 'brand', '#7A1F3D' );
	$ink   = cogent_leads_colour( 'contrast', '#1C1720' );
	$muted = cogent_leads_colour( 'muted', '#655A66' );
	$line  = cogent_leads_colour( 'line', '#E6DFE3' );
	$page  = cogent_leads_colour( 'surface', '#F7F4F1' );
	$night = cogent_leads_night( $brand );
	$glow  = '#E8B5C6';
	$url   = esc_url( $link );
	$font  = 'font-family:Arial,Helvetica,sans-serif;';
	$serif = 'font-family:Georgia,\'Times New Roman\',serif;';
	$text  = function ( $size, $colour, $words, $more = '' ) use ( $font ) {
		return '<tr><td style="' . $font . 'font-size:' . $size . 'px;line-height:1.5;color:' . $colour . ';' . $more . '">' . $words . '</td></tr>';
	};
	$table = '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">';

	$file = get_stylesheet_directory() . '/assets/brand/email-masthead.png';
	$size = file_exists( $file ) ? getimagesize( $file ) : false;
	$logo = esc_html( $name );
	if ( $size ) {
		$w    = (int) min( 220, round( 60 * $size[0] / $size[1] ) );
		$logo = sprintf(
			'<img src="%1$s" width="%2$d" height="%3$d" alt="%4$s" style="display:block;border:0;width:%2$dpx;height:auto">',
			esc_url( get_stylesheet_directory_uri() . '/assets/brand/email-masthead.png' ),
			$w,
			round( $w * $size[1] / $size[0] ),
			esc_attr( $name )
		);
	}

	$schemes = '';
	foreach ( senior_villages_free( $issue ) as $row ) {
		$schemes .= '<tr><td style="border-top:1px solid ' . $line . ';padding:18px 0">' . $table
			. $text( 13, $brand, '<b>' . esc_html( strtoupper( SENIOR_VILLAGES_STAGE_SHORT[ $row['stage'] ] ) ) . '</b>', 'letter-spacing:1px;' )
			. $text( 18, $ink, '<b>' . esc_html( $row['name'] ) . '</b>, ' . esc_html( senior_villages_place( $row ) ), 'padding-top:2px;' )
			. $text( 15, $muted, esc_html( $row['operator'] . ( senior_villages_email_line( $row ) ? '. ' . ucfirst( senior_villages_email_line( $row ) ) : '' ) . '.' ) )
			. '</table></td></tr>';
	}

	return '<!doctype html><html lang="en-GB"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Retirement Village Tracker</title></head>'
		. '<body style="margin:0;padding:0;background:' . $page . '"><table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" bgcolor="' . $page . '"><tr><td align="center" style="padding:24px 12px">'
		. '<table role="presentation" width="600" cellpadding="0" cellspacing="0" border="0" bgcolor="#ffffff" style="width:100%;max-width:600px;background:#ffffff">'
		. '<tr><td style="padding:26px 32px;' . $font . 'font-size:22px;font-weight:bold;color:' . $ink . '">' . $logo . '</td></tr>'
		. '<tr><td bgcolor="' . $night . '" style="background:' . $night . ';padding:38px 32px 40px">' . $table
		. '<tr><td style="' . $serif . 'font-size:38px;line-height:1.08;color:#ffffff;font-weight:bold">Retirement Village <span style="color:' . $glow . '">Tracker</span></td></tr>'
		. $text( 17, '#eadde3', esc_html( $intro ), 'padding:14px 0 26px;' )
		. '<tr><td><table role="presentation" cellpadding="0" cellspacing="0" border="0"><tr><td align="center" bgcolor="' . $glow . '" style="background:' . $glow . ';border-radius:10px;padding:17px 32px"><a href="' . $url . '" style="' . $font . 'font-size:17px;line-height:1.2;font-weight:bold;color:' . $ink . ';text-decoration:none;display:inline-block">See every scheme</a></td></tr></table></td></tr></table></td></tr>'
		. '<tr><td style="padding:30px 32px 12px">' . $table . $text( 20, $ink, 'Five to start with', 'font-weight:bold;padding-bottom:14px;' ) . $schemes . '</table></td></tr>'
		. '<tr><td bgcolor="' . $page . '" style="background:' . $page . ';padding:24px 32px 8px">' . $table . $text( 14, $muted, esc_html( $keep ), 'padding-bottom:12px;' ) . $text( 13, $muted, esc_html( $why ) ) . '</table></td></tr>'
		. '</table></td></tr></table></body></html>';
}

function senior_villages_send( $email, $link, $issue ) {
	$from  = cogent_brand( 'contact_email' );
	$parts = function ( $mailer ) use ( $link, $issue, $from ) {
		$mailer->AltBody = senior_villages_email( $link, $issue, false ); // phpcs:ignore WordPress.NamingConventions
		$mailer->Sender  = $from; // phpcs:ignore WordPress.NamingConventions
	};

	add_action( 'phpmailer_init', $parts );
	$sent = wp_mail(
		$email,
		sprintf( 'Your link: %d retirement schemes in the pipeline', count( $issue['rows'] ) ),
		senior_villages_email( $link, $issue, true ),
		array(
			sprintf( 'From: %s <%s>', cogent_brand( 'name' ), $from ),
			'Reply-To: ' . $from,
			'Content-Type: text/html; charset=UTF-8',
		)
	);
	remove_action( 'phpmailer_init', $parts );

	return $sent;
}

/* ---------- The lock ---------- */

/** The pass behind an emailed link, or null. A link to an older list has expired. */
function senior_villages_pass( $issue, $key = null ) {
	$key  = null === $key && isset( $_GET['pass'] ) ? wp_unslash( $_GET['pass'] ) : $key; // phpcs:ignore WordPress.Security
	$pass = $issue ? cogent_leads_find( $key ) : null;

	return $pass && 'villages:' . $issue['issue'] === get_post_meta( $pass->ID, '_issue', true ) ? $pass : null;
}

/** The form. Limited by visitor, by address and by day, like the parent's. */
function senior_villages_handle_link( WP_REST_Request $request ) {
	$say   = function ( $ok, $message ) {
		return array(
			'ok'      => $ok,
			'message' => $message,
		);
	};
	$sent  = 'Your private link is on its way. It can take a minute, so look in junk if you cannot see it.';
	$email = sanitize_email( (string) $request->get_param( 'email' ) );
	$issue = senior_villages_issue();

	if ( '' !== trim( (string) $request->get_param( 'website' ) ) ) {
		return $say( true, $sent );
	}
	if ( ! $email || ! is_email( $email ) ) {
		return $say( false, 'That email address does not look right. Try again?' );
	}
	if ( ! $issue ) {
		return $say( false, 'The next tracker is being put together. Please try again soon.' );
	}

	$limits = array(
		'senior_vil_ip_' . cogent_client_ip()          => array( 8, HOUR_IN_SECONDS ),
		'senior_vil_to_' . md5( strtolower( $email ) ) => array( 3, HOUR_IN_SECONDS ),
		'senior_vil_day_' . wp_date( 'Y-m-d' )         => array( 500, DAY_IN_SECONDS ),
	);
	foreach ( $limits as $key => $limit ) {
		if ( (int) get_transient( $key ) >= $limit[0] ) {
			return $say( false, 'Too many requests just now. Check your inbox for a link we have already sent, or try again in an hour.' );
		}
	}
	foreach ( $limits as $key => $limit ) {
		set_transient( $key, (int) get_transient( $key ) + 1, $limit[1] );
	}

	$key = cogent_leads_make_key( $email, 'villages:' . $issue['issue'] );

	return $key && senior_villages_send( $email, senior_villages_url( $key ), $issue )
		? $say( true, $sent )
		: $say( false, 'We could not send the email. Please try again, or write to ' . cogent_brand( 'contact_email' ) . '.' );
}

/** Remember the browser that has just opened an emailed link, three at most. */
function senior_villages_handle_remember( WP_REST_Request $request ) {
	$pass = senior_villages_pass( senior_villages_issue(), (string) $request->get_param( 'key' ) );
	$used = $pass ? (int) get_post_meta( $pass->ID, '_browsers', true ) : 0;

	if ( ! $pass || $used >= COGENT_LEADS_BROWSERS ) {
		return array( 'ok' => false );
	}

	update_post_meta( $pass->ID, '_browsers', $used + 1 );
	$key = cogent_leads_make_key( $pass->post_title, SENIOR_VILLAGES_BROWSER );

	return array(
		'ok'  => '' !== $key,
		'key' => $key,
	);
}

/** The whole page for a remembered browser. */
function senior_villages_handle_open( WP_REST_Request $request ) {
	$pass = function_exists( 'cogent_leads_find' ) ? cogent_leads_find( (string) $request->get_param( 'key' ) ) : null;

	if ( ! $pass || SENIOR_VILLAGES_BROWSER !== get_post_meta( $pass->ID, '_issue', true ) ) {
		return array( 'ok' => false );
	}

	// The date of the last visit, so only browsers that stop coming are cleared.
	if ( strtotime( $pass->post_date_gmt . ' UTC' ) < time() - WEEK_IN_SECONDS ) {
		wp_update_post(
			array(
				'ID'            => $pass->ID,
				'post_date'     => current_time( 'mysql' ),
				'post_date_gmt' => current_time( 'mysql', true ),
			)
		);
	}

	return array(
		'ok'   => true,
		'html' => senior_villages_issue() ? senior_villages_page( true ) : '',
	);
}

/** Put a reader who has opened their link on the newsletter, once. */
function senior_villages_join( $pass ) {
	if ( get_post_meta( $pass->ID, '_joined', true ) ) {
		return;
	}

	$request = new WP_REST_Request( 'POST' );
	$request->set_param( 'email', $pass->post_title );
	$request->set_param( 'source', SENIOR_VILLAGES_TAG );
	$result = cogent_handle_subscribe( $request )->get_data();

	// A failed attempt is retried the next time they open the link.
	if ( empty( $result['ok'] ) ) {
		return;
	}
	update_post_meta( $pass->ID, '_joined', time() );

	// Subscribing only tags an address that is new, so existing readers are
	// tagged here. The tag is how we know who to tell about the next tracker.
	$list = cogent_mc_resolve_list();
	if ( $list ) {
		cogent_mc_request(
			'POST',
			"/lists/{$list}/members/" . md5( strtolower( $pass->post_title ) ) . '/tags',
			array(
				'tags' => array(
					array(
						'name'   => SENIOR_VILLAGES_TAG,
						'status' => 'active',
					),
				),
			)
		);
	}
}

/** Load a list. Nothing changes on the page if any row is refused. */
function senior_villages_handle_issue( WP_REST_Request $request ) {
	$issue = senior_villages_clean( $request->get_json_params() );
	if ( is_wp_error( $issue ) ) {
		return $issue;
	}

	update_option( SENIOR_VILLAGES_OPTION, $issue, false );

	// Links after two months, browsers after a year without a visit.
	$marks = array(
		'^villages:'                       => '60 days ago',
		'^' . SENIOR_VILLAGES_BROWSER . '$' => '1 year ago',
	);
	foreach ( $marks as $mark => $before ) {
		$old = get_posts(
			array(
				'post_type'      => COGENT_LEADS_PASS,
				'post_status'    => 'publish',
				'posts_per_page' => 500,
				'fields'         => 'ids',
				'date_query'     => array( array( 'before' => $before ) ),
				'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery
					array(
						'key'     => '_issue',
						'value'   => $mark,
						'compare' => 'REGEXP',
					),
				),
			)
		);
		foreach ( $old as $id ) {
			wp_delete_post( $id, true );
		}
	}

	return array(
		'ok'      => true,
		'issue'   => $issue['issue'],
		'schemes' => count( $issue['rows'] ),
	);
}

add_action( 'rest_api_init', function () {
	if ( ! function_exists( 'cogent_leads_find' ) ) {
		return;
	}

	foreach ( array( 'link', 'remember', 'open' ) as $path ) {
		register_rest_route(
			'senior/v1',
			'/villages/' . $path,
			array(
				'methods'             => 'POST',
				'permission_callback' => '__return_true',
				'callback'            => 'senior_villages_handle_' . $path,
			)
		);
	}

	register_rest_route(
		'senior/v1',
		'/villages',
		array(
			'methods'             => 'POST',
			'permission_callback' => function () {
				return current_user_can( 'edit_others_posts' );
			},
			'callback'            => 'senior_villages_handle_issue',
		)
	);
} );
