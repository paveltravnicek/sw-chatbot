<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Spojení s SW Agentem (server-to-server). Licenční klíč odchází jen odsud – nikdy
 * do prohlížeče návštěvníka. Klíč ke Claudovi plugin vůbec nezná, je jen v Agentovi.
 */
class SWC_Agent {

	public static function url( $cesta ) {
		$base = (string) apply_filters( 'swc_agent_url', SWC_AGENT_URL );
		return rtrim( $base, '/' ) . '/kchat/v1/' . ltrim( $cesta, '/' );
	}

	/** Doména webu tak, jak ji zná licence (bez www). */
	public static function domena() {
		$host = (string) wp_parse_url( home_url(), PHP_URL_HOST );
		return preg_replace( '/^www\./i', '', strtolower( $host ) );
	}

	/**
	 * POST na Agenta. Vrací pole z JSON odpovědi, nebo null při výpadku spojení
	 * či nesmyslné odpovědi (plugin pak jede podle posledního známého stavu).
	 */
	public static function post( $cesta, array $data, $timeout = 15 ) {
		$res = wp_remote_post(
			self::url( $cesta ),
			array(
				'timeout' => $timeout,
				'headers' => array( 'Content-Type' => 'application/json; charset=utf-8' ),
				'body'    => wp_json_encode( $data ),
			)
		);
		if ( is_wp_error( $res ) ) {
			return null;
		}
		$kod  = (int) wp_remote_retrieve_response_code( $res );
		$json = json_decode( (string) wp_remote_retrieve_body( $res ), true );
		if ( $kod < 200 || $kod >= 300 || ! is_array( $json ) ) {
			return null;
		}
		return $json;
	}
}
