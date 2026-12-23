<?php
declare(strict_types=1);

define( 'MO_BOOKING_TESTING', true );
require_once dirname( __DIR__ ) . '/plugin/mo-booking-dashboard/includes/class-booking-logic.php';

use MoBookingDashboard\Booking_Logic;
use PHPUnit\Framework\TestCase;

final class BookingLogicTest extends TestCase {

	public function test_reference_code_is_stable_and_readable(): void {
		$code = Booking_Logic::reference_code( '2026-12-24', 'entropy-123' );
		self::assertMatchesRegularExpression( '/^MO-20261224-[A-Z0-9]{5}$/', $code );
		self::assertSame( $code, Booking_Logic::reference_code( '2026-12-24', 'entropy-123' ) );
	}

	public function test_adjacent_bookings_do_not_overlap(): void {
		self::assertFalse( Booking_Logic::ranges_overlap( 540, 600, 600, 660 ) );
		self::assertTrue( Booking_Logic::ranges_overlap( 540, 601, 600, 660 ) );
	}

	public function test_remaining_capacity_ignores_cancelled_bookings(): void {
		$existing = array(
			array( 'start' => 540, 'end' => 600, 'guests' => 3, 'status' => 'confirmed' ),
			array( 'start' => 540, 'end' => 600, 'guests' => 4, 'status' => 'cancelled' ),
			array( 'start' => 600, 'end' => 660, 'guests' => 8, 'status' => 'confirmed' ),
		);
		self::assertSame( 5, Booking_Logic::remaining_capacity( 8, 540, 600, $existing ) );
	}

	public function test_available_slots_respect_duration_and_close_time(): void {
		$slots = Booking_Logic::available_slots(
			array(
				'open'             => '09:00',
				'close'            => '11:00',
				'slot_duration'    => 30,
				'service_duration' => 45,
				'capacity'         => 2,
				'closed'           => false,
			),
			array()
		);
		self::assertSame( array( '09:00', '09:30', '10:00' ), array_column( $slots, 'time' ) );
		self::assertSame( '10:45', $slots[2]['end'] );
	}

	public function test_validation_rejects_closed_day_and_capacity_overflow(): void {
		$errors = Booking_Logic::validate_request(
			array(
				'name'   => 'Mo',
				'email'  => 'mo@example.com',
				'date'   => '2026-12-27', // Sunday.
				'time'   => '10:00',
				'guests' => 3,
			),
			array(
				'today'            => '2026-12-23',
				'closed_weekdays'  => array( 0 ),
				'open'             => '09:00',
				'close'            => '18:00',
				'service_duration' => 60,
				'capacity'         => 4,
				'existing'         => array(
					array( 'start' => 600, 'end' => 660, 'guests' => 2, 'status' => 'confirmed' ),
				),
			)
		);
		self::assertContains( 'closed_day', $errors );
		self::assertContains( 'capacity_exceeded', $errors );
	}

	public function test_validation_accepts_available_booking(): void {
		$errors = Booking_Logic::validate_request(
			array(
				'name'   => 'Mohamed Eleiwa',
				'email'  => 'mo@example.com',
				'date'   => '2026-12-24',
				'time'   => '10:00',
				'guests' => 2,
			),
			array(
				'today'            => '2026-12-23',
				'closed_weekdays'  => array( 0 ),
				'open'             => '09:00',
				'close'            => '18:00',
				'service_duration' => 60,
				'capacity'         => 4,
				'existing'         => array(),
			)
		);
		self::assertSame( array(), $errors );
	}
}
