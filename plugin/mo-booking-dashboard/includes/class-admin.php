<?php
/**
 * Admin dashboard: meta boxes, list columns, filters, CSV export, widget.
 *
 * @package MoBookingDashboard
 */

declare(strict_types=1);

namespace MoBookingDashboard;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Booking management screens for staff.
 */
final class Admin {

	/**
	 * Hook admin features.
	 */
	public static function init(): void {
		add_action( 'add_meta_boxes', array( self::class, 'meta_boxes' ) );
		add_action( 'save_post_mo_service', array( self::class, 'save_service' ) );
		add_action( 'save_post_mo_booking', array( self::class, 'save_booking' ) );
		add_filter( 'manage_mo_booking_posts_columns', array( self::class, 'booking_columns' ) );
		add_action( 'manage_mo_booking_posts_custom_column', array( self::class, 'booking_column_content' ), 10, 2 );
		add_filter( 'manage_edit-mo_booking_sortable_columns', array( self::class, 'sortable_columns' ) );
		add_action( 'restrict_manage_posts', array( self::class, 'list_filters' ) );
		add_action( 'pre_get_posts', array( self::class, 'apply_list_filters' ) );
		add_action( 'admin_post_mo_export_bookings', array( self::class, 'export_csv' ) );
		add_action( 'wp_dashboard_setup', array( self::class, 'dashboard_widget' ) );
		add_action( 'admin_notices', array( self::class, 'export_button_notice' ) );
	}

	/**
	 * Register meta boxes.
	 */
	public static function meta_boxes(): void {
		add_meta_box( 'mo-service-details', __( 'Service Details', 'mo-booking-dashboard' ), array( self::class, 'service_meta_box' ), 'mo_service', 'side', 'high' );
		add_meta_box( 'mo-booking-details', __( 'Booking Details', 'mo-booking-dashboard' ), array( self::class, 'booking_meta_box' ), 'mo_booking', 'normal', 'high' );
	}

	/**
	 * Service meta box.
	 */
	public static function service_meta_box( \WP_Post $post ): void {
		wp_nonce_field( 'mo_save_service', 'mo_service_nonce' );
		$duration = absint( get_post_meta( $post->ID, '_mo_duration', true ) ) ?: 60;
		$price    = sanitize_text_field( (string) get_post_meta( $post->ID, '_mo_price', true ) );
		$capacity = absint( get_post_meta( $post->ID, '_mo_capacity', true ) ) ?: absint( Plugin::settings()['default_capacity'] );
		?>
		<p><label for="mo-duration"><?php echo esc_html__( 'Duration (minutes)', 'mo-booking-dashboard' ); ?></label><br>
		<input id="mo-duration" type="number" min="5" step="5" name="mo_duration" value="<?php echo esc_attr( (string) $duration ); ?>"></p>
		<p><label for="mo-price"><?php echo esc_html__( 'Price (EUR)', 'mo-booking-dashboard' ); ?></label><br>
		<input id="mo-price" type="text" inputmode="decimal" name="mo_price" value="<?php echo esc_attr( $price ); ?>" placeholder="39.00"></p>
		<p><label for="mo-capacity"><?php echo esc_html__( 'Capacity per slot', 'mo-booking-dashboard' ); ?></label><br>
		<input id="mo-capacity" type="number" min="1" name="mo_capacity" value="<?php echo esc_attr( (string) $capacity ); ?>"></p>
		<?php
	}

