<?php
namespace Pay4All\Form\Admin\Customers;

use Pay4All\Form\Domain\Customer;

if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Sub-view of the Customers admin page, mounted at
 * `admin.php?page=pay4all-form-customers&action=stats`. Rendered by
 * Page::render() when the query flag is present. Layout :
 *
 *   ┌────────────────────────────────────────────────────────────┐
 *   │ Filters : from / to / source dropdown + reset link         │
 *   ├────────────────────────────────────────────────────────────┤
 *   │ Counter cards : Total / Order / Import / Manual signup     │
 *   ├────────────────────────────────────────────────────────────┤
 *   │ SVG line chart (one line per source, filled per day)       │
 *   └────────────────────────────────────────────────────────────┘
 *
 * The SVG is hand-rolled so we don't drag a chart library into the
 * plugin for a single screen. Mirrors the pattern of
 * pay4all-pro's Newsletter\StatsPage::render_chart().
 */
final class StatsPage {

	// Palette per source — kept in sync with the pill colours used
	// elsewhere in the admin (blue = order flow, purple = import,
	// green = self-signup) so the merchant reads the chart at a glance.
	public const COLORS = [
		Customer::SOURCE_ORDER  => '#2271b1',
		Customer::SOURCE_IMPORT => '#7c3aed',
		Customer::SOURCE_MANUAL => '#00a32a',
	];

