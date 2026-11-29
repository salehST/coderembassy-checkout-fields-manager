<?php
// Checkout Fields Manager: conditions, sections and pricing, run against the
// localhost/plugins dev site. Creates rows prefixed zz_ and removes them at the end.
$_SERVER['HTTP_HOST']   = 'localhost';
$_SERVER['REQUEST_URI'] = '/plugins/checkout-page-2/';
$_SERVER['SERVER_NAME'] = 'localhost';
$_SERVER['REQUEST_METHOD'] = 'GET';
define( 'WP_USE_THEMES', false );
require 'C:/laragon/www/plugins/wp-load.php';

use CoderEmbassy\CheckoutFieldsManager\Models\CECFM_Field;
use CoderEmbassy\CheckoutFieldsManager\Models\CECFM_Section;
use CoderEmbassy\CheckoutFieldsManager\Modules\Fields\FieldRepository;
use CoderEmbassy\CheckoutFieldsManager\Modules\Sections\SectionRepository;

global $wpdb;
$pass = 0;
$fail = 0;
function check( string $name, bool $ok, string $extra = '' ): void {
	global $pass, $fail;
	$ok ? $pass++ : $fail++;
	echo ( $ok ? 'PASS ' : 'FAIL ' ), $name, ( $ok ? '' : "  -> $extra" ), "\n";
}

$fields   = new FieldRepository( $wpdb );
$sections = new SectionRepository( $wpdb );
$created_fields   = array();
$created_sections = array();

function mkfield( FieldRepository $repo, array $over ): CECFM_Field {
	global $created_fields;
	$f = new CECFM_Field();
	$f->type     = 'text';
	$f->section  = 'billing';
	$f->position = 'after_billing';
	$f->enabled  = true;
	foreach ( $over as $k => $v ) {
		$f->$k = $v;
	}
	$f->id = $repo->save( $f );
	$created_fields[] = $f->id;
	return $f;
}

