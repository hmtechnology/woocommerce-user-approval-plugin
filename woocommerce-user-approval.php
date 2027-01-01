<?php
/**
 * Plugin Name:       WooCommerce User Approval
 * Plugin URI:        https://github.com/hmtechnology/woocommerce-user-approval-plugin
 * Description:       New WooCommerce customers can sign in only after the shop approves them.
 * Version:           2.0.0
 * Requires at least: 6.5
 * Requires PHP:      8.1
 * Requires Plugins:  woocommerce
 * Author:            Nicola De Palma
 * Author URI:        https://github.com/hmtechnology
 * License:           GPL-3.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-3.0.txt
 * Text Domain:       woocommerce-user-approval
 *
 * @package UserApproval
 */

namespace NicolaDePalma\UserApproval;

defined( 'ABSPATH' ) || exit;

/** User meta: 1 when approved. */
const META = 'user_approval';

add_action(
	'before_woocommerce_init',
	static function () {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', __FILE__, true );
		}
	}
);

/**
 * Approval concerns customers only, never people who also work on the site.
 *
 * Reads the capabilities already loaded in the user object: this runs while WordPress is still
 * working out who the current user is, when user_can() could start that search again.
 */
function is_customer( \WP_User $user ): bool {
	return in_array( 'customer', $user->roles, true ) && empty( $user->allcaps['edit_posts'] ) && empty( $user->allcaps['manage_woocommerce'] );
}

function is_waiting( \WP_User $user ): bool {
	return is_customer( $user ) && 1 !== (int) get_user_meta( $user->ID, META, true );
}

/* ---------- Access ---------- */

/** Refuses the sign-in, on every login form. Runs after the password check, so it tells nothing to whoever is guessing. */
function refuse_login( $user ) {
	if ( $user instanceof \WP_User && is_waiting( $user ) ) {
		return new \WP_Error( 'not_approved', esc_html__( 'Your account is awaiting approval. We will email you as soon as it is active.', 'woocommerce-user-approval' ) );
	}
	return $user;
}
add_filter( 'authenticate', __NAMESPACE__ . '\refuse_login', 40 );

/** Whatever let the customer in (an old cookie, an application password), pages and APIs treat them as a guest. */
function refuse_session( $user_id ) {
	$user = $user_id ? get_userdata( (int) $user_id ) : false;
	return $user && is_waiting( $user ) ? false : $user_id;
}
add_filter( 'determine_current_user', __NAMESPACE__ . '\refuse_session', 99 );

add_filter( 'woocommerce_registration_auth_new_customer', '__return_false' );

/** Opening an account at checkout would sign the customer in and place the order before anyone approves them. */
add_filter( 'woocommerce_checkout_registration_enabled', '__return_false', 99 );

/* ---------- Approval ---------- */

function set_approval( int $user_id, bool $approved ): void {
	$user = get_userdata( $user_id );
	if ( ! $user || ! is_customer( $user ) || is_waiting( $user ) !== $approved ) {
		return; // Not a customer, or nothing changes.
	}
	update_user_meta( $user_id, META, $approved ? 1 : 0 );

	if ( ! $approved ) {
		\WP_Session_Tokens::get_instance( $user_id )->destroy_all();
		return;
	}
	send(
		$user->user_email,
		__( 'Your account has been approved', 'woocommerce-user-approval' ),
		sprintf(
			/* translators: 1: customer name, 2: site name, 3: link to the account page. */
			esc_html__( 'Hello %1$s, your account on %2$s is active. You can sign in here: %3$s', 'woocommerce-user-approval' ),
			esc_html( $user->display_name ),
			esc_html( site_name() ),
			link_to( wc_get_page_permalink( 'myaccount' ) )
		)
	);
}

function on_new_customer( int $user_id ): void {
	$user = get_userdata( $user_id );
	if ( ! $user || ! is_waiting( $user ) ) {
		return;
	}
	send(
		$user->user_email,
		__( 'We received your registration', 'woocommerce-user-approval' ),
		sprintf(
			/* translators: 1: username, 2: site name. */
			esc_html__( 'Hello %1$s, thank you for registering on %2$s. Your account is awaiting approval: we will email you as soon as it is active.', 'woocommerce-user-approval' ),
			esc_html( $user->user_login ),
			esc_html( site_name() )
		)
	);
	send(
		get_option( 'admin_email' ),
		/* translators: %s: site name. */
		sprintf( __( 'New customer to approve on %s', 'woocommerce-user-approval' ), site_name() ),
		sprintf(
			/* translators: 1: username, 2: email address, 3: link to the user profile. */
			esc_html__( '%1$s (%2$s) registered and is waiting for approval: %3$s', 'woocommerce-user-approval' ),
			esc_html( $user->user_login ),
			esc_html( $user->user_email ),
			link_to( admin_url( 'user-edit.php?user_id=' . $user_id . '#user_approval' ) )
		)
	);
	if ( function_exists( 'wc_add_notice' ) && WC()->session ) {
		wc_add_notice( esc_html__( 'Your account is awaiting approval. We will email you as soon as it is active.', 'woocommerce-user-approval' ), 'notice' );
	}
}
add_action( 'woocommerce_created_customer', __NAMESPACE__ . '\on_new_customer' );

