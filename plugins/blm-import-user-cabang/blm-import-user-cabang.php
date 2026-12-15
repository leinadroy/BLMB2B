<?php
/**
 * Plugin Name: BLM Import User Cabang
 * Description: Plugin sekali pakai untuk membuat 729 akun cabang BSI baru (file "Tambahan User SIMA All Region", sheet Tambahan) dari Users > Import User Cabang. Username BSI_[kode cabang], email bank_bsi+[kode]@gmail.com, role Wholesale Customer, nama depan & belakang = nama cabang, alamat billing & shipping = alamat cabang, phone 021, meta bsi_kode_cabang / bsi_area / bsi_region. Password diketik admin di form (tidak disimpan). Username/email yang sudah ada dilewati, tidak ditimpa. Tidak mengirim email ke user. Semua akun yang dibuat dicatat untuk rollback. Nonaktifkan & hapus setelah selesai. Akses: Administrator.
 * Version: 1.0.0
 * Author: BLM
 * Text Domain: blm-import-user-cabang
 */

defined( 'ABSPATH' ) || exit;

final class BLM_Import_User_Cabang {

	const SLUG    = 'blm-import-user-cabang';
	const CAP     = 'manage_options';
	const NONCE   = 'blm_iuc';
	const LOG     = 'blm_iuc_created';
	const ROLE    = 'wholesale_customer';
	const PHONE   = '021';
	const BATCH   = 25;
	const MIN_LEN = 8;
	/** Akun cabang lama yang jadi sumber meta data perusahaan (untuk Print PO). */
	const REF_USER = 'BSI_ID0010045';

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'wp_ajax_blm_iuc_check', array( __CLASS__, 'ajax_check' ) );
		add_action( 'wp_ajax_blm_iuc_run', array( __CLASS__, 'ajax_run' ) );
		add_action( 'wp_ajax_blm_iuc_rollback', array( __CLASS__, 'ajax_rollback' ) );
	}

	public static function menu() {
		add_submenu_page( 'users.php', 'Import User Cabang', 'Import User Cabang', self::CAP, self::SLUG, array( __CLASS__, 'render' ) );
	}

	/** Data cabang dari data-cabang.json (kode, nama, area, region, alamat). */
	private static function rows() {
		static $rows = null;
		if ( null === $rows ) {
			$json = file_get_contents( __DIR__ . '/data-cabang.json' );
			$rows = json_decode( (string) $json, true );
			$rows = is_array( $rows ) ? array_values( $rows ) : array();
		}
		return $rows;
	}

	private static function username( $row ) {
		return 'BSI_' . $row['kode'];
	}

	/** Huruf kecil, sama seperti 334 akun lama (bank_bsi+id0010045@gmail.com). */
	private static function email( $row ) {
		return 'bank_bsi+' . strtolower( $row['kode'] ) . '@gmail.com';
	}

	/** Status satu baris: 'baru', 'ada' (username/email sudah dipakai) atau pesan error. */
	private static function status( $row ) {
		if ( empty( $row['kode'] ) || ! preg_match( '/^ID\d{7}$/', $row['kode'] ) ) {
			return 'Kode cabang tidak valid';
		}
		if ( '' === trim( (string) $row['nama'] ) || '' === trim( (string) $row['alamat'] ) ) {
			return 'Nama/alamat kosong';
		}
		if ( username_exists( self::username( $row ) ) || email_exists( self::email( $row ) ) ) {
			return 'ada';
		}
		return 'baru';
	}

	private static function guard() {
		if ( ! current_user_can( self::CAP ) ) {
			wp_send_json_error( 'Tidak punya akses.', 403 );
		}
		check_ajax_referer( self::NONCE, 'nonce' );
	}

	/** Meta data perusahaan PT BSI disalin dari akun cabang lama. */
	private static function company_meta() {
		$ref = get_user_by( 'login', self::REF_USER );
		$out = array();
		foreach ( array( 'nama_perusahaan', 'npwp_perusahaan', 'alamat_perusahaan' ) as $key ) {
			$val = $ref ? get_user_meta( $ref->ID, $key, true ) : '';
			if ( '' !== $val ) {
				$out[ $key ] = $val;
			}
		}
		return $out;
	}

	public static function ajax_check() {
		self::guard();
		$count = array( 'baru' => 0, 'ada' => 0, 'error' => 0 );
		$errors = array();
		foreach ( self::rows() as $row ) {
			$st = self::status( $row );
			if ( 'baru' === $st || 'ada' === $st ) {
				$count[ $st ]++;
			} else {
				$count['error']++;
				$errors[] = ( $row['kode'] ?? '?' ) . ': ' . $st;
			}
		}
		wp_send_json_success(
			array(
				'total'   => count( self::rows() ),
				'count'   => $count,
				'errors'  => array_slice( $errors, 0, 50 ),
				'company' => self::company_meta(),
				'role_ok' => (bool) get_role( self::ROLE ),
			)
		);
	}

	/** Proses baris [offset, offset+size). Yang sudah ada dilewati. */
	public static function ajax_run() {
		self::guard();
		$pass   = isset( $_POST['pass'] ) ? (string) wp_unslash( $_POST['pass'] ) : '';
		$offset = max( 0, (int) ( $_POST['offset'] ?? 0 ) );
		$size   = min( self::BATCH, max( 1, (int) ( $_POST['size'] ?? self::BATCH ) ) );

		if ( strlen( $pass ) < self::MIN_LEN ) {
			wp_send_json_error( 'Password minimal ' . self::MIN_LEN . ' karakter.' );
		}
		if ( ! get_role( self::ROLE ) ) {
			wp_send_json_error( 'Role ' . self::ROLE . ' tidak ditemukan.' );
		}

		$rows    = self::rows();
		$company = self::company_meta();
		$log     = get_option( self::LOG, array() );
		$result  = array( 'created' => array(), 'skipped' => 0, 'errors' => array() );

		foreach ( array_slice( $rows, $offset, $size ) as $row ) {
			$st = self::status( $row );
			if ( 'ada' === $st ) {
				$result['skipped']++;
				continue;
			}
			if ( 'baru' !== $st ) {
				$result['errors'][] = $row['kode'] . ': ' . $st;
				continue;
			}

			$nama   = trim( $row['nama'] );
			$alamat = trim( $row['alamat'] );
			$email  = self::email( $row );

			// wp_insert_user tidak mengirim email notifikasi akun baru.
			$user_id = wp_insert_user(
				array(
					'user_login'   => self::username( $row ),
					'user_email'   => $email,
					'user_pass'    => $pass,
					'first_name'   => $nama,
					'last_name'    => $nama,
					'display_name' => $nama,
					'role'         => self::ROLE,
				)
			);
			if ( is_wp_error( $user_id ) ) {
				$result['errors'][] = $row['kode'] . ': ' . $user_id->get_error_message();
				continue;
			}

			// Billing: company kosong, nama belakang kosong (sama dengan akun lama, supaya nama di order/PO tidak dobel).
			$meta = array(
				'billing_first_name'  => $nama,
				'billing_last_name'   => '',
				'billing_company'     => '',
				'billing_address_1'   => $alamat,
				'billing_country'     => 'ID',
				'billing_email'       => $email,
				'billing_phone'       => self::PHONE,
				'shipping_first_name' => $nama,
				'shipping_last_name'  => '',
				'shipping_company'    => $nama,
				'shipping_address_1'  => $alamat,
				'shipping_country'    => 'ID',
				'shipping_phone'      => self::PHONE,
				'bsi_kode_cabang'     => $row['kode'],
				'bsi_area'            => trim( $row['area'] ),
				'bsi_region'          => trim( $row['region'] ),
			) + $company;
			foreach ( $meta as $key => $val ) {
				update_user_meta( $user_id, $key, $val );
			}

			$log[] = array( 'id' => $user_id, 'kode' => $row['kode'], 'time' => current_time( 'mysql' ) );
			$result['created'][] = self::username( $row );
		}

		update_option( self::LOG, $log, false );
		$result['next']  = $offset + $size;
		$result['done']  = $result['next'] >= count( $rows );
		$result['total'] = count( $rows );
		$result['log']   = count( $log );
		wp_send_json_success( $result );
	}

	/** Hapus HANYA akun yang tercatat dibuat plugin ini dan belum punya order. */
	public static function ajax_rollback() {
		self::guard();
		if ( 'HAPUS' !== ( $_POST['confirm'] ?? '' ) ) {
			wp_send_json_error( 'Ketik HAPUS untuk konfirmasi.' );
		}
		require_once ABSPATH . 'wp-admin/includes/user.php';

		$log     = get_option( self::LOG, array() );
		$batch   = array_splice( $log, 0, self::BATCH );
		$deleted = 0;
		$kept    = array();
		foreach ( $batch as $item ) {
			$user = get_user_by( 'id', (int) $item['id'] );
			if ( ! $user ) {
				continue;
			}
			// Pengaman: hanya akun BSI_ wholesale yang cocok dengan log.
			if ( 'BSI_' . $item['kode'] !== $user->user_login || ! in_array( self::ROLE, (array) $user->roles, true ) ) {
				continue;
			}
			if ( function_exists( 'wc_get_customer_order_count' ) && wc_get_customer_order_count( $user->ID ) > 0 ) {
				$kept[] = $item;
				continue;
			}
			if ( wp_delete_user( $user->ID ) ) {
				$deleted++;
			}
		}
		// Akun yang punya order ditaruh di belakang supaya tidak menghalangi batch berikutnya.
		$log = array_merge( $log, $kept );
		update_option( self::LOG, $log, false );
		wp_send_json_success(
			array(
				'deleted' => $deleted,
				'kept'    => count( $kept ),
				'left'    => count( $log ) - count( $kept ),
			)
		);
	}

	public static function render() {
		if ( ! current_user_can( self::CAP ) ) {
			return;
		}
		$rows  = self::rows();
		$log   = get_option( self::LOG, array() );
		$nonce = wp_create_nonce( self::NONCE );
		?>
		<div class="wrap">
			<h1>Import User Cabang BSI</h1>
			<p>Data: <strong><?php echo esc_html( count( $rows ) ); ?></strong> cabang dari <code>data-cabang.json</code>.
				Akun yang sudah dibuat plugin ini: <strong id="blm-iuc-logcount"><?php echo esc_html( count( $log ) ); ?></strong>.</p>

			<h2>1. Cek data (dry run)</h2>
			<p>Tidak menulis apa pun. Menghitung akun yang akan dibuat dan yang dilewati (sudah ada).</p>
			<p><button type="button" class="button" id="blm-iuc-check">Cek data</button></p>

			<h2>2. Buat akun</h2>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="blm-iuc-pass">Password untuk akun baru</label></th>
					<td><input type="password" id="blm-iuc-pass" class="regular-text" autocomplete="new-password">
						<p class="description">Minimal <?php echo esc_html( self::MIN_LEN ); ?> karakter. Tidak disimpan di situs selain sebagai password akun.</p></td>
				</tr>
			</table>
			<p>
				<button type="button" class="button" id="blm-iuc-test">Tes: buat 1 akun</button>
				<button type="button" class="button button-primary" id="blm-iuc-all">Buat semua (batch <?php echo esc_html( self::BATCH ); ?>)</button>
				<button type="button" class="button" id="blm-iuc-stop" disabled>Stop</button>
			</p>

			<pre id="blm-iuc-out" style="background:#fff;border:1px solid #c3c4c7;padding:12px;max-height:420px;overflow:auto;white-space:pre-wrap"></pre>

			<h2>Rollback</h2>
			<p>Menghapus <strong>hanya</strong> akun yang tercatat dibuat plugin ini dan belum punya order. Ketik <code>HAPUS</code>:</p>
			<p><input type="text" id="blm-iuc-confirm" class="small-text" style="width:100px">
				<button type="button" class="button" id="blm-iuc-rollback">Hapus akun hasil import</button></p>
		</div>
		<script>
		(function () {
			var nonce = <?php echo wp_json_encode( $nonce ); ?>, total = <?php echo (int) count( $rows ); ?>;
			var out = document.getElementById('blm-iuc-out'), stop = false;
			var btns = ['blm-iuc-check', 'blm-iuc-test', 'blm-iuc-all', 'blm-iuc-rollback'].map(function (id) { return document.getElementById(id); });
			var stopBtn = document.getElementById('blm-iuc-stop');

			function log(msg) { out.textContent += msg + '\n'; out.scrollTop = out.scrollHeight; }
			function busy(on) { btns.forEach(function (b) { b.disabled = on; }); stopBtn.disabled = !on; }
			function post(action, data) {
				var body = new FormData();
				body.append('action', action);
				body.append('nonce', nonce);
				Object.keys(data || {}).forEach(function (k) { body.append(k, data[k]); });
				return fetch(ajaxurl, { method: 'POST', body: body, credentials: 'same-origin' })
					.then(function (r) { return r.json(); })
					.then(function (r) { if (!r.success) { throw new Error(r.data || 'Gagal'); } return r.data; });
			}

			document.getElementById('blm-iuc-check').onclick = function () {
				busy(true); log('Cek data...');
				post('blm_iuc_check').then(function (d) {
					log('Total ' + d.total + ' | akan dibuat ' + d.count.baru + ' | sudah ada (dilewati) ' + d.count.ada + ' | error ' + d.count.error);
					d.errors.forEach(function (e) { log('  ! ' + e); });
					log('Role wholesale_customer: ' + (d.role_ok ? 'ada' : 'TIDAK ADA'));
					log('Meta perusahaan disalin: ' + (Object.keys(d.company).join(', ') || '(tidak ada)'));
				}).catch(function (e) { log('ERROR: ' + e.message); }).finally(function () { busy(false); });
			};

			function pass() {
				var p = document.getElementById('blm-iuc-pass').value;
				if (p.length < <?php echo (int) self::MIN_LEN; ?>) { alert('Isi password dulu (minimal <?php echo (int) self::MIN_LEN; ?> karakter).'); return null; }
				return p;
			}

			function run(offset, size, once) {
				var p = pass(); if (p === null) { busy(false); return; }
				if (stop) { log('Dihentikan di baris ' + offset + '. Klik "Buat semua" lagi untuk lanjut (yang sudah dibuat dilewati).'); busy(false); return; }
				post('blm_iuc_run', { pass: p, offset: offset, size: size }).then(function (d) {
					log('Baris ' + (offset + 1) + '-' + Math.min(d.next, total) + ': dibuat ' + d.created.length + ', dilewati ' + d.skipped + (d.created.length ? ' (' + d.created.join(', ') + ')' : ''));
					d.errors.forEach(function (e) { log('  ! ' + e); });
					document.getElementById('blm-iuc-logcount').textContent = d.log;
					if (once && !d.created.length && !d.done) { return run(d.next, size, once); }
					if (once || d.done) { log(d.done ? 'SELESAI.' : 'Tes selesai. Cek akun di Users, lalu klik "Buat semua".'); busy(false); return; }
					run(d.next, size, once);
				}).catch(function (e) { log('ERROR di baris ' + (offset + 1) + ': ' + e.message + ' — klik lagi untuk lanjut.'); busy(false); });
			}

			document.getElementById('blm-iuc-test').onclick = function () { stop = false; busy(true); log('Tes 1 akun...'); run(0, 1, true); };
			document.getElementById('blm-iuc-all').onclick = function () {
				if (!confirm('Buat semua akun cabang yang belum ada?')) { return; }
				stop = false; busy(true); log('Mulai import...'); run(0, <?php echo (int) self::BATCH; ?>, false);
			};
			stopBtn.onclick = function () { stop = true; stopBtn.disabled = true; };

			document.getElementById('blm-iuc-rollback').onclick = function () {
				var c = document.getElementById('blm-iuc-confirm').value;
				if (c !== 'HAPUS') { alert('Ketik HAPUS dulu.'); return; }
				if (!confirm('Hapus semua akun hasil import plugin ini?')) { return; }
				busy(true);
				(function step() {
					post('blm_iuc_rollback', { confirm: c }).then(function (d) {
						log('Rollback: dihapus ' + d.deleted + ', disimpan (punya order) ' + d.kept + ', sisa ' + d.left);
						document.getElementById('blm-iuc-logcount').textContent = d.left + d.kept;
						if (d.left > 0 && d.deleted > 0) { step(); } else { log('Rollback selesai.'); busy(false); }
					}).catch(function (e) { log('ERROR rollback: ' + e.message); busy(false); });
				})();
			};
		})();
		</script>
		<?php
	}
}

BLM_Import_User_Cabang::init();
