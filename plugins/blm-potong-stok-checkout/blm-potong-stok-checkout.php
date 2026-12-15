<?php
/**
 * Plugin Name: BLM Potong Stok Checkout
 * Description: Stok produk langsung dipotong saat order dibuat lewat checkout, untuk semua metode pembayaran dan status (termasuk Pembayaran tertunda). Memakai fungsi bawaan WooCommerce, jadi stok tidak terpotong dua kali dan tetap kembali otomatis jika order Dibatalkan.
 * Version: 1.0.0
 * Author: BLM
 * Text Domain: blm-potong-stok-checkout
 */

defined( 'ABSPATH' ) || exit;

// Checkout klasik (shortcode / Elementor): dipanggil setelah order dibuat, sebelum proses pembayaran.
add_action( 'woocommerce_checkout_order_processed', 'blm_psc_potong_stok', 5, 1 );

// Checkout block (Store API).
add_action( 'woocommerce_store_api_checkout_order_processed', 'blm_psc_potong_stok', 5, 1 );

function blm_psc_potong_stok( $order ) {
	$order = $order instanceof WC_Order ? $order : wc_get_order( $order );
	if ( ! $order ) {
		return;
	}

	// wc_maybe_reduce_stock_levels() cek flag "_order_stock_reduced",
	// jadi aman kalau gateway (mis. BACS on-hold) memanggilnya lagi.
	wc_maybe_reduce_stock_levels( $order->get_id() );
}