function site_name(): string {
	return wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
}

function link_to( string $url ): string {
	return sprintf( '<a href="%1$s">%1$s</a>', esc_url( $url ) );
}

/** Sends with the look of the shop emails. $message is already escaped. */
function send( string $to, string $subject, string $message ): void {
	$mailer = WC()->mailer();
	$mailer->send( $to, $subject, $mailer->wrap_message( esc_html( $subject ), wpautop( $message ) ) );
}

/* ---------- Users screen ---------- */

function render_field( \WP_User $user ): void {
	if ( ! current_user_can( 'edit_users' ) || ! is_customer( $user ) ) {
		return;
	}
	?>
	<h2><?php esc_html_e( 'Customer approval', 'woocommerce-user-approval' ); ?></h2>
	<table class="form-table" role="presentation">
		<tr>
			<th scope="row"><?php esc_html_e( 'Status', 'woocommerce-user-approval' ); ?></th>
			<td>
				<input type="hidden" name="user_approval_shown" value="1">
				<label><input type="checkbox" name="user_approval" id="user_approval" value="1" <?php checked( ! is_waiting( $user ) ); ?>> <?php esc_html_e( 'Approved: this customer can sign in', 'woocommerce-user-approval' ); ?></label>
				<p class="description"><?php esc_html_e( 'The customer gets an email when you approve them. If you remove the approval, they are signed out at once.', 'woocommerce-user-approval' ); ?></p>
			</td>
		</tr>
	</table>
	<?php
}
add_action( 'show_user_profile', __NAMESPACE__ . '\render_field' );
add_action( 'edit_user_profile', __NAMESPACE__ . '\render_field' );

function save_field( int $user_id ): void {
	// phpcs:disable WordPress.Security.NonceVerification -- WordPress checks "update-user_{id}" before it fires these hooks.
	if ( current_user_can( 'edit_users' ) && current_user_can( 'edit_user', $user_id ) && isset( $_POST['user_approval_shown'] ) ) {
		set_approval( $user_id, isset( $_POST['user_approval'] ) );
	}
	// phpcs:enable
}
add_action( 'personal_options_update', __NAMESPACE__ . '\save_field' );
add_action( 'edit_user_profile_update', __NAMESPACE__ . '\save_field' );

add_filter(
	'manage_users_columns',
	static function ( $columns ) {
		$columns[ META ] = __( 'Approved', 'woocommerce-user-approval' );
		return $columns;
	}
);

add_filter(
	'manage_users_custom_column',
	static function ( $value, $column, $user_id ) {
		if ( META !== $column ) {
			return $value;
		}
		$user = get_userdata( $user_id );
		if ( ! $user || ! is_customer( $user ) ) {
			return '&mdash;';
		}
		return is_waiting( $user ) ? '<strong>' . esc_html__( 'Waiting', 'woocommerce-user-approval' ) . '</strong>' : esc_html__( 'Yes', 'woocommerce-user-approval' );
	},
	10,
	3
);

add_filter(
	'bulk_actions-users',
	static function ( $actions ) {
		if ( current_user_can( 'edit_users' ) ) {
			$actions['approve_customers']   = __( 'Approve customers', 'woocommerce-user-approval' );
			$actions['unapprove_customers'] = __( 'Remove approval', 'woocommerce-user-approval' );
		}
		return $actions;
	}
);

add_filter(
	'handle_bulk_actions-users',
	static function ( $url, $action, $user_ids ) {
		if ( ! in_array( $action, array( 'approve_customers', 'unapprove_customers' ), true ) || ! current_user_can( 'edit_users' ) ) {
			return $url;
		}
		check_admin_referer( 'bulk-users' ); // WordPress leaves this check to whoever adds the action.
		foreach ( array_map( 'intval', (array) $user_ids ) as $user_id ) {
			if ( current_user_can( 'edit_user', $user_id ) ) {
				set_approval( $user_id, 'approve_customers' === $action );
			}
		}
		return $url;
	},
	10,
	3
);