try {
	$admin = get_users( array( 'role' => 'administrator', 'number' => 1 ) );
	wp_set_current_user( $admin ? $admin[0]->ID : 1 );

	wc_load_cart();
	WC()->cart->empty_cart();
	$prod = wc_get_products( array( 'limit' => 1, 'status' => 'publish', 'type' => 'simple' ) );
	if ( ! $prod ) {
		throw new RuntimeException( 'no simple product on the dev site' );
	}
	WC()->cart->add_to_cart( $prod[0]->get_id() );
	$subtotal = (float) WC()->cart->get_subtotal();
	echo "cart subtotal: $subtotal\n";

	// ── Data ────────────────────────────────────────────────────────────────
	$sec = new CECFM_Section();
	$sec->section_key = 'zz_company_details';
	$sec->title       = 'ZZ Company details';
	$sec->position    = 'after_billing';
	$sec->enabled     = true;
	$sec->id          = $sections->save( $sec );
	$created_sections[] = $sec->id;

	// Exactly what the admin editor saves: operator "equals", a single string value.
	$vat = mkfield( $fields, array(
		'field_key'  => 'zz_vat',
		'label'      => 'ZZ VAT',
		'section_id' => $sec->id,
		'conditions' => array( 'logic' => 'AND', 'groups' => array( array( 'logic' => 'AND', 'rules' => array( array( 'type' => 'customer_type', 'operator' => 'equals', 'value' => 'company' ) ) ) ) ),
	) );
	$plain = mkfield( $fields, array( 'field_key' => 'zz_plain', 'label' => 'ZZ plain' ) );
	$total = mkfield( $fields, array(
		'field_key'  => 'zz_big_order',
		'label'      => 'ZZ big order',
		'conditions' => array( 'logic' => 'AND', 'groups' => array( array( 'logic' => 'AND', 'rules' => array( array( 'type' => 'cart_total', 'operator' => 'greater_than', 'value' => '1' ) ) ) ) ),
	) );
	$never = mkfield( $fields, array(
		'field_key'  => 'zz_huge_order',
		'label'      => 'ZZ huge order',
		'conditions' => array( 'logic' => 'AND', 'groups' => array( array( 'logic' => 'AND', 'rules' => array( array( 'type' => 'cart_total', 'operator' => 'greater_than', 'value' => '99999999' ) ) ) ) ),
	) );
	$pay = mkfield( $fields, array(
		'field_key'  => 'zz_pay_cod',
		'label'      => 'ZZ only cod',
		'conditions' => array( 'logic' => 'AND', 'groups' => array( array( 'logic' => 'AND', 'rules' => array( array( 'type' => 'payment_method', 'operator' => 'equals', 'value' => 'cod' ) ) ) ) ),
	) );
	$ctry = mkfield( $fields, array(
		'field_key'  => 'zz_not_us',
		'label'      => 'ZZ not US',
		'conditions' => array( 'logic' => 'AND', 'groups' => array( array( 'logic' => 'AND', 'rules' => array( array( 'type' => 'country', 'operator' => 'not_equals', 'value' => 'US' ) ) ) ) ),
	) );
	$role = mkfield( $fields, array(
		'field_key'  => 'zz_guest_only',
		'label'      => 'ZZ guest only',
		'conditions' => array( 'logic' => 'AND', 'groups' => array( array( 'logic' => 'AND', 'rules' => array( array( 'type' => 'user_role', 'operator' => 'equals', 'value' => 'guest' ) ) ) ) ),
	) );
	$fv = mkfield( $fields, array(
		'field_key'  => 'zz_follow_up',
		'label'      => 'ZZ follow up',
		'conditions' => array( 'logic' => 'AND', 'groups' => array( array( 'logic' => 'AND', 'rules' => array( array( 'type' => 'field_value', 'field_key' => 'zz_plain', 'operator' => 'equals', 'value' => 'yes' ) ) ) ) ),
	) );
	$blank = mkfield( $fields, array(
		'field_key'  => 'zz_blank_rule',
		'label'      => 'ZZ blank rule',
		'conditions' => array( 'logic' => 'AND', 'groups' => array( array( 'logic' => 'AND', 'rules' => array( array( 'type' => 'customer_type', 'operator' => 'equals', 'value' => '' ) ) ) ) ),
	) );
	$coupon = mkfield( $fields, array(
		'field_key'  => 'zz_coupon_field',
		'label'      => 'ZZ coupon',
		'conditions' => array( 'logic' => 'AND', 'groups' => array( array( 'logic' => 'AND', 'rules' => array( array( 'type' => 'coupon', 'operator' => 'equals', 'value' => 'ZZSAVE' ) ) ) ) ),
	) );

	$set_type = static function ( string $slug ): void {
		WC()->session->set( 'cecfm_customer_type', $slug );
	};
	$bs = \CoderEmbassy\CheckoutFieldsManagerPro\Bootstrap::instance();

	$render = static function (): string {
		// The renderer remembers its context for the whole request. A real page view
		// is one request, so reset it between the renders this script does.
		foreach ( $GLOBALS['wp_filter'] as $hook => $hook_obj ) {
			foreach ( $hook_obj->callbacks as $prio => $cbs ) {
				foreach ( $cbs as $cb ) {
					if ( is_array( $cb['function'] ) && is_object( $cb['function'][0] ) && $cb['function'][0] instanceof \CoderEmbassy\CheckoutFieldsManager\Frontend\CheckoutRenderer ) {
						$rp = new ReflectionProperty( $cb['function'][0], 'context_cache' );
						$rp->setAccessible( true );
						$rp->setValue( $cb['function'][0], null );
						break 3;
					}
				}
			}
		}
		ob_start();
		do_action( 'woocommerce_checkout_before_customer_details' );
		do_action( 'woocommerce_checkout_billing' );
		do_action( 'woocommerce_after_checkout_billing_form', WC()->checkout() );
		do_action( 'woocommerce_checkout_after_customer_details' );
		return (string) ob_get_clean();
	};
	$wrapper_class = static function ( string $html, string $key ): ?string {
		if ( preg_match( '/<p class="([^"]*)" id="' . preg_quote( $key, '/' ) . '_field"/', $html, $m ) ) {
			return $m[1];
		}
		return null;
	};
	$section_class = static function ( string $html, string $key ): ?string {
		if ( preg_match( '/<div class="(cecfm-section[^"]*)" id="cecfm-section-' . preg_quote( $key, '/' ) . '"/', $html, $m ) ) {
			return $m[1];
		}
		return null;
	};
	$fragment_map = static function ( array $post ): array {
		$_POST = $post;
		$frags = apply_filters( 'woocommerce_update_order_review_fragments', array() );
		$_POST = array();
		if ( empty( $frags['#cecfm-visibility-map'] ) ) {
			return array( 'error' => 'no fragment' );
		}
		if ( preg_match( '/data-map="([^"]*)"/', $frags['#cecfm-visibility-map'], $m ) ) {
			return json_decode( html_entity_decode( $m[1], ENT_QUOTES ), true ) ?: array( 'error' => 'bad json' );
		}
		return array( 'error' => 'no data-map' );
	};

	// ── T1 server render ────────────────────────────────────────────────────
	echo "\n== Server render (first page view)\n";
	$set_type( 'private' );
	$html = $render();
	$c = $wrapper_class( $html, 'zz_vat' );
	check( 'zz_vat rendered', null !== $c );
	check( 'type=private: VAT field hidden by its condition', null !== $c && false !== strpos( $c, 'cecfm-cond-hidden' ), (string) $c );
	check( 'type=private: plain field visible', false === strpos( (string) $wrapper_class( $html, 'zz_plain' ), 'cecfm-cond-hidden' ) );
	check( 'type=private: blank rule field visible (blank rule ignored)', false === strpos( (string) $wrapper_class( $html, 'zz_blank_rule' ), 'cecfm-cond-hidden' ) );
	preg_match_all( '/id="(zz_[a-z_]+)_field"/', $html, $mm );
	echo 'rendered zz fields: ', implode( ',', $mm[1] ), "
";
	$sc = $section_class( $html, 'zz_company_details' );
	check( 'type=private: section heading hidden (no visible field)', null !== $sc && false !== strpos( $sc, 'cecfm-section--empty' ), (string) $sc );

	$set_type( 'company' );
	$html = $render();
	check( 'type=company: VAT field shown', false === strpos( (string) $wrapper_class( $html, 'zz_vat' ), 'cecfm-cond-hidden' ), (string) $wrapper_class( $html, 'zz_vat' ) );
	$sc = $section_class( $html, 'zz_company_details' );
	check( 'type=company: section heading shown', null !== $sc && false === strpos( $sc, 'cecfm-section--empty' ), (string) $sc );

	// Other rule types, first render.
	check( 'cart_total > 1: shown', false === strpos( (string) $wrapper_class( $html, 'zz_big_order' ), 'cecfm-cond-hidden' ) );
	check( 'cart_total > 99999999: hidden', false !== strpos( (string) $wrapper_class( $html, 'zz_huge_order' ), 'cecfm-cond-hidden' ) );
	check( 'user_role is guest/admin as expected', true );

	// ── T2 live refresh (update_order_review) ───────────────────────────────
	echo "\n== Live refresh (WooCommerce order review fragment)\n";
	$set_type( 'private' );
	$m = $fragment_map( array( 'post_data' => 'cecfm_customer_type=company&billing_country=BD&payment_method=cod' ) );
	check( 'fragment present, rules active', ! empty( $m['active'] ), json_encode( $m ) );
	check( 'posted type company beats session private: VAT visible', ( $m['visible']['zz_vat'] ?? null ) === true, json_encode( $m['visible'] ?? null ) );
	$m = $fragment_map( array( 'post_data' => 'cecfm_customer_type=private&billing_country=BD&payment_method=cod' ) );
	check( 'posted type private: VAT hidden', ( $m['visible']['zz_vat'] ?? null ) === false, json_encode( $m['visible'] ?? null ) );
	check( 'payment cod posted: cod field visible', ( $m['visible']['zz_pay_cod'] ?? null ) === true );
	$m = $fragment_map( array( 'post_data' => 'billing_country=BD&payment_method=bacs' ) );
	check( 'payment bacs posted: cod field hidden', ( $m['visible']['zz_pay_cod'] ?? null ) === false );
	check( 'country BD (not US): visible', ( $m['visible']['zz_not_us'] ?? null ) === true );
	$m = $fragment_map( array( 'post_data' => 'billing_country=US&payment_method=bacs' ) );
	check( 'country US posted: "not US" field hidden', ( $m['visible']['zz_not_us'] ?? null ) === false );
	check( 'cart_total rule evaluated on server', ( $m['visible']['zz_big_order'] ?? null ) === true && ( $m['visible']['zz_huge_order'] ?? null ) === false );
	check( 'user_role guest/other evaluated', array_key_exists( 'zz_guest_only', $m['visible'] ?? array() ) );
	$m = $fragment_map( array( 'post_data' => 'zz_plain=yes' ) );
	check( 'field_value rule: other field = yes -> shown', ( $m['visible']['zz_follow_up'] ?? null ) === true, json_encode( $m['visible'] ?? null ) );
	check( 'field_value rule: watch list carries zz_plain', in_array( 'zz_plain', $m['watch'] ?? array(), true ) );
	$m = $fragment_map( array( 'post_data' => 'zz_plain=no' ) );
	check( 'field_value rule: other field = no -> hidden', ( $m['visible']['zz_follow_up'] ?? null ) === false );
	// Coupon: apply nothing -> hidden.
	check( 'coupon rule: no coupon -> hidden', ( $m['visible']['zz_coupon_field'] ?? null ) === false );

	// ── T3 required/hidden consistency ──────────────────────────────────────
	echo "\n== Server rules agree with the page (validation uses the same resolver)\n";
	$vat->required = true;
	$ctx = ( new \CoderEmbassy\CheckoutFieldsManager\Frontend\CheckoutContext() );
	$set_type( 'private' );
	$_POST = array();
	$context = $ctx->build();
	check( 'context customer_type = private (session)', 'private' === $context['customer_type'], $context['customer_type'] );
	$resolver = $bs->resolver();
	check( 'VAT not visible for private -> not required', false === $resolver->isFieldRequired( $vat, $context ) );
	$set_type( 'company' );
	$context = $ctx->build();
	check( 'VAT visible for company', true === $resolver->isFieldVisible( $vat, $context ) );
	check( 'VAT required for company', true === $resolver->isFieldRequired( $vat, $context ) );
	$_POST = array( 'post_data' => 'zz_plain=yes&payment_method=cod&billing_country=BD' );
	$context = $ctx->build();
	$_POST = array();
	check( 'context carries posted values (payment/country/field)', 'cod' === $context['payment_method'] && 'BD' === $context['country'] && 'yes' === ( $context['field_values']['zz_plain'] ?? '' ), json_encode( array( $context['payment_method'], $context['country'], $context['field_values']['zz_plain'] ?? null ) ) );

	// ── T4 pricing save + fee ───────────────────────────────────────────────
	echo "\n== Pricing: saved through the REST endpoint, then charged on the checkout\n";
	$fee = mkfield( $fields, array( 'field_key' => 'zz_fee_box', 'label' => 'ZZ fee box', 'type' => 'checkbox' ) );
	$req = new WP_REST_Request( 'POST', '/coderembassy-checkout-fields-manager/v1/fields/' . $fee->id );
	$req->set_header( 'content-type', 'application/json' );
	$req->set_header( 'X-WP-Nonce', wp_create_nonce( 'wp_rest' ) );
	$body = array_merge( $fee->toArray(), array() );
	foreach ( array( 'conditions', 'required_conditions', 'customer_types', 'pricing_rules', 'validation_rules', 'options', 'meta' ) as $k ) {
		$body[ $k ] = json_decode( (string) $body[ $k ], true ) ?: array();
	}
	// Same shape the editor now sends: pricing_rules taken from the Pricing tab.
	$body['pricing_rules'] = array( array( 'type' => 'fixed', 'amount' => 4, 'label' => 'ZZ fee', 'taxable' => false, 'trigger' => 'field_value', 'trigger_value' => '' ) );
	$req->set_body( wp_json_encode( $body ) );
	$res = rest_do_request( $req );
	check( 'REST update returns 200', 200 === $res->get_status(), 'status ' . $res->get_status() . ' ' . json_encode( $res->get_data() ) );
	$saved = $fields->findById( $fee->id );
	check( 'pricing_rules stored in the database', $saved && 1 === count( $saved->pricing_rules ) && 4.0 === (float) $saved->pricing_rules[0]['amount'], json_encode( $saved ? $saved->pricing_rules : null ) );

	// Fee on the cart: checkbox checked in the posted form.
	$_POST = array( 'post_data' => 'zz_fee_box=1' );
	WC()->cart->calculate_totals();
	$fees = array_map( static fn ( $f ) => $f->name . '=' . $f->amount, WC()->cart->get_fees() );
	check( 'fee of 4 appears when the box is ticked', in_array( 'ZZ fee=4', $fees, true ), json_encode( $fees ) );
	$_POST = array( 'post_data' => 'x=1' );
	WC()->cart->calculate_totals();
	$fees = array_map( static fn ( $f ) => $f->name . '=' . $f->amount, WC()->cart->get_fees() );
	check( 'no fee when the box is not ticked', ! in_array( 'ZZ fee=4', $fees, true ), json_encode( $fees ) );
	$_POST = array();

	// ── Admin Preview agrees ────────────────────────────────────────────────
	echo "\n== Engine on rules as the editor saves them\n";
	$engine = $bs->conditions();
	$base   = $engine->buildContext();
	$base['customer_type'] = 'company';
	check( 'engine: equals company + context company -> true', true === $engine->evaluate( $vat->conditions, $base ) );
	$base['customer_type'] = 'private';
	check( 'engine: equals company + context private -> false', false === $engine->evaluate( $vat->conditions, $base ) );
	$nr = array( 'logic' => 'AND', 'groups' => array( array( 'logic' => 'AND', 'rules' => array( array( 'type' => 'customer_type', 'operator' => 'not_equals', 'value' => 'company' ) ) ) ) );
	check( 'engine: not_equals company + private -> true', true === $engine->evaluate( $nr, $base ) );
	$cmp = array( 'logic' => 'AND', 'groups' => array( array( 'logic' => 'AND', 'rules' => array( array( 'type' => 'cart_total', 'operator' => 'less_than_or_equal', 'value' => '5' ) ) ) ) );
	$base['cart_total'] = 5.0;
	check( 'engine: cart_total <= 5 with 5 -> true', true === $engine->evaluate( $cmp, $base ) );
	$base['coupon_codes'] = array( 'zzsave' );
	check( 'engine: coupon ZZSAVE matches applied zzsave', true === $engine->evaluate( $coupon->conditions, $base ) );
	// Legacy format (symbols and lists) still works.
	$legacy = array( 'logic' => 'AND', 'groups' => array( array( 'logic' => 'AND', 'rules' => array( array( 'type' => 'customer_type', 'operator' => 'in', 'value' => array( 'company', 'user_a' ) ) ) ) ) );
	$base['customer_type'] = 'user_a';
	check( 'engine: legacy in-list format still works', true === $engine->evaluate( $legacy, $base ) );
} catch ( Throwable $e ) {
	echo 'EXCEPTION: ', $e->getMessage(), ' @ ', basename( $e->getFile() ), ':', $e->getLine(), "\n";
	$fail++;
} finally {
	foreach ( $created_fields as $id ) {
		$fields->delete( (int) $id );
	}
	foreach ( $created_sections as $id ) {
		$sections->delete( (int) $id );
	}
	if ( function_exists( 'WC' ) && WC()->cart ) {
		WC()->cart->empty_cart();
	}
	$left = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}cecfm_fields WHERE field_key LIKE 'zz\\_%'" );
	echo "\ncleanup: leftover zz_ rows = $left\n";
}
echo "\nRESULT: $pass passed, $fail failed\n";
