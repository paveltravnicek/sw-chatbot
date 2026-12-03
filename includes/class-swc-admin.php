<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Administrace: vlastní položka v menu hned pod Stránkami, vzhled podle SW Design System
 * (hero s verzí, pill licence, karty s radiusem 18 px, přepínače) a záložky jako u Smart
 * Sale Window. Fonty ani základní styly WordPressu se nepřepisují.
 */
class SWC_Admin {

	const SLUG = 'sw-chatbot';

	private static $instance = null;
	private $hook = '';

	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		add_action( 'admin_menu', array( $this, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'assets' ) );
		add_action( 'admin_post_swc_ulozit', array( $this, 'handle_ulozit' ) );
		add_action( 'admin_post_swc_klic', array( $this, 'handle_klic' ) );
		add_action( 'admin_post_swc_overit', array( $this, 'handle_overit' ) );
		add_action( 'admin_post_swc_zkouska', array( $this, 'handle_zkouska' ) );
		add_action( 'admin_post_swc_zmena', array( $this, 'handle_zmena' ) );
		add_action( 'admin_post_swc_objednat', array( $this, 'handle_objednat' ) );
		add_action( 'admin_post_swc_vyber', array( $this, 'handle_vyber' ) );
		add_action( 'admin_post_swc_vzhled', array( $this, 'handle_vzhled' ) );
		add_action( 'admin_post_swc_reindex', array( $this, 'handle_reindex' ) );
		add_action( 'admin_post_swc_polozka', array( $this, 'handle_polozka' ) );
		add_action( 'admin_post_swc_polozka_smazat', array( $this, 'handle_polozka_smazat' ) );
		add_action( 'admin_post_swc_oprava_z', array( $this, 'handle_oprava_z' ) );
		add_action( 'admin_post_swc_konv_smazat', array( $this, 'handle_konv_smazat' ) );
		add_action( 'admin_post_swc_skryt', array( $this, 'handle_skryt' ) );
		add_action( 'wp_ajax_swc_test', array( $this, 'ajax_test' ) );
		add_action( 'admin_notices', array( $this, 'hlaska_nastenka' ) );
	}

	public static function zalozky() {
		return array(
			'nastaveni'  => 'Nastavení',
			'vzhled'     => 'Vzhled a texty',
			'znalosti'   => 'Znalosti',
			'konverzace' => 'Konverzace',
			'vyuziti'    => 'Licence a využití',
		);
	}

	public function menu() {
		$this->hook = add_menu_page( 'Chatbot', 'Chatbot', 'manage_options', self::SLUG, array( $this, 'render' ), 'dashicons-format-chat', 21 );
	}

	public function assets( $hook ) {
		if ( $hook !== $this->hook ) {
			return;
		}
		wp_enqueue_style( 'swc-admin', SWC_URL . 'assets/admin.css', array(), SWC_VERSION );
		wp_enqueue_script( 'swc-admin', SWC_URL . 'assets/admin.js', array(), SWC_VERSION, true );
	}

	private static function odkaz( $tab, array $navic = array() ) {
		return add_query_arg( array_merge( array( 'page' => self::SLUG, 'tab' => $tab ), $navic ), admin_url( 'admin.php' ) );
	}

	private static function zpet( $tab, $zprava, $druh = 'ok', array $navic = array(), $kotva = '' ) {
		wp_safe_redirect( self::odkaz( $tab, array_merge( $navic, array( 'swc_msg' => rawurlencode( $zprava ), 'swc_druh' => $druh ) ) ) . ( '' !== $kotva ? '#' . $kotva : '' ) );
		exit;
	}

	private static function opravneni( $nonce ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Nedostatečná oprávnění.', '', array( 'response' => 403 ) );
		}
		check_admin_referer( $nonce, 'swc_nonce' );
	}

	/* ---------- Akce ---------- */

	public function handle_ulozit() {
		self::opravneni( 'swc_ulozit' );
		if ( ! SWC_Licence::je_platna() ) {
			self::zpet( 'nastaveni', 'Bez platné licence je nastavení jen pro čtení.', 'warn' );
		}
		$in = isset( $_POST['swc'] ) && is_array( $_POST['swc'] ) ? wp_unslash( $_POST['swc'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- sanitizuje SWC_Nastaveni::sanitize()
		$stare = SWC_Nastaveni::get();
		$nove = SWC_Nastaveni::sanitize( $in );
		// Bot se nezapne, dokud není z čeho odpovídat (znalostní báze přibude v další verzi).
		$bez_znalosti = $nove['zapnuto'] && (int) apply_filters( 'swc_pocet_znalosti', 0 ) < 1;
		if ( $bez_znalosti ) {
			$nove['zapnuto'] = 0;
		}
		SWC_Nastaveni::save( $nove );
		// Změněný e-mail pro upozornění hned předáme Agentovi.
		if ( $nove['email'] !== $stare['email'] ) {
			SWC_Licence::instance()->checkin();
		}
		if ( '' === $nove['email'] ) {
			self::zpet( 'nastaveni', 'Nastavení uloženo, ale chybí e-mail pro zprávy z formuláře a upozornění – do jeho vyplnění se chatbot na webu nezobrazí.', 'warn' );
		}
		if ( $bez_znalosti ) {
			self::zpet( 'nastaveni', 'Nastavení uloženo, ale chatbot zůstává vypnutý – nejdřív přidejte něco do Znalostí.', 'warn' );
		}
		self::zpet( 'nastaveni', 'Nastavení uloženo.' );
	}

	public function handle_klic() {
		self::opravneni( 'swc_klic' );
		$klic = isset( $_POST['klic'] ) ? strtoupper( preg_replace( '/[^A-Za-z0-9-]/', '', sanitize_text_field( wp_unslash( $_POST['klic'] ) ) ) ) : '';
		$stary = SWC_Licence::klic();
		if ( '' !== $stary && '' === $klic && empty( $_POST['odebrat'] ) ) {
			// Prázdné pole u „Změnit klíč“ dřív klíč bez varování odebralo (a chatbot přestal odpovídat).
			self::zpet( 'vyuziti', 'Zadejte nový licenční klíč. Stávající klíč zůstává.', 'warn' );
		}
		if ( '' !== $stary && '' !== $klic && $klic !== $stary ) {
			// Nový klíč se nejdřív ověří: překlep nesmí vyřadit fungující licenci.
			$odp = SWC_Agent::post( 'stav', array( 'licence_key' => $klic, 'domain' => SWC_Agent::domena() ) );
			if ( null === $odp ) {
				self::zpet( 'vyuziti', 'Nový klíč se teď nepodařilo ověřit (spojení se Smart Websites selhalo). Stávající klíč zůstává, zkuste to prosím za chvíli.', 'warn' );
			}
			if ( isset( $odp['stav'], $odp['duvod'] ) && 'bez_licence' === $odp['stav'] && in_array( $odp['duvod'], array( 'klic', 'domena' ), true ) ) {
				self::zpet( 'vyuziti', 'klic' === $odp['duvod'] ? 'Zadaný licenční klíč neexistuje – zkontrolujte, že je opsaný přesně. Stávající klíč zůstává.' : 'Zadaný licenční klíč patří jiné doméně než ' . SWC_Agent::domena() . '. Stávající klíč zůstává.', 'warn' );
			}
		}
		$s = SWC_Licence::nastav_klic( $klic );
		if ( '' === $s['klic'] ) {
			self::zpet( 'vyuziti', 'Licenční klíč odebrán.' );
		}
		if ( SWC_Licence::je_platna() ) {
			self::zpet( 'vyuziti', 'Licence ověřena.' );
		}
		self::zpet( 'vyuziti', SWC_Licence::popis() ?: 'Licenci se nepodařilo ověřit.', 'warn' );
	}

	public function handle_overit() {
		self::opravneni( 'swc_overit' );
		SWC_Licence::instance()->checkin();
		$p = SWC_Licence::popis();
		self::zpet( 'vyuziti', SWC_Licence::je_platna() ? 'Stav licence obnoven.' : ( $p ?: 'Licence není platná.' ), SWC_Licence::je_platna() ? 'ok' : 'warn' );
	}

	public function handle_zkouska() {
		self::opravneni( 'swc_zkouska' );
		// E-mail z karty je tentýž údaj jako v Nastavení – uloží se tam a s ním se spustí zkouška.
		if ( ! SWC_Nastaveni::uloz_email( isset( $_POST['email'] ) ? wp_unslash( $_POST['email'] ) : '' ) ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- sanitizuje uloz_email()
			self::zpet( 'vyuziti', 'Zadejte e-mail, kam máme poslat potvrzení a kam budou chodit zprávy z chatu.', 'warn' );
		}
		$r = SWC_Licence::spustit_zkousku();
		if ( ! empty( $r['ok'] ) ) {
			self::zpet( 'vyuziti', 'Zkušební období je spuštěné. Teď vyberte ve Znalostech, z čeho má chatbot odpovídat.' );
		}
		self::zpet( 'vyuziti', isset( $r['message'] ) && '' !== $r['message'] ? $r['message'] : 'Zkušební období se nepodařilo spustit.', 'warn' );
	}

	/** Odkaz vede na Agenta (stránky platby kartou) – nic jiného plugin z odpovědi neotevře. */
	private static function je_agent_url( $url ) {
		$agent = strtolower( (string) wp_parse_url( (string) apply_filters( 'swc_agent_url', SWC_AGENT_URL ), PHP_URL_HOST ) );
		return '' !== $agent && strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) ) === $agent && preg_match( '#^https?://#i', $url );
	}

	/** Změna balíčku: o ceně, doplatku i tom, od kdy změna platí, rozhoduje Agent (plugin ukáže jeho náhled). */
	public function handle_zmena() {
		self::opravneni( 'swc_zmena' );
		$volba = isset( $_POST['volba'] ) ? sanitize_text_field( wp_unslash( $_POST['volba'] ) ) : '';
		if ( ! preg_match( '/^(\d+):(mesic|rok)$/', $volba, $m ) ) {
			self::zpet( 'vyuziti', 'Vyberte prosím balíček.', 'warn' );
		}
		$odp = SWC_Agent::post(
			'zmena',
			array(
				'licence_key' => SWC_Licence::klic(),
				'domain'      => SWC_Agent::domena(),
				'akce'        => 'provest',
				'balicek_id'  => (int) $m[1],
				'obdobi'      => $m[2],
			),
			30
		);
		if ( null === $odp ) {
			self::zpet( 'vyuziti', 'Spojení se serverem chatbota se nepodařilo. Zkuste to prosím za chvíli.', 'warn' );
		}
		SWC_Licence::instance()->checkin();
		$zprava = isset( $odp['message'] ) ? sanitize_text_field( (string) $odp['message'] ) : '';
		self::zpet( 'vyuziti', '' !== $zprava ? $zprava : 'Změnu se nepodařilo provést.', ! empty( $odp['ok'] ) ? 'ok' : 'warn' );
	}

	/** Objednávka balíčku ke zkušební licenci přímo z pluginu (Agent: stejná cesta jako objednávka z webu). */
	public function handle_objednat() {
		self::opravneni( 'swc_objednat' );
		$volba = isset( $_POST['volba'] ) ? sanitize_text_field( wp_unslash( $_POST['volba'] ) ) : '';
		if ( ! preg_match( '/^(\d+):(mesic|rok)$/', $volba, $m ) ) {
			self::zpet( 'vyuziti', 'Vyberte prosím balíček.', 'warn' );
		}
		$email = isset( $_POST['email'] ) ? sanitize_email( wp_unslash( $_POST['email'] ) ) : '';
		$odp = SWC_Agent::post(
			'zmena',
			array(
				'licence_key' => SWC_Licence::klic(),
				'domain'      => SWC_Agent::domena(),
				'akce'        => 'objednat',
				'balicek_id'  => (int) $m[1],
				'obdobi'      => $m[2],
				'ico'         => isset( $_POST['ico'] ) ? preg_replace( '/\D/', '', (string) wp_unslash( $_POST['ico'] ) ) : '', // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
				'email'       => $email,
				'souhlas'     => empty( $_POST['souhlas'] ) ? 0 : 1,
				'kupon'       => isset( $_POST['kupon'] ) ? sanitize_text_field( wp_unslash( $_POST['kupon'] ) ) : '',
				'platba'      => ( isset( $_POST['platba'] ) && 'karta' === $_POST['platba'] ) ? 'karta' : 'vyzva',
				'zpet'        => self::odkaz( 'vyuziti' ),
			),
			30
		);
		if ( null === $odp ) {
			self::zpet( 'vyuziti', 'Spojení se serverem chatbota se nepodařilo. Zkuste to prosím za chvíli.', 'warn' );
		}
		SWC_Licence::instance()->checkin();
		// Automatická platba kartou: dál na stránku Agenta se souhlasem a uložením karty (Stripe).
		if ( ! empty( $odp['ok'] ) && ! empty( $odp['karta_url'] ) && self::je_agent_url( (string) $odp['karta_url'] ) ) {
			wp_redirect( (string) $odp['karta_url'] ); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- jen na adresu Agenta (je_agent_url)
			exit;
		}
		$zprava = isset( $odp['message'] ) ? sanitize_text_field( (string) $odp['message'] ) : '';
		self::zpet( 'vyuziti', '' !== $zprava ? $zprava : 'Objednávku se nepodařilo odeslat.', ! empty( $odp['ok'] ) ? 'ok' : 'warn' );
	}

	public function handle_vzhled() {
		self::opravneni( 'swc_vzhled' );
		self::jen_s_licenci( 'vzhled' );
		$in = isset( $_POST['swc'] ) && is_array( $_POST['swc'] ) ? wp_unslash( $_POST['swc'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- sanitizuje SWC_Vzhled::sanitize()
		SWC_Vzhled::save( SWC_Vzhled::sanitize( $in ) );
		self::zpet( 'vzhled', 'Vzhled a texty uloženy.' );
	}

	/* ---------- Znalosti ---------- */

	private static function jen_s_licenci( $tab ) {
		if ( ! SWC_Licence::je_platna() ) {
			self::zpet( $tab, 'Bez platné licence je administrace jen pro čtení.', 'warn' );
		}
	}

	private static function souhrn_indexace( array $s ) {
		$casti = array();
		if ( ! empty( $s['zmeneno'] ) ) {
			$casti[] = 'zaindexováno ' . (int) $s['zmeneno'];
		}
		if ( ! empty( $s['beze_zmeny'] ) ) {
			$casti[] = 'beze změny ' . (int) $s['beze_zmeny'];
		}
		if ( ! empty( $s['nad_limit'] ) ) {
			$casti[] = 'nevešlo se do limitu ' . (int) $s['nad_limit'];
		}
		if ( ! empty( $s['chyba'] ) ) {
			$casti[] = 'bez textu nebo nepublikováno ' . (int) $s['chyba'];
		}
		return $casti ? ' (' . implode( ', ', $casti ) . ')' : '';
	}

	public function handle_vyber() {
		self::opravneni( 'swc_vyber' );
		self::jen_s_licenci( 'znalosti' );
		$ids = isset( $_POST['ids'] ) && is_array( $_POST['ids'] ) ? array_map( 'absint', wp_unslash( $_POST['ids'] ) ) : array();
		$s = SWC_Znalosti::uloz_vyber( $ids );
		self::zpet( 'znalosti', 'Výběr stránek uložen' . self::souhrn_indexace( $s ) . '.', empty( $s['nad_limit'] ) ? 'ok' : 'warn' );
	}

	public function handle_reindex() {
		self::opravneni( 'swc_reindex' );
		self::jen_s_licenci( 'znalosti' );
		$s = SWC_Znalosti::reindex_vse();
		self::zpet( 'znalosti', 'Přeindexováno' . self::souhrn_indexace( $s ) . '.', empty( $s['nad_limit'] ) ? 'ok' : 'warn' );
	}

	public function handle_polozka() {
		self::opravneni( 'swc_polozka' );
		self::jen_s_licenci( 'znalosti' );
		$typ = ( isset( $_POST['typ'] ) && 'oprava' === $_POST['typ'] ) ? 'oprava' : 'vlastni';
		$id = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;
		$nazev = isset( $_POST['nazev'] ) ? (string) wp_unslash( $_POST['nazev'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- sanitizuje uloz_polozku()
		$text = isset( $_POST['text'] ) ? (string) wp_unslash( $_POST['text'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		list( $ok, $zprava ) = SWC_Znalosti::uloz_polozku( $typ, $id, $nazev, $text, ! isset( $_POST['aktivni_pole'] ) || ! empty( $_POST['aktivni'] ) );
		self::zpet( 'znalosti', $zprava, $ok ? 'ok' : 'warn' );
	}

	public function handle_polozka_smazat() {
		self::opravneni( 'swc_polozka_smazat' );
		self::jen_s_licenci( 'znalosti' );
		SWC_Znalosti::smaz_polozku( isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0 );
		self::zpet( 'znalosti', 'Smazáno.' );
	}

	/* ---------- Konverzace ---------- */

	/** Kam se vrátit po akci v Konverzacích: stejný filtr, strana a otevřená konverzace. */
	private static function konv_navrat( $konv = '' ) {
		$n = array();
		if ( isset( $_POST['filtr'] ) && in_array( $_POST['filtr'], array( 'bez', 'formular' ), true ) ) { // phpcs:ignore WordPress.Security.NonceVerification -- ověřeno v opravneni()
			$n['filtr'] = sanitize_key( $_POST['filtr'] ); // phpcs:ignore WordPress.Security.NonceVerification
		}
		if ( ! empty( $_POST['strana'] ) && absint( $_POST['strana'] ) > 1 ) { // phpcs:ignore WordPress.Security.NonceVerification
			$n['strana'] = absint( $_POST['strana'] ); // phpcs:ignore WordPress.Security.NonceVerification
		}
		if ( '' !== $konv ) {
			$n['otevrit'] = $konv;
		}
		return $n;
	}

	/** Oprava odpovědi přímo z konverzace – uloží se do Znalostí jako oprava. */
	public function handle_oprava_z() {
		self::opravneni( 'swc_oprava_z' );
		$v = SWC_Konverzace::vymena( isset( $_POST['vymena'] ) ? absint( $_POST['vymena'] ) : 0 );
		$konv = $v ? $v['konverzace'] : '';
		if ( ! SWC_Licence::je_platna() ) {
			self::zpet( 'konverzace', 'Bez platné licence je administrace jen pro čtení.', 'warn', self::konv_navrat( $konv ) );
		}
		if ( ! $v ) {
			self::zpet( 'konverzace', 'Konverzace už neexistuje (starší konverzace se po 30 dnech mažou).', 'warn', self::konv_navrat() );
		}
		$nazev = isset( $_POST['nazev'] ) ? (string) wp_unslash( $_POST['nazev'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- sanitizuje uloz_polozku()
		$text = isset( $_POST['text'] ) ? (string) wp_unslash( $_POST['text'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		$r = SWC_Znalosti::uloz_polozku( 'oprava', 0, $nazev, $text );
		if ( $r[0] && ! empty( $r[2] ) ) {
			SWC_Konverzace::nastav_opravu( (int) $v['id'], (int) $r[2] );
			$r[1] = 'Oprava uložena do Znalostí. Na stejnou otázku teď chatbot odpoví podle ní.';
		}
		self::zpet( 'konverzace', $r[1], $r[0] ? 'ok' : 'warn', self::konv_navrat( $konv ), 'konv-' . $konv );
	}

	public function handle_konv_smazat() {
		self::opravneni( 'swc_konv_smazat' );
		SWC_Konverzace::smaz_konverzaci( isset( $_POST['konverzace'] ) ? sanitize_key( wp_unslash( $_POST['konverzace'] ) ) : '' );
		self::zpet( 'konverzace', 'Konverzace smazána.', 'ok', self::konv_navrat() );
	}

	/* ---------- Testovací okno ---------- */

	const TEST_ODSTUP = 600;   // 1 zpráva za 10 minut…
	const TEST_DENNE  = 3;     // …a nejvýš 3 za den (stejné limity hlídá i Agent)

	/** Časy odeslaných testovacích zpráv za posledních 24 h. */
	private static function testy() {
		$t = get_option( 'swc_testy', array() );
		$t = is_array( $t ) ? array_map( 'intval', $t ) : array();
		return array_values( array_filter( $t, function ( $x ) { return $x > time() - DAY_IN_SECONDS; } ) );
	}

	/** Kdy půjde poslat další testovací zprávu (0 = hned). */
	private static function test_dalsi() {
		$t = self::testy();
		if ( ! $t ) {
			return 0;
		}
		$kdy = max( $t ) + self::TEST_ODSTUP;
		if ( count( $t ) >= self::TEST_DENNE ) {
			sort( $t );
			$kdy = max( $kdy, $t[ count( $t ) - self::TEST_DENNE ] + DAY_IN_SECONDS );
		}
		return $kdy > time() ? $kdy : 0;
	}

	private static function cas_text( $ts ) {
		$dnes = wp_date( 'Y-m-d' );
		$den = wp_date( 'Y-m-d', $ts );
		if ( $den === $dnes ) {
			return 'v ' . wp_date( 'G:i', $ts );
		}
		return ( wp_date( 'Y-m-d', time() + DAY_IN_SECONDS ) === $den ? 'zítra' : wp_date( 'j. n.', $ts ) ) . ' v ' . wp_date( 'G:i', $ts );
	}

	private static function test_dalsi_text() {
		$kdy = self::test_dalsi();
		return $kdy ? 'Další testovací zprávu můžete poslat ' . self::cas_text( $kdy ) . '.' : '';
	}

	public function ajax_test() {
		if ( ! current_user_can( 'manage_options' ) || ! check_ajax_referer( 'swc_test', 'nonce', false ) ) {
			wp_send_json( array( 'ok' => false, 'hlaska' => 'Nedostatečná oprávnění. Načtěte prosím stránku znovu.' ) );
		}
		if ( ! SWC_Licence::je_platna() ) {
			wp_send_json( array( 'ok' => false, 'hlaska' => SWC_Licence::popis() ?: 'Licence není platná.' ) );
		}
		if ( (int) apply_filters( 'swc_pocet_znalosti', 0 ) < 1 ) {
			wp_send_json( array( 'ok' => false, 'hlaska' => 'Nejdřív přidejte něco do Znalostí – chatbot zatím nemá z čeho odpovídat.' ) );
		}
		$dotaz = isset( $_POST['dotaz'] ) ? trim( mb_substr( sanitize_textarea_field( wp_unslash( $_POST['dotaz'] ) ), 0, 500 ) ) : '';
		if ( '' === $dotaz ) {
			wp_send_json( array( 'ok' => false, 'hlaska' => 'Napište dotaz.' ) );
		}
		if ( self::test_dalsi() ) {
			wp_send_json( array( 'ok' => false, 'hlaska' => 'Testovací zprávu jde poslat jednou za 10 minut a nejvýš 3× za den. ' . self::test_dalsi_text(), 'dalsi' => self::test_dalsi_text() ) );
		}
		$odp = SWC_Agent::post(
			'chat',
			array(
				'licence_key' => SWC_Licence::klic(),
				'domain'      => SWC_Agent::domena(),
				'dotaz'       => $dotaz,
				'historie'    => array(),
				'uryvky'      => SWC_Znalosti::vyber( $dotaz ),
				'nastaveni'   => SWC_Nastaveni::pro_agenta(),
				'test'        => true,
			),
			40
		);
		if ( null === $odp || empty( $odp['ok'] ) ) {
			wp_send_json( array( 'ok' => false, 'hlaska' => 'Nepodařilo se spojit se Smart Websites. Zkuste to prosím za chvíli.' ) );
		}
		SWC_Licence::zapis_stav( $odp );
		$stav = isset( $odp['stav'] ) ? sanitize_key( $odp['stav'] ) : '';
		$duvod = isset( $odp['duvod'] ) ? sanitize_key( $odp['duvod'] ) : '';
		if ( in_array( $stav, array( 'ok', 'nevim', 'mimo', 'nedostupne' ), true ) || 'test' === $duvod ) {
			$t = self::testy();
			$t[] = time();
			update_option( 'swc_testy', $t, false );
		}
		$v = SWC_Licence::get()['vyuziti'];
		$vyuziti = ! empty( $v['limit'] ) ? 'Využito ' . (int) $v['pouzito'] . ' z ' . (int) $v['limit'] . ' zpráv.' : '';
		if ( 'limit' === $stav ) {
			$h = array(
				'test'  => 'Testovací zprávu jde poslat jednou za 10 minut a nejvýš 3× za den.',
				'den'   => 'Dnešní strop zpráv je vyčerpaný. Návštěvníkům teď chatbot nabízí formulář.',
				'mesic' => 'Zprávy pro toto období jsou vyčerpané. Návštěvníkům teď chatbot nabízí formulář.',
			);
			wp_send_json( array( 'ok' => false, 'hlaska' => ( isset( $h[ $duvod ] ) ? $h[ $duvod ] : 'Limit zpráv je vyčerpaný.' ) . ' ' . self::test_dalsi_text(), 'dalsi' => self::test_dalsi_text() ) );
		}
		if ( 'bez_licence' === $stav ) {
			wp_send_json( array( 'ok' => false, 'hlaska' => SWC_Licence::popis() ?: 'Licence není platná.' ) );
		}
		if ( 'nedostupne' === $stav ) {
			wp_send_json( array( 'ok' => false, 'hlaska' => 'AI teď neodpověděla. Návštěvníkům by se v takové chvíli ukázal formulář. ' . self::test_dalsi_text(), 'dalsi' => self::test_dalsi_text() ) );
		}
		$popisky = array(
			'nevim' => 'Chatbot odpověď nezná – návštěvníkovi by nabídl formulář. Doplňte informaci do Znalostí.',
			'mimo'  => 'Dotaz chatbot vyhodnotil jako mimo téma webu.',
		);
		wp_send_json(
			array(
				'ok'      => true,
				'stav'    => $stav,
				'text'    => isset( $odp['text'] ) ? (string) $odp['text'] : '',
				'popisek' => isset( $popisky[ $stav ] ) ? $popisky[ $stav ] : '',
				'vyuziti' => $vyuziti,
				'dalsi'   => self::test_dalsi_text(),
			)
		);
	}

	/* ---------- Hláška v nástěnce (80 / 100 %) ---------- */

	/** [úroveň, klíč pro skrytí] nebo null, když není co hlásit. */
	private static function hlaska_uroven() {
		if ( ! SWC_Licence::je_platna() ) {
			return null;
		}
		$v = SWC_Licence::get()['vyuziti'];
		if ( empty( $v['limit'] ) ) {
			return null;
		}
		$pct = $v['pouzito'] / $v['limit'] * 100;
		if ( $pct < 80 ) {
			return null;
		}
		$u = $pct >= 100 ? 100 : 80;
		return array( $u, $u . '|' . $v['obnova_text'] );
	}

	public function hlaska_nastenka() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || 'dashboard' !== $screen->id || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$h = self::hlaska_uroven();
		if ( ! $h || get_user_meta( get_current_user_id(), 'swc_skryto', true ) === $h[1] ) {
			return;
		}
		$v = SWC_Licence::get()['vyuziti'];
		$obnova = $v['obnova_text'] ? ( ! empty( $v['zkusebni'] ) ? 'Zkušební období končí ' : 'Zprávy se obnoví ' ) . $v['obnova_text'] . '.' : '';
		if ( 100 === $h[0] ) {
			$text = sprintf( 'Zprávy jsou vyčerpané (%d z %d), takže chatbot teď návštěvníkům místo odpovědí nabízí kontaktní formulář. %s Pokud potřebujete víc zpráv, napište nám na info@smart-websites.cz.', (int) $v['pouzito'], (int) $v['limit'], $obnova );
		} else {
			$text = sprintf( 'Vyčerpáno %d %% zpráv (%d z %d). %s Po vyčerpání bude chatbot návštěvníkům nabízet jen kontaktní formulář.', (int) floor( $v['pouzito'] / $v['limit'] * 100 ), (int) $v['pouzito'], (int) $v['limit'], $obnova );
		}
		$skryt = wp_nonce_url( admin_url( 'admin-post.php?action=swc_skryt' ), 'swc_skryt' );
		?>
		<div class="notice notice-<?php echo 100 === $h[0] ? 'error' : 'warning'; ?>">
			<p><strong>Chatbot:</strong> <?php echo esc_html( $text ); ?>
				<a href="<?php echo esc_url( self::odkaz( 'vyuziti' ) ); ?>">Využití</a> · <a href="<?php echo esc_url( $skryt ); ?>">Skrýt</a></p>
		</div>
		<?php
	}

	public function handle_skryt() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Nedostatečná oprávnění.', '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'swc_skryt' );
		$h = self::hlaska_uroven();
		if ( $h ) {
			update_user_meta( get_current_user_id(), 'swc_skryto', $h[1] );
		}
		wp_safe_redirect( admin_url() );
		exit;
	}

	/* ---------- Stránka ---------- */

	public function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'nastaveni'; // phpcs:ignore WordPress.Security.NonceVerification
		if ( ! isset( self::zalozky()[ $tab ] ) ) {
			$tab = 'nastaveni';
		}
		$msg  = isset( $_GET['swc_msg'] ) ? sanitize_text_field( rawurldecode( wp_unslash( $_GET['swc_msg'] ) ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		$druh = ( isset( $_GET['swc_druh'] ) && 'warn' === $_GET['swc_druh'] ) ? 'warn' : 'ok'; // phpcs:ignore WordPress.Security.NonceVerification
		list( $pill, $pill_mod ) = SWC_Licence::pill();
		$platna = SWC_Licence::je_platna();
		?>
		<div class="wrap swc-wrap" id="swc-wrap">
			<div class="swc-hero">
				<div class="swc-hero-deco" aria-hidden="true"></div>
				<div class="swc-hero-main">
					<span class="swc-badge">Smart Websites</span>
					<h1 class="swc-hero-title">Chatbot</h1>
					<p class="swc-hero-sub">AI asistent pro návštěvníky webu. Odpovídá jen z obsahu, který mu tady vyberete, a když odpověď nezná, nabídne kontaktní formulář.</p>
					<span class="swc-pill swc-pill--<?php echo esc_attr( $pill_mod ); ?>"><?php echo esc_html( $pill ); ?></span>
				</div>
				<div class="swc-hero-version">
					<span class="swc-hero-version-num"><?php echo esc_html( SWC_VERSION ); ?></span>
					<span class="swc-hero-version-label">Verze pluginu</span>
				</div>
			</div>

			<div class="swc-inner">
				<div class="swc-page-notices"><hr class="wp-header-end"></div>

				<nav class="swc-tabs" aria-label="Sekce pluginu">
					<?php foreach ( self::zalozky() as $k => $l ) : ?>
						<a class="swc-tab<?php echo $k === $tab ? ' is-active' : ''; ?>" href="<?php echo esc_url( self::odkaz( $k ) ); ?>"<?php echo $k === $tab ? ' aria-current="page"' : ''; ?>><?php echo esc_html( $l ); ?></a>
					<?php endforeach; ?>
				</nav>

				<?php if ( '' !== $msg ) : ?>
					<div class="swc-inline-notice swc-inline-notice--<?php echo esc_attr( $druh ); ?>" role="status"><?php echo esc_html( $msg ); ?></div>
				<?php endif; ?>

				<?php if ( ! SWC_Nastaveni::ma_email() && ! ( 'vyuziti' === $tab && '' === SWC_Licence::klic() ) ) : ?>
					<div class="swc-inline-notice swc-inline-notice--warn">
						Chybí e-mail pro zprávy z formuláře a upozornění – do jeho vyplnění se chatbot na webu nezobrazí.
						<a href="<?php echo esc_url( $platna ? self::odkaz( 'nastaveni' ) . '#swc-email' : self::odkaz( 'vyuziti' ) ); ?>">Doplnit e-mail</a>
					</div>
				<?php endif; ?>

				<?php if ( ! $platna && 'vyuziti' !== $tab ) : ?>
					<div class="swc-inline-notice swc-inline-notice--warn">
						<?php echo esc_html( SWC_Licence::popis() ?: 'Licence není platná.' ); ?>
						<a href="<?php echo esc_url( self::odkaz( 'vyuziti' ) ); ?>">Licence a využití</a>
					</div>
				<?php endif; ?>

				<?php
				if ( 'nastaveni' === $tab ) {
					$this->tab_nastaveni( $platna );
				} elseif ( 'vyuziti' === $tab ) {
					$this->tab_vyuziti();
				} elseif ( 'vzhled' === $tab ) {
					$this->tab_vzhled( $platna );
				} elseif ( 'znalosti' === $tab ) {
					$this->tab_znalosti( $platna );
				} else {
					$this->tab_konverzace( $platna );
				}
				?>
			</div>
		</div>
		<?php
	}

	private function tab_nastaveni( $platna ) {
		$s = SWC_Nastaveni::get();
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="swc_ulozit">
			<?php wp_nonce_field( 'swc_ulozit', 'swc_nonce' ); ?>
			<fieldset class="swc-fieldset"<?php disabled( ! $platna ); ?>>

			<div class="swc-card">
				<div class="swc-card-head">
					<div class="swc-card-head-text">
						<h2>Chatbot na webu</h2>
						<p class="swc-card-sub">Vypnutý chatbot návštěvníkům zobrazuje jen kontaktní formulář.</p>
					</div>
				</div>
				<label class="swc-switch-row">
					<span class="swc-switch"><input type="checkbox" name="swc[zapnuto]" value="1" <?php checked( $s['zapnuto'] ); ?>><span class="swc-slider" aria-hidden="true"></span></span>
					<span>Odpovídat návštěvníkům pomocí AI</span>
				</label>
				<p class="description">Lze zapnout pouze když ve Znalostech bude zadána aspoň jedna položka.</p>
			</div>

			<div class="swc-card">
				<div class="swc-card-head">
					<div class="swc-card-head-text">
						<h2>Komunikace</h2>
						<p class="swc-card-sub">Jak bot s návštěvníky mluví.</p>
					</div>
				</div>
				<div class="swc-grid">
					<div class="swc-field">
						<span class="swc-label" id="swc-osl">Oslovení</span>
						<div class="swc-radios" role="radiogroup" aria-labelledby="swc-osl">
							<label><input type="radio" name="swc[osloveni]" value="vykani" <?php checked( $s['osloveni'], 'vykani' ); ?>> Vykání</label>
							<label><input type="radio" name="swc[osloveni]" value="tykani" <?php checked( $s['osloveni'], 'tykani' ); ?>> Tykání</label>
						</div>
					</div>
					<div class="swc-field">
						<span class="swc-label" id="swc-vyst">Vystupování</span>
						<div class="swc-radios" role="radiogroup" aria-labelledby="swc-vyst">
							<label><input type="radio" name="swc[vystupovani]" value="my" <?php checked( $s['vystupovani'], 'my' ); ?>> Za firmu (my)</label>
							<label><input type="radio" name="swc[vystupovani]" value="ja" <?php checked( $s['vystupovani'], 'ja' ); ?>> Za mě (já)</label>
						</div>
					</div>
					<div class="swc-field">
						<label class="swc-label" for="swc-ton">Tón</label>
						<select id="swc-ton" name="swc[ton]" class="swc-input">
							<?php foreach ( SWC_Nastaveni::tony() as $k => $t ) : ?>
								<option value="<?php echo esc_attr( $k ); ?>" <?php selected( $s['ton'], $k ); ?>><?php echo esc_html( $t[0] ); ?></option>
							<?php endforeach; ?>
						</select>
					</div>
				</div>
				<div class="swc-field">
					<label class="swc-label" for="swc-instr">Pokyny pro komunikaci</label>
					<textarea id="swc-instr" name="swc[instrukce]" class="swc-input swc-textarea" rows="4" maxlength="<?php echo (int) SWC_Nastaveni::MAX_INSTRUKCE; ?>" data-swc-pocitadlo="swc-instr-n" placeholder="Ceny uváděj vždy bez DPH. Pro objednávky odkazuj na stránku Kontakt."><?php echo esc_textarea( $s['instrukce'] ); ?></textarea>
					<p class="description"><span id="swc-instr-n"><?php echo (int) mb_strlen( $s['instrukce'] ); ?></span> / <?php echo (int) SWC_Nastaveni::MAX_INSTRUKCE; ?> znaků. Pokyny upřesňují chování chatbota, fakta je potřeba uvést do Znalostí.</p>
				</div>
			</div>

			<div class="swc-card">
				<div class="swc-card-head">
					<div class="swc-card-head-text">
						<h2>Kontaktní formulář</h2>
						<p class="swc-card-sub">Kdy má chatbot nabídnout kontaktní formulář.</p>
					</div>
				</div>
				<div class="swc-volby">
					<?php foreach ( SWC_Nastaveni::formulare() as $k => $f ) : ?>
						<label class="swc-volba">
							<input type="radio" name="swc[formular]" value="<?php echo esc_attr( $k ); ?>" <?php checked( $s['formular'], $k ); ?>>
							<span><strong><?php echo esc_html( $f[0] ); ?></strong><span class="swc-volba-popis"><?php echo esc_html( $f[1] ); ?></span></span>
						</label>
					<?php endforeach; ?>
				</div>
				<div class="swc-field">
					<label class="swc-label" for="swc-email">E-mail pro zprávy z formuláře a upozornění</label>
					<input type="email" id="swc-email" name="swc[email]" class="swc-input" value="<?php echo esc_attr( $s['email'] ); ?>" required>
					<p class="description">Na tuto adresu bude chatbot odesílat zprávy návštěvníků a upozornění.</p>
				</div>
				<label class="swc-switch-row">
					<span class="swc-switch"><input type="checkbox" name="swc[potvrzeni]" value="1" <?php checked( $s['potvrzeni'] ); ?>><span class="swc-slider" aria-hidden="true"></span></span>
					<span>Poslat návštěvníkovi potvrzení, že zpráva dorazila</span>
				</label>
			</div>

			<div class="swc-card">
				<div class="swc-card-head">
					<div class="swc-card-head-text">
						<h2>Odinstalace</h2>
					</div>
				</div>
				<label class="swc-switch-row">
					<span class="swc-switch"><input type="checkbox" name="swc[smazat_data]" value="1" <?php checked( $s['smazat_data'] ); ?>><span class="swc-slider" aria-hidden="true"></span></span>
					<span>Při smazání pluginu smazat i nastavení, znalosti a konverzace</span>
				</label>
				<p class="description">Vypnuté = data zůstanou pro případnou novou instalaci.</p>
			</div>

			</fieldset>
			<?php if ( $platna ) : ?>
				<div class="swc-actions"><button type="submit" class="button button-primary swc-btn">Uložit nastavení</button></div>
			<?php endif; ?>
		</form>
		<?php
	}

	/** Karta „Změnit balíček“ – nabídku a náhled každé volby (cena, doplatek, od kdy) posílá Agent. */
	/** Nabídka balíčků od Agenta pro kartu změny / objednávky (null = nic k zobrazení). */
	private static function nabidka_zmen() {
		$n = SWC_Agent::post(
			'zmena',
			array(
				'licence_key' => SWC_Licence::klic(),
				'domain'      => SWC_Agent::domena(),
				'akce'        => 'nabidka',
				'zpet'        => self::odkaz( 'vyuziti' ),
			),
			8
		);
		return ( is_array( $n ) && ! empty( $n['ok'] ) ) ? $n : null;
	}

	private function karta_zmena( $objednano, $n ) {
		$volby = ( is_array( $n ) && ! empty( $n['volby'] ) && is_array( $n['volby'] ) ) ? $n['volby'] : array();
		if ( ! $objednano && ! $volby ) {
			return;   // objednávky teď Agent nepřijímá (nebo nedostupný) – zůstane tlačítko „Objednat chatbota“ na web
		}
		// Dlaždice po obdobích; výchozí období = současné (u objednávky měsíční).
		$po = array( 'mesic' => array(), 'rok' => array() );
		$obd = 'mesic';
		foreach ( $volby as $v ) {
			$o = 'rok' === $v['obdobi'] ? 'rok' : 'mesic';
			$po[ $o ][] = $v;
			if ( ! empty( $v['aktualni'] ) ) {
				$obd = $o;
			}
		}
		if ( ! $po[ $obd ] ) {
			$obd = $po['mesic'] ? 'mesic' : 'rok';
		}
		// Úspora roční platby jako na webu („až −17 %“): nejvyšší napříč balíčky.
		$mesicne = array();
		foreach ( $po['mesic'] as $v ) {
			$mesicne[ (int) $v['balicek_id'] ] = (float) $v['cena'];
		}
		$uspora = 0;
		foreach ( $po['rok'] as $v ) {
			$m = isset( $mesicne[ (int) $v['balicek_id'] ] ) ? $mesicne[ (int) $v['balicek_id'] ] : 0;
			if ( $m > 0 ) {
				$uspora = max( $uspora, (int) round( ( 1 - (float) $v['cena'] / ( $m * 12 ) ) * 100 ) );
			}
		}
		?>
		<div class="swc-card" id="swc-zmena">
			<div class="swc-card-head">
				<div class="swc-card-head-text">
					<h2><?php echo $objednano ? 'Změnit balíček' : 'Objednat balíček'; ?></h2>
					<p class="swc-card-sub"><?php echo $objednano ? 'Větší balíček platí hned a doplatíte jen rozdíl za zbytek období. Menší balíček a přechod mezi měsíční a roční platbou platí od dalšího období.' : 'Chatbot poběží dál ve zkušebním období. Po první platbě se licence změní na objednaný balíček.'; ?></p>
				</div>
			</div>
			<?php if ( ! $volby ) : ?>
				<p class="description">Nabídku balíčků se teď nepodařilo načíst. Zkuste to prosím později.</p>
			<?php else : ?>
				<?php foreach ( array( 'doplatek', 'ceka' ) as $k ) : ?>
					<?php if ( ! empty( $n[ $k ] ) ) : ?><p class="swc-licence-note"><?php echo esc_html( (string) $n[ $k ] ); ?></p><?php endif; ?>
				<?php endforeach; ?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="swc-zmena-form">
					<input type="hidden" name="action" value="<?php echo $objednano ? 'swc_zmena' : 'swc_objednat'; ?>">
					<?php wp_nonce_field( $objednano ? 'swc_zmena' : 'swc_objednat', 'swc_nonce' ); ?>
					<?php if ( $po['mesic'] && $po['rok'] ) : ?>
						<div class="swc-obd" role="group" aria-label="Platba">
							<button type="button" class="swc-obd-btn" data-obd="mesic" aria-pressed="<?php echo 'mesic' === $obd ? 'true' : 'false'; ?>">Měsíčně</button>
							<button type="button" class="swc-obd-btn" data-obd="rok" aria-pressed="<?php echo 'rok' === $obd ? 'true' : 'false'; ?>">Ročně<?php if ( $uspora > 0 ) : ?> <span class="swc-uspora">až −<?php echo (int) $uspora; ?>&nbsp;%</span><?php endif; ?></button>
						</div>
					<?php endif; ?>
					<?php foreach ( $po as $o => $seznam ) : ?>
						<?php if ( ! $seznam ) { continue; } ?>
						<div class="swc-tiles" data-obd="<?php echo esc_attr( $o ); ?>"<?php echo $o !== $obd ? ' hidden' : ''; ?>>
							<?php foreach ( $seznam as $v ) : ?>
								<?php
								$akt = ! empty( $v['aktualni'] );
								$lze = ! empty( $v['lze'] );
								$id  = 'swc-t-' . (int) $v['balicek_id'] . '-' . $o;
								?>
								<label class="swc-tile<?php echo $akt ? ' is-current' : ''; ?><?php echo ! $lze ? ' is-disabled' : ''; ?>" for="<?php echo esc_attr( $id ); ?>">
									<input type="radio" class="swc-tile-radio" id="<?php echo esc_attr( $id ); ?>" name="volba" value="<?php echo esc_attr( (int) $v['balicek_id'] . ':' . $o ); ?>" data-balicek="<?php echo (int) $v['balicek_id']; ?>" data-text="<?php echo esc_attr( (string) $v['text'] ); ?>" <?php disabled( ! $lze ); ?> <?php checked( $akt ); ?>>
									<?php if ( $akt ) : ?>
										<span class="swc-tile-badge">Současný</span>
									<?php elseif ( ! empty( $v['stitek'] ) ) : ?>
										<span class="swc-tile-badge swc-tile-badge--hl"><?php echo esc_html( (string) $v['stitek'] ); ?></span>
									<?php endif; ?>
									<span class="swc-tile-name"><?php echo esc_html( (string) $v['nazev'] ); ?></span>
									<span class="swc-tile-desc"><?php echo esc_html( (string) ( isset( $v['popis'] ) ? $v['popis'] : '' ) ); ?></span>
									<span class="swc-tile-price"><?php echo esc_html( isset( $v['cena_text'] ) ? (string) $v['cena_text'] : number_format_i18n( (float) $v['cena'] ) . ' Kč' ); ?></span>
									<span class="swc-tile-unit">bez DPH / <?php echo 'rok' === $o ? 'rok' : 'měsíc'; ?></span>
									<span class="swc-tile-msgs"><?php echo esc_html( number_format_i18n( (int) $v['zprav'] ) ); ?> zpráv měsíčně</span>
								</label>
							<?php endforeach; ?>
						</div>
					<?php endforeach; ?>
					<p class="swc-zmena-text" id="swc-zmena-text" aria-live="polite"></p>
					<?php if ( $objednano ) : ?>
						<div class="swc-actions swc-actions--odsazene"><button type="submit" class="button button-primary swc-btn" id="swc-zmena-btn">Změnit balíček</button></div>
					<?php else : ?>
						<div class="swc-zmena-pole">
							<label class="swc-label" for="swc-obj-ico">Vaše IČ</label>
							<input type="text" id="swc-obj-ico" name="ico" class="swc-input" inputmode="numeric" pattern="[0-9]*" maxlength="8" required autocomplete="off">
							<p class="description">Fakturační údaje doplníme z ARES.</p>
							<label class="swc-label" for="swc-obj-email">Vaše e-mailová adresa</label>
							<input type="email" id="swc-obj-email" name="email" class="swc-input" value="<?php echo esc_attr( SWC_Nastaveni::get()['email'] ); ?>" required autocomplete="email">
							<p class="description">Pokud jste už naším klientem, výzvy k platbě a faktury přijdou na vaši fakturační e-mailovou adresu.</p>
							<label class="swc-label" for="swc-obj-kupon">Slevový kód (nepovinné)</label>
							<input type="text" id="swc-obj-kupon" name="kupon" class="swc-input" maxlength="40" autocomplete="off">
							<?php if ( ! empty( $n['platba']['zapnuto'] ) ) : ?>
								<?php $dni = isset( $n['platba']['dni'] ) ? (int) $n['platba']['dni'] : 3; ?>
								<p class="swc-label">Způsob platby</p>
								<div class="swc-platba" role="radiogroup">
									<label><input type="radio" name="platba" value="vyzva" checked><span><b>Výzvou k platbě</b><small>Před koncem každého období vám pošleme výzvu e-mailem. Zaplatíte převodem nebo kartou online.</small></span></label>
									<label><input type="radio" name="platba" value="karta"><span><b>Automaticky kartou</b><small>Cenu strhneme na začátku každého období a předem vás upozorníme e-mailem. Souhlas s přesnou částkou potvrdíte na další stránce, kde také zadáte kartu. Kdykoliv zrušíte.</small></span></label>
								</div>
							<?php endif; ?>
							<label class="swc-checkbox"><input type="checkbox" name="souhlas" value="1" required><span>Souhlasím s <a href="<?php echo esc_url( ! empty( $n['op_url'] ) ? (string) $n['op_url'] : 'https://smart-websites.cz/obchodni-podminky/' ); ?>" target="_blank" rel="noopener">obchodními podmínkami</a>.</span></label>
						</div>
						<div class="swc-actions swc-actions--odsazene"><button type="submit" class="button button-primary swc-btn" id="swc-zmena-btn">Objednat balíček</button></div>
					<?php endif; ?>
				</form>
			<?php endif; ?>
		</div>
		<?php
		if ( $objednano && is_array( $n ) && ! empty( $n['platba'] ) && is_array( $n['platba'] ) ) {
			$this->karta_platba( $n['platba'] );
		}
	}

	/** Karta „Platba“: výzvou / automaticky kartou, odkazy na stránky Agenta (nastavení, změna a zrušení karty). */
	private function karta_platba( array $p ) {
		$karta = isset( $p['typ'] ) && 'karta' === $p['typ'];
		if ( ! $karta && empty( $p['nastavit_url'] ) && empty( $p['text'] ) ) {
			return;
		}
		$odkaz = function ( $k ) use ( $p ) {
			return ( ! empty( $p[ $k ] ) && self::je_agent_url( (string) $p[ $k ] ) ) ? (string) $p[ $k ] : '';
		};
		?>
		<div class="swc-card" id="swc-platba">
			<div class="swc-card-head">
				<div class="swc-card-head-text">
					<h2>Platba</h2>
					<p class="swc-card-sub"><?php echo esc_html( isset( $p['text'] ) ? (string) $p['text'] : '' ); ?></p>
				</div>
			</div>
			<div class="swc-actions">
				<?php if ( $karta ) : ?>
					<?php if ( $odkaz( 'zmenit_url' ) ) : ?><a class="button button-secondary" href="<?php echo esc_url( $odkaz( 'zmenit_url' ) ); ?>">Změnit kartu</a><?php endif; ?>
					<?php if ( $odkaz( 'zrusit_url' ) ) : ?><a class="button button-link-delete" href="<?php echo esc_url( $odkaz( 'zrusit_url' ) ); ?>">Zrušit automatickou platbu</a><?php endif; ?>
				<?php elseif ( $odkaz( 'nastavit_url' ) ) : ?>
					<a class="button <?php echo empty( $p['ceka'] ) ? 'button-secondary' : 'button-primary'; ?>" href="<?php echo esc_url( $odkaz( 'nastavit_url' ) ); ?>"><?php echo empty( $p['ceka'] ) ? 'Platit automaticky kartou' : 'Dokončit nastavení karty'; ?></a>
					<?php if ( empty( $p['ceka'] ) ) : ?><span class="description">Cenu strhneme na začátku každého období a předem vás upozorníme e-mailem. Kdykoliv zrušíte.</span><?php endif; ?>
				<?php endif; ?>
			</div>
		</div>
		<?php
	}

	private function tab_vyuziti() {
		// Nabídka změn nese i čerstvý stav licence – stránka tak ukazuje to, co platí teď (po objednávce,
		// zaplacení, uložení karty), ne stav z posledního check-inu, který může být hodiny starý.
		$zmeny = '' !== SWC_Licence::klic() ? self::nabidka_zmen() : null;
		if ( $zmeny && isset( $zmeny['stav'] ) && is_array( $zmeny['stav'] ) ) {
			SWC_Licence::zapis_stav( $zmeny['stav'] );
		}
		$s = SWC_Licence::get();
		$v = $s['vyuziti'];
		$pct = ( ! empty( $v['limit'] ) ) ? min( 100, (int) round( $v['pouzito'] / $v['limit'] * 100 ) ) : 0;
		list( $pill, $pill_mod ) = SWC_Licence::pill();
		$zk = SWC_Nastaveni_Zkousky::get();
		?>
		<?php if ( '' === $s['klic'] ) : ?>
		<div class="swc-card swc-card--zkouska">
			<div class="swc-card-head">
				<div class="swc-card-head-text">
					<h2>Vyzkoušejte chatbota zdarma</h2>
					<p class="swc-card-sub">Zkušební období na <?php echo (int) $zk['dni']; ?> dní s <?php echo (int) $zk['zprav']; ?> zprávami. Toto období je zdarma a nezavazuje k platbě předplatného.</p>
				</div>
			</div>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="swc_zkouska">
				<?php wp_nonce_field( 'swc_zkouska', 'swc_nonce' ); ?>
				<label class="swc-label" for="swc-zk-email">Váš e-mail</label>
				<div class="swc-licence-actions">
					<input type="email" id="swc-zk-email" name="email" class="swc-input swc-input--klic" value="<?php echo esc_attr( SWC_Nastaveni::get()['email'] ); ?>" required autocomplete="email">
					<button type="submit" class="button button-primary swc-btn">Spustit zkušební období</button>
				</div>
				<p class="description">Pošleme na něj potvrzení s licenčním klíčem. Budou na něj chodit i zprávy návštěvníků z chatu a upozornění – je to stejná adresa jako v Nastavení.</p>
			</form>
			<p class="description">Zkušební období jde pro jeden web spustit jen jednou.</p>
		</div>
		<?php endif; ?>
		<div class="swc-card">
			<div class="swc-card-head">
				<div class="swc-card-head-text">
					<h2>Licence</h2>
					<p class="swc-card-sub">Licence je vázaná na doménu <?php echo esc_html( SWC_Agent::domena() ); ?>.</p>
				</div>
				<span class="swc-pill swc-pill--<?php echo esc_attr( $pill_mod ); ?>"><?php echo esc_html( $pill ); ?></span>
			</div>
			<?php if ( '' !== $s['klic'] ) : ?>
				<div class="swc-licence-grid">
					<div class="swc-licence-item"><span class="swc-licence-label">Balíček</span><span class="swc-licence-value"><?php echo esc_html( $s['balicek'] ?: '—' ); ?></span></div>
					<div class="swc-licence-item"><span class="swc-licence-label">Platnost do</span><span class="swc-licence-value"><?php echo esc_html( $s['platnost_text'] ?: '—' ); ?></span></div>
					<div class="swc-licence-item"><span class="swc-licence-label">Poslední ověření</span><span class="swc-licence-value"><?php echo $s['uspech'] ? esc_html( wp_date( 'j. n. Y H:i', (int) $s['uspech'] ) ) : '—'; ?></span></div>
				</div>
			<?php endif; ?>
			<?php $popis = SWC_Licence::popis(); if ( '' !== $popis ) : ?>
				<p class="swc-licence-note"><?php echo esc_html( $popis ); ?></p>
			<?php endif; ?>
			<?php $objednat = ( $zmeny && ! empty( $zmeny['volby'] ) ) ? '' : SWC_Licence::objednat_odkaz(); if ( '' !== $objednat ) : ?>
				<p class="swc-licence-objednat"><a class="button button-primary swc-btn" href="<?php echo esc_url( $objednat ); ?>" target="_blank" rel="noopener">Objednat chatbota</a></p>
			<?php endif; ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="swc-licence-form">
				<input type="hidden" name="action" value="swc_klic">
				<?php wp_nonce_field( 'swc_klic', 'swc_nonce' ); ?>
				<label class="swc-label" for="swc-klic">Licenční klíč</label>
				<div class="swc-licence-actions">
					<input type="text" id="swc-klic" name="klic" class="swc-input swc-input--klic" value="" placeholder="<?php echo esc_attr( '' !== $s['klic'] ? SWC_Licence::klic_maskovany() : 'SWC-XXXXXX-XXXXXX-XXXXXX' ); ?>" autocomplete="off" spellcheck="false">
					<button type="submit" class="button button-primary swc-btn"><?php echo '' !== $s['klic'] ? 'Změnit klíč' : 'Ověřit a uložit'; ?></button>
				</div>
			</form>
			<?php if ( '' !== $s['klic'] ) : ?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="swc-licence-overit">
					<input type="hidden" name="action" value="swc_overit">
					<?php wp_nonce_field( 'swc_overit', 'swc_nonce' ); ?>
					<button type="submit" class="button swc-btn">Ověřit teď</button>
				</form>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="swc-licence-odebrat" onsubmit="return window.confirm('Opravdu odebrat licenční klíč? Chatbot přestane odpovídat a návštěvníkům nabídne jen kontaktní formulář.');">
					<input type="hidden" name="action" value="swc_klic">
					<input type="hidden" name="klic" value="">
					<input type="hidden" name="odebrat" value="1">
					<?php wp_nonce_field( 'swc_klic', 'swc_nonce' ); ?>
					<button type="submit" class="button-link button-link-delete">Odebrat licenční klíč</button>
				</form>
			<?php endif; ?>
		</div>

		<?php if ( '' !== $s['klic'] ) { $this->karta_zmena( ! empty( $s['objednano'] ), $zmeny ); } ?>

		<div class="swc-card">
			<div class="swc-card-head">
				<div class="swc-card-head-text">
					<h2>Využití zpráv</h2>
					<p class="swc-card-sub">Zpráva = jeden dotaz návštěvníka a odpověď chatbota. Odeslání zprávy z formuláře se do limitu nepočítá.</p>
				</div>
			</div>
			<?php if ( ! empty( $v['limit'] ) ) : ?>
				<p class="swc-vyuziti"><strong><?php echo (int) $v['pouzito']; ?> z <?php echo (int) $v['limit']; ?> zpráv</strong><?php echo $v['obnova_text'] ? ', ' . ( ! empty( $v['zkusebni'] ) ? 'zkušební období do ' : 'obnova ' ) . esc_html( $v['obnova_text'] ) : ''; ?></p>
				<div class="swc-bar<?php echo $pct >= 100 ? ' is-full' : ( $pct >= 80 ? ' is-warn' : '' ); ?>" role="progressbar" aria-valuenow="<?php echo (int) $pct; ?>" aria-valuemin="0" aria-valuemax="100" aria-label="Využití zpráv"><span style="width:<?php echo (int) $pct; ?>%"></span></div>
				<?php $dnes_n = ( empty( $v['den'] ) || wp_date( 'Y-m-d', null, new DateTimeZone( 'Europe/Prague' ) ) === $v['den'] ) ? (int) $v['dnes'] : 0; ?>
				<p class="description">Dnes <?php echo (int) $dnes_n; ?> z <?php echo (int) $v['denni_limit']; ?> (denní strop). Po vyčerpání limitu chatbot nabídne návštěvníkům formulář.</p>
			<?php else : ?>
				<p class="description">Využití se ukáže, jakmile bude licence platná.</p>
			<?php endif; ?>
		</div>

		<?php
		$platna = SWC_Licence::je_platna();
		$ma_znalosti = (int) apply_filters( 'swc_pocet_znalosti', 0 ) > 0;
		$dalsi = self::test_dalsi_text();
		$lze = $platna && $ma_znalosti && '' === $dalsi;
		?>
		<div class="swc-card" id="swc-test-karta">
			<div class="swc-card-head">
				<div class="swc-card-head-text">
					<h2>Vyzkoušet chatbota</h2>
					<p class="swc-card-sub">Zeptejte se jako návštěvník a uvidíte, jak chatbot odpoví. Testovací zpráva se počítá do limitu zpráv. Kvůli ochraně před zneužitím jde poslat jedna zpráva za 10 minut a nejvýš 3 za den.</p>
				</div>
			</div>
			<form id="swc-test" data-ajax="<?php echo esc_url( admin_url( 'admin-ajax.php' ) ); ?>" data-nonce="<?php echo esc_attr( wp_create_nonce( 'swc_test' ) ); ?>">
				<label class="screen-reader-text" for="swc-test-dotaz">Testovací dotaz</label>
				<div class="swc-licence-actions">
					<textarea id="swc-test-dotaz" name="dotaz" class="swc-input swc-textarea" rows="2" maxlength="500" placeholder="Např. Jakou máte otevírací dobu?"<?php disabled( ! $lze ); ?>></textarea>
					<button type="submit" class="button button-primary swc-btn"<?php disabled( ! $lze ); ?>>Odeslat</button>
				</div>
				<p class="description" id="swc-test-info" role="status">
					<?php
					if ( ! $platna ) {
						echo esc_html( 'Vyzkoušet jde až s platnou licencí.' );
					} elseif ( ! $ma_znalosti ) {
						echo esc_html( 'Nejdřív přidejte něco do Znalostí – chatbot zatím nemá z čeho odpovídat.' );
					} else {
						echo esc_html( $dalsi );
					}
					?>
				</p>
			</form>
			<div class="swc-test-vysledek" id="swc-test-vysledek" hidden></div>
		</div>
		<?php
	}

	private function tab_konverzace( $platna ) {
		SWC_Konverzace::uklid();
		// phpcs:disable WordPress.Security.NonceVerification -- jen čtení (filtr, stránkování)
		$filtr = isset( $_GET['filtr'] ) && in_array( $_GET['filtr'], array( 'bez', 'formular' ), true ) ? sanitize_key( $_GET['filtr'] ) : '';
		$strana = isset( $_GET['strana'] ) ? max( 1, absint( $_GET['strana'] ) ) : 1;
		$otevrit = isset( $_GET['otevrit'] ) ? sanitize_key( wp_unslash( $_GET['otevrit'] ) ) : '';
		// phpcs:enable
		$souhrn = SWC_Konverzace::souhrn();
		list( $seznam, $celkem ) = SWC_Konverzace::seznam( $filtr, $strana );
		$stran = max( 1, (int) ceil( $celkem / SWC_Konverzace::NA_STRANU ) );
		$akce = esc_url( admin_url( 'admin-post.php' ) );
		$zakl = array_filter( array( 'filtr' => $filtr ) );
		$filtry = array(
			''         => 'Všechny',
			'bez'      => 'Bez odpovědi',
			'formular' => 'S odeslaným formulářem',
		);
		$navrat = function () use ( $filtr, $strana ) {
			if ( '' !== $filtr ) {
				echo '<input type="hidden" name="filtr" value="' . esc_attr( $filtr ) . '">';
			}
			if ( $strana > 1 ) {
				echo '<input type="hidden" name="strana" value="' . (int) $strana . '">';
			}
		};
		?>
		<div class="swc-card">
			<div class="swc-card-head">
				<div class="swc-card-head-text">
					<h2>Konverzace</h2>
					<p class="swc-card-sub">Na co se návštěvníci ptali za posledních 30 dní. Starší konverzace se automaticky mažou. Když chatbot odpověděl špatně nebo nevěděl, opravte odpověď – uloží se do Znalostí a příště už odpoví správně.</p>
				</div>
			</div>
			<div class="swc-licence-grid swc-licence-grid--4">
				<div class="swc-licence-item"><span class="swc-licence-label">Konverzací</span><span class="swc-licence-value"><?php echo (int) $souhrn['konverzaci']; ?></span></div>
				<div class="swc-licence-item"><span class="swc-licence-label">Dotazů</span><span class="swc-licence-value"><?php echo (int) $souhrn['dotazu']; ?></span></div>
				<div class="swc-licence-item"><span class="swc-licence-label">Bez odpovědi</span><span class="swc-licence-value"><?php echo (int) $souhrn['bez']; ?><?php echo $souhrn['dotazu'] ? ' <small>(' . (int) round( $souhrn['bez'] / $souhrn['dotazu'] * 100 ) . ' %)</small>' : ''; ?></span></div>
				<div class="swc-licence-item"><span class="swc-licence-label">Odeslaných formulářů</span><span class="swc-licence-value"><?php echo (int) $souhrn['formulare']; ?></span></div>
			</div>
		</div>

		<nav class="swc-filtry" aria-label="Filtr konverzací">
			<?php foreach ( $filtry as $k => $l ) : ?>
				<a class="swc-filtr<?php echo $k === $filtr ? ' is-active' : ''; ?>" href="<?php echo esc_url( self::odkaz( 'konverzace', array_filter( array( 'filtr' => $k ) ) ) ); ?>"<?php echo $k === $filtr ? ' aria-current="page"' : ''; ?>><?php echo esc_html( $l ); ?></a>
			<?php endforeach; ?>
		</nav>

		<?php if ( ! $seznam ) : ?>
			<div class="swc-card swc-blank">
				<p><?php echo esc_html( '' === $filtr ? 'Zatím tu nejsou žádné konverzace. Jakmile se návštěvníci začnou chatbota ptát, uvidíte je tady.' : 'Žádná konverzace tomuto filtru neodpovídá.' ); ?></p>
			</div>
			<?php
			return;
		endif;
		?>

		<div class="swc-konverzace">
			<?php foreach ( $seznam as $k ) :
				$od = strtotime( $k['od'] . ' UTC' );
				$prvni = '';
				foreach ( $k['vymeny'] as $v ) {
					if ( '' !== $v['dotaz'] ) {
						$prvni = $v['dotaz'];
						break;
					}
				}
				$id = 'konv-' . $k['konverzace'];
				?>
				<details class="swc-konv" id="<?php echo esc_attr( $id ); ?>"<?php echo $otevrit === $k['konverzace'] ? ' open' : ''; ?>>
					<summary>
						<span class="swc-konv-cas"><?php echo esc_html( wp_date( 'j. n. Y G:i', $od ) ); ?></span>
						<span class="swc-konv-prvni"><?php echo esc_html( '' !== $prvni ? ( mb_strlen( $prvni ) > 90 ? mb_substr( $prvni, 0, 89 ) . '…' : $prvni ) : 'Jen zpráva z formuláře' ); ?></span>
						<span class="swc-konv-meta">
							<?php if ( (int) $k['dotazu'] ) : ?><span class="swc-stitek"><?php echo (int) $k['dotazu']; ?> <?php echo esc_html( self::sklonuj( (int) $k['dotazu'], 'dotaz', 'dotazy', 'dotazů' ) ); ?></span><?php endif; ?>
							<?php if ( (int) $k['bez'] ) : ?><span class="swc-stitek swc-stitek--warn">bez odpovědi <?php echo (int) $k['bez']; ?></span><?php endif; ?>
							<?php if ( (int) $k['formulare'] ) : ?><span class="swc-stitek swc-stitek--ok">formulář</span><?php endif; ?>
						</span>
					</summary>
					<div class="swc-konv-telo">
						<?php foreach ( $k['vymeny'] as $v ) :
							$cas = wp_date( 'G:i', strtotime( $v['cas'] . ' UTC' ) );
							if ( 'formular' === $v['stav'] ) :
								?>
								<p class="swc-vymena-info"><?php echo esc_html( $cas ); ?> · Návštěvník poslal zprávu přes kontaktní formulář (přišla vám e-mailem).</p>
								<?php
								continue;
							endif;
							$pop = SWC_Konverzace::stav_popisek( $v['stav'] );
							$neodpovedel = in_array( $v['stav'], array( 'limit', 'nedostupne', 'offline', 'bez_licence' ), true );
							$navrh = in_array( $v['stav'], array( 'ok' ), true ) ? self::prosty_text( $v['odpoved'] ) : '';
							?>
							<div class="swc-vymena">
								<div class="swc-vymena-radek swc-vymena-radek--u">
									<span class="swc-vymena-kdo">Návštěvník <span><?php echo esc_html( $cas ); ?><?php echo '' !== $v['stranka'] ? ' · ' . esc_html( $v['stranka'] ) : ''; ?></span></span>
									<div class="swc-vymena-text"><?php echo nl2br( esc_html( $v['dotaz'] ) ); ?></div>
								</div>
								<div class="swc-vymena-radek swc-vymena-radek--a">
									<span class="swc-vymena-kdo">Chatbot<?php if ( $pop ) : ?> <span class="swc-stitek swc-stitek--<?php echo esc_attr( $pop[1] ); ?>"><?php echo esc_html( $pop[0] ); ?></span><?php endif; ?></span>
									<div class="swc-vymena-text"><?php echo $neodpovedel ? '<em>Neodpověděl, návštěvníkovi nabídl kontaktní formulář.</em>' : nl2br( esc_html( self::prosty_text( $v['odpoved'] ) ) ); ?></div>
								</div>
								<?php if ( (int) $v['oprava_id'] ) : ?>
									<p class="swc-vymena-opraveno"><span class="swc-stitek swc-stitek--ok">Opraveno</span> <a href="<?php echo esc_url( self::odkaz( 'znalosti', array( 'upravit' => (int) $v['oprava_id'] ) ) . '#swc-oprava' ); ?>">Zobrazit opravu ve Znalostech</a></p>
								<?php elseif ( $platna ) : ?>
									<details class="swc-opravit">
										<summary class="button swc-btn">Opravit odpověď</summary>
										<form method="post" action="<?php echo $akce; ?>" class="swc-polozka-form">
											<input type="hidden" name="action" value="swc_oprava_z">
											<input type="hidden" name="vymena" value="<?php echo (int) $v['id']; ?>">
											<?php $navrat(); ?>
											<?php wp_nonce_field( 'swc_oprava_z', 'swc_nonce' ); ?>
											<div class="swc-field">
												<label class="swc-label" for="swc-oz-n-<?php echo (int) $v['id']; ?>">Otázka</label>
												<input type="text" id="swc-oz-n-<?php echo (int) $v['id']; ?>" name="nazev" class="swc-input" maxlength="<?php echo (int) SWC_Znalosti::MAX_OTAZKA; ?>" value="<?php echo esc_attr( mb_substr( $v['dotaz'], 0, SWC_Znalosti::MAX_OTAZKA ) ); ?>" required>
											</div>
											<div class="swc-field">
												<label class="swc-label" for="swc-oz-t-<?php echo (int) $v['id']; ?>">Správná odpověď</label>
												<textarea id="swc-oz-t-<?php echo (int) $v['id']; ?>" name="text" class="swc-input swc-textarea" rows="3" maxlength="<?php echo (int) SWC_Znalosti::MAX_ODPOVED; ?>" data-swc-pocitadlo="swc-oz-c-<?php echo (int) $v['id']; ?>" required><?php echo esc_textarea( mb_substr( $navrh, 0, SWC_Znalosti::MAX_ODPOVED ) ); ?></textarea>
												<p class="description"><span id="swc-oz-c-<?php echo (int) $v['id']; ?>"><?php echo (int) mb_strlen( mb_substr( $navrh, 0, SWC_Znalosti::MAX_ODPOVED ) ); ?></span> / <?php echo (int) SWC_Znalosti::MAX_ODPOVED; ?> znaků</p>
											</div>
											<div class="swc-actions swc-actions--inline">
												<button type="submit" class="button button-primary swc-btn">Uložit opravu</button>
											</div>
										</form>
									</details>
								<?php endif; ?>
							</div>
						<?php endforeach; ?>
						<?php if ( $platna ) : ?>
							<form method="post" action="<?php echo $akce; ?>" class="swc-konv-smazat" onsubmit="return confirm('Opravdu smazat celou konverzaci?');">
								<input type="hidden" name="action" value="swc_konv_smazat">
								<input type="hidden" name="konverzace" value="<?php echo esc_attr( $k['konverzace'] ); ?>">
								<?php $navrat(); ?>
								<?php wp_nonce_field( 'swc_konv_smazat', 'swc_nonce' ); ?>
								<button type="submit" class="button swc-btn swc-btn--del">Smazat konverzaci</button>
							</form>
						<?php endif; ?>
					</div>
				</details>
			<?php endforeach; ?>
		</div>

		<?php if ( $stran > 1 ) : ?>
			<nav class="swc-strankovani" aria-label="Stránkování">
				<?php if ( $strana > 1 ) : ?><a class="button swc-btn" href="<?php echo esc_url( self::odkaz( 'konverzace', array_merge( $zakl, $strana > 2 ? array( 'strana' => $strana - 1 ) : array() ) ) ); ?>">← Novější</a><?php endif; ?>
				<span>Strana <?php echo (int) $strana; ?> z <?php echo (int) $stran; ?></span>
				<?php if ( $strana < $stran ) : ?><a class="button swc-btn" href="<?php echo esc_url( self::odkaz( 'konverzace', array_merge( $zakl, array( 'strana' => $strana + 1 ) ) ) ); ?>">Starší →</a><?php endif; ?>
			</nav>
		<?php endif; ?>
		<?php
	}

	private static function sklonuj( $n, $jeden, $dva, $pet ) {
		return 1 === $n ? $jeden : ( $n >= 2 && $n <= 4 ? $dva : $pet );
	}

	/** Odpověď bota bez markdownu: [text](url) → „text (url)“. */
	private static function prosty_text( $t ) {
		return (string) preg_replace( '/\[([^\]]{1,200})\]\((https?:\/\/[^\s)]{1,500})\)/', '$1 ($2)', (string) $t );
	}

	private function tab_vzhled( $platna ) {
		$v = SWC_Vzhled::get();
		$texty = SWC_Vzhled::texty();
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="swc_vzhled">
			<?php wp_nonce_field( 'swc_vzhled', 'swc_nonce' ); ?>
			<fieldset class="swc-fieldset"<?php disabled( ! $platna ); ?>>
			<div class="swc-card">
				<div class="swc-card-head">
					<div class="swc-card-head-text">
						<h2>Vzhled</h2>
					</div>
					<span class="swc-nahled-box" aria-hidden="true"><span class="swc-nahled swc-nahled--<?php echo esc_attr( $v['tvar'] ); ?>" id="swc-nahled" style="--swc-n:<?php echo esc_attr( $v['barva'] ); ?>;--swc-nt:<?php echo esc_attr( SWC_Vzhled::barva_textu( $v['barva'] ) ); ?>;--swc-nv:<?php echo (int) $v['velikost']; ?>px" aria-hidden="true">
						<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 12a8 8 0 0 1-11.6 7.1L4 20l1-4.4A8 8 0 1 1 21 12z"/></svg>
					</span></span>
				</div>
				<div class="swc-grid">
					<div class="swc-field">
						<label class="swc-label" for="swc-barva">Barva</label>
						<input type="color" id="swc-barva" name="swc[barva]" value="<?php echo esc_attr( $v['barva'] ); ?>" class="swc-barva" data-swc-nahled="barva">
					</div>
					<div class="swc-field">
						<span class="swc-label" id="swc-vel-l">Velikost ikony</span>
						<div class="swc-radios" role="radiogroup" aria-labelledby="swc-vel-l">
							<label><input type="radio" name="swc[velikost]" value="48" <?php checked( 48, (int) $v['velikost'] ); ?> data-swc-nahled="velikost"> 48 px</label>
							<label><input type="radio" name="swc[velikost]" value="64" <?php checked( 64, (int) $v['velikost'] ); ?> data-swc-nahled="velikost"> 64 px</label>
						</div>
					</div>
					<div class="swc-field">
						<span class="swc-label" id="swc-tvar-l">Tvar</span>
						<div class="swc-radios" role="radiogroup" aria-labelledby="swc-tvar-l">
							<label><input type="radio" name="swc[tvar]" value="kulaty" <?php checked( $v['tvar'], 'kulaty' ); ?> data-swc-nahled="tvar"> Kulatý</label>
							<label><input type="radio" name="swc[tvar]" value="hranaty" <?php checked( $v['tvar'], 'hranaty' ); ?> data-swc-nahled="tvar"> Hranatý</label>
						</div>
					</div>
					<div class="swc-field">
						<span class="swc-label" id="swc-poz-l">Umístění</span>
						<div class="swc-radios" role="radiogroup" aria-labelledby="swc-poz-l">
							<label><input type="radio" name="swc[pozice]" value="vlevo" <?php checked( $v['pozice'], 'vlevo' ); ?>> Vlevo dole</label>
							<label><input type="radio" name="swc[pozice]" value="vpravo" <?php checked( $v['pozice'], 'vpravo' ); ?>> Vpravo dole</label>
						</div>
					</div>
				</div>
			</div>

			<div class="swc-card">
				<div class="swc-card-head">
					<div class="swc-card-head-text">
						<h2>Texty</h2>
						<p class="swc-card-sub">Prázdné pole = výchozí text. V textech po odeslání jde použít proměnnou {email}, v potvrzovacím e-mailu pak {web} a {historie}.</p>
					</div>
				</div>
				<div class="swc-grid">
					<?php foreach ( SWC_Vzhled::texty_def() as $k => $d ) :
						$ulozeno = isset( $v['texty'][ $k ] ) ? $v['texty'][ $k ] : '';
						$vychozi = SWC_Vzhled::vychozi_text( $d );
						$id = 'swc-t-' . $k;
						?>
						<div class="swc-field<?php echo $d[4] ? ' swc-field--siroke' : ''; ?>">
							<label class="swc-label" for="<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $d[0] ); ?></label>
							<?php if ( $d[4] ) : ?>
								<textarea id="<?php echo esc_attr( $id ); ?>" name="swc[texty][<?php echo esc_attr( $k ); ?>]" class="swc-input swc-textarea" rows="<?php echo 'potvrzeni_email' === $k ? 5 : 2; ?>" maxlength="<?php echo (int) $d[3]; ?>" placeholder="<?php echo esc_attr( $vychozi ); ?>"><?php echo esc_textarea( $ulozeno ); ?></textarea>
							<?php else : ?>
								<input type="text" id="<?php echo esc_attr( $id ); ?>" name="swc[texty][<?php echo esc_attr( $k ); ?>]" class="swc-input" maxlength="<?php echo (int) $d[3]; ?>" value="<?php echo esc_attr( $ulozeno ); ?>" placeholder="<?php echo esc_attr( $vychozi ); ?>">
							<?php endif; ?>
							<?php if ( 'potvrzeni_email' === $k ) : ?>
								<p class="description">Posílá se, jen když je v Nastavení zapnuté potvrzení návštěvníkovi. {historie} vloží průběh chatu – použijte jen, když ho opravdu chcete posílat (návštěvník může zadat libovolný e-mail).</p>
							<?php endif; ?>
						</div>
					<?php endforeach; ?>
				</div>
			</div>
			</fieldset>
			<?php if ( $platna ) : ?>
				<div class="swc-actions"><button type="submit" class="button button-primary swc-btn">Uložit vzhled a texty</button></div>
			<?php endif; ?>
		</form>
		<?php
	}

	private function tab_znalosti( $platna ) {
		$vel = SWC_Znalosti::velikost();
		$max = SWC_Znalosti::MAX_BAZE;
		$pct = min( 100, (int) round( $vel / $max * 100 ) );
		$pocty = SWC_Znalosti::pocty();
		$stav = SWC_Znalosti::stav();
		$posty_stav = isset( $stav['posty'] ) && is_array( $stav['posty'] ) ? $stav['posty'] : array();
		$vybrane = SWC_Znalosti::vybrane();
		$typy = SWC_Znalosti::typy_obsahu();
		$obsah = SWC_Znalosti::seznam_obsahu();
		$upravit_id = isset( $_GET['upravit'] ) ? absint( $_GET['upravit'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification
		$vlastni = SWC_Znalosti::polozky( 'vlastni' );
		$opravy = SWC_Znalosti::polozky( 'oprava' );
		$edit = null;
		foreach ( array_merge( $vlastni, $opravy ) as $p ) {
			if ( (int) $p['id'] === $upravit_id ) {
				$edit = $p;
			}
		}
		$dotaz = isset( $_GET['zkus'] ) ? sanitize_text_field( wp_unslash( $_GET['zkus'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		$dis = $platna ? '' : ' disabled';
		$akce = esc_url( admin_url( 'admin-post.php' ) );
		?>
		<div class="swc-card">
			<div class="swc-card-head">
				<div class="swc-card-head-text">
					<h2>Znalostní báze</h2>
					<p class="swc-card-sub">Chatbot používá k odpovědi jen data, která zde zvolíte a nebo doplníte.</p>
				</div>
				<form method="post" action="<?php echo $akce; ?>">
					<input type="hidden" name="action" value="swc_reindex">
					<?php wp_nonce_field( 'swc_reindex', 'swc_nonce' ); ?>
					<button type="submit" class="button swc-btn"<?php echo $dis; ?>>Přeindexovat</button>
				</form>
			</div>
			<p class="swc-vyuziti"><strong><?php echo esc_html( number_format_i18n( $vel ) ); ?> z <?php echo esc_html( number_format_i18n( $max ) ); ?> znaků</strong> · Stránky a příspěvky: <?php echo (int) $pocty['post']; ?> · Vlastní položky: <?php echo (int) $pocty['vlastni']; ?> · Opravy: <?php echo (int) $pocty['oprava']; ?></p>
			<div class="swc-bar<?php echo $pct >= 100 ? ' is-full' : ( $pct >= 80 ? ' is-warn' : '' ); ?>" role="progressbar" aria-valuenow="<?php echo (int) $pct; ?>" aria-valuemin="0" aria-valuemax="100" aria-label="Využití znalostní báze"><span style="width:<?php echo (int) $pct; ?>%"></span></div>
			<p class="description">Přeindexování stránek a příspěvků probíhá jednou denně a při jejich uložení (aktualizaci). Tlačítko Přeindexovat projde všechny vybrané stránky a příspěvky hned<?php echo ! empty( $stav['naposledy'] ) ? ' (naposledy ' . esc_html( wp_date( 'j. n. Y H:i', (int) $stav['naposledy'] ) ) . ')' : ''; ?>.</p>
		</div>

		<form method="post" action="<?php echo $akce; ?>" class="swc-card">
			<input type="hidden" name="action" value="swc_vyber">
			<?php wp_nonce_field( 'swc_vyber', 'swc_nonce' ); ?>
			<div class="swc-card-head">
				<div class="swc-card-head-text">
					<h2>Stránky a příspěvky</h2>
					<p class="swc-card-sub">Vyberte stránky, ze kterých má chatbot čerpat informace. Indexuje se jejich obsah bez záhlaví a zápatí stránky.</p>
				</div>
			</div>
			<div class="swc-vyber-filtr">
				<label class="screen-reader-text" for="swc-filtr">Hledat stránku</label>
				<input type="search" id="swc-filtr" class="swc-input" placeholder="Hledat podle názvu…" data-swc-filtr="swc-seznam">
				<label class="screen-reader-text" for="swc-filtr-typ">Typ obsahu</label>
				<select id="swc-filtr-typ" class="swc-input swc-input--auto" data-swc-filtr-typ="swc-seznam">
					<option value="">Vše</option>
					<?php foreach ( $typy as $k => $l ) : ?><option value="<?php echo esc_attr( $k ); ?>"><?php echo esc_html( $l ); ?></option><?php endforeach; ?>
					<option value="vybrane">Jen vybrané</option>
				</select>
			</div>
			<ul class="swc-seznam" id="swc-seznam">
				<?php foreach ( $obsah as $polozka ) :
					list( $p, $hloubka ) = $polozka;
					$ma = in_array( (int) $p->ID, $vybrane, true );
					$ps = isset( $posty_stav[ $p->ID ] ) ? $posty_stav[ $p->ID ] : null;
					?>
					<li data-typ="<?php echo esc_attr( $p->post_type ); ?>" data-vybrano="<?php echo $ma ? '1' : '0'; ?>" data-nazev="<?php echo esc_attr( SWC_Znalosti::normalizuj( get_the_title( $p ) ) ); ?>">
						<label>
							<input type="checkbox" name="ids[]" value="<?php echo (int) $p->ID; ?>" <?php checked( $ma ); ?><?php echo $dis; ?>>
							<span class="swc-seznam-nazev"><?php echo esc_html( str_repeat( '— ', (int) $hloubka ) . ( get_the_title( $p ) ?: '(bez názvu)' ) ); ?></span>
							<span class="swc-seznam-typ"><?php echo esc_html( isset( $typy[ $p->post_type ] ) ? $typy[ $p->post_type ] : $p->post_type ); ?></span>
							<?php if ( $ma && $ps ) : ?>
								<?php if ( '' !== $ps['chyba'] ) : ?>
									<span class="swc-seznam-stav is-chyba"><?php echo esc_html( 'nad limit' === $ps['chyba'] ? 'nevešlo se do limitu' : $ps['chyba'] ); ?></span>
								<?php else : ?>
									<span class="swc-seznam-stav"><?php echo esc_html( number_format_i18n( (int) $ps['znaku'] ) ); ?> znaků</span>
								<?php endif; ?>
							<?php endif; ?>
						</label>
					</li>
				<?php endforeach; ?>
				<?php if ( ! $obsah ) : ?><li class="swc-seznam-prazdny">Na webu zatím nejsou publikované stránky ani příspěvky.</li><?php endif; ?>
			</ul>
			<?php if ( $platna ) : ?>
				<div class="swc-actions"><button type="submit" class="button button-primary swc-btn">Uložit výběr a zaindexovat</button></div>
			<?php endif; ?>
		</form>

		<?php
		$this->karta_polozek( 'vlastni', 'Vlastní položky', 'Informace, které na webu nejsou, nebo je chcete doplnit či sdělit jinak – např. otevírací doba o svátcích, jak probíhá spolupráce, na co se zákazníci často ptají.', $vlastni, $edit, $platna, $akce );
		$this->karta_polozek( 'oprava', 'Opravy odpovědí', 'Když chatbot odpoví špatně, zadejte otázku a správnou odpověď. Opravy mají vždy přednost před ostatním obsahem. Otázky a odpovědi můžete doplňovat také z Konverzací.', $opravy, $edit, $platna, $akce );
		?>

		<div class="swc-card">
			<div class="swc-card-head">
				<div class="swc-card-head-text">
					<h2>Vyzkoušet vyhledávání</h2>
				</div>
			</div>
			<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>" class="swc-licence-actions">
				<input type="hidden" name="page" value="<?php echo esc_attr( self::SLUG ); ?>">
				<input type="hidden" name="tab" value="znalosti">
				<label class="screen-reader-text" for="swc-zkus">Dotaz</label>
				<input type="search" id="swc-zkus" name="zkus" class="swc-input" value="<?php echo esc_attr( $dotaz ); ?>" placeholder="Např. Kolik stojí doprava?">
				<button type="submit" class="button swc-btn">Vyzkoušet</button>
			</form>
			<?php if ( '' !== $dotaz ) :
				$vyber = SWC_Znalosti::vyber( $dotaz );
				$cela = SWC_Znalosti::velikost() <= SWC_Znalosti::VSTUP_ZNAKU;
				?>
				<p class="description swc-mt"><?php echo $cela ? 'Celá báze se vejde do jednoho dotazu, chatbot dostane všechno.' : 'Chatbot dostane ' . count( $vyber ) . ' nejvhodnějších částí.'; ?></p>
				<ol class="swc-uryvky">
					<?php foreach ( array_slice( $vyber, 0, $cela ? 50 : 30 ) as $u ) : ?>
						<li><strong><?php echo esc_html( $u['nazev'] ); ?></strong><?php echo '' !== $u['url'] ? ' <a href="' . esc_url( $u['url'] ) . '" target="_blank" rel="noopener">' . esc_html( ltrim( (string) str_replace( untrailingslashit( home_url() ), '', $u['url'] ), '' ) ?: '/' ) . '</a>' : ''; ?><span><?php echo esc_html( mb_substr( $u['text'], 0, 220 ) ) . ( mb_strlen( $u['text'] ) > 220 ? '…' : '' ); ?></span></li>
					<?php endforeach; ?>
					<?php if ( ! $vyber ) : ?><li>K dotazu se ve znalostech nic nenašlo – chatbot by odpověděl, že neví, a nabídl formulář.</li><?php endif; ?>
				</ol>
			<?php endif; ?>
		</div>
		<?php
	}

	private function karta_polozek( $typ, $titulek, $popis, array $polozky, $edit, $platna, $akce ) {
		$oprava = 'oprava' === $typ;
		$e = ( $edit && $edit['typ'] === $typ ) ? $edit : null;
		$maxN = $oprava ? SWC_Znalosti::MAX_OTAZKA : 150;
		$maxT = $oprava ? SWC_Znalosti::MAX_ODPOVED : SWC_Znalosti::MAX_POLOZKA;
		$dis = $platna ? '' : ' disabled';
		$pid = 'swc-' . $typ;
		?>
		<div class="swc-card" id="<?php echo esc_attr( $pid ); ?>">
			<div class="swc-card-head">
				<div class="swc-card-head-text">
					<h2><?php echo esc_html( $titulek ); ?></h2>
					<p class="swc-card-sub"><?php echo esc_html( $popis ); ?></p>
				</div>
			</div>
			<?php if ( $polozky ) : ?>
				<ul class="swc-polozky">
					<?php foreach ( $polozky as $p ) : ?>
						<li class="<?php echo (int) $p['aktivni'] ? '' : 'is-off'; ?>">
							<div class="swc-polozka-text">
								<strong><?php echo esc_html( $p['nazev'] ); ?></strong>
								<span><?php echo esc_html( mb_substr( $p['text'], 0, 160 ) ) . ( mb_strlen( $p['text'] ) > 160 ? '…' : '' ); ?></span>
								<?php if ( ! (int) $p['aktivni'] ) : ?><em>vypnuto</em><?php endif; ?>
							</div>
							<?php if ( $platna ) : ?>
								<div class="swc-polozka-akce">
									<a class="button swc-btn" href="<?php echo esc_url( self::odkaz( 'znalosti', array( 'upravit' => (int) $p['id'] ) ) . '#' . $pid ); ?>">Upravit</a>
									<form method="post" action="<?php echo $akce; ?>" onsubmit="return confirm('Opravdu smazat?');">
										<input type="hidden" name="action" value="swc_polozka_smazat">
										<input type="hidden" name="id" value="<?php echo (int) $p['id']; ?>">
										<?php wp_nonce_field( 'swc_polozka_smazat', 'swc_nonce' ); ?>
										<button type="submit" class="button swc-btn swc-btn--del">Smazat</button>
									</form>
								</div>
							<?php endif; ?>
						</li>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>
			<form method="post" action="<?php echo $akce; ?>" class="swc-polozka-form">
				<input type="hidden" name="action" value="swc_polozka">
				<input type="hidden" name="typ" value="<?php echo esc_attr( $typ ); ?>">
				<input type="hidden" name="id" value="<?php echo $e ? (int) $e['id'] : 0; ?>">
				<?php wp_nonce_field( 'swc_polozka', 'swc_nonce' ); ?>
				<h3><?php echo $e ? 'Upravit' : ( $oprava ? 'Nová oprava' : 'Nová položka' ); ?></h3>
				<div class="swc-field">
					<label class="swc-label" for="<?php echo esc_attr( $pid ); ?>-n"><?php echo $oprava ? 'Otázka' : 'Název'; ?></label>
					<input type="text" id="<?php echo esc_attr( $pid ); ?>-n" name="nazev" class="swc-input" maxlength="<?php echo (int) $maxN; ?>" value="<?php echo $e ? esc_attr( $e['nazev'] ) : ''; ?>" required<?php echo $dis; ?>>
				</div>
				<div class="swc-field">
					<label class="swc-label" for="<?php echo esc_attr( $pid ); ?>-t"><?php echo $oprava ? 'Správná odpověď' : 'Text'; ?></label>
					<textarea id="<?php echo esc_attr( $pid ); ?>-t" name="text" class="swc-input swc-textarea" rows="<?php echo $oprava ? 3 : 6; ?>" maxlength="<?php echo (int) $maxT; ?>" data-swc-pocitadlo="<?php echo esc_attr( $pid ); ?>-c" required<?php echo $dis; ?>><?php echo $e ? esc_textarea( $e['text'] ) : ''; ?></textarea>
					<p class="description"><span id="<?php echo esc_attr( $pid ); ?>-c"><?php echo $e ? (int) mb_strlen( $e['text'] ) : 0; ?></span> / <?php echo (int) $maxT; ?> znaků</p>
				</div>
				<?php if ( $e ) : ?>
					<input type="hidden" name="aktivni_pole" value="1">
					<label class="swc-switch-row">
						<span class="swc-switch"><input type="checkbox" name="aktivni" value="1" <?php checked( (int) $e['aktivni'] ); ?>><span class="swc-slider" aria-hidden="true"></span></span>
						<span>Používat</span>
					</label>
				<?php endif; ?>
				<?php if ( $platna ) : ?>
					<div class="swc-actions swc-actions--inline">
						<button type="submit" class="button button-primary swc-btn"><?php echo $e ? 'Uložit změny' : 'Přidat'; ?></button>
						<?php if ( $e ) : ?><a class="button swc-btn" href="<?php echo esc_url( self::odkaz( 'znalosti' ) . '#' . $pid ); ?>">Zrušit</a><?php endif; ?>
					</div>
				<?php endif; ?>
			</form>
		</div>
		<?php
	}

}
