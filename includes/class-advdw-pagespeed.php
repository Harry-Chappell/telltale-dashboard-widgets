<?php
/**
 * PageSpeed scores from Google PageSpeed Insights. An optional external
 * service: off by default, and only run when someone clicks "Run test".
 *
 * @package TelltaleWidgets
 */

defined( 'ABSPATH' ) || exit;

class ADVDW_PageSpeed {

	const OPTION   = 'advdw_pagespeed';
	const ENDPOINT = 'https://www.googleapis.com/pagespeedinsights/v5/runPagespeed';

	public static function enabled() {
		return ADVDW_Settings::enabled( 'pagespeed' );
	}

	/**
	 * Whether Google can reach the site. Local and private addresses can't be tested.
	 *
	 * @return bool
	 */
	public static function is_public() {
		$host = (string) wp_parse_url( home_url(), PHP_URL_HOST );
		if ( '' === $host || 'localhost' === $host || preg_match( '/\.(local|localhost|test|example|invalid|lan|internal)$/i', $host ) ) {
			return false;
		}
		if ( filter_var( $host, FILTER_VALIDATE_IP ) ) {
			return (bool) filter_var( $host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE );
		}
		return false !== strpos( $host, '.' );
	}

	/** @return array strategy => result */
	public static function results() {
		$saved = get_option( self::OPTION, array() );
		return is_array( $saved ) ? $saved : array();
	}

	/**
	 * Runs a test and saves the result.
	 *
	 * @param string $strategy mobile or desktop.
	 * @return array|WP_Error
	 */
	public static function run( $strategy ) {
		if ( ! self::enabled() ) {
			return new WP_Error( 'off', __( 'PageSpeed scores are turned off in Settings → Telltale Widgets → External services.', 'telltale-dashboard-widgets' ) );
		}
		if ( ! self::is_public() ) {
			return new WP_Error( 'private', __( 'Google can only test sites that are on the public internet, and this one isn\'t.', 'telltale-dashboard-widgets' ) );
		}
		$strategy = 'desktop' === $strategy ? 'desktop' : 'mobile';
		$args     = array(
			'url'      => home_url( '/' ),
			'strategy' => $strategy,
			'category' => 'performance',
		);
		$key      = trim( (string) ADVDW_Settings::get( 'pagespeed_key' ) );
		if ( $key ) {
			$args['key'] = $key;
		}
		$response = wp_remote_get( add_query_arg( array_map( 'rawurlencode', $args ), self::ENDPOINT ), array( 'timeout' => 90 ) );
		if ( is_wp_error( $response ) ) {
			return $response;
		}
		$code = (int) wp_remote_retrieve_response_code( $response );
		$body = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( 200 !== $code || ! is_array( $body ) || empty( $body['lighthouseResult'] ) ) {
			$message = isset( $body['error']['message'] ) ? $body['error']['message'] : sprintf( /* translators: %d: HTTP status */ __( 'Google returned HTTP %d.', 'telltale-dashboard-widgets' ), $code );
			if ( 429 === $code ) {
				$message = __( 'Google\'s shared allowance is used up for now. Try again later, or add a free API key in Settings → Telltale Widgets → External services.', 'telltale-dashboard-widgets' );
			}
			return new WP_Error( 'pagespeed', $message );
		}

		$lh     = $body['lighthouseResult'];
		$audit  = function ( $id ) use ( $lh ) {
			return isset( $lh['audits'][ $id ]['displayValue'] ) ? (string) $lh['audits'][ $id ]['displayValue'] : '';
		};
		$field  = array();
		$metric = isset( $body['loadingExperience']['metrics'] ) ? $body['loadingExperience']['metrics'] : array();
		foreach ( array( 'LARGEST_CONTENTFUL_PAINT_MS' => 'lcp', 'INTERACTION_TO_NEXT_PAINT' => 'inp', 'CUMULATIVE_LAYOUT_SHIFT_SCORE' => 'cls' ) as $name => $short ) {
			if ( isset( $metric[ $name ]['percentile'], $metric[ $name ]['category'] ) ) {
				$value = (float) $metric[ $name ]['percentile'];
				$field[ $short ] = array(
					'value'    => 'cls' === $short ? number_format_i18n( $value / 100, 2 ) : ( $value >= 1000 ? number_format_i18n( $value / 1000, 1 ) . ' s' : number_format_i18n( $value ) . ' ms' ),
					'category' => strtolower( (string) $metric[ $name ]['category'] ),
				);
			}
		}
		$result = array(
			'time'  => time(),
			'score' => isset( $lh['categories']['performance']['score'] ) ? (int) round( 100 * (float) $lh['categories']['performance']['score'] ) : null,
			'lab'   => array(
				'fcp' => $audit( 'first-contentful-paint' ),
				'lcp' => $audit( 'largest-contentful-paint' ),
				'tbt' => $audit( 'total-blocking-time' ),
				'cls' => $audit( 'cumulative-layout-shift' ),
				'si'  => $audit( 'speed-index' ),
			),
			'field' => $field,
			'field_overall' => isset( $body['loadingExperience']['overall_category'] ) ? strtolower( (string) $body['loadingExperience']['overall_category'] ) : '',
		);
		$saved              = self::results();
		$saved[ $strategy ] = $result;
		update_option( self::OPTION, $saved, false );
		return $result;
	}

	private static function score_status( $score ) {
		if ( null === $score ) {
			return 'info';
		}
		return $score >= 90 ? 'good' : ( $score >= 50 ? 'recommended' : 'critical' );
	}

