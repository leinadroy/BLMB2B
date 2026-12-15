<?php
/**
 * Plugin Name: BLM Filter Wholesale
 * Description: Filter produk (Filter Everything: Tipe Produk & Brand) dan dropdown "Urutkan" hanya tampil untuk role Wholesale Customer, Administrator, dan Store/Shop Manager. Untuk pengunjung lain sidebar filter tidak dirender (di server) dan daftar produk dibuat lebar penuh. Dropdown Urutkan (Gramasi, Harga, Terbaru) otomatis muncul di atas Loop Grid produk, atau taruh manual dengan shortcode [blm_urutkan]. Tidak mengubah halaman Elementor, produk, harga, maupun stok.
 * Version: 1.0.2
 * Author: BLM
 * Requires Plugins: woocommerce
 * Text Domain: blm-filter-wholesale
 */

defined( 'ABSPATH' ) || exit;

final class BLM_Filter_Wholesale {

	/** Container Elementor sidebar filter di halaman Produk (judul "Filter" + RESET + widget filter). */
	const HIDE_CONTAINERS = array( 'cc7b84e' );

	/** Container Elementor daftar produk, dibuat lebar penuh saat sidebar disembunyikan. */
	const GRID_CONTAINER = '03d8384';

	const FILTER_WIDGET = 'filter-everything-filters';
	const LOOP_WIDGET   = 'loop-grid';
	const PARAM         = 'urutkan';

	private static $sort_rendered = false;

	/** True selama Loop Grid produk sedang dirender, supaya urutan hanya diterapkan ke query daftar produk itu. */
	private static $in_loop = false;

	public static function init() {
		add_filter( 'elementor/element/is_dynamic_content', array( __CLASS__, 'exclude_from_cache' ), 10, 3 );
		add_action( 'admin_init', array( __CLASS__, 'maybe_clear_elementor_cache' ) );
		add_filter( 'elementor/frontend/widget/should_render', array( __CLASS__, 'widget_should_render' ), 10, 2 );
		add_filter( 'elementor/frontend/container/should_render', array( __CLASS__, 'container_should_render' ), 10, 2 );
		add_filter( 'pre_do_shortcode_tag', array( __CLASS__, 'block_fe_shortcodes' ), 10, 2 );
		add_action( 'elementor/frontend/widget/before_render', array( __CLASS__, 'inject_sort' ) );
		add_action( 'elementor/frontend/widget/after_render', array( __CLASS__, 'end_loop' ) );
		add_action( 'pre_get_posts', array( __CLASS__, 'apply_sort' ), 9999 );
		add_action( 'wp_head', array( __CLASS__, 'print_css' ) );
		add_shortcode( 'blm_urutkan', array( __CLASS__, 'shortcode_sort' ) );
	}

	/** Role yang boleh melihat filter & sort. */
	private static function allowed_roles() {
		return (array) apply_filters( 'blm_fw_allowed_roles', array( 'wholesale_customer', 'administrator', 'shop_manager', 'store_manager' ) );
	}

	private static function is_allowed() {
		static $allowed = null;
		if ( null === $allowed ) {
			$user    = wp_get_current_user();
			$allowed = $user->exists() && (bool) array_intersect( (array) $user->roles, self::allowed_roles() );
		}
		return $allowed;
	}

	/** Pilihan urutan: key => label. */
	private static function sort_options() {
		return array(
			''             => 'Default',
			'gramasi-asc'  => 'Gramasi: kecil → besar',
			'gramasi-desc' => 'Gramasi: besar → kecil',
			'harga-asc'    => 'Harga: rendah → tinggi',
			'harga-desc'   => 'Harga: tinggi → rendah',
			'terbaru'      => 'Terbaru',
		);
	}

	private static function current_sort() {
		$sort = isset( $_GET[ self::PARAM ] ) ? sanitize_key( wp_unslash( $_GET[ self::PARAM ] ) ) : '';
		return array_key_exists( $sort, self::sort_options() ) ? $sort : '';
	}

