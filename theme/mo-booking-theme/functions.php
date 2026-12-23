<?php
/**
 * MO Booking Theme setup.
 *
 * @package MoBookingTheme
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action(
	'after_setup_theme',
	static function (): void {
		load_theme_textdomain( 'mo-booking-theme', get_template_directory() . '/languages' );
		add_theme_support( 'title-tag' );
		add_theme_support( 'post-thumbnails' );
		add_theme_support( 'responsive-embeds' );
		add_theme_support( 'editor-styles' );
		register_block_pattern_category(
			'mo-booking',
			array( 'label' => __( 'MO Booking', 'mo-booking-theme' ) )
		);
	}
);

add_action(
	'wp_enqueue_scripts',
	static function (): void {
		wp_enqueue_style( 'mo-booking-theme', get_stylesheet_uri(), array(), '1.0.0' );
	}
);