	/** The PageSpeed accordion inside the Health Checks widget. */
	public static function render_section() {
		if ( ! self::enabled() ) {
			return;
		}
		$results = self::results();
		$mobile  = isset( $results['mobile'] ) ? $results['mobile'] : null;
		?>
		<details class="advdw-accordion advdw-pagespeed" data-advdw-key="health-pagespeed">
			<summary>
				<?php echo wp_kses( ADVDW_Dashboard::status_icon( $mobile ? self::score_status( $mobile['score'] ) : 'info' ), ADVDW_Dashboard::allowed_html() ); ?>
				<span class="advdw-accordion-title"><?php esc_html_e( 'PageSpeed', 'telltale-dashboard-widgets' ); ?></span>
				<span class="advdw-accordion-meta" id="advdw-pagespeed-summary">
					<?php
					if ( $mobile && null !== $mobile['score'] ) {
						/* translators: %d: score out of 100 */
						printf( esc_html__( 'Mobile %d / 100', 'telltale-dashboard-widgets' ), (int) $mobile['score'] );
					} else {
						esc_html_e( 'Not tested yet', 'telltale-dashboard-widgets' );
					}
					?>
				</span>
			</summary>
			<div class="advdw-accordion-body" id="advdw-pagespeed-body">
				<?php self::render_body(); ?>
			</div>
		</details>
		<?php
	}

	public static function render_body( $error = '' ) {
		$results = self::results();
		$names   = array(
			'mobile'  => __( 'Mobile', 'telltale-dashboard-widgets' ),
			'desktop' => __( 'Desktop', 'telltale-dashboard-widgets' ),
		);
		$public  = self::is_public();
		?>
		<?php if ( $error ) : ?>
			<p class="advdw-text-error advdw-pad"><?php echo esc_html( $error ); ?></p>
		<?php endif; ?>
		<?php if ( ! $public ) : ?>
			<p class="advdw-item-meta advdw-pad"><?php esc_html_e( 'Google can only test sites that are on the public internet. This site\'s address looks local or private, so it can\'t be tested here.', 'telltale-dashboard-widgets' ); ?></p>
		<?php endif; ?>
		<?php
		if ( ! $public && ! array_filter( (array) $results ) ) {
			return; // Nothing to show or run here.
		}
		?>
		<div class="advdw-pagespeed-grid">
			<?php foreach ( $names as $strategy => $label ) : ?>
				<?php $r = isset( $results[ $strategy ] ) ? $results[ $strategy ] : null; ?>
				<div class="advdw-pagespeed-card">
					<div class="advdw-pagespeed-head">
						<strong><?php echo esc_html( $label ); ?></strong>
						<?php if ( $r && null !== $r['score'] ) : ?>
							<span class="advdw-pagespeed-score advdw-score-<?php echo esc_attr( self::score_status( $r['score'] ) ); ?>"><?php echo esc_html( (string) $r['score'] ); ?></span>
						<?php endif; ?>
					</div>
					<?php if ( $r ) : ?>
						<dl class="advdw-pagespeed-metrics">
							<?php
							$lab = array(
								'lcp' => __( 'Largest paint', 'telltale-dashboard-widgets' ),
								'fcp' => __( 'First paint', 'telltale-dashboard-widgets' ),
								'tbt' => __( 'Blocking time', 'telltale-dashboard-widgets' ),
								'cls' => __( 'Layout shift', 'telltale-dashboard-widgets' ),
							);
							foreach ( $lab as $key => $name ) :
								if ( empty( $r['lab'][ $key ] ) ) {
									continue;
								}
								?>
								<dt><?php echo esc_html( $name ); ?></dt><dd><?php echo esc_html( $r['lab'][ $key ] ); ?></dd>
							<?php endforeach; ?>
						</dl>
						<?php if ( $r['field'] ) : ?>
							<p class="advdw-item-meta">
								<?php
								$labels = array( 'lcp' => 'LCP', 'inp' => 'INP', 'cls' => 'CLS' );
								$parts  = array();
								foreach ( $r['field'] as $key => $metric ) {
									$parts[] = $labels[ $key ] . ' ' . $metric['value'];
								}
								/* translators: %s: list of metrics */
								printf( esc_html__( 'Real visitors (Core Web Vitals): %s', 'telltale-dashboard-widgets' ), esc_html( implode( ' · ', $parts ) ) );
								?>
							</p>
						<?php endif; ?>
						<p class="advdw-item-meta">
							<?php
							/* translators: %s: human time diff */
							printf( esc_html__( 'Tested %s ago', 'telltale-dashboard-widgets' ), esc_html( human_time_diff( $r['time'] ) ) );
							?>
						</p>
					<?php endif; ?>
					<?php if ( $public ) : ?>
						<button type="button" class="button button-small advdw-pagespeed-run" data-strategy="<?php echo esc_attr( $strategy ); ?>"><?php echo $r ? esc_html__( 'Test again', 'telltale-dashboard-widgets' ) : esc_html__( 'Run test', 'telltale-dashboard-widgets' ); ?></button>
					<?php endif; ?>
				</div>
			<?php endforeach; ?>
		</div>
		<p class="advdw-footnote advdw-pad">
			<?php
			printf(
				/* translators: %s: link to PageSpeed Insights */
				esc_html__( 'Tests take up to a minute. See the full report on %s.', 'telltale-dashboard-widgets' ),
				'<a href="' . esc_url( 'https://pagespeed.web.dev/analysis?url=' . rawurlencode( home_url( '/' ) ) ) . '" target="_blank" rel="noopener">PageSpeed Insights</a>'
			);
			?>
		</p>
		<?php
	}
}
