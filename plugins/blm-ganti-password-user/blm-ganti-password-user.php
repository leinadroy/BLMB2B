<?php
/**
 * Plugin Name: BLM Ganti Password User
 * Description: Ganti password user dari Users > Ganti Password User. Masukkan username (atau email), cek data user, lalu pilih password acak yang kuat (ditampilkan sekali untuk disalin) atau ketik password baru. Hanya untuk user role Wholesale Customer / Customer (akun admin & staf tidak bisa diganti dari sini). Opsional logout user dari semua perangkat. Setiap perubahan dicatat (siapa, kapan, user mana) tanpa menyimpan password. Tidak mengirim email ke user. Akses: Administrator & Store/Shop Manager.
 * Version: 1.0.0
 * Author: BLM
 * Text Domain: blm-ganti-password-user
 */

defined( 'ABSPATH' ) || exit;

final class BLM_Ganti_Password_User {

	const SLUG     = 'blm-ganti-password-user';
	const CAP      = 'manage_woocommerce';
	const NONCE    = 'blm_gpu_save';
	const LOG      = 'blm_gpu_log';
	const LOG_MAX  = 50;
	const MIN_LEN  = 8;

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
	}

	/** Role user yang password-nya boleh diganti dari halaman ini. */
	private static function target_roles() {
		return (array) apply_filters( 'blm_gpu_allowed_roles', array( 'wholesale_customer', 'customer' ) );
	}

	private static function can_use() {
		return current_user_can( 'manage_options' ) || current_user_can( self::CAP );
	}

	public static function menu() {
		add_submenu_page( 'users.php', 'Ganti Password User', 'Ganti Password User', self::CAP, self::SLUG, array( __CLASS__, 'render' ) );
	}

	/** Cari user dari username, lalu email. */
	private static function find_user( $input ) {
		$input = trim( (string) $input );
		if ( '' === $input ) {
			return false;
		}
		$user = get_user_by( 'login', $input );
		if ( ! $user && is_email( $input ) ) {
			$user = get_user_by( 'email', $input );
		}
		return $user;
	}

	/** Pesan error kalau user tidak boleh diganti dari sini, atau '' kalau boleh. */
	private static function target_error( $user ) {
		if ( ! $user ) {
			return 'User tidak ditemukan.';
		}
		if ( get_current_user_id() === $user->ID ) {
			return 'Untuk mengganti password akun Anda sendiri, gunakan halaman Profil.';
		}
		if ( ! array_intersect( (array) $user->roles, self::target_roles() ) ) {
			return 'User ini bukan Wholesale Customer / Customer. Password akun admin atau staf tidak bisa diganti dari halaman ini.';
		}
		return '';
	}

	private static function page_url( $login = '' ) {
		$args = array( 'page' => self::SLUG );
		if ( '' !== $login ) {
			$args['user'] = $login;
		}
		return add_query_arg( $args, admin_url( 'users.php' ) );
	}

	private static function add_log( $user, $mode, $logout ) {
		$log   = get_option( self::LOG, array() );
		$admin = wp_get_current_user();
		array_unshift(
			$log,
			array(
				'time'   => current_time( 'mysql' ),
				'by'     => $admin->user_login,
				'target' => $user->user_login,
				'id'     => $user->ID,
				'mode'   => $mode,
				'logout' => $logout,
			)
		);
		update_option( self::LOG, array_slice( $log, 0, self::LOG_MAX ), false );
	}

	/**
	 * Proses form ganti password. Hasil ditampilkan langsung di respons ini (tanpa redirect),
	 * jadi password acak tidak pernah disimpan di database/transient.
	 *
	 * @return array{type:string,text:string,password?:string}|null
	 */
	private static function handle_post() {
		if ( 'POST' !== $_SERVER['REQUEST_METHOD'] || empty( $_POST['blm_gpu_action'] ) ) {
			return null;
		}
		check_admin_referer( self::NONCE );

		$user  = self::find_user( sanitize_user( wp_unslash( $_POST['user_login'] ?? '' ) ) );
		$error = self::target_error( $user );
		if ( $error ) {
			return array( 'type' => 'error', 'text' => $error );
		}

		$mode = ( isset( $_POST['mode'] ) && 'manual' === $_POST['mode'] ) ? 'manual' : 'acak';
		if ( 'manual' === $mode ) {
			// Password tidak di-sanitize supaya karakter khusus tetap utuh; hanya di-unslash.
			$password = (string) wp_unslash( $_POST['pass1'] ?? '' );
			$confirm  = (string) wp_unslash( $_POST['pass2'] ?? '' );
			if ( strlen( $password ) < self::MIN_LEN ) {
				return array( 'type' => 'error', 'text' => sprintf( 'Password minimal %d karakter. Tidak ada yang diubah.', self::MIN_LEN ) );
			}
			if ( $password !== $confirm ) {
				return array( 'type' => 'error', 'text' => 'Konfirmasi password tidak sama. Tidak ada yang diubah.' );
			}
			if ( preg_match( '/\s/', $password ) ) {
				return array( 'type' => 'error', 'text' => 'Password tidak boleh mengandung spasi. Tidak ada yang diubah.' );
			}
		} else {
			$password = wp_generate_password( 14, true, false );
		}

		wp_set_password( $password, $user->ID );

		$logout = ! empty( $_POST['logout_all'] );
		if ( $logout ) {
			WP_Session_Tokens::get_instance( $user->ID )->destroy_all();
		}

		self::add_log( $user, $mode, $logout );

		$result = array(
			'type' => 'success',
			'text' => sprintf( 'Password user %s berhasil diganti%s.', $user->user_login, $logout ? ' dan user di-logout dari semua perangkat' : '' ),
		);
		if ( 'acak' === $mode ) {
			$result['password'] = $password;
		}
		return $result;
	}

	public static function render() {
		if ( ! self::can_use() ) {
			wp_die( 'Anda tidak punya akses ke halaman ini.' );
		}
		$result = self::handle_post();
		$raw    = isset( $_GET['user'] ) ? sanitize_user( wp_unslash( $_GET['user'] ) ) : '';
		$user   = self::find_user( $raw );
		?>
		<div class="wrap">
			<h1>Ganti Password User</h1>

			<?php if ( $result ) : ?>
				<div class="notice notice-<?php echo esc_attr( $result['type'] ); ?>">
					<p><strong><?php echo esc_html( $result['text'] ); ?></strong></p>
					<?php if ( ! empty( $result['password'] ) ) : ?>
						<p>Password baru (hanya tampil sekali, salin sekarang):</p>
						<p>
							<input type="text" id="blm-gpu-new" readonly value="<?php echo esc_attr( $result['password'] ); ?>" class="regular-text code" style="font-size:16px" onclick="this.select()">
							<button type="button" class="button" onclick="var i=document.getElementById('blm-gpu-new');i.select();navigator.clipboard&&navigator.clipboard.writeText(i.value);this.textContent='Tersalin';">Salin</button>
						</p>
					<?php endif; ?>
					<p class="description">Kirim password ke user lewat jalur yang aman dan minta user menggantinya setelah login.</p>
				</div>
			<?php endif; ?>

			<form method="get" action="<?php echo esc_url( admin_url( 'users.php' ) ); ?>" style="margin:16px 0">
				<input type="hidden" name="page" value="<?php echo esc_attr( self::SLUG ); ?>">
				<label for="blm-gpu-user"><strong>Username / Email</strong></label>
				<input type="text" id="blm-gpu-user" name="user" value="<?php echo esc_attr( $raw ); ?>" placeholder="mis. BSI_ID0010033" class="regular-text" autocomplete="off" autofocus>
				<?php submit_button( 'Cari User', 'secondary', '', false ); ?>
			</form>

			<?php
			if ( '' !== $raw ) {
				$error = self::target_error( $user );
				if ( $error ) {
					echo '<div class="notice notice-error"><p>' . esc_html( $error ) . '</p></div>';
				} else {
					self::render_user_form( $user );
				}
			}
			self::render_log();
			?>
		</div>
		<?php
	}

	private static function render_user_form( WP_User $user ) {
		$roles = wp_roles()->get_names();
		$names = array_map(
			function ( $role ) use ( $roles ) {
				return isset( $roles[ $role ] ) ? translate_user_role( $roles[ $role ] ) : $role;
			},
			(array) $user->roles
		);
		?>
		<table class="widefat striped" style="max-width:700px;margin-bottom:20px">
			<tbody>
				<tr><th style="width:180px">Username</th><td><strong><?php echo esc_html( $user->user_login ); ?></strong> (ID <?php echo (int) $user->ID; ?>)</td></tr>
				<tr><th>Nama</th><td><?php echo esc_html( $user->display_name ); ?></td></tr>
				<tr><th>Email</th><td><?php echo esc_html( $user->user_email ); ?></td></tr>
				<tr><th>Role</th><td><?php echo esc_html( implode( ', ', $names ) ); ?></td></tr>
				<tr><th>Terdaftar</th><td><?php echo esc_html( get_date_from_gmt( $user->user_registered, 'd M Y H:i' ) ); ?></td></tr>
				<tr><th></th><td><a href="<?php echo esc_url( get_edit_user_link( $user->ID ) ); ?>">Buka profil user →</a></td></tr>
			</tbody>
		</table>

		<form method="post" action="<?php echo esc_url( self::page_url( $user->user_login ) ); ?>" autocomplete="off">
			<?php wp_nonce_field( self::NONCE ); ?>
			<input type="hidden" name="blm_gpu_action" value="save">
			<input type="hidden" name="user_login" value="<?php echo esc_attr( $user->user_login ); ?>">

			<table class="form-table" role="presentation">
				<tbody>
					<tr>
						<th scope="row">Password baru</th>
						<td>
							<label><input type="radio" name="mode" value="acak" checked> Buat password acak yang kuat (disarankan)</label><br>
							<label><input type="radio" name="mode" value="manual"> Ketik password sendiri</label>
							<div id="blm-gpu-manual" style="display:none;margin-top:10px">
								<p><input type="password" name="pass1" class="regular-text" placeholder="Password baru" autocomplete="new-password"></p>
								<p><input type="password" name="pass2" class="regular-text" placeholder="Ulangi password baru" autocomplete="new-password"></p>
								<p class="description">Minimal <?php echo (int) self::MIN_LEN; ?> karakter, tanpa spasi.</p>
							</div>
						</td>
					</tr>
					<tr>
						<th scope="row">Sesi login</th>
						<td><label><input type="checkbox" name="logout_all" value="1" checked> Logout user dari semua perangkat</label></td>
					</tr>
				</tbody>
			</table>
			<p class="description">Password lama langsung tidak berlaku. Tidak ada email yang dikirim ke user.</p>
			<?php submit_button( 'Ganti Password', 'primary', 'submit', true, array( 'onclick' => "return confirm('Ganti password user " . esc_js( $user->user_login ) . "?');" ) ); ?>
		</form>

		<script>
		( function () {
			var box = document.getElementById( 'blm-gpu-manual' );
			document.querySelectorAll( 'input[name="mode"]' ).forEach( function ( r ) {
				r.addEventListener( 'change', function () { box.style.display = 'manual' === this.value && this.checked ? 'block' : 'none'; } );
			} );
		} )();
		</script>
		<?php
	}

	private static function render_log() {
		$log = get_option( self::LOG, array() );
		if ( ! $log ) {
			return;
		}
		echo '<h2 style="margin-top:32px">Riwayat Ganti Password</h2>';
		echo '<table class="widefat striped" style="max-width:900px"><thead><tr><th>Waktu</th><th>Oleh</th><th>User</th><th>Jenis</th><th>Logout semua perangkat</th></tr></thead><tbody>';
		foreach ( array_slice( $log, 0, 20 ) as $row ) {
			printf(
				'<tr><td>%s</td><td>%s</td><td>%s</td><td>%s</td><td>%s</td></tr>',
				esc_html( $row['time'] ),
				esc_html( $row['by'] ),
				esc_html( $row['target'] ),
				esc_html( 'manual' === $row['mode'] ? 'Diketik admin' : 'Acak' ),
				esc_html( $row['logout'] ? 'Ya' : 'Tidak' )
			);
		}
		echo '</tbody></table>';
	}
}

BLM_Ganti_Password_User::init();
