<?php
/**
 * Core plugin registration: post types, settings, meta and assets.
 *
 * @package MoBookingDashboard
 */

declare(strict_types=1);

namespace MoBookingDashboard;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers the booking platform data model and settings.
 */
final class Plugin {

	public const OPTION = 'mo_booking_settings';

	/**
	 * Hook everything.
	 */
	public static function init(): void {
		add_action( 'init', array( self::class, 'register_post_types' ) );
		add_action( 'init', array( self::class, 'register_meta' ) );
		add_action( 'init', array( self::class, 'register_block' ) );
		add_action( 'admin_menu', array( self::class, 'settings_menu' ) );
		add_action( 'admin_init', array( self::class, 'register_settings' ) );
		add_action( 'wp_enqueue_scripts', array( self::class, 'register_assets' ) );
		add_shortcode( 'mo_booking_form', array( Booking_Form::class, 'render_shortcode' ) );
		add_action( 'admin_post_nopriv_mo_create_booking', array( Booking_Form::class, 'handle_submit' ) );
		add_action( 'admin_post_mo_create_booking', array( Booking_Form::class, 'handle_submit' ) );
		add_action( 'rest_api_init', array( Booking_Form::class, 'register_rest_routes' ) );
		Admin::init();
	}

	/**
	 * Default settings used on activation and as fallbacks.
	 *
	 * @return array<string,mixed>
	 */
	public static function defaults(): array {
		return array(
			'business_name'       => get_bloginfo( 'name' ),
			'open_time'           => '09:00',
			'close_time'          => '18:00',
			'slot_duration'       => 30,
			'default_capacity'    => 8,
			'closed_weekdays'     => array( 0 ),
			'email_notifications' => 0,
			'admin_email'         => get_option( 'admin_email' ),
			'webhook_url'         => '',
			'delete_on_uninstall' => 0,
		);
	}

	/**
	 * Merged settings.
	 *
	 * @return array<string,mixed>
	 */
	public static function settings(): array {
		$saved = get_option( self::OPTION, array() );
		return array_merge( self::defaults(), is_array( $saved ) ? $saved : array() );
	}

	/**
	 * Activation: defaults, demo services and rewrite rules.
	 */
	public static function activate(): void {
		if ( false === get_option( self::OPTION, false ) ) {
			add_option( self::OPTION, self::defaults() );
		}
		self::register_post_types();
		self::seed_demo_services();
		flush_rewrite_rules();
	}

	/**
	 * Deactivation: only rewrite rules. Data is kept.
	 */
	public static function deactivate(): void {
		flush_rewrite_rules();
	}

	/**
	 * Create demo services once. Filter `mo_booking_seed_demo` can disable this.
	 */
	public static function seed_demo_services(): void {
		if ( ! apply_filters( 'mo_booking_seed_demo', true ) ) {
			return;
		}

		$existing = get_posts(
			array(
				'post_type'      => 'mo_service',
				'posts_per_page' => 1,
				'fields'         => 'ids',
			)
		);
		if ( ! empty( $existing ) ) {
			return;
		}

		$services = array(
			array(
				'title'    => __( 'Signature Haircut', 'mo-booking-dashboard' ),
				'content'  => __( 'Consultation, precision cut, wash and styling for a clean everyday look.', 'mo-booking-dashboard' ),
				'duration' => 45,
				'price'    => '39.00',
				'capacity' => 4,
				'category' => __( 'Salon', 'mo-booking-dashboard' ),
			),
			array(
				'title'    => __( 'Skin Consultation', 'mo-booking-dashboard' ),
				'content'  => __( 'A focused consultation with a personal care plan and product guidance.', 'mo-booking-dashboard' ),
				'duration' => 30,
				'price'    => '25.00',
				'capacity' => 2,
				'category' => __( 'Clinic', 'mo-booking-dashboard' ),
			),
			array(
				'title'    => __( 'Chef Table Experience', 'mo-booking-dashboard' ),
				'content'  => __( 'A small-group tasting experience with seasonal dishes and direct chef interaction.', 'mo-booking-dashboard' ),
				'duration' => 90,
				'price'    => '79.00',
				'capacity' => 8,
				'category' => __( 'Restaurant', 'mo-booking-dashboard' ),
			),
		);

		foreach ( $services as $service ) {
			$post_id = wp_insert_post(
				array(
					'post_type'    => 'mo_service',
					'post_status'  => 'publish',
					'post_title'   => $service['title'],
					'post_content' => $service['content'],
				)
			);
			if ( is_wp_error( $post_id ) || ! $post_id ) {
				continue;
			}
			update_post_meta( $post_id, '_mo_duration', $service['duration'] );
			update_post_meta( $post_id, '_mo_price', $service['price'] );
			update_post_meta( $post_id, '_mo_capacity', $service['capacity'] );
			wp_set_object_terms( $post_id, $service['category'], 'mo_service_category' );
		}
	}

