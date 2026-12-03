<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Vzhled a texty widgetu (volba swc_vzhled).
 *
 * Texty se ukládají jen tehdy, když se liší od výchozích – prázdné pole = výchozí text.
 * Výchozí texty jsou česky a řídí se oslovením (vykání / tykání) a vystupováním (za firmu
 * „my“ / za mě „já“) z Nastavení, takže po přepnutí se změní i texty, které klient neměnil.
 */
class SWC_Vzhled {

	const OPTION = 'swc_vzhled';

	/**
	 * Texty: klíč => [popisek, vykání, tykání, max. délka, víceřádkové, vykání „já“, tykání „já“].
	 * Varianta „já“ jen u textů, kde se mluví za provozovatele (jinak platí ta „my“).
	 */
	public static function texty_def() {
		return array(
			'nazev'           => array( 'Název chatu', 'AI asistent', 'AI asistent', 40, false ),
			'podnadpis'       => array( 'Podnadpis v hlavičce', 'Odpovídá umělá inteligence', 'Odpovídá umělá inteligence', 60, false ),
			'uvitani'         => array( 'Uvítání', 'Dobrý den, s čím vám mohu pomoci?', 'Ahoj, s čím ti můžu pomoct?', 300, true ),
			'placeholder'     => array( 'Text v poli pro dotaz', 'Napište dotaz…', 'Napiš dotaz…', 60, false ),
			'pise'            => array( 'Hláška „bot píše“ (pro čtečky obrazovky)', 'Píšu odpověď…', 'Píšu odpověď…', 60, false ),
			'napsat'          => array( 'Tlačítko s nabídkou e-mailu v chatu', 'Pošlete nám e-mail', 'Pošli nám e-mail', 30, false, 'Pošlete mi e-mail', 'Pošli mi e-mail' ),
			'nevim'           => array( 'Nabídka formuláře, když chatbot neví', 'Chcete nám raději poslat e-mail? Odpovíme Vám co nejdříve.', 'Chceš nám raději poslat e-mail? Odpovíme ti co nejdřív.', 200, false, 'Chcete mi raději poslat e-mail? Odpovím Vám co nejdříve.', 'Chceš mi raději poslat e-mail? Odpovím ti co nejdřív.' ),
			'ai_upozorneni'   => array( 'Upozornění na AI (pod polem pro dotaz)', 'Odpovídá umělá inteligence a může se splést.', 'Odpovídá umělá inteligence a může se splést.', 200, true ),
			'offline'         => array( 'Hláška, když chatbot není k dispozici', 'AI asistent teď není k dispozici. Napište nám prosím přes formulář, odpovíme e-mailem.', 'AI asistent teď není k dispozici. Napiš nám prosím přes formulář, odpovíme e-mailem.', 300, true, 'AI asistent teď není k dispozici. Napište mi prosím přes formulář, odpovím e-mailem.', 'AI asistent teď není k dispozici. Napiš mi prosím přes formulář, odpovím e-mailem.' ),
			'vypadek'         => array( 'Hláška při krátkém výpadku', 'Teď se mi nepodařilo odpovědět. Zkuste to prosím za chvíli znovu, nebo nám napište e-mail.', 'Teď se mi nepodařilo odpovědět. Zkus to prosím za chvíli znovu, nebo nám napiš e-mail.', 200, true, 'Teď se mi nepodařilo odpovědět. Zkuste to prosím za chvíli znovu, nebo mi napište e-mail.', 'Teď se mi nepodařilo odpovědět. Zkus to prosím za chvíli znovu, nebo mi napiš e-mail.' ),
			'form_nadpis'     => array( 'Nadpis formuláře', 'Napište nám – odpovíme e-mailem', 'Napiš nám – odpovíme e-mailem', 80, false, 'Napište mi – odpovím e-mailem', 'Napiš mi – odpovím e-mailem' ),
			'form_jmeno'      => array( 'Pole Jméno', 'Vaše jméno', 'Tvoje jméno', 40, false ),
			'form_email'      => array( 'Pole E-mail', 'Vaše e-mailová adresa', 'Tvoje e-mailová adresa', 40, false ),
			'form_zprava'     => array( 'Pole Zpráva', 'Vaše zpráva', 'Tvoje zpráva', 40, false ),
			'form_odeslat'    => array( 'Tlačítko odeslání formuláře', 'Odeslat zprávu', 'Odeslat zprávu', 40, false ),
			'souhlas'         => array( 'Souhlas se zpracováním údajů', 'Souhlasím se zpracováním jména a e-mailové adresy za účelem odpovědi na moji zprávu.', 'Souhlasím se zpracováním jména a e-mailové adresy za účelem odpovědi na moji zprávu.', 300, true ),
			'odeslano'        => array( 'Potvrzení po odeslání (v chatu)', 'Děkujeme, zprávu jsme přijali. Odpovíme vám na {email}.', 'Díky, zprávu jsme přijali. Odpovíme ti na {email}.', 300, true, 'Děkuji, zprávu mám. Odpovím vám na {email}.', 'Díky, zprávu mám. Odpovím ti na {email}.' ),
			'potvrzeni_email' => array( 'E-mail s potvrzením návštěvníkovi', "Dobrý den,\n\nděkujeme za zprávu z webu {web}. Ozveme se vám co nejdříve.\n\nTento e-mail je odeslaný automaticky, neodpovídejte na něj prosím.", "Ahoj,\n\ndíky za zprávu z webu {web}. Ozveme se ti co nejdřív.\n\nTento e-mail je odeslaný automaticky, neodpovídej na něj prosím.", 1500, true, "Dobrý den,\n\nděkuji za zprávu z webu {web}. Ozvu se vám co nejdříve.\n\nTento e-mail je odeslaný automaticky, neodpovídejte na něj prosím.", "Ahoj,\n\ndíky za zprávu z webu {web}. Ozvu se ti co nejdřív.\n\nTento e-mail je odeslaný automaticky, neodpovídej na něj prosím." ),
		);
	}

