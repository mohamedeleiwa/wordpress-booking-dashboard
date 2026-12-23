<?php
/**
 * Title: Services Grid
 * Slug: mo-booking-theme/services
 * Categories: mo-booking
 * Description: Services Grid pattern for the MO Booking Theme.
 *
 * @package MoBookingTheme
 */
?>
<!-- wp:group {"align":"wide","layout":{"type":"constrained"}} --><div class="wp-block-group alignwide"><!-- wp:heading {"level":2,"fontSize":"x-large"} --><h2 class="wp-block-heading has-x-large-font-size">Services</h2><!-- /wp:heading --><!-- wp:query {"query":{"perPage":6,"postType":"mo_service","order":"asc","orderBy":"title"}} --><div class="wp-block-query"><!-- wp:post-template {"layout":{"type":"grid","columnCount":3}} --><!-- wp:group {"className":"mo-service-card"} --><div class="wp-block-group mo-service-card"><!-- wp:post-title {"level":3,"isLink":true} /--><!-- wp:post-excerpt /--><!-- wp:read-more {"content":"Book service"} /--></div><!-- /wp:group --><!-- /wp:post-template --></div><!-- /wp:query --></div><!-- /wp:group -->
