<?php
/**
 * Booking form, submission handling, REST availability, emails and webhooks.
 *
 * @package MoBookingDashboard
 */

declare(strict_types=1);

namespace MoBookingDashboard;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Customer-facing booking flow.
 */
final class Booking_Form {

	/**
	 * Shortcode renderer.
	 *
	 * @param array<string,string>|string $atts Shortcode attributes.
	 */
	public static function render_shortcode( $atts ): string {
		$atts = shortcode_atts( array( 'service_id' => '0' ), is_array( $atts ) ? $atts : array(), 'mo_booking_form' );
		return self::render_form( absint( $atts['service_id'] ) );
	}

	/**
	 * Block renderer.
	 *
	 * @param array<string,mixed> $attributes Block attributes.
	 */
	public static function render_block( array $attributes ): string {
		return self::render_form( absint( $attributes['serviceId'] ?? 0 ) );
	}

	/**
	 * Render the accessible booking form. Assets load only here.
	 */
	public static function render_form( int $preselected_service = 0 ): string {
		wp_enqueue_style( 'mo-booking-form' );
		wp_enqueue_script( 'mo-booking-form' );

		$services = get_posts(
			array(
				'post_type'      => 'mo_service',
				'post_status'    => 'publish',
				'posts_per_page' => 100,
				'orderby'        => 'title',
				'order'          => 'ASC',
			)
		);
		$settings = Plugin::settings();
		$status   = isset( $_GET['mo_booking'] ) ? sanitize_key( wp_unslash( $_GET['mo_booking'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display-only status flag.
		$reference = isset( $_GET['mo_reference'] ) ? sanitize_text_field( wp_unslash( $_GET['mo_reference'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display-only reference.
		$errors   = isset( $_GET['mo_errors'] ) ? array_filter( array_map( 'sanitize_key', explode( ',', sanitize_text_field( wp_unslash( $_GET['mo_errors'] ) ) ) ) ) : array(); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display-only error codes.
		$uid      = wp_unique_id( 'mo-booking-' );

		ob_start();
		?>
		<div class="mo-booking">
			<?php if ( 'success' === $status ) : ?>
				<div class="mo-booking__notice mo-booking__notice--success" role="status">
					<p><strong><?php echo esc_html__( 'Booking request received.', 'mo-booking-dashboard' ); ?></strong>
					<?php if ( $reference ) : ?>
						<?php echo esc_html__( 'Your reference is', 'mo-booking-dashboard' ); ?> <strong><?php echo esc_html( $reference ); ?></strong>.
					<?php endif; ?></p>
				</div>
			<?php elseif ( ! empty( $errors ) ) : ?>
				<div class="mo-booking__notice mo-booking__notice--error" role="alert" tabindex="-1">
					<p><strong><?php echo esc_html__( 'Please check the booking form:', 'mo-booking-dashboard' ); ?></strong></p>
					<ul>
						<?php foreach ( $errors as $error ) : ?>
							<li><?php echo esc_html( self::error_message( $error ) ); ?></li>
						<?php endforeach; ?>
					</ul>
				</div>
			<?php endif; ?>

			<form class="mo-booking__form" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" novalidate>
				<input type="hidden" name="action" value="mo_create_booking">
				<?php wp_nonce_field( 'mo_create_booking', 'mo_booking_nonce' ); ?>
				<div class="mo-booking__honeypot" aria-hidden="true">
					<label><?php echo esc_html__( 'Leave this field empty', 'mo-booking-dashboard' ); ?>
						<input type="text" name="mo_website" tabindex="-1" autocomplete="off">
					</label>
				</div>

				<div class="mo-booking__grid">
					<p class="mo-booking__field">
						<label for="<?php echo esc_attr( $uid . 'service' ); ?>"><?php echo esc_html__( 'Service', 'mo-booking-dashboard' ); ?> <span aria-hidden="true">*</span></label>
						<select id="<?php echo esc_attr( $uid . 'service' ); ?>" name="mo_service_id" required aria-describedby="<?php echo esc_attr( $uid . 'service-help' ); ?>">
							<option value=""><?php echo esc_html__( 'Choose a service', 'mo-booking-dashboard' ); ?></option>
							<?php foreach ( $services as $service ) : ?>
								<?php
								$duration = absint( get_post_meta( $service->ID, '_mo_duration', true ) ) ?: 60;
								$price    = sanitize_text_field( (string) get_post_meta( $service->ID, '_mo_price', true ) );
								$label    = $service->post_title . ' · ' . $duration . ' ' . __( 'min', 'mo-booking-dashboard' );
								if ( '' !== $price ) {
									$label .= ' · €' . $price;
								}
								?>
								<option value="<?php echo esc_attr( (string) $service->ID ); ?>" <?php selected( $preselected_service, $service->ID ); ?>><?php echo esc_html( $label ); ?></option>
							<?php endforeach; ?>
						</select>
						<small id="<?php echo esc_attr( $uid . 'service-help' ); ?>"><?php echo esc_html__( 'Duration and capacity are checked automatically.', 'mo-booking-dashboard' ); ?></small>
					</p>

					<p class="mo-booking__field">
						<label for="<?php echo esc_attr( $uid . 'date' ); ?>"><?php echo esc_html__( 'Date', 'mo-booking-dashboard' ); ?> <span aria-hidden="true">*</span></label>
						<input id="<?php echo esc_attr( $uid . 'date' ); ?>" type="date" name="mo_date" required min="<?php echo esc_attr( current_time( 'Y-m-d' ) ); ?>">
					</p>

					<p class="mo-booking__field">
						<label for="<?php echo esc_attr( $uid . 'time' ); ?>"><?php echo esc_html__( 'Time', 'mo-booking-dashboard' ); ?> <span aria-hidden="true">*</span></label>
						<input id="<?php echo esc_attr( $uid . 'time' ); ?>" type="time" name="mo_time" required step="<?php echo esc_attr( (string) ( absint( $settings['slot_duration'] ) * 60 ) ); ?>" aria-describedby="<?php echo esc_attr( $uid . 'availability' ); ?>">
						<small id="<?php echo esc_attr( $uid . 'availability' ); ?>" class="mo-booking__availability" aria-live="polite"></small>
					</p>

					<p class="mo-booking__field">
						<label for="<?php echo esc_attr( $uid . 'guests' ); ?>"><?php echo esc_html__( 'Guests / places', 'mo-booking-dashboard' ); ?> <span aria-hidden="true">*</span></label>
						<input id="<?php echo esc_attr( $uid . 'guests' ); ?>" type="number" name="mo_guests" min="1" max="<?php echo esc_attr( (string) absint( $settings['default_capacity'] ) ); ?>" value="1" required>
					</p>

					<p class="mo-booking__field">
						<label for="<?php echo esc_attr( $uid . 'name' ); ?>"><?php echo esc_html__( 'Your name', 'mo-booking-dashboard' ); ?> <span aria-hidden="true">*</span></label>
						<input id="<?php echo esc_attr( $uid . 'name' ); ?>" type="text" name="mo_name" autocomplete="name" required>
					</p>

					<p class="mo-booking__field">
						<label for="<?php echo esc_attr( $uid . 'email' ); ?>"><?php echo esc_html__( 'Email', 'mo-booking-dashboard' ); ?> <span aria-hidden="true">*</span></label>
						<input id="<?php echo esc_attr( $uid . 'email' ); ?>" type="email" name="mo_email" autocomplete="email" required>
					</p>

					<p class="mo-booking__field mo-booking__field--wide">
						<label for="<?php echo esc_attr( $uid . 'notes' ); ?>"><?php echo esc_html__( 'Notes (optional)', 'mo-booking-dashboard' ); ?></label>
						<textarea id="<?php echo esc_attr( $uid . 'notes' ); ?>" name="mo_notes" rows="3"></textarea>
					</p>
				</div>

				<button class="mo-booking__submit" type="submit"><?php echo esc_html__( 'Request booking', 'mo-booking-dashboard' ); ?></button>
				<p class="mo-booking__privacy"><?php echo esc_html__( 'Your details are used only to manage this booking request.', 'mo-booking-dashboard' ); ?></p>
			</form>
		</div>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * Human-readable validation messages.
	 */
	private static function error_message( string $code ): string {
		$messages = array(
			'invalid_name'           => __( 'Please enter your name.', 'mo-booking-dashboard' ),
			'invalid_email'          => __( 'Please enter a valid email address.', 'mo-booking-dashboard' ),
			'invalid_date'           => __( 'Please choose a valid date.', 'mo-booking-dashboard' ),
			'date_in_past'           => __( 'The selected date is in the past.', 'mo-booking-dashboard' ),
			'closed_day'             => __( 'We are closed on the selected day.', 'mo-booking-dashboard' ),
			'invalid_time'           => __( 'Please choose a valid time.', 'mo-booking-dashboard' ),
			'outside_business_hours' => __( 'The selected time is outside business hours.', 'mo-booking-dashboard' ),
			'invalid_guests'         => __( 'Please check the number of guests.', 'mo-booking-dashboard' ),
			'capacity_exceeded'      => __( 'This time does not have enough remaining capacity.', 'mo-booking-dashboard' ),
			'invalid_service'        => __( 'Please choose a valid service.', 'mo-booking-dashboard' ),
			'rate_limited'           => __( 'Too many attempts. Please wait and try again.', 'mo-booking-dashboard' ),
			'spam'                   => __( 'The submission could not be accepted.', 'mo-booking-dashboard' ),
		);
		return $messages[ $code ] ?? __( 'The booking could not be completed.', 'mo-booking-dashboard' );
	}

	/**
	 * Existing bookings for a service/date as pure-logic arrays.
	 *
	 * @return array<int,array{start:int,end:int,guests:int,status:string}>
	 */
	public static function existing_bookings( int $service_id, string $date ): array {
		$posts = get_posts(
			array(
				'post_type'      => 'mo_booking',
				'post_status'    => 'private',
				'posts_per_page' => 500,
				'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Bounded booking lookup by service/date.
					'relation' => 'AND',
					array( 'key' => '_mo_service_id', 'value' => $service_id, 'compare' => '=' ),
					array( 'key' => '_mo_date', 'value' => $date, 'compare' => '=' ),
				),
			)
		);

		$duration = absint( get_post_meta( $service_id, '_mo_duration', true ) ) ?: 60;
		$result   = array();
		foreach ( $posts as $post ) {
			$start = Booking_Logic::time_to_minutes( (string) get_post_meta( $post->ID, '_mo_time', true ) );
			if ( null === $start ) {
				continue;
			}
			$result[] = array(
				'start'  => $start,
				'end'    => $start + $duration,
				'guests' => absint( get_post_meta( $post->ID, '_mo_guests', true ) ),
				'status' => sanitize_key( (string) get_post_meta( $post->ID, '_mo_status', true ) ) ?: 'pending',
			);
		}
		return $result;
	}

	/**
	 * Service capacity with settings fallback.
	 */
	public static function service_capacity( int $service_id ): int {
		$capacity = absint( get_post_meta( $service_id, '_mo_capacity', true ) );
		if ( $capacity < 1 ) {
			$capacity = absint( Plugin::settings()['default_capacity'] );
		}
		return max( 1, $capacity );
	}

	/**
	 * Handle form submission with nonce, honeypot and rate limiting.
	 */
	public static function handle_submit(): void {
		$referer = wp_get_referer() ? wp_get_referer() : home_url( '/' );

		if ( ! isset( $_POST['mo_booking_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['mo_booking_nonce'] ) ), 'mo_create_booking' ) ) {
			self::redirect_with_errors( $referer, array( 'spam' ) );
		}
		if ( ! empty( $_POST['mo_website'] ) ) {
			self::redirect_with_errors( $referer, array( 'spam' ) );
		}
		if ( self::is_rate_limited() ) {
			self::redirect_with_errors( $referer, array( 'rate_limited' ) );
		}

		$service_id = isset( $_POST['mo_service_id'] ) ? absint( $_POST['mo_service_id'] ) : 0;
		$service    = $service_id ? get_post( $service_id ) : null;
		if ( ! $service || 'mo_service' !== $service->post_type || 'publish' !== $service->post_status ) {
			self::redirect_with_errors( $referer, array( 'invalid_service' ) );
		}

		$input = array(
			'name'   => isset( $_POST['mo_name'] ) ? sanitize_text_field( wp_unslash( $_POST['mo_name'] ) ) : '',
			'email'  => isset( $_POST['mo_email'] ) ? sanitize_email( wp_unslash( $_POST['mo_email'] ) ) : '',
			'date'   => isset( $_POST['mo_date'] ) ? sanitize_text_field( wp_unslash( $_POST['mo_date'] ) ) : '',
			'time'   => isset( $_POST['mo_time'] ) ? sanitize_text_field( wp_unslash( $_POST['mo_time'] ) ) : '',
			'guests' => isset( $_POST['mo_guests'] ) ? absint( $_POST['mo_guests'] ) : 0,
			'notes'  => isset( $_POST['mo_notes'] ) ? sanitize_textarea_field( wp_unslash( $_POST['mo_notes'] ) ) : '',
		);

		$settings = Plugin::settings();
		$duration = absint( get_post_meta( $service_id, '_mo_duration', true ) ) ?: 60;
		$errors   = Booking_Logic::validate_request(
			$input,
			array(
				'today'            => current_time( 'Y-m-d' ),
				'closed_weekdays'  => (array) $settings['closed_weekdays'],
				'open'             => $settings['open_time'],
				'close'            => $settings['close_time'],
				'service_duration' => $duration,
				'capacity'         => self::service_capacity( $service_id ),
				'existing'         => self::existing_bookings( $service_id, $input['date'] ),
			)
		);
		if ( ! empty( $errors ) ) {
			self::redirect_with_errors( $referer, $errors );
		}

		$reference = Booking_Logic::reference_code( $input['date'], wp_generate_uuid4() );
		$booking_id = wp_insert_post(
			array(
				'post_type'   => 'mo_booking',
				'post_status' => 'private',
				'post_title'  => sprintf(
					/* translators: 1: reference, 2: service, 3: customer. */
					__( '%1$s — %2$s — %3$s', 'mo-booking-dashboard' ),
					$reference,
					$service->post_title,
					$input['name']
				),
			),
			true
		);
		if ( is_wp_error( $booking_id ) ) {
			self::redirect_with_errors( $referer, array( 'spam' ) );
		}

		$meta = array(
			'_mo_service_id'     => $service_id,
			'_mo_customer_name'  => $input['name'],
			'_mo_customer_email' => $input['email'],
			'_mo_date'           => $input['date'],
			'_mo_time'           => $input['time'],
			'_mo_guests'         => $input['guests'],
			'_mo_status'         => 'pending',
			'_mo_reference'      => $reference,
			'_mo_notes'          => $input['notes'],
		);
		foreach ( $meta as $key => $value ) {
			update_post_meta( $booking_id, $key, $value );
		}

		self::send_notifications( $booking_id, $service, $input, $reference );
		self::send_webhook( $booking_id, $service, $input, $reference );
		do_action( 'mo_booking_created', $booking_id, $reference );

		wp_safe_redirect(
			add_query_arg(
				array(
					'mo_booking'   => 'success',
					'mo_reference' => $reference,
				),
				$referer
			)
		);
		exit;
	}

	/**
	 * Redirect back with error codes.
	 *
	 * @param array<int,string> $errors Error codes.
	 */
	private static function redirect_with_errors( string $referer, array $errors ): void {
		wp_safe_redirect(
			add_query_arg(
				array(
					'mo_booking' => 'error',
					'mo_errors'  => implode( ',', array_map( 'sanitize_key', $errors ) ),
				),
				$referer
			)
		);
		exit;
	}

	/**
	 * Simple transient rate limit: 5 submissions per hour per hashed IP.
	 */
	private static function is_rate_limited(): bool {
		$ip  = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : 'unknown';
		$key = 'mo_booking_rate_' . hash( 'sha256', $ip );
		$count = (int) get_transient( $key );
		if ( $count >= 5 ) {
			return true;
		}
		set_transient( $key, $count + 1, HOUR_IN_SECONDS );
		return false;
	}

	/**
	 * Customer confirmation + admin notification via wp_mail when enabled.
	 *
	 * @param array<string,mixed> $input Booking input.
	 */
	private static function send_notifications( int $booking_id, \WP_Post $service, array $input, string $reference ): void {
		$settings = Plugin::settings();
		if ( empty( $settings['email_notifications'] ) || ! apply_filters( 'mo_booking_send_emails', true, $booking_id ) ) {
			return;
		}

		$business = sanitize_text_field( (string) $settings['business_name'] );
		$details  = sprintf(
			/* translators: 1: service, 2: date, 3: time, 4: guests, 5: reference. */
			__( "Service: %1\$s\nDate: %2\$s\nTime: %3\$s\nGuests: %4\$d\nReference: %5\$s", 'mo-booking-dashboard' ),
			$service->post_title,
			$input['date'],
			$input['time'],
			(int) $input['guests'],
			$reference
		);

		$customer_subject = sprintf(
			/* translators: %s: business name. */
			__( 'Your booking request at %s', 'mo-booking-dashboard' ),
			$business
		);
		$customer_body = sprintf(
			/* translators: 1: customer name, 2: business, 3: details. */
			__( "Hello %1\$s,\n\nThank you for your booking request at %2\$s. We have received it and will confirm shortly.\n\n%3\$s\n\nIf you need to change anything, reply to this email and include your reference.", 'mo-booking-dashboard' ),
			$input['name'],
			$business,
			$details
		);
		wp_mail( $input['email'], $customer_subject, $customer_body );

		$admin_email = sanitize_email( (string) $settings['admin_email'] );
		if ( $admin_email ) {
			$admin_subject = sprintf(
				/* translators: 1: reference, 2: service. */
				__( 'New booking %1$s — %2$s', 'mo-booking-dashboard' ),
				$reference,
				$service->post_title
			);
			$admin_body = sprintf(
				/* translators: 1: customer, 2: email, 3: details, 4: admin URL. */
				__( "New booking request.\n\nCustomer: %1\$s <%2\$s>\n%3\$s\n\nManage bookings: %4\$s", 'mo-booking-dashboard' ),
				$input['name'],
				$input['email'],
				$details,
				admin_url( 'edit.php?post_type=mo_booking' )
			);
			wp_mail( $admin_email, $admin_subject, $admin_body );
		}
	}

	/**
	 * Optional webhook event. No secrets are stored or sent.
	 *
	 * @param array<string,mixed> $input Booking input.
	 */
	private static function send_webhook( int $booking_id, \WP_Post $service, array $input, string $reference ): void {
		$url = esc_url_raw( (string) Plugin::settings()['webhook_url'] );
		if ( '' === $url ) {
			return;
		}

		$payload = apply_filters(
			'mo_booking_webhook_payload',
			array(
				'event'     => 'booking.created',
				'bookingId' => $booking_id,
				'reference' => $reference,
				'service'   => array(
					'id'    => $service->ID,
					'title' => $service->post_title,
				),
				'customer'  => array(
					'name'  => $input['name'],
					'email' => $input['email'],
				),
				'date'      => $input['date'],
				'time'      => $input['time'],
				'guests'    => (int) $input['guests'],
				'status'    => 'pending',
			),
			$booking_id
		);

		wp_remote_post(
			$url,
			array(
				'timeout' => 5,
				'headers' => array( 'Content-Type' => 'application/json' ),
				'body'    => wp_json_encode( $payload ),
			)
		);
	}

	/**
	 * Read-only REST routes with explicit permission callbacks.
	 */
	public static function register_rest_routes(): void {
		register_rest_route(
			'mo-booking/v1',
			'/services',
			array(
				'methods'             => 'GET',
				'callback'            => array( self::class, 'rest_services' ),
				'permission_callback' => '__return_true',
			)
		);
		register_rest_route(
			'mo-booking/v1',
			'/availability',
			array(
				'methods'             => 'GET',
				'callback'            => array( self::class, 'rest_availability' ),
				'permission_callback' => '__return_true',
				'args'                => array(
					'service_id' => array(
						'required'          => true,
						'sanitize_callback' => 'absint',
					),
					'date'       => array(
						'required'          => true,
						'sanitize_callback' => 'sanitize_text_field',
					),
					'time'       => array(
						'required'          => false,
						'sanitize_callback' => 'sanitize_text_field',
					),
					'guests'     => array(
						'required'          => false,
						'sanitize_callback' => 'absint',
						'default'           => 1,
					),
				),
			)
		);
	}

	/**
	 * Public services list. No customer data.
	 */
	public static function rest_services(): \WP_REST_Response {
		$services = get_posts(
			array(
				'post_type'      => 'mo_service',
				'post_status'    => 'publish',
				'posts_per_page' => 100,
			)
		);
		$data = array();
		foreach ( $services as $service ) {
			$data[] = array(
				'id'       => $service->ID,
				'title'    => $service->post_title,
				'duration' => absint( get_post_meta( $service->ID, '_mo_duration', true ) ) ?: 60,
				'price'    => sanitize_text_field( (string) get_post_meta( $service->ID, '_mo_price', true ) ),
				'capacity' => self::service_capacity( $service->ID ),
				'link'     => get_permalink( $service ),
			);
		}
		return new \WP_REST_Response( $data, 200 );
	}

	/**
	 * Availability for a service/date, optionally a specific time/guests.
	 */
	public static function rest_availability( \WP_REST_Request $request ): \WP_REST_Response {
		$service_id = absint( $request->get_param( 'service_id' ) );
		$date       = sanitize_text_field( (string) $request->get_param( 'date' ) );
		$service    = $service_id ? get_post( $service_id ) : null;
		if ( ! $service || 'mo_service' !== $service->post_type || 'publish' !== $service->post_status ) {
			return new \WP_REST_Response( array( 'error' => 'invalid_service' ), 404 );
		}

		$settings  = Plugin::settings();
		$duration  = absint( get_post_meta( $service_id, '_mo_duration', true ) ) ?: 60;
		$capacity  = self::service_capacity( $service_id );
		$date_obj  = \DateTimeImmutable::createFromFormat( '!Y-m-d', $date );
		$closed    = false;
		if ( false !== $date_obj ) {
			$closed = in_array( (int) $date_obj->format( 'w' ), array_map( 'intval', (array) $settings['closed_weekdays'] ), true );
		}
		$existing = self::existing_bookings( $service_id, $date );
		$slots    = Booking_Logic::available_slots(
			array(
				'open'             => $settings['open_time'],
				'close'            => $settings['close_time'],
				'slot_duration'    => absint( $settings['slot_duration'] ),
				'service_duration' => $duration,
				'capacity'         => $capacity,
				'closed'           => $closed,
			),
			$existing
		);

		$response = array(
			'serviceId' => $service_id,
			'date'      => $date,
			'closed'    => $closed,
			'capacity'  => $capacity,
			'slots'     => $slots,
		);

		$time = sanitize_text_field( (string) $request->get_param( 'time' ) );
		if ( '' !== $time ) {
			$start = Booking_Logic::time_to_minutes( $time );
			if ( null !== $start ) {
				$remaining = Booking_Logic::remaining_capacity( $capacity, $start, $start + $duration, $existing );
				$guests    = max( 1, absint( $request->get_param( 'guests' ) ) );
				$response['selected'] = array(
					'time'      => $time,
					'remaining' => $remaining,
					'available' => ! $closed && $guests <= $remaining,
				);
			}
		}

		return new \WP_REST_Response( $response, 200 );
	}
}
