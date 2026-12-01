<?php
/**
 * Regression: the cart-fees hook must keep working when exactly ONE field is enabled.
 *
 * WordPress's do_action() replaces a first argument that is a one-item array
 * holding an object with that bare object. The base plugin passes its list of
 * enabled fields as that first argument, so a store with a single enabled field
 * handed listeners a CECFM_Field instead of an array, and the Pro add-on's
 * array-typed handler fataled on the checkout ("There has been a critical error").
 *
 * This drives CheckoutRenderer::applyFees() with 0, 1 and 2 enabled fields
 * against an array-typed listener (what Pro 1.1.2 shipped) and, when the Pro
 * add-on is installed, against its real handler. It needs no database rows.
 *
 * Usage:
 *   php tests/cart-fees-single-field.php /path/to/wordpress
 *
 * Exits 0 when everything passes, 1 otherwise.
 */

$wp_root = $argv[1] ?? getenv( 'WP_ROOT' ) ?: 'C:/laragon/www/demo';
$wp_load = rtrim( str_replace( '\\', '/', $wp_root ), '/' ) . '/wp-load.php';

if ( ! file_exists( $wp_load ) ) {
	fwrite( STDERR, "wp-load.php not found at {$wp_load}\nPass the WordPress root as the first argument.\n" );
	exit( 1 );
}

$failures = array();
$checks   = 0;

function check( string $label, bool $ok, string $detail = '' ): void {
	global $failures, $checks;
	++$checks;
	if ( $ok ) {
		echo "  PASS  {$label}\n";
		return;
	}
	$failures[] = $label . ( '' !== $detail ? " — {$detail}" : '' );
	echo "  FAIL  {$label}" . ( '' !== $detail ? " — {$detail}" : '' ) . "\n";
}

define( 'WP_USE_THEMES', false );
$_SERVER['HTTP_HOST']      = 'localhost';
$_SERVER['REQUEST_URI']    = '/';
$_SERVER['REQUEST_METHOD'] = 'GET';

require $wp_load;

if ( ! class_exists( 'WooCommerce' ) ) {
	fwrite( STDERR, "WooCommerce is not active on that site.\n" );
	exit( 1 );
}

$base     = 'CoderEmbassy\\CheckoutFieldsManager\\';
$renderer = $base . 'Frontend\\CheckoutRenderer';
$fieldCls = $base . 'Models\\CECFM_Field';
$hook     = $base . 'ExtensionPoints';

// A repository stand-in that returns whatever list the test sets.
class CecfmStubFieldRepository extends \CoderEmbassy\CheckoutFieldsManager\Modules\Fields\FieldRepository {
	public array $rows = array();

	public function __construct() {}

	public function findAll( array $filters = array() ): array {
		return $this->rows;
	}
}

function cecfm_make_field( string $fieldCls, int $id, string $key ): object {
	$f            = new $fieldCls();
	$f->id        = $id;
	$f->field_key = $key;
	$f->enabled   = true;
	return $f;
}

/** @return \CoderEmbassy\CheckoutFieldsManager\Frontend\CheckoutRenderer */
function cecfm_make_renderer( string $renderer, CecfmStubFieldRepository $repo ): object {
	$ref = new ReflectionClass( $renderer );
	$obj = $ref->newInstanceWithoutConstructor();

	$prop = $ref->getProperty( 'fieldRepository' );
	$prop->setAccessible( true );
	$prop->setValue( $obj, $repo );

	// Skip the real context builder (it reads the live cart).
	$ctx = $ref->getProperty( 'context_cache' );
	$ctx->setAccessible( true );
	$ctx->setValue( $obj, array() );

	return $obj;
}

$cart = new WC_Cart();
$repo = new CecfmStubFieldRepository();
$subj = cecfm_make_renderer( $renderer, $repo );

echo "\nBase plugin cart-fees hook\n";

// What Pro 1.1.2 shipped: a handler typed `array` for the first argument.
$seen     = null;
$listener = static function ( array $fields, array $context, \WC_Cart $c ) use ( &$seen ): void {
	$seen = $fields;
};
add_action( $hook::CART_FEES, $listener, 10, 3 );

foreach ( array( 0, 1, 2 ) as $n ) {
	$repo->rows = array();
	for ( $i = 1; $i <= $n; $i++ ) {
		$repo->rows[] = cecfm_make_field( $fieldCls, $i, 'field_' . $i );
	}
	$seen = null;
	try {
		$subj->applyFees( $cart );
		check( "array-typed listener survives {$n} enabled field(s)", is_array( $seen ) && count( $seen ) === $n );
	} catch ( \Throwable $e ) {
		check( "array-typed listener survives {$n} enabled field(s)", false, $e->getMessage() );
	}
}

// Awkward keys must not collapse into the unwrap trap or overwrite each other.
$repo->rows = array( cecfm_make_field( $fieldCls, 7, '0' ) );
$seen       = null;
try {
	$subj->applyFees( $cart );
	check( 'numeric field key still arrives as an array', is_array( $seen ) && 1 === count( $seen ) );
} catch ( \Throwable $e ) {
	check( 'numeric field key still arrives as an array', false, $e->getMessage() );
}

$repo->rows = array( cecfm_make_field( $fieldCls, 8, 'dup' ), cecfm_make_field( $fieldCls, 9, 'dup' ) );
$seen       = null;
$subj->applyFees( $cart );
check( 'duplicate field keys keep both fields', is_array( $seen ) && 2 === count( $seen ) );

remove_action( $hook::CART_FEES, $listener, 10 );

// The Pro add-on's real handler, when installed.
$pro_bootstrap = 'CoderEmbassy\\CheckoutFieldsManagerPro\\Bootstrap';
if ( class_exists( $pro_bootstrap ) ) {
	echo "\nPro add-on handler\n";
	$pro = call_user_func( array( $pro_bootstrap, 'instance' ) );

	// A bare object is what the unfixed base plugin delivered for one field.
	try {
		$pro->applyFees( cecfm_make_field( $fieldCls, 1, 'one' ), array(), $cart );
		check( 'Pro applyFees() accepts a bare field object', true );
	} catch ( \Throwable $e ) {
		check( 'Pro applyFees() accepts a bare field object', false, $e->getMessage() );
	}

	// And through the real hook, with exactly one enabled field.
	$repo->rows = array( cecfm_make_field( $fieldCls, 1, 'one' ) );
	try {
		$subj->applyFees( $cart );
		check( 'Pro handler runs through the hook with one enabled field', true );
	} catch ( \Throwable $e ) {
		check( 'Pro handler runs through the hook with one enabled field', false, $e->getMessage() );
	}

	// Plain WordPress behaviour, passing a one-item list straight to do_action().
	try {
		do_action( $hook::CART_FEES, array( cecfm_make_field( $fieldCls, 1, 'one' ) ), array(), $cart );
		check( 'Pro handler survives an unwrapped one-item list from do_action()', true );
	} catch ( \Throwable $e ) {
		check( 'Pro handler survives an unwrapped one-item list from do_action()', false, $e->getMessage() );
	}
}

echo "\n" . str_repeat( '-', 52 ) . "\n";
if ( $failures ) {
	echo count( $failures ) . " of {$checks} checks FAILED:\n";
	foreach ( $failures as $f ) {
		echo "  - {$f}\n";
	}
	exit( 1 );
}

echo "All {$checks} checks passed.\n";
exit( 0 );