	/**
	 * Save service meta with nonce + capability checks.
	 */
	public static function save_service( int $post_id ): void {
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}
		if ( ! isset( $_POST['mo_service_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['mo_service_nonce'] ) ), 'mo_save_service' ) ) {
			return;
		}
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		update_post_meta( $post_id, '_mo_duration', max( 5, absint( $_POST['mo_duration'] ?? 60 ) ) );
		update_post_meta( $post_id, '_mo_price', sanitize_text_field( wp_unslash( $_POST['mo_price'] ?? '' ) ) );
		update_post_meta( $post_id, '_mo_capacity', max( 1, absint( $_POST['mo_capacity'] ?? 1 ) ) );
	}

	/**
	 * Booking meta box with status workflow.
	 */
	public static function booking_meta_box( \WP_Post $post ): void {
		wp_nonce_field( 'mo_save_booking', 'mo_booking_admin_nonce' );
		$service_id = absint( get_post_meta( $post->ID, '_mo_service_id', true ) );
		$status     = sanitize_key( (string) get_post_meta( $post->ID, '_mo_status', true ) ) ?: 'pending';
		$fields     = array(
			'_mo_reference'      => __( 'Reference', 'mo-booking-dashboard' ),
			'_mo_customer_name'  => __( 'Customer', 'mo-booking-dashboard' ),
			'_mo_customer_email' => __( 'Email', 'mo-booking-dashboard' ),
			'_mo_date'           => __( 'Date', 'mo-booking-dashboard' ),
			'_mo_time'           => __( 'Time', 'mo-booking-dashboard' ),
			'_mo_guests'         => __( 'Guests', 'mo-booking-dashboard' ),
		);
		?>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><?php echo esc_html__( 'Service', 'mo-booking-dashboard' ); ?></th>
				<td><?php echo esc_html( $service_id ? get_the_title( $service_id ) : '—' ); ?></td>
			</tr>
			<?php foreach ( $fields as $key => $label ) : ?>
				<tr>
					<th scope="row"><?php echo esc_html( $label ); ?></th>
					<td><?php echo esc_html( (string) get_post_meta( $post->ID, $key, true ) ); ?></td>
				</tr>
			<?php endforeach; ?>
			<tr>
				<th scope="row"><label for="mo-status"><?php echo esc_html__( 'Status', 'mo-booking-dashboard' ); ?></label></th>
				<td>
					<select id="mo-status" name="mo_status">
						<option value="pending" <?php selected( $status, 'pending' ); ?>><?php echo esc_html__( 'Pending', 'mo-booking-dashboard' ); ?></option>
						<option value="confirmed" <?php selected( $status, 'confirmed' ); ?>><?php echo esc_html__( 'Confirmed', 'mo-booking-dashboard' ); ?></option>
						<option value="cancelled" <?php selected( $status, 'cancelled' ); ?>><?php echo esc_html__( 'Cancelled', 'mo-booking-dashboard' ); ?></option>
					</select>
					<p class="description"><?php echo esc_html__( 'Cancelled bookings release capacity immediately.', 'mo-booking-dashboard' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php echo esc_html__( 'Notes', 'mo-booking-dashboard' ); ?></th>
				<td><?php echo esc_html( (string) get_post_meta( $post->ID, '_mo_notes', true ) ); ?></td>
			</tr>
		</table>
		<?php
	}

	/**
	 * Save booking status.
	 */
	public static function save_booking( int $post_id ): void {
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}
		if ( ! isset( $_POST['mo_booking_admin_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['mo_booking_admin_nonce'] ) ), 'mo_save_booking' ) ) {
			return;
		}
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		$status = isset( $_POST['mo_status'] ) ? sanitize_key( wp_unslash( $_POST['mo_status'] ) ) : 'pending';
		if ( ! in_array( $status, array( 'pending', 'confirmed', 'cancelled' ), true ) ) {
			$status = 'pending';
		}
		update_post_meta( $post_id, '_mo_status', $status );
		do_action( 'mo_booking_status_changed', $post_id, $status );
	}

	/**
	 * Booking list columns.
	 *
	 * @param array<string,string> $columns Existing columns.
	 * @return array<string,string>
	 */
	public static function booking_columns( array $columns ): array {
		return array(
			'cb'          => $columns['cb'] ?? '<input type="checkbox">',
			'title'       => __( 'Booking', 'mo-booking-dashboard' ),
			'mo_reference' => __( 'Reference', 'mo-booking-dashboard' ),
			'mo_service'  => __( 'Service', 'mo-booking-dashboard' ),
			'mo_customer' => __( 'Customer', 'mo-booking-dashboard' ),
			'mo_when'     => __( 'Date / Time', 'mo-booking-dashboard' ),
			'mo_guests'   => __( 'Guests', 'mo-booking-dashboard' ),
			'mo_status'   => __( 'Status', 'mo-booking-dashboard' ),
		);
	}

	/**
	 * Booking column content. All output escaped.
	 */
	public static function booking_column_content( string $column, int $post_id ): void {
		switch ( $column ) {
			case 'mo_reference':
				echo esc_html( (string) get_post_meta( $post_id, '_mo_reference', true ) );
				break;
			case 'mo_service':
				$service_id = absint( get_post_meta( $post_id, '_mo_service_id', true ) );
				echo esc_html( $service_id ? get_the_title( $service_id ) : '—' );
				break;
			case 'mo_customer':
				echo esc_html( (string) get_post_meta( $post_id, '_mo_customer_name', true ) );
				echo '<br><span class="description">' . esc_html( (string) get_post_meta( $post_id, '_mo_customer_email', true ) ) . '</span>';
				break;
			case 'mo_when':
				echo esc_html( (string) get_post_meta( $post_id, '_mo_date', true ) . ' ' . (string) get_post_meta( $post_id, '_mo_time', true ) );
				break;
			case 'mo_guests':
				echo esc_html( (string) absint( get_post_meta( $post_id, '_mo_guests', true ) ) );
				break;
			case 'mo_status':
				$status = sanitize_key( (string) get_post_meta( $post_id, '_mo_status', true ) ) ?: 'pending';
				echo '<span class="mo-status mo-status--' . esc_attr( $status ) . '">' . esc_html( ucfirst( $status ) ) . '</span>';
				break;
		}
	}

	/**
	 * Sortable booking columns.
	 *
	 * @param array<string,string> $columns Existing sortable columns.
	 * @return array<string,string>
	 */
	public static function sortable_columns( array $columns ): array {
		$columns['mo_when']   = 'mo_date';
		$columns['mo_status'] = 'mo_status';
		return $columns;
	}

	/**
	 * Date/status/service filters above the booking list.
	 */
	public static function list_filters( string $post_type ): void {
		if ( 'mo_booking' !== $post_type || ! current_user_can( 'edit_posts' ) ) {
			return;
		}
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Admin list filters are read-only.
		$date    = isset( $_GET['mo_filter_date'] ) ? sanitize_text_field( wp_unslash( $_GET['mo_filter_date'] ) ) : '';
		$status  = isset( $_GET['mo_filter_status'] ) ? sanitize_key( wp_unslash( $_GET['mo_filter_status'] ) ) : '';
		$service = isset( $_GET['mo_filter_service'] ) ? absint( $_GET['mo_filter_service'] ) : 0;
		// phpcs:enable
		$services = get_posts( array( 'post_type' => 'mo_service', 'posts_per_page' => 100, 'post_status' => 'any' ) );
		?>
		<input type="date" name="mo_filter_date" value="<?php echo esc_attr( $date ); ?>" aria-label="<?php echo esc_attr__( 'Filter by date', 'mo-booking-dashboard' ); ?>">
		<select name="mo_filter_status" aria-label="<?php echo esc_attr__( 'Filter by status', 'mo-booking-dashboard' ); ?>">
			<option value=""><?php echo esc_html__( 'All statuses', 'mo-booking-dashboard' ); ?></option>
			<option value="pending" <?php selected( $status, 'pending' ); ?>><?php echo esc_html__( 'Pending', 'mo-booking-dashboard' ); ?></option>
			<option value="confirmed" <?php selected( $status, 'confirmed' ); ?>><?php echo esc_html__( 'Confirmed', 'mo-booking-dashboard' ); ?></option>
			<option value="cancelled" <?php selected( $status, 'cancelled' ); ?>><?php echo esc_html__( 'Cancelled', 'mo-booking-dashboard' ); ?></option>
		</select>
		<select name="mo_filter_service" aria-label="<?php echo esc_attr__( 'Filter by service', 'mo-booking-dashboard' ); ?>">
			<option value="0"><?php echo esc_html__( 'All services', 'mo-booking-dashboard' ); ?></option>
			<?php foreach ( $services as $item ) : ?>
				<option value="<?php echo esc_attr( (string) $item->ID ); ?>" <?php selected( $service, $item->ID ); ?>><?php echo esc_html( $item->post_title ); ?></option>
			<?php endforeach; ?>
		</select>
		<?php
	}

	/**
	 * Apply admin list filters and sorting.
	 */
	public static function apply_list_filters( \WP_Query $query ): void {
		if ( ! is_admin() || ! $query->is_main_query() || 'mo_booking' !== $query->get( 'post_type' ) ) {
			return;
		}
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Admin list filters are read-only.
		$meta_query = array( 'relation' => 'AND' );
		if ( ! empty( $_GET['mo_filter_date'] ) ) {
			$meta_query[] = array( 'key' => '_mo_date', 'value' => sanitize_text_field( wp_unslash( $_GET['mo_filter_date'] ) ), 'compare' => '=' );
		}
		if ( ! empty( $_GET['mo_filter_status'] ) ) {
			$meta_query[] = array( 'key' => '_mo_status', 'value' => sanitize_key( wp_unslash( $_GET['mo_filter_status'] ) ), 'compare' => '=' );
		}
		if ( ! empty( $_GET['mo_filter_service'] ) ) {
			$meta_query[] = array( 'key' => '_mo_service_id', 'value' => absint( $_GET['mo_filter_service'] ), 'compare' => '=' );
		}
		// phpcs:enable
		if ( count( $meta_query ) > 1 ) {
			$query->set( 'meta_query', $meta_query ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Admin booking filters.
		}
		if ( 'mo_date' === $query->get( 'orderby' ) ) {
			$query->set( 'meta_key', '_mo_date' ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Admin sorting.
			$query->set( 'orderby', 'meta_value' );
		}
		if ( 'mo_status' === $query->get( 'orderby' ) ) {
			$query->set( 'meta_key', '_mo_status' ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Admin sorting.
			$query->set( 'orderby', 'meta_value' );
		}
	}

	/**
	 * CSV export button on the booking list screen.
	 */
	public static function export_button_notice(): void {
		$screen = get_current_screen();
		if ( ! $screen || 'edit-mo_booking' !== $screen->id || ! current_user_can( 'edit_posts' ) ) {
			return;
		}
		$url = wp_nonce_url( admin_url( 'admin-post.php?action=mo_export_bookings' ), 'mo_export_bookings' );
		echo '<div class="notice notice-info"><p><a class="button" href="' . esc_url( $url ) . '">' . esc_html__( 'Export bookings as CSV', 'mo-booking-dashboard' ) . '</a></p></div>';
	}

	/**
	 * Capability + nonce protected CSV export.
	 */
	public static function export_csv(): void {
		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_die( esc_html__( 'You do not have permission to export bookings.', 'mo-booking-dashboard' ) );
		}
		check_admin_referer( 'mo_export_bookings' );

		$bookings = get_posts(
			array(
				'post_type'      => 'mo_booking',
				'post_status'    => 'private',
				'posts_per_page' => 1000,
				'orderby'        => 'date',
				'order'          => 'DESC',
			)
		);

		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename=bookings-' . gmdate( 'Y-m-d' ) . '.csv' );
		$output = fopen( 'php://output', 'w' );
		if ( false === $output ) {
			exit;
		}
		fputcsv( $output, array( 'reference', 'service', 'customer', 'email', 'date', 'time', 'guests', 'status', 'notes' ) );
		foreach ( $bookings as $booking ) {
			$service_id = absint( get_post_meta( $booking->ID, '_mo_service_id', true ) );
			fputcsv(
				$output,
				array(
					(string) get_post_meta( $booking->ID, '_mo_reference', true ),
					$service_id ? get_the_title( $service_id ) : '',
					(string) get_post_meta( $booking->ID, '_mo_customer_name', true ),
					(string) get_post_meta( $booking->ID, '_mo_customer_email', true ),
					(string) get_post_meta( $booking->ID, '_mo_date', true ),
					(string) get_post_meta( $booking->ID, '_mo_time', true ),
					absint( get_post_meta( $booking->ID, '_mo_guests', true ) ),
					(string) get_post_meta( $booking->ID, '_mo_status', true ),
					(string) get_post_meta( $booking->ID, '_mo_notes', true ),
				)
			);
		}
		fclose( $output ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- CSV stream.
		exit;
	}

	/**
	 * Dashboard widget with upcoming bookings.
	 */
	public static function dashboard_widget(): void {
		if ( ! current_user_can( 'edit_posts' ) ) {
			return;
		}
		wp_add_dashboard_widget( 'mo_upcoming_bookings', __( 'Upcoming Bookings', 'mo-booking-dashboard' ), array( self::class, 'render_dashboard_widget' ) );
	}

	/**
	 * Render upcoming bookings widget.
	 */
	public static function render_dashboard_widget(): void {
		$bookings = get_posts(
			array(
				'post_type'      => 'mo_booking',
				'post_status'    => 'private',
				'posts_per_page' => 8,
				'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Dashboard upcoming list.
					array(
						'key'     => '_mo_date',
						'value'   => current_time( 'Y-m-d' ),
						'compare' => '>=',
						'type'    => 'DATE',
					),
					array(
						'key'     => '_mo_status',
						'value'   => array( 'pending', 'confirmed' ),
						'compare' => 'IN',
					),
				),
				'meta_key'       => '_mo_date', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Dashboard sorting.
				'orderby'        => 'meta_value',
				'order'          => 'ASC',
			)
		);

		if ( empty( $bookings ) ) {
			echo '<p>' . esc_html__( 'No upcoming bookings.', 'mo-booking-dashboard' ) . '</p>';
			return;
		}
		echo '<ul>';
		foreach ( $bookings as $booking ) {
			$service_id = absint( get_post_meta( $booking->ID, '_mo_service_id', true ) );
			echo '<li><strong>' . esc_html( (string) get_post_meta( $booking->ID, '_mo_date', true ) . ' ' . (string) get_post_meta( $booking->ID, '_mo_time', true ) ) . '</strong> — ';
			echo esc_html( $service_id ? get_the_title( $service_id ) : '' ) . ' · ';
			echo esc_html( (string) get_post_meta( $booking->ID, '_mo_customer_name', true ) ) . ' · ';
			echo esc_html( ucfirst( (string) get_post_meta( $booking->ID, '_mo_status', true ) ) ) . '</li>';
		}
		echo '</ul>';
		echo '<p><a href="' . esc_url( admin_url( 'edit.php?post_type=mo_booking' ) ) . '">' . esc_html__( 'Manage all bookings', 'mo-booking-dashboard' ) . '</a></p>';
	}
}
