<?php
/**
 * Plugin Name:       BLM Export Order Excel
 * Description:       Export order WooCommerce ke Excel (.xlsx) dengan kolom Tanggal Order, No. Order, User, Nama Cabang, Region, Area Cabang, Nama Nasabah, Nama Sales, Produk, Qty, Harga Jual, Status. Satu baris per produk. Harga Jual = harga per unit yang dibayar di order (setelah diskon). Data cabang diambil dari meta order / profil user cabang BSI. Buka dari WooCommerce > Export Order Excel.
 * Version:           1.6.0
 * Author:            BLM
 * Requires PHP:      7.4
 * Requires Plugins:  woocommerce
 * Text Domain:       blm-export-order-excel
 */

defined( 'ABSPATH' ) || exit;

final class BLM_Export_Order_Excel {

	const PAGE_SLUG = 'blm-export-order-excel';
	const ACTION    = 'blm_export_order_excel';
	const BATCH     = 200;

	const HEADERS   = array( 'Tanggal Order', 'No. Order', 'User', 'Nama Cabang', 'Region', 'Area Cabang', 'Nama Nasabah', 'Nama Sales', 'Produk', 'Qty', 'Harga Jual', 'Status' );
	const QTY_COL   = 9;
	const PRICE_COL = 10;
	const WIDTHS    = array( 14, 12, 18, 32, 16, 26, 28, 24, 40, 7, 16, 18 );

	/** Status yang tidak dicentang secara default. */
	const DEFAULT_EXCLUDED = array( 'wc-failed', 'wc-cancelled', 'wc-checkout-draft' );

