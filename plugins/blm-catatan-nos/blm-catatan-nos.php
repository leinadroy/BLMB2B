<?php
/**
 * Plugin Name: BLM Catatan NOS
 * Description: Di halaman Order Received (metode Transfer Bank / BACS), blok "Informasi Rekening Bank" diganti dengan pengingat "Jangan lupa untuk input NOS setelah PO berhasil". Pengaturan rekening & email order tidak diubah.
 * Version: 1.1.0
 * Author: BLM
 * Text Domain: blm-catatan-nos
 */

defined( 'ABSPATH' ) || exit;

// Kosongkan daftar rekening hanya saat tampil di halaman Order Received,
// supaya WooCommerce tidak mencetak blok "Informasi Rekening Bank".
add_filter( 'woocommerce_bacs_accounts', 'blm_catatan_nos_sembunyikan_rekening' );

function blm_catatan_nos_sembunyikan_rekening( $accounts ) {
	if ( did_action( 'woocommerce_thankyou_bacs' ) ) {
		return array();
	}
	return $accounts;
}

// BACS mencetak instruksi + rekening di prioritas 10, jadi 20 = di posisi yang sama.
add_action( 'woocommerce_thankyou_bacs', 'blm_catatan_nos_setelah_rekening', 20 );

function blm_catatan_nos_setelah_rekening( $order_id ) {
	echo '<p class="blm-catatan-nos" style="margin-top:16px;font-weight:600;">'
		. esc_html( 'Jangan lupa untuk input NOS setelah PO berhasil' )
		. '</p>';
}