	/**
	 * Services are public; bookings are private and admin-visible only.
	 */
	public static function register_post_types(): void {
		register_taxonomy(
			'mo_service_category',
			array( 'mo_service' ),
			array(
				'labels'            => array(
					'name'          => __( 'Service Categories', 'mo-booking-dashboard' ),
					'singular_name' => __( 'Service Category', 'mo-booking-dashboard' ),
				),
				'public'            => true,
				'hierarchical'      => true,
				'show_in_rest'      => true,
				'show_admin_column' => true,
			)
		);

		register_post_type(
			'mo_service',
			array(
				'labels'       => array(
					'name'          => __( 'Services', 'mo-booking-dashboard' ),
					'singular_name' => __( 'Service', 'mo-booking-dashboard' ),
					'add_new_item'  => __( 'Add New Service', 'mo-booking-dashboard' ),
					'edit_item'     => __( 'Edit Service', 'mo-booking-dashboard' ),
				),
				'public'       => true,
				'has_archive'  => true,
				'show_in_rest' => true,
				'menu_icon'    => 'dashicons-calendar-alt',
				'supports'     => array( 'title', 'editor', 'excerpt', 'thumbnail', 'revisions' ),
				'rewrite'      => array( 'slug' => 'services' ),
			)
		);

		register_post_type(
			'mo_booking',
			array(
				'labels'          => array(
					'name'          => __( 'Bookings', 'mo-booking-dashboard' ),
					'singular_name' => __( 'Booking', 'mo-booking-dashboard' ),
					'edit_item'     => __( 'Edit Booking', 'mo-booking-dashboard' ),
					'search_items'  => __( 'Search Bookings', 'mo-booking-dashboard' ),
				),
				'public'          => false,
				'show_ui'         => true,
				'show_in_menu'    => true,
				'show_in_rest'    => false,
				'menu_icon'       => 'dashicons-clipboard',
				'supports'        => array( 'title' ),
				'capability_type' => 'post',
				'map_meta_cap'    => true,
			)
		);
	}

	/**
	 * Registered meta with sanitization and auth callbacks.
	 */
	public static function register_meta(): void {
		$service_meta = array(
			'_mo_duration' => 'integer',
			'_mo_price'    => 'string',
			'_mo_capacity' => 'integer',
		);
		foreach ( $service_meta as $key => $type ) {
			register_post_meta(
				'mo_service',
				$key,
				array(
					'type'              => $type,
					'single'            => true,
					'show_in_rest'      => true,
					'sanitize_callback' => 'integer' === $type ? 'absint' : 'sanitize_text_field',
					'auth_callback'     => static fn(): bool => current_user_can( 'edit_posts' ),
				)
			);
		}

		$booking_meta = array(
			'_mo_service_id', '_mo_customer_name', '_mo_customer_email', '_mo_date',
			'_mo_time', '_mo_guests', '_mo_status', '_mo_reference', '_mo_notes',
		);
		foreach ( $booking_meta as $key ) {
			register_post_meta(
				'mo_booking',
				$key,
				array(
					'type'              => in_array( $key, array( '_mo_service_id', '_mo_guests' ), true ) ? 'integer' : 'string',
					'single'            => true,
					'show_in_rest'      => false,
					'sanitize_callback' => in_array( $key, array( '_mo_service_id', '_mo_guests' ), true ) ? 'absint' : 'sanitize_text_field',
					'auth_callback'     => static fn(): bool => current_user_can( 'edit_posts' ),
				)
			);
		}
	}

	/**
	 * Gutenberg block. Server-rendered so shortcode and block share one form.
	 */
	public static function register_block(): void {
		register_block_type(
			MO_BOOKING_DIR . 'blocks/booking-form',
			array(
				'render_callback' => array( Booking_Form::class, 'render_block' ),
			)
		);
	}

