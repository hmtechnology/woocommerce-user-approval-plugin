<?php
/** A small shop where an order can go through: virtual product, cash on delivery, classic checkout page. */
update_option( 'woocommerce_default_country', 'IT:GE' );
update_option( 'woocommerce_enable_guest_checkout', 'yes' );
update_option( 'woocommerce_cod_settings', array( 'enabled' => 'yes', 'title' => 'Cash', 'enable_for_virtual' => 'yes' ) );
$product = new WC_Product_Simple();
$product->set_props( array( 'name' => 'Gift card', 'regular_price' => '10', 'virtual' => true ) );
update_option( 'test_product', $product->save() );
wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Classic checkout', 'post_name' => 'classic-checkout', 'post_content' => '<!-- wp:shortcode -->[woocommerce_checkout]<!-- /wp:shortcode -->' ) );

update_option( 'woocommerce_enable_signup_and_login_from_checkout', 'yes' );
update_option( 'woocommerce_enable_myaccount_registration', 'yes' );
update_option( 'woocommerce_registration_generate_password', 'no' );
foreach ( array( 'waiting' => 'customer', 'approved' => 'customer', 'manager' => 'shop_manager' ) as $name => $role ) {
	$id = wp_insert_user( array( 'user_login' => $name, 'user_pass' => 'test-password', 'user_email' => "$name@example.org", 'role' => $role ) );
	if ( 'approved' === $name ) {
		update_user_meta( $id, 'user_approval', 1 );
	}
}
( new WP_User( $id ) )->add_role( 'customer' ); // The manager also buys.
