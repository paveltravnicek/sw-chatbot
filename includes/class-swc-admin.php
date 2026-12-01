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
		add_action( 'admin_post_swc_vyber', array( $this, 'handle_vyber' ) );
		add_action( 'admin_post_swc_vzhled', array( $this, 'handle_vzhled' ) );
		add_action( 'admin_post_swc_reindex', array( $this, 'handle_reindex' ) );
		add_action( 'admin_post_swc_polozka', array( $this, 'handle_polozka' ) );
		add_action( 'admin_post_swc_polozka_smazat', array( $this, 'handle_polozka_smazat' ) );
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

	private static function zpet( $tab, $zprava, $druh = 'ok' ) {
		wp_safe_redirect( self::odkaz( $tab, array( 'swc_msg' => rawurlencode( $zprava ), 'swc_druh' => $druh ) ) );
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
		if ( $bez_znalosti ) {
			self::zpet( 'nastaveni', 'Nastavení uloženo, ale chatbot zůstává vypnutý – nejdřív přidejte něco do Znalostí.', 'warn' );
		}
		self::zpet( 'nastaveni', 'Nastavení uloženo.' );
	}

	public function handle_klic() {
		self::opravneni( 'swc_klic' );
		$klic = isset( $_POST['klic'] ) ? sanitize_text_field( wp_unslash( $_POST['klic'] ) ) : '';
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
		$r = SWC_Licence::spustit_zkousku();
		if ( ! empty( $r['ok'] ) ) {
			self::zpet( 'vyuziti', 'Zkušební období je spuštěné. Teď vyberte ve Znalostech, z čeho má chatbot odpovídat.' );
		}
		self::zpet( 'vyuziti', isset( $r['message'] ) && '' !== $r['message'] ? $r['message'] : 'Zkušební období se nepodařilo spustit.', 'warn' );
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
			self::zpet( $tab, 'Bez platné licence jsou znalosti jen pro čtení.', 'warn' );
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
					$this->tab_pripravujeme( $tab );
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

	private function tab_vyuziti() {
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
				<button type="submit" class="button button-primary swc-btn">Spustit zkušební období</button>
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
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="swc-licence-form">
				<input type="hidden" name="action" value="swc_klic">
				<?php wp_nonce_field( 'swc_klic', 'swc_nonce' ); ?>
				<label class="swc-label" for="swc-klic">Licenční klíč</label>
				<div class="swc-licence-actions">
					<input type="text" id="swc-klic" name="klic" class="swc-input swc-input--klic" value="" placeholder="<?php echo esc_attr( '' !== $s['klic'] ? SWC_Licence::klic_maskovany() : 'SWC-XXXXXX-XXXXXX-XXXXXX' ); ?>" autocomplete="off" spellcheck="false">
					<button type="submit" class="button button-primary swc-btn"><?php echo '' !== $s['klic'] ? 'Změnit klíč' : 'Ověřit a uložit'; ?></button>
				</div>
				<?php if ( '' !== $s['klic'] ) : ?>
					<p class="description">Zadaný klíč se kvůli bezpečnosti nezobrazuje celý. Prázdné pole a „Změnit klíč“ klíč odebere.</p>
				<?php endif; ?>
			</form>
			<?php if ( '' !== $s['klic'] ) : ?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="swc-licence-overit">
					<input type="hidden" name="action" value="swc_overit">
					<?php wp_nonce_field( 'swc_overit', 'swc_nonce' ); ?>
					<button type="submit" class="button swc-btn">Ověřit teď</button>
				</form>
			<?php endif; ?>
		</div>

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
				<p class="description">Dnes <?php echo (int) $v['dnes']; ?> z <?php echo (int) $v['denni_limit']; ?> (denní strop, ať jeden den nespotřebuje celý měsíc). Po vyčerpání chatbot nabídne návštěvníkům formulář.</p>
			<?php else : ?>
				<p class="description">Využití se ukáže, jakmile bude licence platná.</p>
			<?php endif; ?>
		</div>
		<?php
	}

	private function tab_vzhled( $platna ) {
		$v = SWC_Vzhled::get();
		$texty = SWC_Vzhled::texty();
		$tykat = 'tykani' === SWC_Nastaveni::get()['osloveni'];
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="swc_vzhled">
			<?php wp_nonce_field( 'swc_vzhled', 'swc_nonce' ); ?>
			<fieldset class="swc-fieldset"<?php disabled( ! $platna ); ?>>
			<div class="swc-card">
				<div class="swc-card-head">
					<div class="swc-card-head-text">
						<h2>Vzhled</h2>
						<p class="swc-card-sub">Ikona chatu je 15 px od spodního a bočního okraje stránky.</p>
					</div>
					<span class="swc-nahled swc-nahled--<?php echo esc_attr( $v['tvar'] ); ?>" id="swc-nahled" style="--swc-n:<?php echo esc_attr( $v['barva'] ); ?>;--swc-nt:<?php echo esc_attr( SWC_Vzhled::barva_textu( $v['barva'] ) ); ?>;--swc-nv:<?php echo (int) $v['velikost']; ?>px" aria-hidden="true">
						<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 12a8 8 0 0 1-11.6 7.1L4 20l1-4.4A8 8 0 1 1 21 12z"/></svg>
					</span>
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
						<p class="swc-card-sub">Prázdné pole = výchozí text (<?php echo $tykat ? 'tykání' : 'vykání'; ?> podle Nastavení). V textech po odeslání jde použít {email}, v potvrzovacím e-mailu {web}<?php echo ' a {historie}'; ?>.</p>
					</div>
				</div>
				<div class="swc-grid">
					<?php foreach ( SWC_Vzhled::texty_def() as $k => $d ) :
						$ulozeno = isset( $v['texty'][ $k ] ) ? $v['texty'][ $k ] : '';
						$vychozi = $tykat ? $d[2] : $d[1];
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

	private function tab_pripravujeme( $tab ) {
		$co = array(
			'konverzace' => 'Historie konverzací za 30 dní, filtr „bez odpovědi“ a oprava odpovědi jedním klikem.',
		);
		?>
		<div class="swc-card swc-blank">
			<h2><?php echo esc_html( self::zalozky()[ $tab ] ); ?></h2>
			<p><?php echo esc_html( isset( $co[ $tab ] ) ? $co[ $tab ] : '' ); ?></p>
			<p class="description">Přibude v další verzi pluginu.</p>
		</div>
		<?php
	}
}
