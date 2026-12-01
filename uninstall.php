<?php
/**
 * Odinstalace pluginu Chatbot.
 *
 * Naplánovaná kontrola licence se ruší vždy. Data (nastavení, licence, znalosti,
 * konverzace) se smažou jen tehdy, když to správce v Nastavení výslovně zapnul –
 * jinak zůstanou pro případnou novou instalaci.
 */
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

foreach ( array( 'swc_licence_checkin', 'swc_reindex' ) as $swc_hook ) {
	$swc_cron = wp_next_scheduled( $swc_hook );
	if ( $swc_cron ) {
		wp_unschedule_event( $swc_cron, $swc_hook );
	}
}

$swc_nastaveni = get_option( 'swc_nastaveni', array() );
if ( is_array( $swc_nastaveni ) && ! empty( $swc_nastaveni['smazat_data'] ) ) {
	foreach ( array( 'swc_nastaveni', 'swc_licence', 'swc_db_verze', 'swc_vybrane', 'swc_index', 'swc_vzhled' ) as $swc_opt ) {
		delete_option( $swc_opt );
	}
	global $wpdb;
	// Konverzace přibudou v další verzi; DROP IF EXISTS je bezpečný i bez tabulky.
	foreach ( array( 'swc_znalosti', 'swc_konverzace' ) as $swc_tab ) {
		$wpdb->query( 'DROP TABLE IF EXISTS `' . esc_sql( $wpdb->prefix . $swc_tab ) . '`' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}
}
