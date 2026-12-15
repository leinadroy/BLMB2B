<?php
/**
 * Plugin Name: BLM Update Billing Order
 * Description: Update informasi billing (penagihan) order WooCommerce dari WooCommerce > Update Billing Order. Masukkan No. Order, data billing diambil dari order tersebut, lalu bisa diedit dan disimpan (ada tombol "Salin dari Shipping"). Setiap perubahan dicatat di catatan order (nilai lama → baru). Opsional ikut menyamakan billing di profil customer. Tidak mengirim email ke customer. Akses: Administrator & Store/Shop Manager.
 * Version: 1.0.1
 * Author: BLM
 * Requires Plugins: woocommerce
 * Text Domain: blm-update-billing-order
 */

defined( 'ABSPATH' ) || exit;

final class BLM_Update_Billing_Order {

	const SLUG   = 'blm-update-billing-order';
	const CAP    = 'edit_shop_orders';
	const NONCE  = 'blm_ubo_save';
	const NOTICE = 'blm_ubo_notice_';

	public static function init() {
		add_action( 'before_woocommerce_init', array( __CLASS__, 'declare_hpos' ) );
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 60 );
	}

	public static function declare_hpos() {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
		}
	}

	/** Field billing standar WooCommerce: key => label. */
	private static function core_fields() {
		return array(
			'first_name' => 'Nama Cabang (Nama Depan)',
			'last_name'  => 'Nama Belakang',
			'company'    => 'Perusahaan',
			'address_1'  => 'Alamat',
			'address_2'  => 'Alamat 2',
			'city'       => 'Kota',
			'state'      => 'Provinsi',
			'postcode'   => 'Kode Pos',
			'country'    => 'Negara',
			'email'      => 'Email',
			'phone'      => 'Telepon',
		);
	}

	public static function menu() {
		if ( ! class_exists( 'WooCommerce' ) ) {
			return;
		}
		$hook = add_submenu_page(
			'woocommerce',
			'Update Billing Order',
			'Update Billing Order',
			self::CAP,
			self::SLUG,
			array( __CLASS__, 'render' )
		);
		add_action( 'load-' . $hook, array( __CLASS__, 'handle_post' ) );
	}

	/** Ambil ID order dari input, terima "5556" maupun "#5556". */
	private static function parse_order_id( $raw ) {
		return absint( preg_replace( '/\D/', '', (string) $raw ) );
	}

	private static function get_order( $order_id ) {
		$order = $order_id ? wc_get_order( $order_id ) : false;
		return ( $order instanceof WC_Order && ! ( $order instanceof WC_Order_Refund ) ) ? $order : false;
	}

	private static function page_url( $order_id = 0 ) {
		$args = array( 'page' => self::SLUG );
		if ( $order_id ) {
			$args['order_id'] = $order_id;
		}
		return add_query_arg( $args, admin_url( 'admin.php' ) );
	}

	private static function finish( $order_id, $type, $text, $lines = array() ) {
		set_transient( self::NOTICE . get_current_user_id(), compact( 'type', 'text', 'lines' ), MINUTE_IN_SECONDS );
		wp_safe_redirect( self::page_url( $order_id ) );
		exit;
	}

	public static function handle_post() {
		if ( 'POST' !== $_SERVER['REQUEST_METHOD'] || empty( $_POST['blm_ubo_action'] ) ) {
			return;
		}
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( 'Anda tidak punya akses untuk mengubah order.' );
		}
		check_admin_referer( self::NONCE );

		$order_id = self::parse_order_id( wp_unslash( $_POST['order_id'] ?? '' ) );
		$order    = self::get_order( $order_id );
		if ( ! $order ) {
			self::finish( $order_id, 'error', 'Order tidak ditemukan.' );
		}

		$posted_core = isset( $_POST['billing'] ) && is_array( $_POST['billing'] ) ? wp_unslash( $_POST['billing'] ) : array();

		$email = isset( $posted_core['email'] ) ? sanitize_email( $posted_core['email'] ) : '';
		if ( isset( $posted_core['email'] ) && '' !== trim( $posted_core['email'] ) && ! is_email( $email ) ) {
			self::finish( $order_id, 'error', 'Email billing tidak valid. Tidak ada yang disimpan.' );
		}

		$changes = array();

		foreach ( self::core_fields() as $key => $label ) {
			if ( ! isset( $posted_core[ $key ] ) ) {
				continue;
			}
			$new = 'email' === $key ? $email : sanitize_text_field( $posted_core[ $key ] );
			$old = (string) $order->{"get_billing_$key"}( 'edit' );
			if ( $new === $old ) {
				continue;
			}
			$order->{"set_billing_$key"}( $new );
			$changes[ $label ] = array( $old, $new );
		}

		$sync_profile = ! empty( $_POST['sync_profile'] ) && $order->get_customer_id();

		if ( ! $changes && ! $sync_profile ) {
			self::finish( $order_id, 'warning', 'Tidak ada perubahan. Data billing order sama dengan sebelumnya.' );
		}

		$lines = array();
		foreach ( $changes as $label => $pair ) {
			$lines[] = sprintf( '%s: "%s" → "%s"', $label, $pair[0], $pair[1] );
		}

		if ( $changes ) {
			$order->save();
			$user = wp_get_current_user();
			$order->add_order_note(
				sprintf( "Billing diupdate via BLM Update Billing Order oleh %s:\n%s", $user->display_name, implode( "\n", $lines ) ),
				0,
				true
			);
		}

		if ( $sync_profile ) {
			$customer_id = $order->get_customer_id();
			$customer    = new WC_Customer( $customer_id );
			foreach ( array_keys( self::core_fields() ) as $key ) {
				$customer->{"set_billing_$key"}( (string) $order->{"get_billing_$key"}( 'edit' ) );
			}
			$customer->save();
			$lines[] = sprintf( 'Billing profil customer #%d disamakan dengan billing order ini.', $customer_id );
		}

		self::finish( $order_id, 'success', sprintf( 'Billing order #%s berhasil disimpan.', $order->get_order_number() ), $lines );
	}

	private static function render_notice() {
		$key    = self::NOTICE . get_current_user_id();
		$notice = get_transient( $key );
		if ( ! $notice ) {
			return;
		}
		delete_transient( $key );
		printf( '<div class="notice notice-%s is-dismissible"><p><strong>%s</strong></p>', esc_attr( $notice['type'] ), esc_html( $notice['text'] ) );
		if ( ! empty( $notice['lines'] ) ) {
			echo '<ul style="list-style:disc;margin-left:20px">';
			foreach ( $notice['lines'] as $line ) {
				echo '<li>' . esc_html( $line ) . '</li>';
			}
			echo '</ul>';
		}
		echo '</div>';
	}

	public static function render() {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( 'Anda tidak punya akses ke halaman ini.' );
		}
		$raw      = isset( $_GET['order_id'] ) ? sanitize_text_field( wp_unslash( $_GET['order_id'] ) ) : '';
		$order_id = self::parse_order_id( $raw );
		$order    = self::get_order( $order_id );
		?>
		<div class="wrap">
			<h1>Update Billing Order</h1>
			<?php self::render_notice(); ?>

			<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>" style="margin:16px 0">
				<input type="hidden" name="page" value="<?php echo esc_attr( self::SLUG ); ?>">
				<label for="blm-ubo-order"><strong>No. Order</strong></label>
				<input type="text" id="blm-ubo-order" name="order_id" value="<?php echo esc_attr( $raw ); ?>" placeholder="mis. 5556" class="regular-text" style="width:160px" autofocus>
				<?php submit_button( 'Ambil Data Billing', 'secondary', '', false ); ?>
			</form>

			<?php
			if ( '' !== $raw && ! $order ) {
				echo '<div class="notice notice-error"><p>Order <strong>' . esc_html( $raw ) . '</strong> tidak ditemukan.</p></div>';
			}
			if ( $order ) {
				self::render_order( $order );
			}
			?>
		</div>
		<?php
	}

	private static function render_order( WC_Order $order ) {
		$countries   = WC()->countries;
		$country     = $order->get_billing_country( 'edit' ) ? $order->get_billing_country( 'edit' ) : 'ID';
		$states      = $countries->get_states( $country );
		$customer_id = $order->get_customer_id();
		$shipping    = array();
		foreach ( array_keys( self::core_fields() ) as $key ) {
			$getter           = "get_shipping_$key";
			$shipping[ $key ] = is_callable( array( $order, $getter ) ) ? (string) $order->$getter( 'edit' ) : '';
		}
		?>
		<h2>Order #<?php echo esc_html( $order->get_order_number() ); ?></h2>
		<table class="widefat striped" style="max-width:900px;margin-bottom:20px">
			<tbody>
				<tr><th style="width:200px">Tanggal</th><td><?php echo esc_html( wc_format_datetime( $order->get_date_created(), 'd M Y H:i' ) ); ?></td></tr>
				<tr><th>Status</th><td><?php echo esc_html( wc_get_order_status_name( $order->get_status() ) ); ?></td></tr>
				<tr><th>Customer</th><td>
					<?php
					if ( $customer_id ) {
						$user = get_userdata( $customer_id );
						printf(
							'<a href="%s">%s</a> (#%d%s)',
							esc_url( get_edit_user_link( $customer_id ) ),
							esc_html( $user ? $user->display_name : 'User' ),
							(int) $customer_id,
							$user ? ' – ' . esc_html( $user->user_login ) : ''
						);
					} else {
						echo 'Guest';
					}
					?>
				</td></tr>
				<tr><th>Total</th><td><?php echo wp_kses_post( $order->get_formatted_order_total() ); ?></td></tr>
				<tr><th>Alamat Shipping</th><td><?php echo wp_kses_post( $order->get_formatted_shipping_address( '–' ) ); ?></td></tr>
				<tr><th>Billing saat ini</th><td><?php echo wp_kses_post( $order->get_formatted_billing_address( '–' ) ); ?></td></tr>
				<tr><th></th><td><a href="<?php echo esc_url( $order->get_edit_order_url() ); ?>">Buka detail order →</a></td></tr>
			</tbody>
		</table>

		<form method="post" action="<?php echo esc_url( self::page_url( $order->get_id() ) ); ?>" id="blm-ubo-form" data-shipping="<?php echo esc_attr( wp_json_encode( $shipping ) ); ?>">
			<?php wp_nonce_field( self::NONCE ); ?>
			<input type="hidden" name="blm_ubo_action" value="save">
			<input type="hidden" name="order_id" value="<?php echo esc_attr( $order->get_id() ); ?>">

			<h2 style="display:flex;align-items:center;gap:12px">Billing
				<button type="button" class="button" id="blm-ubo-copy">Salin dari Shipping</button>
			</h2>
			<table class="form-table" role="presentation">
				<tbody>
				<?php
				foreach ( self::core_fields() as $key => $label ) {
					$value = (string) $order->{"get_billing_$key"}( 'edit' );
					$id    = 'blm-ubo-' . $key;
					echo '<tr><th scope="row"><label for="' . esc_attr( $id ) . '">' . esc_html( $label ) . '</label></th><td>';
					if ( 'country' === $key ) {
						echo '<select id="' . esc_attr( $id ) . '" name="billing[country]">';
						foreach ( $countries->get_countries() as $code => $name ) {
							printf( '<option value="%s"%s>%s</option>', esc_attr( $code ), selected( $country, $code, false ), esc_html( $name ) );
						}
						echo '</select>';
					} elseif ( 'state' === $key && $states ) {
						echo '<select id="' . esc_attr( $id ) . '" name="billing[state]"><option value="">—</option>';
						foreach ( $states as $code => $name ) {
							printf( '<option value="%s"%s>%s</option>', esc_attr( $code ), selected( $value, $code, false ), esc_html( $name ) );
						}
						echo '</select>';
					} elseif ( 'address_1' === $key ) {
						echo '<textarea id="' . esc_attr( $id ) . '" name="billing[address_1]" rows="2" class="large-text">' . esc_textarea( $value ) . '</textarea>';
					} else {
						$type = 'email' === $key ? 'email' : 'text';
						printf( '<input type="%s" id="%s" name="billing[%s]" value="%s" class="regular-text">', esc_attr( $type ), esc_attr( $id ), esc_attr( $key ), esc_attr( $value ) );
					}
					echo '</td></tr>';
				}
				?>
				</tbody>
			</table>

			<?php if ( $customer_id ) : ?>
				<p>
					<label><input type="checkbox" name="sync_profile" value="1"> Samakan juga billing di <strong>profil customer #<?php echo (int) $customer_id; ?></strong> (supaya order berikutnya ikut benar)</label>
				</p>
			<?php endif; ?>

			<p class="description">Perubahan dicatat di catatan order (nilai lama → baru). Status, produk, dan total order tidak diubah, dan tidak ada email yang dikirim ke customer.</p>
			<?php submit_button( 'Simpan Billing' ); ?>
		</form>

		<script>
		( function () {
			var form = document.getElementById( 'blm-ubo-form' );
			var btn  = document.getElementById( 'blm-ubo-copy' );
			if ( ! form || ! btn ) { return; }
			var shipping = JSON.parse( form.getAttribute( 'data-shipping' ) || '{}' );
			btn.addEventListener( 'click', function () {
				[ 'first_name', 'last_name', 'company', 'address_1', 'address_2', 'city', 'state', 'postcode', 'country', 'phone' ].forEach( function ( key ) {
					var el = document.getElementById( 'blm-ubo-' + key );
					if ( el && shipping[ key ] ) { el.value = shipping[ key ]; }
				} );
			} );
		} )();
		</script>
		<?php
	}
}

BLM_Update_Billing_Order::init();