	/**
	 * Element Cache Elementor menyimpan HTML elemen statis sekali untuk semua user.
	 * Sidebar & widget filter ditandai dinamis supaya dirender per request (per role).
	 */
	public static function exclude_from_cache( $is_dynamic, $raw_data, $element = null ) {
		$id   = isset( $raw_data['id'] ) ? $raw_data['id'] : '';
		$name = isset( $raw_data['widgetType'] ) ? $raw_data['widgetType'] : '';
		if ( in_array( $id, self::HIDE_CONTAINERS, true ) || self::FILTER_WIDGET === $name ) {
			return true;
		}
		return $is_dynamic;
	}

	/** Bersihkan cache Elementor sekali setelah plugin dipasang/di-update, supaya HTML lama yang tersimpan tidak dipakai. */
	public static function maybe_clear_elementor_cache() {
		$version = get_file_data( __FILE__, array( 'Version' => 'Version' ) )['Version'];
		if ( get_option( 'blm_fw_cache_cleared' ) === $version || ! class_exists( '\Elementor\Plugin' ) ) {
			return;
		}
		\Elementor\Plugin::$instance->files_manager->clear_cache();
		update_option( 'blm_fw_cache_cleared', $version, false );
	}

	public static function widget_should_render( $should_render, $widget ) {
		if ( self::FILTER_WIDGET === $widget->get_name() && ! self::is_allowed() ) {
			return false;
		}
		return $should_render;
	}

	public static function container_should_render( $should_render, $element ) {
		if ( in_array( $element->get_id(), self::HIDE_CONTAINERS, true ) && ! self::is_allowed() ) {
			return false;
		}
		return $should_render;
	}

	public static function block_fe_shortcodes( $output, $tag ) {
		if ( in_array( $tag, array( 'fe_widget', 'fe_chips', 'fe_sort' ), true ) && ! self::is_allowed() ) {
			return '';
		}
		return $output;
	}

	/** Lebarkan daftar produk saat sidebar filter disembunyikan; gaya dropdown Urutkan. */
	public static function print_css() {
		if ( is_admin() ) {
			return;
		}
		echo '<style id="blm-filter-wholesale">';
		if ( ! self::is_allowed() ) {
			printf(
				'.elementor-element.elementor-element-%1$s{--width:100%%;width:100%%;max-width:100%%;flex-basis:100%%}',
				esc_attr( self::GRID_CONTAINER )
			);
		}
		// flex:0 0 auto, bukan flex-basis:100% — di HP container produk berarah kolom, sehingga basis 100% jadi setinggi container dan grid produk terdorong keluar layar.
		echo '.blm-urutkan{flex:0 0 auto;width:100%;max-width:100%;display:flex;justify-content:flex-end;align-items:center;gap:8px;margin:0 0 16px}'
			. '.blm-urutkan label{font-weight:600;margin:0;white-space:nowrap}'
			. '.blm-urutkan select{flex:0 1 220px;min-width:0;padding:6px 10px;border:1px solid #d0d5dd;border-radius:8px;background:#fff}';
		echo '</style>';
	}