	/**
	 * Register assets; they are enqueued only when the form is rendered.
	 */
	public static function register_assets(): void {
		wp_register_style(
			'mo-booking-form',
			MO_BOOKING_URL . 'assets/css/booking.css',
			array(),
			MO_BOOKING_VERSION
		);
		wp_register_script(
			'mo-booking-form',
			MO_BOOKING_URL . 'assets/js/booking.js',
			array(),
			MO_BOOKING_VERSION,
			true
		);
		wp_localize_script(
			'mo-booking-form',
			'moBooking',
			array(
				'restUrl' => esc_url_raw( rest_url( 'mo-booking/v1/availability' ) ),
				'i18n'    => array(
					'checking'  => __( 'Checking availability…', 'mo-booking-dashboard' ),
					'available' => __( 'Places available for the selected time.', 'mo-booking-dashboard' ),
					'full'      => __( 'This time is fully booked. Please choose another time.', 'mo-booking-dashboard' ),
					'closed'    => __( 'We are closed on the selected day.', 'mo-booking-dashboard' ),
				),
			)
		);
	}

	/**
	 * Settings submenu under Bookings.
	 */
	public static function settings_menu(): void {
		add_submenu_page(
			'edit.php?post_type=mo_booking',
			__( 'Booking Settings', 'mo-booking-dashboard' ),
			__( 'Settings', 'mo-booking-dashboard' ),
			'manage_options',
			'mo-booking-settings',
			array( self::class, 'render_settings_page' )
		);
	}

