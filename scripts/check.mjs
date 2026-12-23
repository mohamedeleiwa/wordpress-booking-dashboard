import { readFileSync, existsSync, readdirSync, statSync } from 'node:fs';
import { join, extname } from 'node:path';

const root = new URL('..', import.meta.url).pathname;
const requiredFiles = [
  'plugin/mo-booking-dashboard/mo-booking-dashboard.php',
  'plugin/mo-booking-dashboard/includes/class-booking-logic.php',
  'plugin/mo-booking-dashboard/includes/class-plugin.php',
  'plugin/mo-booking-dashboard/includes/class-booking-form.php',
  'plugin/mo-booking-dashboard/includes/class-admin.php',
  'plugin/mo-booking-dashboard/blocks/booking-form/block.json',
  'theme/mo-booking-theme/theme.json',
  'theme/mo-booking-theme/templates/front-page.html',
  'theme/mo-booking-theme/templates/archive-mo_service.html',
  'theme/mo-booking-theme/templates/single-mo_service.html',
  'theme/mo-booking-theme/templates/page-booking.html',
  'docker-compose.yml',
  'README.md',
];
const failures = [];
for (const file of requiredFiles) {
  if (!existsSync(join(root, file))) failures.push(`Missing ${file}`);
}

function walk(dir) {
  return readdirSync(dir).flatMap((name) => {
    const path = join(dir, name);
    return statSync(path).isDirectory() ? walk(path) : [path];
  });
}
const phpFiles = walk(join(root, 'plugin')).concat(walk(join(root, 'theme'))).filter((p) => extname(p) === '.php');
const php = phpFiles.map((p) => readFileSync(p, 'utf8')).join('\n');
const requiredPatterns = [
  ['custom service post type', /register_post_type\(\s*'mo_service'/],
  ['private booking post type', /register_post_type\(\s*'mo_booking'/],
  ['service taxonomy', /register_taxonomy\(\s*'mo_service_category'/],
  ['nonce verification', /wp_verify_nonce/],
  ['capability checks', /current_user_can/],
  ['sanitization', /sanitize_text_field|sanitize_email|absint/],
  ['escaping', /esc_html|esc_attr|esc_url/],
  ['REST availability route', /register_rest_route\([\s\S]*?\/availability/],
  ['explicit REST permission callback', /permission_callback/],
  ['Gutenberg block', /register_block_type/],
  ['shortcode', /add_shortcode\(\s*'mo_booking_form'/],
  ['CSV export', /mo_export_bookings/],
  ['rate limit transient', /get_transient|set_transient/],
  ['webhook', /wp_remote_post/],
  ['wp_mail notifications', /wp_mail/],
  ['dashboard widget', /wp_add_dashboard_widget/],
  ['uninstall cleanup', /delete_on_uninstall/],
];
for (const [label, pattern] of requiredPatterns) {
  if (!pattern.test(php)) failures.push(`Missing pattern: ${label}`);
}
const bookingTemplate = readFileSync(join(root, 'theme/mo-booking-theme/templates/page-booking.html'), 'utf8');
if (bookingTemplate.includes('wp:mo-booking/booking-form') && bookingTemplate.includes('wp:post-content')) {
  failures.push('Booking template must not hard-code the booking form and render post content (duplicate form)');
}
if (/echo\s+\$_(GET|POST|REQUEST|SERVER)/.test(php)) failures.push('Unsafe direct echo of superglobal found');
if (/jquery/i.test(readFileSync(join(root, 'plugin/mo-booking-dashboard/assets/js/booking.js'), 'utf8'))) {
  failures.push('Booking JS must not depend on jQuery');
}
for (const jsonFile of ['composer.json', 'theme/mo-booking-theme/theme.json', 'plugin/mo-booking-dashboard/blocks/booking-form/block.json', 'package.json']) {
  try { JSON.parse(readFileSync(join(root, jsonFile), 'utf8')); }
  catch (error) { failures.push(`Invalid JSON in ${jsonFile}: ${error.message}`); }
}

if (failures.length) {
  console.error('Static checks failed:\n- ' + failures.join('\n- '));
  process.exit(1);
}
console.log(`Static checks passed: ${requiredFiles.length} required files, ${phpFiles.length} PHP files, ${requiredPatterns.length} feature patterns.`);