	private static function render_sort() {
		$current = self::current_sort();
		$keep    = array();
		foreach ( (array) $_GET as $key => $value ) {
			$key = sanitize_key( $key );
			// Reset halaman (pagination) saat urutan diganti.
			if ( self::PARAM === $key || 'paged' === $key || 0 === strpos( $key, 'e-page-' ) || is_array( $value ) ) {
				continue;
			}
			$keep[ $key ] = sanitize_text_field( wp_unslash( $value ) );
		}

		ob_start();
		?>
		<form class="blm-urutkan" method="get" action="">
			<?php foreach ( $keep as $key => $value ) : ?>
				<input type="hidden" name="<?php echo esc_attr( $key ); ?>" value="<?php echo esc_attr( $value ); ?>">
			<?php endforeach; ?>
			<label for="blm-urutkan-select">Urutkan</label>
			<select id="blm-urutkan-select" name="<?php echo esc_attr( self::PARAM ); ?>" onchange="this.form.submit()">
				<?php foreach ( self::sort_options() as $key => $label ) : ?>
					<option value="<?php echo esc_attr( $key ); ?>"<?php selected( $current, $key ); ?>><?php echo esc_html( $label ); ?></option>
				<?php endforeach; ?>
			</select>
			<noscript><button type="submit">Terapkan</button></noscript>
		</form>
		<?php
		self::$sort_rendered = true;
		return ob_get_clean();
	}

	public static function shortcode_sort() {
		return self::is_allowed() && ! self::$sort_rendered ? self::render_sort() : '';
	}

	private static function is_product_loop( $widget ) {
		return self::LOOP_WIDGET === $widget->get_name() && 'product' === $widget->get_settings( '_skin' );
	}

	/** Tampilkan dropdown Urutkan di atas Loop Grid produk (sekali per halaman) dan tandai awal render. */
	public static function inject_sort( $widget ) {
		if ( ! self::is_allowed() || ! self::is_product_loop( $widget ) ) {
			return;
		}
		self::$in_loop = true;
		if ( ! self::$sort_rendered ) {
			echo self::render_sort(); // phpcs:ignore WordPress.Security.EscapeOutput -- di-escape di render_sort().
		}
	}

	public static function end_loop( $widget ) {
		if ( self::is_product_loop( $widget ) ) {
			self::$in_loop = false;
		}
	}

	/** Terapkan urutan ke query produk yang dijalankan Loop Grid produk. */
	public static function apply_sort( $query ) {
		if ( ! self::$in_loop || is_admin() || $query->is_main_query() || ! self::is_allowed() ) {
			return;
		}
		if ( ! in_array( 'product', (array) $query->get( 'post_type' ), true ) ) {
			return;
		}
		$sort = self::current_sort();
		if ( '' === $sort ) {
			return;
		}
		$args = self::sorted_args( $query->query_vars, $sort );
		foreach ( array( 'meta_query', 'orderby', 'order', 'meta_key' ) as $key ) {
			$query->set( $key, isset( $args[ $key ] ) ? $args[ $key ] : '' );
		}
	}

	/** Kembalikan query vars dengan urutan sesuai pilihan. */
	private static function sorted_args( $args, $sort ) {
		if ( 'terbaru' === $sort ) {
			$args['orderby'] = array( 'date' => 'DESC', 'ID' => 'DESC' );
			unset( $args['order'], $args['meta_key'] );
			return $args;
		}

		list( $field, $dir ) = explode( '-', $sort );
		$meta_key            = 'gramasi' === $field ? 'gramasi' : '_price';
		$order               = 'asc' === $dir ? 'ASC' : 'DESC';

		// Klausa bernama + NOT EXISTS supaya produk tanpa nilai tetap tampil (di akhir/awal), tidak hilang.
		$sort_query = array(
			'relation'      => 'OR',
			'blm_sort_val'  => array(
				'key'  => $meta_key,
				'type' => 'NUMERIC',
			),
			'blm_sort_none' => array(
				'key'     => $meta_key,
				'compare' => 'NOT EXISTS',
			),
		);
		$existing           = ! empty( $args['meta_query'] ) ? $args['meta_query'] : array();
		$args['meta_query'] = $existing ? array( 'relation' => 'AND', $existing, $sort_query ) : $sort_query; // phpcs:ignore WordPress.DB.SlowDBQuery
		$args['orderby']    = array(
			'blm_sort_val' => $order,
			'title'        => 'ASC',
		);
		unset( $args['order'], $args['meta_key'] );
		return $args;
	}
}

BLM_Filter_Wholesale::init();