	public static function vychozi() {
		return array(
			'barva'    => '#03478A',
			'velikost' => 48,
			'tvar'     => 'kulaty',
			'pozice'   => 'vpravo',
			'texty'    => array(),
		);
	}

	public static function get() {
		$s = get_option( self::OPTION, array() );
		$s = wp_parse_args( is_array( $s ) ? $s : array(), self::vychozi() );
		if ( ! is_array( $s['texty'] ) ) {
			$s['texty'] = array();
		}
		return $s;
	}

	/** Výchozí text podle oslovení a vystupování z Nastavení. */
	public static function vychozi_text( array $d ) {
		$n = SWC_Nastaveni::get();
		$i = 'tykani' === $n['osloveni'] ? 2 : 1;
		if ( 'ja' === $n['vystupovani'] && isset( $d[ $i + 4 ] ) ) {
			$i += 4;
		}
		return $d[ $i ];
	}

	/** Všechny texty widgetu – uložené přepisy, jinak výchozí podle oslovení a vystupování. */
	public static function texty() {
		$ulozene = self::get()['texty'];
		$out = array();
		foreach ( self::texty_def() as $k => $d ) {
			$out[ $k ] = ( isset( $ulozene[ $k ] ) && '' !== $ulozene[ $k ] ) ? $ulozene[ $k ] : self::vychozi_text( $d );
		}
		return $out;
	}

	public static function sanitize( array $in ) {
		$v = self::vychozi();
		$barva = isset( $in['barva'] ) ? sanitize_hex_color( (string) $in['barva'] ) : '';
		$out = array(
			'barva'    => $barva ? $barva : $v['barva'],
			'velikost' => ( isset( $in['velikost'] ) && 64 === (int) $in['velikost'] ) ? 64 : 48,
			'tvar'     => ( isset( $in['tvar'] ) && 'hranaty' === $in['tvar'] ) ? 'hranaty' : 'kulaty',
			'pozice'   => ( isset( $in['pozice'] ) && 'vlevo' === $in['pozice'] ) ? 'vlevo' : 'vpravo',
			'texty'    => array(),
		);
		foreach ( self::texty_def() as $k => $d ) {
			if ( ! isset( $in['texty'][ $k ] ) ) {
				continue;
			}
			$t = $d[4] ? sanitize_textarea_field( (string) $in['texty'][ $k ] ) : sanitize_text_field( (string) $in['texty'][ $k ] );
			$t = trim( mb_substr( $t, 0, $d[3] ) );
			// Ukládá se jen opravdová změna – jinak by se po přepnutí oslovení nebo vystupování text nepřepnul.
			$vychozi = array( $d[1], $d[2], isset( $d[5] ) ? $d[5] : '', isset( $d[6] ) ? $d[6] : '' );
			if ( '' !== $t && ! in_array( $t, $vychozi, true ) ) {
				$out['texty'][ $k ] = $t;
			}
		}
		return $out;
	}

	public static function save( array $s ) {
		update_option( self::OPTION, $s, false );
	}

	/** Barva textu na barevném pozadí (bílá, nebo tmavá u světlých barev) kvůli kontrastu. */
	public static function barva_textu( $hex ) {
		$hex = ltrim( (string) $hex, '#' );
		if ( 3 === strlen( $hex ) ) {   // zkrácený zápis (#fc0) – jinak by světlá barva dostala bílý text
			$hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
		}
		if ( 6 !== strlen( $hex ) ) {
			return '#ffffff';
		}
		$c = array();
		foreach ( array( 0, 2, 4 ) as $i ) {
			$x = hexdec( substr( $hex, $i, 2 ) ) / 255;
			$c[] = $x <= 0.03928 ? $x / 12.92 : pow( ( $x + 0.055 ) / 1.055, 2.4 );
		}
		$l = 0.2126 * $c[0] + 0.7152 * $c[1] + 0.0722 * $c[2];
		// Kontrast s bílou vs. s tmavou (#1d2433 ≈ L 0.017): vyber lepší.
		return ( 1.05 / ( $l + 0.05 ) ) >= ( ( $l + 0.05 ) / 0.067 ) ? '#ffffff' : '#1d2433';
	}
}