	public static function render() : void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Permission denied.', 'pay4all-form' ) );
		}

		// Filter inputs — all read-only, no state mutation, no nonce needed.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only filter view.
		$from_raw = isset( $_GET['from'] ) ? sanitize_text_field( wp_unslash( (string) $_GET['from'] ) ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only filter view.
		$to_raw   = isset( $_GET['to'] )   ? sanitize_text_field( wp_unslash( (string) $_GET['to'] ) )   : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only filter view.
		$src_in   = isset( $_GET['source'] ) ? sanitize_key( wp_unslash( (string) $_GET['source'] ) )    : '';

		$from = self::sanitize_date( $from_raw );
		$to   = self::sanitize_date( $to_raw );
		// Default : year-to-date (Jan 1st of the current year → today,
		// wp timezone) — merchant-requested convention.
		if ( $from === '' && $to === '' ) {
			try {
				$now  = new \DateTimeImmutable( 'now', wp_timezone() );
				$to   = $now->format( 'Y-m-d' );
				$from = $now->format( 'Y' ) . '-01-01';
			} catch ( \Throwable $e ) { /* ignore, both stay '' */ }
		}
		$source = in_array( $src_in, [ Customer::SOURCE_ORDER, Customer::SOURCE_IMPORT, Customer::SOURCE_MANUAL ], true )
			? $src_in
			: '';

		// Counters : per-source cards ignore the source filter (the merchant
		// always wants to see the mix), the totals card honours it.
		$per_source = Customer::count_by_source_in_range( $from !== '' ? $from : null, $to !== '' ? $to : null );
		$scoped     = Customer::count_created_in_range(
			$from !== '' ? $from : null,
			$to   !== '' ? $to   : null,
			$source !== '' ? $source : null
		);

		$series = Customer::signups_by_day(
			$from !== '' ? $from : null,
			$to   !== '' ? $to   : null,
			$source !== '' ? $source : null
		);

		$back_url  = admin_url( 'admin.php?page=' . Page::SLUG );
		$date_fmt  = (string) get_option( 'date_format', 'Y-m-d' );

		$labels = [
			Customer::SOURCE_ORDER  => __( 'From an order',        'pay4all-form' ),
			Customer::SOURCE_IMPORT => __( 'Imported',             'pay4all-form' ),
			Customer::SOURCE_MANUAL => __( 'Signup form',          'pay4all-form' ),
		];
		?>
		<div class="wrap">
			<h1 class="wp-heading-inline"><?php esc_html_e( 'Customer statistics', 'pay4all-form' ); ?></h1>
			<a href="<?php echo esc_url( $back_url ); ?>" class="page-title-action">
				&larr; <?php esc_html_e( 'Back to the customers list', 'pay4all-form' ); ?>
			</a>
			<hr class="wp-header-end">

			<form method="get" style="margin:16px 0;display:flex;gap:8px;align-items:flex-end;flex-wrap:wrap;background:#fff;padding:14px 16px;border:1px solid #dcdcde;border-radius:6px;">
				<input type="hidden" name="page"   value="<?php echo esc_attr( Page::SLUG ); ?>">
				<input type="hidden" name="action" value="stats">

				<label style="display:flex;flex-direction:column;gap:4px;font-size:12px;">
					<span style="font-weight:600;"><?php esc_html_e( 'From', 'pay4all-form' ); ?></span>
					<input type="date" name="from" value="<?php echo esc_attr( $from ); ?>">
				</label>

				<label style="display:flex;flex-direction:column;gap:4px;font-size:12px;">
					<span style="font-weight:600;"><?php esc_html_e( 'To', 'pay4all-form' ); ?></span>
					<input type="date" name="to" value="<?php echo esc_attr( $to ); ?>">
				</label>

				<label style="display:flex;flex-direction:column;gap:4px;font-size:12px;">
					<span style="font-weight:600;"><?php esc_html_e( 'Source', 'pay4all-form' ); ?></span>
					<select name="source">
						<option value=""                                <?php selected( $source, '' ); ?>><?php esc_html_e( 'All sources', 'pay4all-form' ); ?></option>
						<option value="<?php echo esc_attr( Customer::SOURCE_ORDER ); ?>"  <?php selected( $source, Customer::SOURCE_ORDER ); ?>><?php echo esc_html( $labels[ Customer::SOURCE_ORDER ] ); ?></option>
						<option value="<?php echo esc_attr( Customer::SOURCE_IMPORT ); ?>" <?php selected( $source, Customer::SOURCE_IMPORT ); ?>><?php echo esc_html( $labels[ Customer::SOURCE_IMPORT ] ); ?></option>
						<option value="<?php echo esc_attr( Customer::SOURCE_MANUAL ); ?>" <?php selected( $source, Customer::SOURCE_MANUAL ); ?>><?php echo esc_html( $labels[ Customer::SOURCE_MANUAL ] ); ?></option>
					</select>
				</label>

				<button type="submit" class="button button-primary"><?php esc_html_e( 'Apply', 'pay4all-form' ); ?></button>
			</form>

			<?php // Counter cards — Total (respects source filter) + one per source (ignores it). ?>
			<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:12px;margin:20px 0;">
				<?php
				self::render_card(
					__( 'Total in range', 'pay4all-form' ),
					(string) $scoped,
					$source !== '' ? ( $labels[ $source ] ?? '' ) : __( 'All sources', 'pay4all-form' ),
					'#0a4b78'
				);
				self::render_card(
					$labels[ Customer::SOURCE_ORDER ],
					(string) ( $per_source[ Customer::SOURCE_ORDER ] ?? 0 ),
					self::pct_of( (int) ( $per_source[ Customer::SOURCE_ORDER ] ?? 0 ), (int) ( $per_source['total'] ?? 0 ) ),
					self::COLORS[ Customer::SOURCE_ORDER ]
				);
				self::render_card(
					$labels[ Customer::SOURCE_IMPORT ],
					(string) ( $per_source[ Customer::SOURCE_IMPORT ] ?? 0 ),
					self::pct_of( (int) ( $per_source[ Customer::SOURCE_IMPORT ] ?? 0 ), (int) ( $per_source['total'] ?? 0 ) ),
					self::COLORS[ Customer::SOURCE_IMPORT ]
				);
				self::render_card(
					$labels[ Customer::SOURCE_MANUAL ],
					(string) ( $per_source[ Customer::SOURCE_MANUAL ] ?? 0 ),
					self::pct_of( (int) ( $per_source[ Customer::SOURCE_MANUAL ] ?? 0 ), (int) ( $per_source['total'] ?? 0 ) ),
					self::COLORS[ Customer::SOURCE_MANUAL ]
				);
				?>
			</div>

			<div class="postbox" style="margin-top:20px;">
				<div class="postbox-header"><h2 class="hndle" style="padding:8px 12px;"><?php esc_html_e( 'Customers added over time', 'pay4all-form' ); ?></h2></div>
				<div class="inside" style="padding:16px;">
					<?php self::render_chart( $series, $date_fmt, $source, $labels ); ?>
					<p style="margin:12px 0 0;font-size:12px;color:#666;">
						<?php if ( $source === '' ) : ?>
							<span style="display:inline-block;width:12px;height:12px;background:<?php echo esc_attr( self::COLORS[ Customer::SOURCE_ORDER ] ); ?>;vertical-align:middle;margin-right:4px;border-radius:2px;"></span>
							<?php echo esc_html( $labels[ Customer::SOURCE_ORDER ] ); ?>&nbsp;&nbsp;
							<span style="display:inline-block;width:12px;height:12px;background:<?php echo esc_attr( self::COLORS[ Customer::SOURCE_IMPORT ] ); ?>;vertical-align:middle;margin-right:4px;border-radius:2px;"></span>
							<?php echo esc_html( $labels[ Customer::SOURCE_IMPORT ] ); ?>&nbsp;&nbsp;
							<span style="display:inline-block;width:12px;height:12px;background:<?php echo esc_attr( self::COLORS[ Customer::SOURCE_MANUAL ] ); ?>;vertical-align:middle;margin-right:4px;border-radius:2px;"></span>
							<?php echo esc_html( $labels[ Customer::SOURCE_MANUAL ] ); ?>
						<?php else : ?>
							<span style="display:inline-block;width:12px;height:12px;background:<?php echo esc_attr( self::COLORS[ $source ] ); ?>;vertical-align:middle;margin-right:4px;border-radius:2px;"></span>
							<?php echo esc_html( $labels[ $source ] ); ?>
						<?php endif; ?>
					</p>
				</div>
			</div>
		</div>
		<?php
	}

	// -----------------------------------------------------------------
	// Small render helpers
	// -----------------------------------------------------------------

	private static function render_card( string $label, string $value, string $sub, string $color ) : void {
		?>
		<div style="background:#fff;border:1px solid #dcdcde;border-left:4px solid <?php echo esc_attr( $color ); ?>;border-radius:6px;padding:14px 16px;">
			<div style="font-size:12px;color:#50575e;text-transform:uppercase;letter-spacing:.03em;font-weight:600;"><?php echo esc_html( $label ); ?></div>
			<div style="font-size:26px;font-weight:700;color:<?php echo esc_attr( $color ); ?>;margin-top:4px;">
				<?php echo esc_html( $value ); ?>
				<?php if ( $sub !== '' ) : ?>
					<small style="font-size:13px;color:#50575e;font-weight:500;margin-left:6px;"><?php echo esc_html( $sub ); ?></small>
				<?php endif; ?>
			</div>
		</div>
		<?php
	}

	private static function pct_of( int $part, int $total ) : string {
		if ( $total <= 0 ) { return ''; }
		return number_format( 100.0 * $part / $total, 1, '.', '' ) . ' %';
	}

	private static function sanitize_date( string $raw ) : string {
		$raw = trim( $raw );
		return preg_match( '/^\d{4}-\d{2}-\d{2}$/', $raw ) ? $raw : '';
	}

	// -----------------------------------------------------------------
	// Hand-rolled SVG multi-line chart. Same shape as pay4all-pro's
	// Newsletter\StatsPage::render_chart() — kept inline rather than
	// shared because the two plugins can be installed independently
	// and we don't want cross-plugin runtime dependencies.
	// -----------------------------------------------------------------

	/**
	 * @param array<string,array{order:int,import:int,manual:int}> $series
	 * @param array<string,string> $labels
	 */
	private static function render_chart( array $series, string $date_fmt, string $source_filter, array $labels ) : void {
		if ( empty( $series ) ) {
			echo '<p style="text-align:center;color:#666;padding:32px 0;">'
				. esc_html__( 'No customer created in this range.', 'pay4all-form' )
				. '</p>';
			return;
		}

		$w      = 800;
		$h      = 260;
		$pad_l  = 40;
		$pad_r  = 20;
		$pad_t  = 20;
		$pad_b  = 40;
		$plot_w = $w - $pad_l - $pad_r;
		$plot_h = $h - $pad_t - $pad_b;
		$n      = count( $series );

		// Series we actually draw : all three unless a source filter is set.
		$active_sources = $source_filter !== ''
			? [ $source_filter ]
			: [ Customer::SOURCE_ORDER, Customer::SOURCE_IMPORT, Customer::SOURCE_MANUAL ];

		$max_val = 0;
		foreach ( $series as $row ) {
			foreach ( $active_sources as $s ) {
				$max_val = max( $max_val, (int) ( $row[ $s ] ?? 0 ) );
			}
		}
		if ( $max_val <= 0 ) { $max_val = 1; }
		// Bit of headroom + round up to a « nice » integer.
		$max_val = (int) ceil( $max_val * 1.15 );

		$x = static function ( int $i ) use ( $pad_l, $plot_w, $n ) : float {
			if ( $n <= 1 ) { return $pad_l + $plot_w / 2; }
			return $pad_l + ( $plot_w * $i / ( $n - 1 ) );
		};
		$y = static function ( int $v ) use ( $pad_t, $plot_h, $max_val ) : float {
			return $pad_t + $plot_h - ( $plot_h * $v / $max_val );
		};

		$svg  = '<svg viewBox="0 0 ' . $w . ' ' . $h . '" preserveAspectRatio="xMidYMid meet" style="width:100%;height:auto;max-height:280px;font-family:sans-serif;font-size:11px;">';
		// Axes.
		$svg .= '<line x1="' . $pad_l . '" y1="' . $pad_t . '" x2="' . $pad_l . '" y2="' . ( $pad_t + $plot_h ) . '" stroke="#ccc" stroke-width="1"/>';
		$svg .= '<line x1="' . $pad_l . '" y1="' . ( $pad_t + $plot_h ) . '" x2="' . ( $pad_l + $plot_w ) . '" y2="' . ( $pad_t + $plot_h ) . '" stroke="#ccc" stroke-width="1"/>';

		// Y axis gridlines + ticks (0, 25, 50, 75, 100 %).
		for ( $t = 0; $t <= 4; $t++ ) {
			$val = (int) round( $max_val * $t / 4 );
			$yp  = $y( $val );
			$svg .= '<line x1="' . $pad_l . '" y1="' . $yp . '" x2="' . ( $pad_l + $plot_w ) . '" y2="' . $yp . '" stroke="#eee" stroke-width="1"/>';
			$svg .= '<text x="' . ( $pad_l - 6 ) . '" y="' . ( $yp + 3 ) . '" text-anchor="end" fill="#666">' . esc_html( (string) $val ) . '</text>';
		}

		// X axis labels : at most 6 ticks.
		$keys      = array_keys( $series );
		$max_ticks = 6;
		$step      = max( 1, (int) ceil( $n / $max_ticks ) );
		foreach ( $keys as $i => $day_iso ) {
			if ( $i % $step !== 0 && $i !== $n - 1 ) { continue; }
			$xp  = $x( (int) $i );
			$ts  = strtotime( $day_iso . ' UTC' );
			$lbl = $ts ? (string) wp_date( $date_fmt, $ts ) : $day_iso;
			$svg .= '<text x="' . $xp . '" y="' . ( $pad_t + $plot_h + 16 ) . '" text-anchor="middle" fill="#666">' . esc_html( $lbl ) . '</text>';
		}

		// Polyline + dots per active source.
		foreach ( $active_sources as $src ) {
			$color = self::COLORS[ $src ] ?? '#666';
			$pts   = [];
			foreach ( $keys as $i => $day_iso ) {
				$v = (int) ( $series[ $day_iso ][ $src ] ?? 0 );
				$pts[] = $x( (int) $i ) . ',' . $y( $v );
			}
			$svg .= '<polyline fill="none" stroke="' . esc_attr( $color ) . '" stroke-width="2" points="' . implode( ' ', $pts ) . '"/>';
			foreach ( $keys as $i => $day_iso ) {
				$v  = (int) ( $series[ $day_iso ][ $src ] ?? 0 );
				$xp = $x( (int) $i );
				$yp = $y( $v );
				$ts = strtotime( $day_iso . ' UTC' );
				$lbl_date = $ts ? (string) wp_date( $date_fmt, $ts ) : $day_iso;
				/* translators: 1: source label, 2: day, 3: count */
				$title = sprintf( __( '%1$s on %2$s : %3$d', 'pay4all-form' ), $labels[ $src ] ?? $src, $lbl_date, $v );
				$svg .= '<circle cx="' . $xp . '" cy="' . $yp . '" r="3" fill="' . esc_attr( $color ) . '"><title>' . esc_html( $title ) . '</title></circle>';
			}
		}

		$svg .= '</svg>';
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- assembled from esc_html/esc_attr'd parts + hardcoded SVG shell.
		echo $svg;
	}
}