	/**
	 * Register the settings group.
	 */
	public static function register_settings(): void {
		register_setting(
			'mo_booking_settings_group',
			self::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( self::class, 'sanitize_settings' ),
				'default'           => self::defaults(),
			)
		);
	}

	/**
	 * Sanitize all settings.
	 *
	 * @param mixed $input Raw input.
	 * @return array<string,mixed>
	 */
	public static function sanitize_settings( $input ): array {
		$input    = is_array( $input ) ? $input : array();
		$defaults = self::defaults();

		$open  = sanitize_text_field( $input['open_time'] ?? $defaults['open_time'] );
		$close = sanitize_text_field( $input['close_time'] ?? $defaults['close_time'] );
		if ( null === Booking_Logic::time_to_minutes( $open ) ) {
			$open = $defaults['open_time'];
		}
		if ( null === Booking_Logic::time_to_minutes( $close ) ) {
			$close = $defaults['close_time'];
		}

		$closed = array();
		foreach ( (array) ( $input['closed_weekdays'] ?? array() ) as $weekday ) {
			$weekday = (int) $weekday;
			if ( $weekday >= 0 && $weekday <= 6 ) {
				$closed[] = $weekday;
			}
		}

		return array(
			'business_name'       => sanitize_text_field( $input['business_name'] ?? $defaults['business_name'] ),
			'open_time'           => $open,
			'close_time'          => $close,
			'slot_duration'       => max( 5, min( 240, absint( $input['slot_duration'] ?? 30 ) ) ),
			'default_capacity'    => max( 1, min( 500, absint( $input['default_capacity'] ?? 8 ) ) ),
			'closed_weekdays'     => array_values( array_unique( $closed ) ),
			'email_notifications' => empty( $input['email_notifications'] ) ? 0 : 1,
			'admin_email'         => sanitize_email( $input['admin_email'] ?? $defaults['admin_email'] ),
			'webhook_url'         => esc_url_raw( $input['webhook_url'] ?? '' ),
			'delete_on_uninstall' => empty( $input['delete_on_uninstall'] ) ? 0 : 1,
		);
	}

	/**
	 * Render settings page.
	 */
	public static function render_settings_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'mo-booking-dashboard' ) );
		}
		$settings = self::settings();
		$weekdays = array(
			__( 'Sunday', 'mo-booking-dashboard' ),
			__( 'Monday', 'mo-booking-dashboard' ),
			__( 'Tuesday', 'mo-booking-dashboard' ),
			__( 'Wednesday', 'mo-booking-dashboard' ),
			__( 'Thursday', 'mo-booking-dashboard' ),
			__( 'Friday', 'mo-booking-dashboard' ),
			__( 'Saturday', 'mo-booking-dashboard' ),
		);
		?>
		<div class="wrap">
			<h1><?php echo esc_html__( 'Booking Settings', 'mo-booking-dashboard' ); ?></h1>
			<form method="post" action="options.php">
				<?php settings_fields( 'mo_booking_settings_group' ); ?>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="mo-business-name"><?php echo esc_html__( 'Business name', 'mo-booking-dashboard' ); ?></label></th>
						<td><input id="mo-business-name" class="regular-text" name="<?php echo esc_attr( self::OPTION ); ?>[business_name]" value="<?php echo esc_attr( $settings['business_name'] ); ?>"></td>
					</tr>
					<tr>
						<th scope="row"><?php echo esc_html__( 'Business hours', 'mo-booking-dashboard' ); ?></th>
						<td>
							<label><?php echo esc_html__( 'Open', 'mo-booking-dashboard' ); ?> <input type="time" name="<?php echo esc_attr( self::OPTION ); ?>[open_time]" value="<?php echo esc_attr( $settings['open_time'] ); ?>"></label>
							<label><?php echo esc_html__( 'Close', 'mo-booking-dashboard' ); ?> <input type="time" name="<?php echo esc_attr( self::OPTION ); ?>[close_time]" value="<?php echo esc_attr( $settings['close_time'] ); ?>"></label>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="mo-slot-duration"><?php echo esc_html__( 'Slot duration (minutes)', 'mo-booking-dashboard' ); ?></label></th>
						<td><input id="mo-slot-duration" type="number" min="5" max="240" step="5" name="<?php echo esc_attr( self::OPTION ); ?>[slot_duration]" value="<?php echo esc_attr( (string) $settings['slot_duration'] ); ?>"></td>
					</tr>
					<tr>
						<th scope="row"><label for="mo-default-capacity"><?php echo esc_html__( 'Default capacity', 'mo-booking-dashboard' ); ?></label></th>
						<td><input id="mo-default-capacity" type="number" min="1" max="500" name="<?php echo esc_attr( self::OPTION ); ?>[default_capacity]" value="<?php echo esc_attr( (string) $settings['default_capacity'] ); ?>"></td>
					</tr>
					<tr>
						<th scope="row"><?php echo esc_html__( 'Closed weekdays', 'mo-booking-dashboard' ); ?></th>
						<td>
							<?php foreach ( $weekdays as $index => $label ) : ?>
								<label style="margin-right:1em"><input type="checkbox" name="<?php echo esc_attr( self::OPTION ); ?>[closed_weekdays][]" value="<?php echo esc_attr( (string) $index ); ?>" <?php checked( in_array( $index, array_map( 'intval', (array) $settings['closed_weekdays'] ), true ) ); ?>> <?php echo esc_html( $label ); ?></label>
							<?php endforeach; ?>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php echo esc_html__( 'Email notifications', 'mo-booking-dashboard' ); ?></th>
						<td>
							<label><input type="checkbox" name="<?php echo esc_attr( self::OPTION ); ?>[email_notifications]" value="1" <?php checked( ! empty( $settings['email_notifications'] ) ); ?>> <?php echo esc_html__( 'Send customer confirmation and admin notification emails', 'mo-booking-dashboard' ); ?></label>
							<p><label><?php echo esc_html__( 'Admin email', 'mo-booking-dashboard' ); ?> <input type="email" class="regular-text" name="<?php echo esc_attr( self::OPTION ); ?>[admin_email]" value="<?php echo esc_attr( $settings['admin_email'] ); ?>"></label></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="mo-webhook-url"><?php echo esc_html__( 'Webhook URL', 'mo-booking-dashboard' ); ?></label></th>
						<td>
							<input id="mo-webhook-url" type="url" class="regular-text" name="<?php echo esc_attr( self::OPTION ); ?>[webhook_url]" value="<?php echo esc_attr( $settings['webhook_url'] ); ?>" placeholder="https://example.com/webhook">
							<p class="description"><?php echo esc_html__( 'Optional. A JSON event is sent on each new booking. Leave empty to disable.', 'mo-booking-dashboard' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php echo esc_html__( 'Uninstall', 'mo-booking-dashboard' ); ?></th>
						<td><label><input type="checkbox" name="<?php echo esc_attr( self::OPTION ); ?>[delete_on_uninstall]" value="1" <?php checked( ! empty( $settings['delete_on_uninstall'] ) ); ?>> <?php echo esc_html__( 'Delete plugin settings, services and bookings when uninstalling', 'mo-booking-dashboard' ); ?></label></td>
					</tr>
				</table>
				<?php submit_button(); ?>
			</form>
		</div>
		<?php
	}
}
