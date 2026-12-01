<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Widget na webu a jeho tři akce (admin-ajax.php, akce swc_start, swc_zprava, swc_formular).
 *
 * Proč admin-ajax a ne REST API: REST pro nepřihlášené umí vypnout Defender i jiné
 * bezpečnostní pluginy, admin-ajax je potřeba pro chod WordPressu a žádná cache ho
 * neukládá. Odpovědi mají navíc no-store a X-Accel-Expires: 0 (jako u Smart Sale Window).
 *
 * Prohlížeč mluví jen s tímto webem. Úryvky znalostí vybere plugin a Agenta volá server
 * (licenční klíč do prohlížeče nikdy nejde). Ochrany: krátkodobý token vázaný na relaci,
 * rate limit na IP, honeypot ve formuláři a nic od návštěvníka v hlavičkách e-mailu.
 */
class SWC_Frontend {

	const COOKIE      = 'swc_relace';
	const TOKEN_HODIN = 6;

	private static $instance = null;

	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue' ) );
		foreach ( array( 'start', 'zprava', 'formular' ) as $a ) {
			add_action( 'wp_ajax_swc_' . $a, array( $this, 'ajax_' . $a ) );
			add_action( 'wp_ajax_nopriv_swc_' . $a, array( $this, 'ajax_' . $a ) );
		}
	}

	/* ---------- Stav ---------- */

	/**
	 * Smí bot odpovídat? Licence, zapnutí v Nastavení, neprázdné znalosti a nevyčerpané zprávy.
	 * Podle posledního známého využití: když je vyčerpaný pool nebo dnešní strop, nová
	 * konverzace rovnou nabídne formulář (rozběhlou konverzaci nechá Agent dojet s rezervou).
	 */
	public static function bot_bezi( $rozbehla = false ) {
		if ( ! SWC_Licence::je_platna() || ! SWC_Nastaveni::get()['zapnuto'] || (int) apply_filters( 'swc_pocet_znalosti', 0 ) < 1 ) {
			return false;
		}
		if ( $rozbehla ) {
			return true;   // rozběhlou konverzaci (i po přechodu na jinou stránku) nechá Agent dojet s rezervou
		}
		$v = SWC_Licence::get()['vyuziti'];
		$obnoveno = ! empty( $v['obnova'] ) && (int) $v['obnova'] <= time();
		if ( ! empty( $v['limit'] ) && (int) $v['pouzito'] >= (int) $v['limit'] && ! $obnoveno ) {
			return false;
		}
		// Dnešní strop platí jen pro den, ke kterému se údaj vztahuje (pražský den jako v Agentovi).
		$dnes = wp_date( 'Y-m-d', null, new DateTimeZone( 'Europe/Prague' ) );
		if ( ! empty( $v['denni_limit'] ) && isset( $v['den'] ) && $v['den'] === $dnes && (int) $v['dnes'] >= (int) $v['denni_limit'] && ! $obnoveno ) {
			return false;
		}
		return true;
	}

	/* ---------- Widget ---------- */

	public function enqueue() {
		if ( is_admin() || wp_doing_ajax() || is_feed() || is_embed() ) {
			return;
		}
		// Bez e-mailu by zprávy z formuláře neměly kam jít – widget se nezobrazí vůbec.
		if ( ! SWC_Nastaveni::ma_email() || ! (bool) apply_filters( 'swc_zobrazit_widget', true ) ) {
			return;
		}
		$vz = SWC_Vzhled::get();
		$n = SWC_Nastaveni::get();
		$cfg = array(
			'ajax'      => admin_url( 'admin-ajax.php' ),
			'barva'     => $vz['barva'],
			'barvaText' => SWC_Vzhled::barva_textu( $vz['barva'] ),
			'velikost'  => (int) $vz['velikost'],
			'tvar'      => $vz['tvar'],
			'pozice'    => $vz['pozice'],
			'formular'  => $n['formular'],
			'texty'     => SWC_Vzhled::texty(),
			'zasady'    => (string) get_privacy_policy_url(),
		);
		wp_register_script( 'swc-widget', SWC_URL . 'assets/widget.js', array(), SWC_VERSION, array( 'in_footer' => true, 'strategy' => 'defer' ) );
		wp_add_inline_script( 'swc-widget', 'window.SWChatbot=' . wp_json_encode( $cfg ) . ';', 'before' );
		wp_enqueue_script( 'swc-widget' );
	}

	/* ---------- Společné ---------- */

	private static function bez_cache() {
		nocache_headers();
		if ( ! headers_sent() ) {
			header( 'X-Accel-Expires: 0' );
			header( 'Cache-Control: no-store, no-cache, must-revalidate, max-age=0' );
		}
	}

	private static function vstup() {
		$raw = file_get_contents( 'php://input' );
		$j = json_decode( (string) $raw, true );
		return is_array( $j ) ? $j : array();
	}

	private static function ip() {
		return isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
	}

	/** Hash IP – Agentovi ani do databáze nejde skutečná adresa. */
	private static function ip_hash() {
		return substr( hash_hmac( 'sha256', self::ip(), wp_salt( 'auth' ) ), 0, 32 );
	}

	/** Pevné okno rate limitu přes transienty. True = ještě smí. */
	private static function limit( $klic, $max, $sekund ) {
		$k = 'swc_rl_' . md5( $klic );
		$d = get_transient( $k );
		if ( ! is_array( $d ) || $d['do'] < time() ) {
			$d = array( 'n' => 0, 'do' => time() + $sekund );
		}
		$d['n']++;
		set_transient( $k, $d, max( 1, $d['do'] - time() ) );
		return $d['n'] <= $max;
	}

	/** Relace = náhodné id v technické cookie (24 h). Slouží k počítadlu „mimo téma“ na serveru. */
	private static function relace() {
		$r = isset( $_COOKIE[ self::COOKIE ] ) ? preg_replace( '/[^a-f0-9]/', '', (string) wp_unslash( $_COOKIE[ self::COOKIE ] ) ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		if ( 32 !== strlen( $r ) ) {
			$r = bin2hex( random_bytes( 16 ) );
			if ( ! headers_sent() ) {
				setcookie(
					self::COOKIE,
					$r,
					array(
						'expires'  => time() + DAY_IN_SECONDS,
						'path'     => COOKIEPATH ? COOKIEPATH : '/',
						'secure'   => is_ssl(),
						'httponly' => true,
						'samesite' => 'Lax',
					)
				);
			}
			$_COOKIE[ self::COOKIE ] = $r;
		}
		return $r;
	}

	private static function token_pro( $relace, $cas = null ) {
		$cas = null === $cas ? time() : (int) $cas;
		return $cas . '.' . substr( hash_hmac( 'sha256', $relace . '|' . $cas, wp_salt( 'nonce' ) ), 0, 32 );
	}

	/** Ověří token z widgetu: podepsaný, nanejvýš pár hodin starý a vázaný na stejnou relaci. */
	private static function token_ok( $token ) {
		$token = (string) $token;
		if ( ! preg_match( '/^(\d{10})\.([a-f0-9]{32})$/', $token, $m ) ) {
			return false;
		}
		if ( (int) $m[1] < time() - self::TOKEN_HODIN * HOUR_IN_SECONDS || (int) $m[1] > time() + 60 ) {
			return false;
		}
		return hash_equals( self::token_pro( self::relace(), $m[1] ), $token );
	}

	/** Historie z widgetu: posledních pár zpráv, oříznutých, jen role user/assistant. */
	private static function historie( $h, $kolik = 12 ) {
		$out = array();
		if ( ! is_array( $h ) ) {
			return $out;
		}
		foreach ( array_slice( $h, -$kolik ) as $z ) {
			if ( ! is_array( $z ) || empty( $z['text'] ) ) {
				continue;
			}
			$out[] = array(
				'role' => ( isset( $z['role'] ) && 'assistant' === $z['role'] ) ? 'assistant' : 'user',
				'text' => mb_substr( sanitize_textarea_field( (string) $z['text'] ), 0, 1500 ),
			);
		}
		return $out;
	}

	/** Rozběhlá konverzace = v historii je dotaz návštěvníka i odpověď bota (stejně jako v Agentovi). */
	private static function rozbehla( $h ) {
		$role = array();
		foreach ( is_array( $h ) ? $h : array() as $z ) {
			if ( is_array( $z ) && ! empty( $z['text'] ) ) {
				$role[ ( isset( $z['role'] ) && 'assistant' === $z['role'] ) ? 'a' : 'u' ] = true;
			}
		}
		return isset( $role['a'], $role['u'] );
	}

	/* ---------- Akce ---------- */

	/** Otevření widgetu: čerstvý token (stránka může být z cache) a režim chat / jen formulář. */
	public function ajax_start() {
		self::bez_cache();
		$in = self::vstup();
		$relace = self::relace();
		wp_send_json(
			array(
				'ok'    => true,
				'token' => self::token_pro( $relace ),
				'rezim' => self::bot_bezi( ! empty( $in['rozbehla'] ) ) ? 'chat' : 'formular',
			)
		);
	}

	public function ajax_zprava() {
		self::bez_cache();
		$in = self::vstup();
		$texty = SWC_Vzhled::texty();
		if ( ! self::token_ok( isset( $in['token'] ) ? $in['token'] : '' ) ) {
			wp_send_json( array( 'ok' => false, 'stav' => 'token', 'hlaska' => 'Platnost okna vypršela, načtěte prosím stránku znovu.' ) );
		}
		if ( ! self::limit( 'zprava|' . self::ip_hash(), 20, MINUTE_IN_SECONDS ) ) {
			wp_send_json( array( 'ok' => false, 'stav' => 'limit', 'hlaska' => 'Píšete příliš rychle, zkuste to prosím za chvíli.' ) );
		}
		$dotaz = trim( mb_substr( sanitize_textarea_field( isset( $in['text'] ) ? (string) $in['text'] : '' ), 0, 500 ) );
		if ( '' === $dotaz ) {
			wp_send_json( array( 'ok' => false, 'stav' => 'prazdny' ) );
		}
		$konv = SWC_Konverzace::klic( self::relace(), isset( $in['konverzace'] ) ? $in['konverzace'] : '' );
		$stranka = isset( $in['stranka'] ) ? (string) $in['stranka'] : '';
		if ( ! self::bot_bezi( self::rozbehla( isset( $in['historie'] ) ? $in['historie'] : array() ) ) ) {
			do_action( 'swc_po_zprave', $konv, $dotaz, 'offline', '', $stranka );
			wp_send_json( array( 'ok' => true, 'stav' => 'offline', 'formular' => true, 'hlaska' => $texty['offline'] ) );
		}
		$odp = SWC_Agent::post(
			'chat',
			array(
				'licence_key' => SWC_Licence::klic(),
				'domain'      => SWC_Agent::domena(),
				'dotaz'       => $dotaz,
				'historie'    => self::historie( isset( $in['historie'] ) ? $in['historie'] : array() ),
				'uryvky'      => SWC_Znalosti::vyber( $dotaz ),
				'nastaveni'   => SWC_Nastaveni::pro_agenta(),
				'relace'      => substr( hash( 'sha256', self::relace() ), 0, 32 ),
				'ip'          => self::ip_hash(),
			),
			40
		);
		if ( null === $odp || empty( $odp['ok'] ) ) {
			do_action( 'swc_po_zprave', $konv, $dotaz, 'nedostupne', '', $stranka );
			// Krátký výpadek: chat zůstává, návštěvník to může zkusit znovu nebo napsat e-mail.
			wp_send_json( array( 'ok' => true, 'stav' => 'nedostupne', 'hlaska' => $texty['vypadek'] ) );
		}
		// Každá odpověď nese aktuální využití a stav licence – plugin si je uloží.
		SWC_Licence::zapis_stav( $odp );
		$stav = isset( $odp['stav'] ) ? sanitize_key( $odp['stav'] ) : 'nedostupne';
		$text = isset( $odp['text'] ) ? (string) $odp['text'] : '';
		// Historie konverzací (SWC_Konverzace) – texty zůstávají jen v databázi tohoto webu.
		do_action( 'swc_po_zprave', $konv, $dotaz, $stav, $text, $stranka );
		if ( in_array( $stav, array( 'ok', 'nevim' ), true ) ) {
			// Návrh zprávy od bota (koncept) se návštěvníkovi předvyplní do e-mailu.
			$koncept = isset( $odp['koncept'] ) ? trim( mb_substr( sanitize_textarea_field( (string) $odp['koncept'] ), 0, 1000 ) ) : '';
			wp_send_json( array( 'ok' => true, 'stav' => $stav, 'text' => $text, 'formular' => ! empty( $odp['formular'] ), 'koncept' => $koncept ) );
		}
		if ( 'mimo' === $stav ) {
			wp_send_json( array( 'ok' => true, 'stav' => 'mimo', 'text' => $text, 'zamceno' => ! empty( $odp['zamceno'] ), 'formular' => ! empty( $odp['zamceno'] ) ) );
		}
		if ( 'nedostupne' === $stav ) {
			wp_send_json( array( 'ok' => true, 'stav' => 'nedostupne', 'hlaska' => $texty['vypadek'] ) );
		}
		// limit, bez_licence → jen formulář.
		wp_send_json( array( 'ok' => true, 'stav' => $stav, 'formular' => true, 'hlaska' => $texty['offline'] ) );
	}

	public function ajax_formular() {
		self::bez_cache();
		$in = self::vstup();
		$texty = SWC_Vzhled::texty();
		$chyba = function ( $h ) {
			wp_send_json( array( 'ok' => false, 'hlaska' => $h ) );
		};
		if ( ! self::token_ok( isset( $in['token'] ) ? $in['token'] : '' ) ) {
			$chyba( 'Platnost okna vypršela, načtěte prosím stránku znovu.' );
		}
		// Honeypot: robot vyplní skryté pole – tváříme se, že prošlo, ale nic neposíláme.
		if ( ! empty( $in['web'] ) ) {
			wp_send_json( array( 'ok' => true, 'hlaska' => str_replace( '{email}', '', $texty['odeslano'] ) ) );
		}
		if ( ! self::limit( 'formular|' . self::ip_hash(), 5, HOUR_IN_SECONDS ) ) {
			$chyba( 'Zpráv bylo odesláno příliš mnoho, zkuste to prosím později.' );
		}
		$jmeno = trim( preg_replace( '/[\r\n"<>]+/', ' ', mb_substr( sanitize_text_field( isset( $in['jmeno'] ) ? (string) $in['jmeno'] : '' ), 0, 100 ) ) );
		$email = sanitize_email( isset( $in['email'] ) ? (string) $in['email'] : '' );
		$zprava = trim( mb_substr( sanitize_textarea_field( isset( $in['zprava'] ) ? (string) $in['zprava'] : '' ), 0, 4000 ) );
		if ( '' === $jmeno || '' === $zprava ) {
			$chyba( 'Vyplňte prosím jméno i zprávu.' );
		}
		if ( ! is_email( $email ) ) {
			$chyba( 'Zkontrolujte prosím e-mail.' );
		}
		if ( empty( $in['souhlas'] ) ) {
			$chyba( 'Bez souhlasu se zpracováním údajů vám nemůžeme odpovědět.' );
		}
		$web = wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES );
		$stranka = isset( $in['stranka'] ) ? esc_url_raw( (string) $in['stranka'] ) : '';
		$historie = self::historie( isset( $in['historie'] ) ? $in['historie'] : array(), 30 );
		$hist_text = '';
		foreach ( $historie as $z ) {
			$hist_text .= ( 'user' === $z['role'] ? 'Návštěvník: ' : 'Chatbot: ' ) . $z['text'] . "\n\n";
		}
		$telo = "Zpráva z chatu na webu {$web}\n\n"
			. "Jméno: {$jmeno}\nE-mail: {$email}\n" . ( '' !== $stranka ? "Stránka: {$stranka}\n" : '' ) . "\n"
			. $zprava . "\n"
			. ( '' !== $hist_text ? "\n— Průběh chatu —\n\n" . trim( $hist_text ) . "\n" : '' );
		$komu = SWC_Nastaveni::get()['email'];
		// Do hlaviček jde jen ověřený e-mail – žádné jméno ani jiný text od návštěvníka.
		$ok = wp_mail( $komu, 'Zpráva z chatu – ' . $web, $telo, array( 'Reply-To: ' . $email, 'Content-Type: text/plain; charset=UTF-8' ) );
		if ( ! $ok ) {
			$chyba( 'Zprávu se nepodařilo odeslat. Zkuste to prosím znovu nebo nás kontaktujte jinak.' );
		}
		// Potvrzení návštěvníkovi: pevný text z nastavení, s rate limitem na IP i adresu
		// (jinak by šel formulář zneužít k posílání e-mailů cizím lidem).
		if ( SWC_Nastaveni::get()['potvrzeni']
			&& self::limit( 'potvrzeni|' . self::ip_hash(), 3, HOUR_IN_SECONDS )
			&& self::limit( 'potvrzeni|' . strtolower( $email ), 3, DAY_IN_SECONDS ) ) {
			$t = str_replace( array( '{web}', '{historie}' ), array( $web, trim( $hist_text ) ), $texty['potvrzeni_email'] );
			wp_mail( $email, 'Potvrzení přijetí zprávy – ' . $web, $t, array( 'Content-Type: text/plain; charset=UTF-8' ) );
		}
		do_action( 'swc_po_formulari', SWC_Konverzace::klic( self::relace(), isset( $in['konverzace'] ) ? $in['konverzace'] : '' ), $stranka );
		wp_send_json( array( 'ok' => true, 'hlaska' => str_replace( '{email}', $email, $texty['odeslano'] ) ) );
	}
}
