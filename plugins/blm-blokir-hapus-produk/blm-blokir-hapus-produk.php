<?php
/**
 * Plugin Name: BLM Blokir Hapus Produk
 * Description: Role Store/Shop Manager tidak bisa menghapus produk WooCommerce (Tempat Sampah, Hapus Permanen, bulk action, termasuk link "Hapus Secara Permanen" tambahan dari plugin lain, maupun REST API). Link hapus disembunyikan dan setiap percobaan hapus diblokir di server. Edit, tambah, harga, dan stok produk tetap bisa. Administrator tidak terpengaruh. Nonaktifkan plugin untuk mengembalikan akses (tidak mengubah data role di database).
 * Version: 1.1.0
 * Author: BLM
 * Requires Plugins: woocommerce
 * Text Domain: blm-blokir-hapus-produk
 */

defined( 'ABSPATH' ) || exit;

final class BLM_Blokir_Hapus_Produk {

	/** Role yang diblokir hapus produk. */
	const ROLES = array( 'shop_manager', 'store_manager' );

	/** Capability hapus produk yang dicabut (hanya saat runtime, tidak disimpan ke DB). */
	const CAPS = array(
		'delete_products',
		'delete_published_products',
		'delete_private_products',
		'delete_others_products',
	);

	/** Row action / bulk action yang berhubungan dengan hapus. */
	const ROW_KEYS = array( 'trash', 'delete', 'permanent_delete' );

	public static function init() {
		add_filter( 'user_has_cap', array( __CLASS__, 'cabut_cap' ), 99, 4 );
		add_filter( 'pre_trash_post', array( __CLASS__, 'blokir' ), 99, 2 );
		add_filter( 'pre_delete_post', array( __CLASS__, 'blokir' ), 99, 2 );

		// Sembunyikan link & bulk action hapus (termasuk tambahan plugin lain).
		add_filter( 'post_row_actions', array( __CLASS__, 'hapus_row_actions' ), 9999, 2 );
		add_filter( 'bulk_actions-edit-product', array( __CLASS__, 'hapus_bulk_actions' ), 9999 );
		add_action( 'admin_footer-edit.php', array( __CLASS__, 'script_list' ), 9999 );
		add_action( 'admin_head-post.php', array( __CLASS__, 'css_edit' ) );

		// Tolak request hapus sebelum plugin lain sempat memprosesnya.
		add_action( 'admin_init', array( __CLASS__, 'tolak_request' ), 0 );
	}

	/** True kalau user termasuk role yang diblokir dan bukan administrator. */
	private static function diblokir( $user = null ) {
		if ( null === $user ) {
			if ( ! is_user_logged_in() ) {
				return false;
			}
			$user = wp_get_current_user();
		}
		if ( ! $user instanceof WP_User || ! $user->exists() ) {
			return false;
		}
		$roles = (array) $user->roles;
		if ( in_array( 'administrator', $roles, true ) ) {
			return false;
		}
		return (bool) array_intersect( self::ROLES, $roles );
	}

	private static function tolak() {
		wp_die(
			esc_html__( 'Maaf, role Anda tidak diizinkan menghapus produk. Hubungi Administrator.', 'blm-blokir-hapus-produk' ),
			esc_html__( 'Akses ditolak', 'blm-blokir-hapus-produk' ),
			array( 'response' => 403, 'back_link' => true )
		);
	}

	/** Cabut capability hapus produk → tombol Trash/Delete bawaan hilang, REST API menolak. */
	public static function cabut_cap( $allcaps, $caps, $args, $user ) {
		if ( self::diblokir( $user ) ) {
			foreach ( self::CAPS as $cap ) {
				$allcaps[ $cap ] = false;
			}
		}
		return $allcaps;
	}

	/** Pengaman terakhir: tolak trash/hapus produk oleh role yang diblokir, lewat jalur apa pun. */
	public static function blokir( $check, $post ) {
		if ( null !== $check || ! $post instanceof WP_Post || 'product' !== $post->post_type ) {
			return $check;
		}
		if ( ! self::diblokir() ) {
			return $check;
		}
		if ( wp_doing_ajax() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			return false;
		}
		self::tolak();
	}

	/** Hapus link Tempat Sampah / Hapus Permanen di daftar produk. */
	public static function hapus_row_actions( $actions, $post ) {
		if ( $post instanceof WP_Post && 'product' === $post->post_type && self::diblokir() ) {
			foreach ( self::ROW_KEYS as $key ) {
				unset( $actions[ $key ] );
			}
		}
		return $actions;
	}

	public static function hapus_bulk_actions( $actions ) {
		if ( self::diblokir() ) {
			foreach ( array_keys( $actions ) as $key ) {
				if ( in_array( $key, self::ROW_KEYS, true ) || false !== strpos( $key, 'delete' ) ) {
					unset( $actions[ $key ] );
				}
			}
		}
		return $actions;
	}

	/** Buang opsi bulk "Hapus Secara Permanen" yang disisipkan via JavaScript oleh plugin lain. */
	public static function script_list() {
		if ( ! self::diblokir() || 'product' !== ( $_GET['post_type'] ?? '' ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			return;
		}
		?>
		<style>.post-type-product .row-actions .trash,.post-type-product .row-actions .delete,.post-type-product .row-actions .permanent_delete{display:none!important}</style>
		<script>
		(function () {
			function bersihkan() {
				document.querySelectorAll('select[name="action"] option, select[name="action2"] option').forEach(function (o) {
					if (/trash|delete/i.test(o.value)) { o.remove(); }
				});
			}
			bersihkan();
			if (window.jQuery) { jQuery(bersihkan); jQuery(window).on('load', bersihkan); }
		})();
		</script>
		<?php
	}

	/** Sembunyikan "Pindahkan ke Tempat Sampah" di halaman edit produk. */
	public static function css_edit() {
		global $post;
		if ( $post instanceof WP_Post && 'product' === $post->post_type && self::diblokir() ) {
			echo '<style>#delete-action{display:none!important}</style>';
		}
	}

	/** Tolak request hapus produk (row action / bulk action dari WordPress maupun plugin lain). */
	public static function tolak_request() {
		if ( wp_doing_ajax() || ! self::diblokir() ) {
			return;
		}
		global $pagenow;
		// phpcs:disable WordPress.Security.NonceVerification
		$aksi = array_filter(
			array(
				sanitize_key( wp_unslash( $_REQUEST['action'] ?? '' ) ),
				sanitize_key( wp_unslash( $_REQUEST['action2'] ?? '' ) ),
			)
		);
		$hapus = false;
		foreach ( $aksi as $a ) {
			if ( false !== strpos( $a, 'trash' ) || false !== strpos( $a, 'delete' ) ) {
				$hapus = true;
			}
		}
		if ( ! $hapus ) {
			return;
		}

		if ( 'edit.php' === $pagenow && 'product' === ( $_REQUEST['post_type'] ?? '' ) ) {
			self::tolak();
		}
		if ( 'post.php' === $pagenow ) {
			$id = absint( $_REQUEST['post'] ?? 0 );
			if ( $id && 'product' === get_post_type( $id ) ) {
				self::tolak();
			}
		}
		// phpcs:enable
	}
}

BLM_Blokir_Hapus_Produk::init();
