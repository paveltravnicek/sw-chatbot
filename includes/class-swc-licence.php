<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Licence chatbota: licenční klíč a poslední známý stav z Agenta.
 *
 * Stav se zjišťuje check-inem (kchat/v1/stav) – po uložení klíče, tlačítkem „Ověřit teď“
 * a dvakrát denně cronem. Check-in zároveň předá Agentovi e-mail pro upozornění a verzi
 * pluginu. Každá odpověď chatu stav taky obnoví (od další fáze).
 *
 * Bez platné licence je administrace jen pro čtení a widget ukáže jen kontaktní formulář.
 * Když Agent není dostupný, platí poslední známý stav – ale jen do konce známé platnosti.
 */
class SWC_Licence {

	const OPTION    = 'swc_licence';
	const CRON_HOOK = 'swc_licence_checkin';

	private static $instance = null;

	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		add_action( self::CRON_HOOK, array( $this, 'checkin' ) );
		// Agent si při spuštění zkoušky ověřuje, že požadavek přišel opravdu z tohoto webu.
		add_action( 'wp_ajax_nopriv_swc_overeni', array( __CLASS__, 'ajax_overeni' ) );
		add_action( 'wp_ajax_swc_overeni', array( __CLASS__, 'ajax_overeni' ) );
	}

	/** Vrátí jednorázový token, dokud běží žádost o zkoušku (nejvýš 10 minut). */
	public static function ajax_overeni() {
		nocache_headers();
		$t = get_transient( 'swc_overeni' );
		wp_send_json( array( 'token' => is_string( $t ) ? $t : '' ) );
	}

	/**
	 * Požádá Agenta o zkušební licenci pro tento web. Agent zavolá zpátky
	 * admin-ajax.php?action=swc_overeni a porovná token – tím ověří doménu.
	 */
	public static function spustit_zkousku() {
		if ( '' !== self::klic() ) {
			return array( 'ok' => false, 'message' => 'Licenční klíč už je zadaný.' );
		}
		$token = wp_generate_password( 40, false, false );
		set_transient( 'swc_overeni', $token, 10 * MINUTE_IN_SECONDS );
		$odp = SWC_Agent::post(
			'zkouska',
			array(
				'domain'      => SWC_Agent::domena(),
				'overeni_url' => admin_url( 'admin-ajax.php' ),
				'token'       => $token,
				'email'       => SWC_Nastaveni::get()['email'],
				'verze'       => SWC_VERSION,
			),
			30
		);
		delete_transient( 'swc_overeni' );
		if ( null === $odp ) {
			return array( 'ok' => false, 'message' => 'Nepodařilo se spojit se Smart Websites. Zkuste to prosím za chvíli.' );
		}
		if ( empty( $odp['ok'] ) || empty( $odp['licence_key'] ) ) {
			return array( 'ok' => false, 'message' => isset( $odp['message'] ) ? sanitize_text_field( (string) $odp['message'] ) : '' );
		}
		self::nastav_klic( (string) $odp['licence_key'] );
		return array( 'ok' => self::je_platna() );
	}

	public static function schedule_cron() {
		if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
			wp_schedule_event( time() + 5 * MINUTE_IN_SECONDS, 'twicedaily', self::CRON_HOOK );
		}
	}

	public static function clear_cron() {
		$ts = wp_next_scheduled( self::CRON_HOOK );
		if ( $ts ) {
			wp_unschedule_event( $ts, self::CRON_HOOK );
		}
	}

	/* ---------- Uložený stav ---------- */

	private static function vychozi() {
		return array(
			'klic'          => '',
			'stav'          => 'chybi',   // chybi | ok | bez_licence | nedostupne
			'licence'       => '',        // zkusebni | aktivni | vyprsela | vypnuta (z Agenta)
			'duvod'         => '',
			'platnost_do'   => '',        // ISO 8601 (UTC)
			'platnost_text' => '',
			'balicek'       => '',
			'vyuziti'       => array(),
			'objednano'     => false,     // má licence objednávku (služba ve fakturaci)
			'objednat_url'  => '',        // stránka s objednávkou (posílá Agent při check-inu)
			'nouze'         => false,     // platba kartou neprošla: dočasný zkušební režim do zaplacení výzvy
			'overeno'       => 0,         // poslední pokus o spojení
			'uspech'        => 0,         // poslední úspěšná odpověď Agenta
		);
	}

	public static function get() {
		$s = get_option( self::OPTION, array() );
		return wp_parse_args( is_array( $s ) ? $s : array(), self::vychozi() );
	}

	private static function uloz( array $s ) {
		update_option( self::OPTION, $s, false );
	}

	public static function klic() {
		return (string) self::get()['klic'];
	}

	/** Klíč pro zobrazení – jen začátek a konec, celý se do stránky nevypisuje. */
	public static function klic_maskovany() {
		$k = self::klic();
		if ( strlen( $k ) < 12 ) {
			return $k;
		}
		return substr( $k, 0, 4 ) . str_repeat( '•', 8 ) . substr( $k, -6 );
	}

	/**
	 * Smí bot odpovídat? Licence zkušební nebo aktivní a známá platnost ještě neuplynula.
	 * Řídí read-only administrace i to, jestli widget nabídne chat, nebo jen formulář.
	 */
	public static function je_platna() {
		$s = self::get();
		if ( '' === $s['klic'] || ! in_array( $s['licence'], array( 'zkusebni', 'aktivni' ), true ) ) {
			return false;
		}
		$do = $s['platnost_do'] ? strtotime( $s['platnost_do'] ) : 0;
		return $do > time();
	}

	/**
	 * Uložený stav říká „licence neplatí“, ale klíč zadaný je: zeptá se Agenta hned, ne až při
	 * dalším check-inu (ten je jen dvakrát denně). Bez toho by po zaplacení těsně před koncem
	 * nebo po konci období widget až 12 hodin nabízel jen formulář, i když je zaplaceno.
	 * Nejvýš jednou za 10 minut, ať výpadek Agenta nebo doběhlá licence nezdržuje každého návštěvníka.
	 */
	public static function obnov_kdyz_neplatna() {
		$s = self::get();
		if ( '' === $s['klic'] || self::je_platna() || (int) $s['overeno'] > time() - 10 * MINUTE_IN_SECONDS ) {
			return;
		}
		$s['overeno'] = time();   // zapsat hned: souběžné požadavky už se ptát nebudou
		self::uloz( $s );
		self::instance()->checkin();
	}

	/** Pill v hero: [text, modifikátor]. */
	public static function pill() {
		$s = self::get();
		if ( '' === $s['klic'] ) {
			return array( 'Bez licence', 'off' );
		}
		if ( self::je_platna() ) {
			return 'zkusebni' === $s['licence'] ? array( 'Zkušební licence', 'trial' ) : array( 'Licence aktivní', 'ok' );
		}
		$map = array( 'vyprsela' => 'Licence vypršela', 'vypnuta' => 'Licence pozastavená' );
		return array( isset( $map[ $s['licence'] ] ) ? $map[ $s['licence'] ] : 'Licence neplatná', 'off' );
	}

	/* ---------- Check-in ---------- */

	/** Uloží nový klíč a hned ho ověří. Vrací stav po ověření. */
	public static function nastav_klic( $klic ) {
		$klic = strtoupper( preg_replace( '/[^A-Za-z0-9-]/', '', (string) $klic ) );
		$s = self::vychozi();
		$s['klic'] = $klic;
		self::uloz( $s );
		if ( '' === $klic ) {
			return self::get();
		}
		return self::instance()->checkin();
	}

	/** Zeptá se Agenta na stav licence (a předá mu e-mail a verzi). */
	public function checkin() {
		$s = self::get();
		if ( '' === $s['klic'] ) {
			return $s;
		}
		$s['overeno'] = time();
		$odp = SWC_Agent::post(
			'stav',
			array(
				'licence_key' => $s['klic'],
				'domain'      => SWC_Agent::domena(),
				'email'       => SWC_Nastaveni::get()['email'],
				'verze'       => SWC_VERSION,
			)
		);
		if ( null === $odp ) {
			// Agent nedostupný: necháme poslední známý stav, jen poznačíme pokus.
			$s['stav'] = 'nedostupne';
			self::uloz( $s );
			return $s;
		}
		self::zapis_stav( $odp, $s );
		return self::get();
	}

	/** Zapíše stav z odpovědi Agenta (check-in i odpověď chatu nesou stejné údaje). */
	public static function zapis_stav( array $odp, $s = null ) {
		if ( null === $s ) {
			$s = self::get();
		}
		$s['uspech']  = time();
		$s['overeno'] = time();
		if ( isset( $odp['stav'] ) && 'bez_licence' === $odp['stav'] ) {
			$s['stav']    = 'bez_licence';
			$s['duvod']   = isset( $odp['duvod'] ) ? sanitize_key( $odp['duvod'] ) : '';
			$s['licence'] = isset( $odp['licence'] ) ? sanitize_key( $odp['licence'] ) : ( 'klic' === $s['duvod'] || 'domena' === $s['duvod'] ? '' : $s['duvod'] );
			$s['vyuziti'] = array();
		} else {
			$s['stav']  = 'ok';
			$s['duvod'] = '';
			if ( isset( $odp['licence'] ) ) {
				$s['licence'] = sanitize_key( $odp['licence'] );
			}
		}
		if ( array_key_exists( 'platnost_do', $odp ) ) {
			$s['platnost_do']   = sanitize_text_field( (string) $odp['platnost_do'] );
			$s['platnost_text'] = isset( $odp['platnost_do_text'] ) ? sanitize_text_field( (string) $odp['platnost_do_text'] ) : '';
		}
		if ( array_key_exists( 'objednano', $odp ) ) {
			$s['objednano'] = ! empty( $odp['objednano'] );
		}
		if ( array_key_exists( 'nouze', $odp ) ) {
			$s['nouze'] = ! empty( $odp['nouze'] );
		}
		if ( array_key_exists( 'objednat_url', $odp ) ) {
			$u = esc_url_raw( (string) $odp['objednat_url'] );
			$s['objednat_url'] = preg_match( '#^https?://#', $u ) ? $u : '';   // adresu nastavuje Agent (tam jen https)
		}
		if ( isset( $odp['balicek'] ) ) {
			$s['balicek'] = sanitize_text_field( (string) $odp['balicek'] );
		}
		if ( isset( $odp['vyuziti'] ) && is_array( $odp['vyuziti'] ) ) {
			$v = $odp['vyuziti'];
			$s['vyuziti'] = array(
				'pouzito'     => (int) ( isset( $v['pouzito'] ) ? $v['pouzito'] : 0 ),
				'limit'       => (int) ( isset( $v['limit'] ) ? $v['limit'] : 0 ),
				'dnes'        => (int) ( isset( $v['dnes'] ) ? $v['dnes'] : 0 ),
				'denni_limit' => (int) ( isset( $v['denni_limit'] ) ? $v['denni_limit'] : 0 ),
				'obnova_text' => sanitize_text_field( (string) ( isset( $v['obnova_text'] ) ? $v['obnova_text'] : '' ) ),
				'obnova'      => isset( $v['obnova'] ) ? (int) strtotime( (string) $v['obnova'] ) : 0,
				'den'         => isset( $v['den'] ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) $v['den'] ) ? (string) $v['den'] : '',
				'zkusebni'    => ! empty( $v['zkusebni'] ),
			);
		}
		self::uloz( $s );
	}

	/** Odkaz na objednávku s doménou webu, nebo '' (licence už objednaná / Agent objednávky nepřijímá). */
	public static function objednat_odkaz() {
		$s = self::get();
		if ( ! empty( $s['objednano'] ) || '' === $s['objednat_url'] || ! in_array( $s['licence'], array( 'zkusebni', 'vyprsela' ), true ) ) {
			return '';
		}
		return add_query_arg( 'domena', rawurlencode( SWC_Agent::domena() ), $s['objednat_url'] );
	}

	/** Lidsky čitelné vysvětlení stavu pro administraci. */
	public static function popis() {
		$s = self::get();
		if ( '' === $s['klic'] ) {
			return 'Zadejte licenční klíč, který jste dostali od Smart Websites. Bez něj chatbot neodpovídá a návštěvníkům nabízí jen kontaktní formulář.';
		}
		if ( 'bez_licence' === $s['stav'] && 'klic' === $s['duvod'] ) {
			return 'Licenční klíč nebyl nalezen. Zkontrolujte, že je zadaný přesně.';
		}
		if ( 'bez_licence' === $s['stav'] && 'domena' === $s['duvod'] ) {
			return 'Licence patří jiné doméně než ' . SWC_Agent::domena() . '. Pokud se web přesunul, napište nám.';
		}
		if ( 'vypnuta' === $s['licence'] ) {
			return 'Licence je pozastavená. Chatbot nabízí jen kontaktní formulář.';
		}
		if ( 'vyprsela' === $s['licence'] || ( $s['platnost_do'] && strtotime( $s['platnost_do'] ) <= time() ) ) {
			return 'Licence vypršela. Chatbot nabízí jen kontaktní formulář, dokud nebude uhrazená výzva k platbě. Nastavení, znalosti i historie zůstávají.';
		}
		if ( 'nedostupne' === $s['stav'] ) {
			return 'Agenta se teď nepodařilo zastihnout, platí poslední známý stav. Zkusím to znovu později.';
		}
		if ( ! empty( $s['nouze'] ) ) {
			return 'Poslední platba kartou neprošla. Chatbot proto dočasně běží ve zkušebním režimu' . ( $s['platnost_text'] ? ' (do ' . $s['platnost_text'] . ')' : '' ) . '. Po zaplacení výzvy k platbě, kterou jsme vám poslali e-mailem, se zprávy vašeho balíčku obnoví.';
		}
		if ( 'zkusebni' === $s['licence'] ) {
			return ! empty( $s['objednano'] )
				? 'Běží zkušební období a objednávka je přijatá. Po zaplacení výzvy k platbě se chatbot přepne na objednaný balíček.'
				: 'Běží zkušební období. Pokud chcete chatbota používat i potom, objednejte si některý z balíčků.';
		}
		return '';
	}
}
