#!/usr/bin/env sh
set -eu

# Run inside the WP-CLI container after WordPress is installed:
# docker compose --profile tools run --rm wpcli eval-file /scripts/seed.php
# This shell wrapper is kept for hosts that already have WP-CLI available.

wp plugin activate mo-booking-dashboard
wp theme activate mo-booking-theme
wp rewrite structure '/%postname%/' --hard

if ! wp post list --post_type=page --name=booking --field=ID | grep -q '[0-9]'; then
  BOOKING_ID=$(wp post create --post_type=page --post_status=publish --post_title='Booking' --post_name='booking' --post_content='<!-- wp:mo-booking/booking-form /-->' --porcelain)
  wp post meta update "$BOOKING_ID" _wp_page_template page-booking
fi

wp option update blogname 'MO Booking Studio'
wp option update blogdescription 'Salon, clinic and restaurant bookings in WordPress'
wp rewrite flush --hard
wp post list --post_type=mo_service --fields=ID,post_title,post_status
