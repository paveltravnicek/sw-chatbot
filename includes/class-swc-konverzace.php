<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Historie konverzací (zadání, sekce 5 a 9).
 *
 * Tabulka {prefix}swc_konverzace, jeden řádek = jedna výměna (dotaz návštěvníka a odpověď
 * chatbota), nebo záznam, že návštěvník poslal formulář (bez obsahu zprávy – ta jde e-mailem).
 * Řádky jedné konverzace spojuje sloupec `konverzace` (hash relace a id konverzace z widgetu,
 * které se mění tlačítkem „Nová konverzace“).
 *
 * Texty zůstávají jen v databázi tohoto webu a nejvýš 30 dní – úklid běží denně cronem
 * a pro jistotu i při otevření záložky Konverzace. Agent texty neukládá.
 */
class SWC_Konverzace {

	const DB_VERZE  = 1;
	const DB_OPTION = 'swc_db_konverzace';
	const CRON_HOOK = 'swc_uklid';
	const DNI       = 30;
	const NA_STRANU = 20;

	/** Stavy, kdy chatbot návštěvníkovi neodpověděl (filtr „bez odpovědi“). */
	const BEZ_ODPOVEDI = array( 'nevim', 'limit', 'nedostupne', 'offline', 'bez_licence' );

	private static $instance = null;

	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		// Na init (ne admin_init): po aktualizaci pluginu se má první konverzace uložit, i když
		// do administrace zatím nikdo nepřišel. Volba je autoload, takže kontrola nic nestojí.
		add_action( 'init', array( __CLASS__, 'maybe_install' ) );
		add_action( self::CRON_HOOK, array( __CLASS__, 'uklid' ) );
		add_action( 'swc_po_zprave', array( __CLASS__, 'zapis_zpravu' ), 10, 5 );
		add_action( 'swc_po_formulari', array( __CLASS__, 'zapis_formular' ), 10, 2 );
	}

	public static function tabulka() {
		global $wpdb;
		return $wpdb->prefix . 'swc_konverzace';
	}

	/* ---------- Instalace ---------- */

	public static function maybe_install() {
		if ( (int) get_option( self::DB_OPTION, 0 ) >= self::DB_VERZE ) {
			return;
		}
		self::install();
	}

	public static function install() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$t = self::tabulka();
		dbDelta(
			"CREATE TABLE {$t} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			konverzace char(32) NOT NULL DEFAULT '',
			cas datetime NOT NULL DEFAULT '1970-01-01 00:00:00',
			stav varchar(12) NOT NULL DEFAULT '',
			dotaz text NOT NULL,
			odpoved text NOT NULL,
			stranka varchar(300) NOT NULL DEFAULT '',
			oprava_id bigint(20) unsigned NOT NULL DEFAULT 0,
			PRIMARY KEY  (id),
			KEY konverzace (konverzace),
			KEY cas (cas)
			) {$wpdb->get_charset_collate()};"
		);
		update_option( self::DB_OPTION, self::DB_VERZE, true );
		self::schedule_cron();
	}

	public static function schedule_cron() {
		if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
			wp_schedule_event( time() + 2 * HOUR_IN_SECONDS, 'daily', self::CRON_HOOK );
		}
	}

	public static function clear_cron() {
		$ts = wp_next_scheduled( self::CRON_HOOK );
		if ( $ts ) {
			wp_unschedule_event( $ts, self::CRON_HOOK );
		}
	}

	/** Smaže výměny starší než 30 dní. */
	public static function uklid() {
		global $wpdb;
		if ( (int) get_option( self::DB_OPTION, 0 ) < 1 ) {
			return;
		}
		$wpdb->query( $wpdb->prepare( 'DELETE FROM ' . self::tabulka() . ' WHERE cas < %s', gmdate( 'Y-m-d H:i:s', time() - self::DNI * DAY_IN_SECONDS ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	}

	/* ---------- Zápis (z widgetu) ---------- */

	/**
	 * Klíč konverzace: relace (cookie) + id konverzace z widgetu. Hash, aby nešlo
	 * zapisovat do cizí konverzace, ani když někdo id z widgetu uhodne.
	 */
	public static function klic( $relace, $id_z_widgetu ) {
		$id = preg_replace( '/[^a-z0-9]/', '', strtolower( (string) $id_z_widgetu ) );
		return substr( hash( 'sha256', (string) $relace . '|' . substr( $id, 0, 32 ) ), 0, 32 );
	}

	private static function stranka( $url ) {
		$url = esc_url_raw( (string) $url );
		// Jen adresy tohoto webu, bez query a kotvy – stačí vědět, na které stránce se ptal.
		if ( '' === $url || wp_parse_url( $url, PHP_URL_HOST ) !== wp_parse_url( home_url(), PHP_URL_HOST ) ) {
			return '';
		}
		$path = (string) wp_parse_url( $url, PHP_URL_PATH );
		return mb_substr( '' !== $path ? $path : '/', 0, 300 );
	}

	public static function zapis_zpravu( $konverzace, $dotaz, $stav, $odpoved = '', $stranka = '' ) {
		global $wpdb;
		if ( (int) get_option( self::DB_OPTION, 0 ) < 1 || '' === (string) $konverzace ) {
			return;
		}
		$wpdb->insert(
			self::tabulka(),
			array(
				'konverzace' => substr( (string) $konverzace, 0, 32 ),
				'cas'        => current_time( 'mysql', true ),
				'stav'       => substr( sanitize_key( (string) $stav ), 0, 12 ),
				'dotaz'      => mb_substr( (string) $dotaz, 0, 1000 ),
				'odpoved'    => mb_substr( (string) $odpoved, 0, 5000 ),
				'stranka'    => self::stranka( $stranka ),
			)
		);
	}

	public static function zapis_formular( $konverzace, $stranka = '' ) {
		self::zapis_zpravu( $konverzace, '', 'formular', '', $stranka );
	}

	/* ---------- Čtení (administrace) ---------- */

	private static function filtr_sql( $filtr ) {
		if ( 'bez' === $filtr ) {
			return 'HAVING bez > 0';
		}
		if ( 'formular' === $filtr ) {
			return 'HAVING formulare > 0';
		}
		return '';
	}

	private static function bez_in() {
		return "'" . implode( "','", self::BEZ_ODPOVEDI ) . "'";
	}

	/**
	 * Stránka konverzací: [seznam, celkem]. Každá konverzace má souhrn a pole výměn.
	 */
	public static function seznam( $filtr, $strana ) {
		global $wpdb;
		$t = self::tabulka();
		$bez = self::bez_in();
		$having = self::filtr_sql( $filtr );
		$skupiny = "SELECT konverzace, MIN(cas) AS od, MAX(cas) AS do_, SUM(stav <> 'formular') AS dotazu,
			SUM(stav IN ({$bez})) AS bez, SUM(stav = 'formular') AS formulare
			FROM {$t} GROUP BY konverzace {$having}";
		$celkem = (int) $wpdb->get_var( "SELECT COUNT(*) FROM ({$skupiny}) x" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$strana = max( 1, (int) $strana );
		$radky = $wpdb->get_results( $wpdb->prepare( "{$skupiny} ORDER BY do_ DESC LIMIT %d OFFSET %d", self::NA_STRANU, ( $strana - 1 ) * self::NA_STRANU ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( ! $radky ) {
			return array( array(), $celkem );
		}
		$klice = wp_list_pluck( $radky, 'konverzace' );
		$ph = implode( ',', array_fill( 0, count( $klice ), '%s' ) );
		$vymeny = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$t} WHERE konverzace IN ({$ph}) ORDER BY cas, id", $klice ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$podle = array();
		foreach ( $vymeny as $v ) {
			$podle[ $v['konverzace'] ][] = $v;
		}
		foreach ( $radky as &$r ) {
			$r['vymeny'] = isset( $podle[ $r['konverzace'] ] ) ? $podle[ $r['konverzace'] ] : array();
		}
		unset( $r );
		return array( $radky, $celkem );
	}

	/** Souhrn za posledních 30 dní pro hlavičku záložky. */
	public static function souhrn() {
		global $wpdb;
		$t = self::tabulka();
		$bez = self::bez_in();
		$r = $wpdb->get_row( "SELECT COUNT(DISTINCT konverzace) AS konverzaci, SUM(stav <> 'formular') AS dotazu, SUM(stav IN ({$bez})) AS bez, SUM(stav = 'formular') AS formulare FROM {$t}", ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return array_map( 'intval', is_array( $r ) ? $r : array( 'konverzaci' => 0, 'dotazu' => 0, 'bez' => 0, 'formulare' => 0 ) );
	}

	public static function vymena( $id ) {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::tabulka() . ' WHERE id=%d', (int) $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	}

	public static function nastav_opravu( $id, $oprava_id ) {
		global $wpdb;
		$wpdb->update( self::tabulka(), array( 'oprava_id' => (int) $oprava_id ), array( 'id' => (int) $id ) );
	}

	/** Oprava ve Znalostech byla smazána: výměny, které na ni odkazovaly, jdou zase opravit. */
	public static function zrus_opravu( $oprava_id ) {
		global $wpdb;
		if ( (int) $oprava_id > 0 ) {
			$wpdb->update( self::tabulka(), array( 'oprava_id' => 0 ), array( 'oprava_id' => (int) $oprava_id ) );
		}
	}

	public static function smaz_konverzaci( $konverzace ) {
		global $wpdb;
		$wpdb->delete( self::tabulka(), array( 'konverzace' => substr( preg_replace( '/[^a-f0-9]/', '', (string) $konverzace ), 0, 32 ) ) );
	}

	/** Popisek stavu výměny pro administraci: [text, modifikátor] nebo null u běžné odpovědi. */
	public static function stav_popisek( $stav ) {
		$map = array(
			'nevim'       => array( 'Nevěděl', 'warn' ),
			'mimo'        => array( 'Mimo téma', 'muted' ),
			'limit'       => array( 'Vyčerpané zprávy', 'warn' ),
			'nedostupne'  => array( 'Nedostupný', 'warn' ),
			'offline'     => array( 'Neodpovídal', 'warn' ),
			'bez_licence' => array( 'Bez licence', 'warn' ),
		);
		return isset( $map[ $stav ] ) ? $map[ $stav ] : null;
	}
}