	/** @var array<string,array>|null Cache daftar cabang dari plugin BLM User Cabang BSI: kode => [kode, nama, area, region, alamat]. */
	private static $branches = null;

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 99 );
		add_action( 'admin_post_' . self::ACTION, array( __CLASS__, 'handle' ) );
	}

	public static function menu() {
		add_submenu_page( 'woocommerce', 'Export Order Excel', 'Export Order Excel', 'view_woocommerce_reports', self::PAGE_SLUG, array( __CLASS__, 'page' ) );
	}

	/* ---------- Halaman admin ---------- */

	public static function page() {
		$today    = current_time( 'Y-m-d' );
		$from     = current_time( 'Y-m-01' );
		$statuses = wc_get_order_statuses();
		$error    = isset( $_GET['blm_error'] ) ? sanitize_text_field( wp_unslash( $_GET['blm_error'] ) ) : '';
		?>
		<div class="wrap">
			<h1>Export Order Excel</h1>
			<p>Kolom: <strong><?php echo esc_html( implode( ' – ', self::HEADERS ) ); ?></strong>. Satu baris per produk.</p>
			<?php if ( $error ) : ?>
				<div class="notice notice-warning"><p><?php echo esc_html( $error ); ?></p></div>
			<?php endif; ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="<?php echo esc_attr( self::ACTION ); ?>">
				<?php wp_nonce_field( self::ACTION ); ?>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="blm_from">Tanggal order</label></th>
						<td>
							<input type="date" id="blm_from" name="from" value="<?php echo esc_attr( $from ); ?>" required>
							&nbsp;s/d&nbsp;
							<input type="date" id="blm_to" name="to" value="<?php echo esc_attr( $today ); ?>" required>
							<p class="description">
								Cepat:
								<a href="#" data-range="this">Bulan ini</a> ·
								<a href="#" data-range="last">Bulan lalu</a> ·
								<a href="#" data-range="year">Tahun ini</a>
							</p>
						</td>
					</tr>
					<tr>
						<th scope="row">Status</th>
						<td>
							<?php foreach ( $statuses as $key => $label ) : ?>
								<label style="display:inline-block;margin:0 16px 6px 0">
									<input type="checkbox" name="status[]" value="<?php echo esc_attr( $key ); ?>" <?php checked( ! in_array( $key, self::DEFAULT_EXCLUDED, true ) ); ?>>
									<?php echo esc_html( $label ); ?>
								</label>
							<?php endforeach; ?>
						</td>
					</tr>
				</table>
				<?php submit_button( 'Download Excel' ); ?>
			</form>
		</div>
		<script>
		document.querySelectorAll('[data-range]').forEach(function (a) {
			a.addEventListener('click', function (e) {
				e.preventDefault();
				var now = new Date(), y = now.getFullYear(), m = now.getMonth(), from, to;
				var fmt = function (d) { return d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0'); };
				if (a.dataset.range === 'this') { from = new Date(y, m, 1); to = now; }
				if (a.dataset.range === 'last') { from = new Date(y, m - 1, 1); to = new Date(y, m, 0); }
				if (a.dataset.range === 'year') { from = new Date(y, 0, 1); to = now; }
				document.getElementById('blm_from').value = fmt(from);
				document.getElementById('blm_to').value = fmt(to);
			});
		});
		</script>
		<?php
	}

	/* ---------- Export ---------- */

	public static function handle() {
		if ( ! current_user_can( 'view_woocommerce_reports' ) && ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( 'Tidak diizinkan.' );
		}
		check_admin_referer( self::ACTION );

		$from = isset( $_POST['from'] ) ? sanitize_text_field( wp_unslash( $_POST['from'] ) ) : '';
		$to   = isset( $_POST['to'] ) ? sanitize_text_field( wp_unslash( $_POST['to'] ) ) : '';
		if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $from ) || ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $to ) ) {
			self::back( 'Tanggal tidak valid.' );
		}
		if ( $from > $to ) {
			list( $from, $to ) = array( $to, $from );
		}

		$valid    = array_keys( wc_get_order_statuses() );
		$statuses = isset( $_POST['status'] ) ? array_map( 'sanitize_key', (array) wp_unslash( $_POST['status'] ) ) : array();
		$statuses = array_values( array_intersect( $statuses, $valid ) );
		if ( ! $statuses ) {
			self::back( 'Pilih minimal satu status.' );
		}

		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 300 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
		}

		$rows = self::collect_rows( $from, $to, $statuses );
		if ( ! $rows ) {
			self::back( 'Tidak ada order pada periode dan status tersebut.' );
		}

		$filename = 'Order-' . $from . '-sd-' . $to;
		if ( class_exists( 'ZipArchive' ) ) {
			self::send_xlsx( $rows, $filename . '.xlsx', $from, $to );
		} else {
			self::send_csv( $rows, $filename . '.csv' );
		}
		exit;
	}

	private static function back( $message ) {
		wp_safe_redirect( add_query_arg( array( 'page' => self::PAGE_SLUG, 'blm_error' => rawurlencode( $message ) ), admin_url( 'admin.php' ) ) );
		exit;
	}

	/**
	 * @return array<int,array> Baris: [Y-m-d, no. order, user, nama cabang, region, area, nasabah, sales, produk, qty, harga jual, status].
	 */
	public static function collect_rows( $from, $to, array $statuses ) {
		$rows = array();
		$page = 1;
		do {
			$orders = wc_get_orders(
				array(
					'type'         => 'shop_order',
					'status'       => $statuses,
					'date_created' => $from . '...' . $to,
					'orderby'      => 'date',
					'order'        => 'ASC',
					'limit'        => self::BATCH,
					'paged'        => $page,
				)
			);
			foreach ( $orders as $order ) {
				$info = self::order_info( $order );
				foreach ( $order->get_items() as $item ) {
					$rows[] = array(
						$info['date'],
						$info['number'],
						$info['user'],
						$info['cabang'],
						$info['region'],
						$info['area'],
						$info['nasabah'],
						$info['sales'],
						$item->get_name(),
						(float) $item->get_quantity(),
						// Harga per unit yang dibayar (setelah diskon, termasuk pajak bila ada).
						round( (float) $order->get_item_total( $item, true, false ), wc_get_price_decimals() ),
						$info['status'],
					);
				}
			}
			$page++;
		} while ( count( $orders ) === self::BATCH );

		return $rows;
	}

	private static function first_filled( array $values ) {
		foreach ( $values as $v ) {
			if ( is_scalar( $v ) && '' !== trim( (string) $v ) ) {
				return trim( (string) $v );
			}
		}
		return '';
	}

	private static function branch( $code ) {
		if ( null === self::$branches ) {
			self::$branches = array();
			if ( class_exists( 'BLM_User_Cabang_BSI' ) && is_callable( array( 'BLM_User_Cabang_BSI', 'branches' ) ) ) {
				foreach ( BLM_User_Cabang_BSI::branches() as $b ) {
					self::$branches[ strtoupper( $b[0] ) ] = $b;
				}
			}
		}
		$code = strtoupper( (string) $code );
		return isset( self::$branches[ $code ] ) ? self::$branches[ $code ] : null;
	}

	/**
	 * Nama Cabang & Nama Nasabah hanya dari meta order _blm_nama_cabang & _blm_nama_nasabah. Region/Area: meta order -> profil user cabang -> daftar cabang (plugin BLM User Cabang BSI).
	 */
	public static function order_info( $order ) {
		$user_id = $order->get_customer_id();
		$user    = $user_id ? get_userdata( $user_id ) : false;
		$umeta   = function ( $key ) use ( $user_id ) {
			return $user_id ? get_user_meta( $user_id, $key, true ) : '';
		};

		// Kode cabang: profil user, username BSI_xxx, atau email bank_bsi+id0010045@... / leinad.roy+id0010045@...
		$code = self::first_filled( array( $order->get_meta( 'bsi_kode_cabang' ), $umeta( 'bsi_kode_cabang' ) ) );
		if ( '' === $code && $user && 0 === stripos( $user->user_login, 'BSI_' ) ) {
			$code = substr( $user->user_login, 4 );
		}
		if ( '' === $code && preg_match( '/\+(id\d+)@/i', $order->get_billing_email(), $m ) ) {
			$code = $m[1];
		}
		$branch = $code ? self::branch( $code ) : null;

		$date = $order->get_date_created();

		return array(
			'date'    => $date ? $date->date_i18n( 'Y-m-d' ) : '',
			'number'  => (string) $order->get_order_number(),
			// Username akun pemesan (mis. BSI_ID0010045); kosong untuk order tamu.
			'user'    => $user ? $user->user_login : '',
			'cabang'  => self::first_filled( array( $order->get_meta( '_blm_nama_cabang' ) ) ),
			'region'  => self::first_filled( array( $order->get_meta( '_blm_region' ), $order->get_meta( 'bsi_region' ), $umeta( 'bsi_region' ), $branch ? $branch[3] : '' ) ),
			'area'    => self::first_filled( array( $order->get_meta( '_blm_area' ), $order->get_meta( 'bsi_area' ), $umeta( 'bsi_area' ), $branch ? $branch[2] : '' ) ),
			'nasabah' => self::first_filled( array( $order->get_meta( '_blm_nama_nasabah' ) ) ),
			'sales'   => self::first_filled( array( $order->get_meta( '_blm_nama_sales' ), $order->get_meta( '_wc_other/blm/nama-sales' ) ) ),
			'status'  => wc_get_order_status_name( $order->get_status() ),
		);
	}

	/* ---------- Penulis file ---------- */

	private static function download_headers( $filename, $type ) {
		nocache_headers();
		header( 'Content-Type: ' . $type );
		header( 'Content-Disposition: attachment; filename="' . $filename . '"' );
	}

	private static function send_csv( array $rows, $filename ) {
		self::download_headers( $filename, 'text/csv; charset=utf-8' );
		$out = fopen( 'php://output', 'w' );
		fwrite( $out, "\xEF\xBB\xBF" ); // BOM agar Excel membaca UTF-8.
		fputcsv( $out, self::HEADERS );
		foreach ( $rows as $r ) {
			fputcsv( $out, $r );
		}
		fclose( $out );
	}

	private static function xml( $value ) {
		$value = preg_replace( '/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}]/u', '', (string) $value );
		return htmlspecialchars( $value, ENT_QUOTES | ENT_XML1, 'UTF-8' );
	}

	private static function col( $index ) {
		$name = '';
		for ( $n = $index + 1; $n > 0; $n = intdiv( $n - 1, 26 ) ) {
			$name = chr( 65 + ( $n - 1 ) % 26 ) . $name;
		}
		return $name;
	}

	/** Tanggal Y-m-d menjadi nomor seri tanggal Excel. */
	private static function excel_date( $ymd ) {
		$ts = strtotime( $ymd . ' 00:00:00 UTC' );
		return false === $ts ? '' : (string) ( intdiv( $ts, 86400 ) + 25569 );
	}

	public static function build_xlsx( array $rows, $path, $title ) {
		$last = self::col( count( self::HEADERS ) - 1 );
		$n    = count( $rows ) + 1;

		$sheet  = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>';
		$sheet .= '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">';
		$sheet .= '<sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>';
		$sheet .= '<cols>';
		foreach ( self::WIDTHS as $i => $w ) {
			$sheet .= '<col min="' . ( $i + 1 ) . '" max="' . ( $i + 1 ) . '" width="' . $w . '" customWidth="1"/>';
		}
		$sheet .= '</cols><sheetData>';

		$sheet .= '<row r="1">';
		foreach ( self::HEADERS as $i => $h ) {
			$sheet .= '<c r="' . self::col( $i ) . '1" t="inlineStr" s="1"><is><t>' . self::xml( $h ) . '</t></is></c>';
		}
		$sheet .= '</row>';

		foreach ( $rows as $ri => $row ) {
			$r      = $ri + 2;
			$sheet .= '<row r="' . $r . '">';
			foreach ( $row as $ci => $value ) {
				$ref = self::col( $ci ) . $r;
				if ( 0 === $ci && '' !== self::excel_date( $value ) ) {
					$sheet .= '<c r="' . $ref . '" s="2"><v>' . self::excel_date( $value ) . '</v></c>';
				} elseif ( self::QTY_COL === $ci ) {
					$sheet .= '<c r="' . $ref . '" s="4"><v>' . ( 0 + $value ) . '</v></c>';
				} elseif ( self::PRICE_COL === $ci ) {
					$sheet .= '<c r="' . $ref . '" s="5"><v>' . ( 0 + $value ) . '</v></c>';
				} else {
					$sheet .= '<c r="' . $ref . '" t="inlineStr" s="3"><is><t xml:space="preserve">' . self::xml( $value ) . '</t></is></c>';
				}
			}
			$sheet .= '</row>';
		}
		$sheet .= '</sheetData><autoFilter ref="A1:' . $last . $n . '"/></worksheet>';

		$styles = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
			. '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
			. '<numFmts count="2"><numFmt numFmtId="164" formatCode="dd/mm/yyyy"/><numFmt numFmtId="165" formatCode="#,##0"/></numFmts>'
			. '<fonts count="2"><font><sz val="10"/><name val="Arial"/></font><font><b/><sz val="10"/><color rgb="FFFFFFFF"/><name val="Arial"/></font></fonts>'
			. '<fills count="3"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill><fill><patternFill patternType="solid"><fgColor rgb="FF1F4E78"/><bgColor indexed="64"/></patternFill></fill></fills>'
			. '<borders count="2"><border><left/><right/><top/><bottom/><diagonal/></border>'
			. '<border><left style="thin"><color rgb="FFBFBFBF"/></left><right style="thin"><color rgb="FFBFBFBF"/></right><top style="thin"><color rgb="FFBFBFBF"/></top><bottom style="thin"><color rgb="FFBFBFBF"/></bottom><diagonal/></border></borders>'
			. '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
			. '<cellXfs count="6">'
			. '<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
			. '<xf numFmtId="0" fontId="1" fillId="2" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf>'
			. '<xf numFmtId="164" fontId="0" fillId="0" borderId="1" xfId="0" applyNumberFormat="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center"/></xf>'
			. '<xf numFmtId="0" fontId="0" fillId="0" borderId="1" xfId="0" applyBorder="1"/>'
			. '<xf numFmtId="0" fontId="0" fillId="0" borderId="1" xfId="0" applyBorder="1" applyAlignment="1"><alignment horizontal="center"/></xf>'
			. '<xf numFmtId="165" fontId="0" fillId="0" borderId="1" xfId="0" applyNumberFormat="1" applyBorder="1"/>'
			. '</cellXfs><cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles></styleSheet>';

		$workbook = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
			. '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
			. '<sheets><sheet name="' . self::xml( substr( $title, 0, 31 ) ) . '" sheetId="1" r:id="rId1"/></sheets>'
			. '<definedNames><definedName name="_xlnm._FilterDatabase" localSheetId="0" hidden="1">\'' . self::xml( str_replace( "'", "''", substr( $title, 0, 31 ) ) ) . '\'!$A$1:$' . $last . '$' . $n . '</definedName></definedNames>'
			. '</workbook>';

		$zip = new ZipArchive();
		if ( true !== $zip->open( $path, ZipArchive::CREATE | ZipArchive::OVERWRITE ) ) {
			return false;
		}
		$zip->addFromString(
			'[Content_Types].xml',
			'<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
			. '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/>'
			. '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
			. '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
			. '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/></Types>'
		);
		$zip->addFromString(
			'_rels/.rels',
			'<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
			. '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>'
		);
		$zip->addFromString(
			'xl/_rels/workbook.xml.rels',
			'<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
			. '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
			. '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>'
		);
		$zip->addFromString( 'xl/workbook.xml', $workbook );
		$zip->addFromString( 'xl/styles.xml', $styles );
		$zip->addFromString( 'xl/worksheets/sheet1.xml', $sheet );
		return $zip->close();
	}

	private static function send_xlsx( array $rows, $filename, $from, $to ) {
		$path = wp_tempnam( 'blm-export-order' );
		if ( ! $path || ! self::build_xlsx( $rows, $path, 'Order ' . $from . ' sd ' . $to ) ) {
			self::send_csv( $rows, preg_replace( '/\.xlsx$/', '.csv', $filename ) );
			return;
		}
		self::download_headers( $filename, 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' );
		header( 'Content-Length: ' . filesize( $path ) );
		readfile( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		wp_delete_file( $path );
	}
}

BLM_Export_Order_Excel::init();
