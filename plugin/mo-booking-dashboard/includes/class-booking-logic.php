<?php
/**
 * Pure booking logic: availability, validation and reference codes.
 *
 * This class intentionally has no WordPress dependencies so the core rules can
 * be unit tested without bootstrapping WordPress.
 *
 * @package MoBookingDashboard
 */

declare(strict_types=1);

namespace MoBookingDashboard;

if ( ! defined( 'ABSPATH' ) && ! defined( 'MO_BOOKING_TESTING' ) ) {
	exit;
}

/**
 * Stateless helpers for booking rules.
 */
final class Booking_Logic {

	/**
	 * Generate a human-friendly booking reference, e.g. MO-20261224-8F3K2.
	 *
	 * @param string $date     Booking date in Y-m-d format.
	 * @param string $entropy  Random/unique entropy supplied by the caller.
	 */
	public static function reference_code( string $date, string $entropy ): string {
		$compact_date = preg_replace( '/[^0-9]/', '', $date );
		$compact_date = substr( (string) $compact_date, 0, 8 );
		$hash         = strtoupper( substr( hash( 'sha256', $date . '|' . $entropy ), 0, 5 ) );
		$hash         = strtr( $hash, array( '0' => '8', '1' => '7', 'O' => '9', 'I' => '6' ) );

		return 'MO-' . $compact_date . '-' . $hash;
	}

	/**
	 * Convert HH:MM to minutes after midnight. Returns null when invalid.
	 */
	public static function time_to_minutes( string $time ): ?int {
		if ( ! preg_match( '/^([01]\d|2[0-3]):([0-5]\d)$/', $time, $matches ) ) {
			return null;
		}

		return ( (int) $matches[1] * 60 ) + (int) $matches[2];
	}

	/**
	 * Convert minutes after midnight to HH:MM.
	 */
	public static function minutes_to_time( int $minutes ): string {
		$minutes = max( 0, min( 1439, $minutes ) );
		return sprintf( '%02d:%02d', intdiv( $minutes, 60 ), $minutes % 60 );
	}

	/**
	 * Whether two time ranges overlap. End times are exclusive, so a booking
	 * ending at 10:00 does not block another starting at 10:00.
	 */
	public static function ranges_overlap( int $start_a, int $end_a, int $start_b, int $end_b ): bool {
		return $start_a < $end_b && $start_b < $end_a;
	}

	/**
	 * Calculate remaining capacity for a requested slot.
	 *
	 * @param array<int,array{start:int,end:int,guests:int,status:string}> $existing Existing bookings in minutes.
	 */
	public static function remaining_capacity( int $capacity, int $start, int $end, array $existing ): int {
		$booked = 0;

		foreach ( $existing as $booking ) {
			if ( ! in_array( $booking['status'], array( 'pending', 'confirmed' ), true ) ) {
				continue;
			}
			if ( self::ranges_overlap( $start, $end, (int) $booking['start'], (int) $booking['end'] ) ) {
				$booked += max( 0, (int) $booking['guests'] );
			}
		}

		return max( 0, $capacity - $booked );
	}

	/**
	 * Build available slots for a day.
	 *
	 * @param array{open:string,close:string,slot_duration:int,service_duration:int,capacity:int,closed:bool} $settings Day settings.
	 * @param array<int,array{start:int,end:int,guests:int,status:string}>                                      $existing Existing bookings.
	 * @return array<int,array{time:string,end:string,remaining:int,available:bool}>
	 */
	public static function available_slots( array $settings, array $existing ): array {
		if ( ! empty( $settings['closed'] ) ) {
			return array();
		}

		$open             = self::time_to_minutes( (string) $settings['open'] );
		$close            = self::time_to_minutes( (string) $settings['close'] );
		$slot_duration    = max( 5, (int) $settings['slot_duration'] );
		$service_duration = max( 5, (int) $settings['service_duration'] );
		$capacity         = max( 1, (int) $settings['capacity'] );

		if ( null === $open || null === $close || $close <= $open ) {
			return array();
		}

		$slots = array();
		for ( $start = $open; $start + $service_duration <= $close; $start += $slot_duration ) {
			$end       = $start + $service_duration;
			$remaining = self::remaining_capacity( $capacity, $start, $end, $existing );
			$slots[]   = array(
				'time'      => self::minutes_to_time( $start ),
				'end'       => self::minutes_to_time( $end ),
				'remaining' => $remaining,
				'available' => $remaining > 0,
			);
		}

		return $slots;
	}

	/**
	 * Validate a booking request without WordPress.
	 *
	 * @param array<string,mixed> $input   Sanitized input: name,email,date,time,guests.
	 * @param array<string,mixed> $context Context: today,closed_weekdays,open,close,service_duration,capacity,existing.
	 * @return array<int,string> Error codes. Empty array means valid.
	 */
	public static function validate_request( array $input, array $context ): array {
		$errors = array();

		$name   = trim( (string) ( $input['name'] ?? '' ) );
		$email  = trim( (string) ( $input['email'] ?? '' ) );
		$date   = (string) ( $input['date'] ?? '' );
		$time   = (string) ( $input['time'] ?? '' );
		$guests = (int) ( $input['guests'] ?? 0 );

		if ( strlen( $name ) < 2 ) {
			$errors[] = 'invalid_name';
		}
		if ( ! filter_var( $email, FILTER_VALIDATE_EMAIL ) ) {
			$errors[] = 'invalid_email';
		}

		$date_object = \DateTimeImmutable::createFromFormat( '!Y-m-d', $date );
		if ( false === $date_object || $date_object->format( 'Y-m-d' ) !== $date ) {
			$errors[] = 'invalid_date';
			return $errors;
		}

		$today = (string) ( $context['today'] ?? gmdate( 'Y-m-d' ) );
		if ( $date < $today ) {
			$errors[] = 'date_in_past';
		}

		$weekday         = (int) $date_object->format( 'w' );
		$closed_weekdays = array_map( 'intval', (array) ( $context['closed_weekdays'] ?? array() ) );
		if ( in_array( $weekday, $closed_weekdays, true ) ) {
			$errors[] = 'closed_day';
		}

		$start = self::time_to_minutes( $time );
		$open  = self::time_to_minutes( (string) ( $context['open'] ?? '09:00' ) );
		$close = self::time_to_minutes( (string) ( $context['close'] ?? '18:00' ) );
		if ( null === $start || null === $open || null === $close ) {
			$errors[] = 'invalid_time';
			return $errors;
		}

		$duration = max( 5, (int) ( $context['service_duration'] ?? 60 ) );
		$end      = $start + $duration;
		if ( $start < $open || $end > $close ) {
			$errors[] = 'outside_business_hours';
		}

		$capacity = max( 1, (int) ( $context['capacity'] ?? 1 ) );
		if ( $guests < 1 || $guests > $capacity ) {
			$errors[] = 'invalid_guests';
		} else {
			$remaining = self::remaining_capacity( $capacity, $start, $end, (array) ( $context['existing'] ?? array() ) );
			if ( $guests > $remaining ) {
				$errors[] = 'capacity_exceeded';
			}
		}

		return array_values( array_unique( $errors ) );
	}
}
