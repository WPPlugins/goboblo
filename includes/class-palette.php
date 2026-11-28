<?php
/**
 * The sports bar page's colours (W9): the Goboblo website's Lyktan palette
 * (apps/site/src/lib/lyktan/palett.ts, branch hemsida-forfragan-1113), written in PHP so that the
 * WordPress page and the Goboblo website give the same colours for the same venue.
 *
 * The whole palette comes from TWO colours: the ground (backgrounds, panels) and the accent
 * (buttons, lines, marks). The owner never picks each detail; the palette works out surfaces,
 * lines, text, muted text, button text and hover, and moves what doesn't hold:
 *  - all text holds at least 4.5:1 against ITS surface (WCAG AA), the button's text against the button;
 *  - a button differs at least 3:1 from the surface it stands on;
 *  - a loud colour never becomes a large surface: its strength (OKLCH chroma) is capped per surface
 *    (backgrounds 0.03, panels 0.055, light paper 0.012, the tint over photos 0.08, the accent 0.20).
 * Text on a photo is measured against a WHITE photo under the veil (at least 72 % of the darkest tone),
 * so it holds AA on any photo.
 *
 * Pure functions: same input, same colours as palett.ts (tests/unit/lyktan.php compares them with
 * values written by palett.ts itself, tests/lyktan-palette.json).
 *
 * @package Goboblo
 */

defined( 'ABSPATH' ) || exit;

/**
 * The Lyktan palette.
 */
class Goboblo_Palette {

	/** Lyktan's cream (text on dark surfaces) and the text on light surfaces. */
	const LIGHT_INK = '#f2e9d8';
	const DARK_INK  = '#1a1916';

	/** Lyktan's own two colours (the demo's dark green and brass). */
	const LYKTAN_GROUND = '#1e3a2c';
	const LYKTAN_ACCENT = '#c9a15b';

	/** The caps for strength (OKLCH chroma) per kind of surface (palett.ts STYRKETAK). */
	const CAPS = array(
		'yta'    => 0.03,
		'panel'  => 0.055,
		'ljus'   => 0.012,
		'ton'    => 0.08,
		'accent' => 0.2,
	);

	/** The veil under text on a photo: at least 72 % of the darkest tone (palett.ts SLOJA_MIN). */
	const VEIL = 0.72;

	/** The tint over photos, strong and weak (palett.ts TON). */
	const TINT = array(
		'stark' => 0.34,
		'svag'  => 0.16,
	);

	/** The status hues (free, few left, full): the first is the default, the others are spares. */
	const STATUS = array(
		'ok'   => array( 140, 172, 105 ),
		'fa'   => array( 42, 62, 24 ),
		'full' => array( 10, 338, 320 ),
	);

	/** The surfaces, in the order of the CSS. */
	const SURFACES = array( 'sida', 'band', 'panel', 'papper', 'fot', 'foto' );

	/**
	 * Is this "#rgb" or "#rrggbb"?
	 *
	 * @param mixed $v Value.
	 * @return bool
	 */
	public static function is_hex( $v ) {
		return is_string( $v ) && 1 === preg_match( '/^#([0-9a-f]{3}|[0-9a-f]{6})$/i', trim( $v ) );
	}

	/**
	 * "#rrggbb" → array( r, g, b ).
	 *
	 * @param string $hex Colour.
	 * @return float[]
	 */
	private static function rgb( $hex ) {
		$h = substr( trim( $hex ), 1 );
		if ( 3 === strlen( $h ) ) {
			$h = $h[0] . $h[0] . $h[1] . $h[1] . $h[2] . $h[2];
		}
		return array( (float) hexdec( substr( $h, 0, 2 ) ), (float) hexdec( substr( $h, 2, 2 ) ), (float) hexdec( substr( $h, 4, 2 ) ) );
	}

	/**
	 * array( r, g, b ) → "#rrggbb" (rounded like JavaScript's Math.round, clamped to 0–255).
	 *
	 * @param float[] $c Colour.
	 * @return string
	 */
	private static function hex( array $c ) {
		$out = '#';
		foreach ( $c as $v ) {
			$out .= str_pad( dechex( (int) floor( max( 0, min( 255, $v ) ) + 0.5 ) ), 2, '0', STR_PAD_LEFT );
		}
		return $out;
	}

	/**
	 * Relative luminance (WCAG).
	 *
	 * @param float[] $c Colour.
	 * @return float
	 */
	private static function lum( array $c ) {
		$f = function ( $v ) {
			$s = $v / 255;
			return $s <= 0.03928 ? $s / 12.92 : pow( ( $s + 0.055 ) / 1.055, 2.4 );
		};
		return 0.2126 * $f( $c[0] ) + 0.7152 * $f( $c[1] ) + 0.0722 * $f( $c[2] );
	}

	/**
	 * The WCAG contrast of two colours.
	 *
	 * @param string $a Colour.
	 * @param string $b Colour.
	 * @return float
	 */
	public static function contrast( $a, $b ) {
		$x = self::lum( self::rgb( $a ) );
		$y = self::lum( self::rgb( $b ) );
		return ( max( $x, $y ) + 0.05 ) / ( min( $x, $y ) + 0.05 );
	}

	/**
	 * array( r, g, b ) → array( hue 0–360, saturation 0–1, lightness 0–1 ).
	 *
	 * @param float[] $c Colour.
	 * @return float[]
	 */
	private static function hsl( array $c ) {
		list( $r, $g, $b ) = array( $c[0] / 255, $c[1] / 255, $c[2] / 255 );
		$max = max( $r, $g, $b );
		$min = min( $r, $g, $b );
		$l   = ( $max + $min ) / 2;
		$d   = $max - $min;
		if ( 0.0 === (float) $d ) {
			return array( 0.0, 0.0, $l );
		}
		$s = $d / ( 1 - abs( 2 * $l - 1 ) );
		if ( $max === $r ) {
			$h = fmod( ( $g - $b ) / $d + 6, 6 );
		} elseif ( $max === $g ) {
			$h = ( $b - $r ) / $d + 2;
		} else {
			$h = ( $r - $g ) / $d + 4;
		}
		return array( $h * 60, $s, $l );
	}

	/**
	 * Hue, saturation and lightness → "#rrggbb".
	 *
	 * @param float $h Hue.
	 * @param float $s Saturation.
	 * @param float $l Lightness.
	 * @return string
	 */
	private static function from_hsl( $h, $s, $l ) {
		$k = function ( $n ) use ( $h ) {
			return fmod( $n + $h / 30, 12 );
		};
		$a = $s * min( $l, 1 - $l );
		$f = function ( $n ) use ( $k, $a, $l ) {
			return $l - $a * max( -1, min( $k( $n ) - 3, 9 - $k( $n ), 1 ) );
		};
		return self::hex( array( $f( 0 ) * 255, $f( 8 ) * 255, $f( 4 ) * 255 ) );
	}

	/**
	 * Mixes two colours: $t = 0 is $a, 1 is $b.
	 *
	 * @param string $a Colour.
	 * @param string $b Colour.
	 * @param float  $t Share of $b.
	 * @return string
	 */
	public static function mix( $a, $b, $t ) {
		$x = self::rgb( $a );
		$y = self::rgb( $b );
		return self::hex( array( $x[0] + ( $y[0] - $x[0] ) * $t, $x[1] + ( $y[1] - $x[1] ) * $t, $x[2] + ( $y[2] - $x[2] ) * $t ) );
	}

	/**
	 * Is a background dark (luminance below 0.3)?
	 *
	 * @param string $bg Colour.
	 * @return bool
	 */
	private static function is_dark( $bg ) {
		return self::lum( self::rgb( $bg ) ) < 0.3;
	}

	/**
	 * "#rrggbb" → OKLCH: lightness, chroma (strength), hue in degrees.
	 *
	 * @param string $hex Colour.
	 * @return float[]
	 */
	private static function oklch( $hex ) {
		$lin = array();
		foreach ( self::rgb( $hex ) as $v ) {
			$s     = $v / 255;
			$lin[] = $s <= 0.04045 ? $s / 12.92 : pow( ( $s + 0.055 ) / 1.055, 2.4 );
		}
		$cbrt = function ( $x ) {
			return $x < 0 ? -pow( -$x, 1 / 3 ) : pow( $x, 1 / 3 );
		};
		$l  = $cbrt( 0.4122214708 * $lin[0] + 0.5363325363 * $lin[1] + 0.0514459929 * $lin[2] );
		$m  = $cbrt( 0.2119034982 * $lin[0] + 0.6806995451 * $lin[1] + 0.1073969566 * $lin[2] );
		$s  = $cbrt( 0.0883024619 * $lin[0] + 0.2817188376 * $lin[1] + 0.6299787005 * $lin[2] );
		$ll = 0.2104542553 * $l + 0.793617785 * $m - 0.0040720468 * $s;
		$a  = 1.9779984951 * $l - 2.428592205 * $m + 0.4505937099 * $s;
		$b  = 0.0259040371 * $l + 0.7827717662 * $m - 0.808675766 * $s;
		return array( $ll, sqrt( $a * $a + $b * $b ), atan2( $b, $a ) * 180 / M_PI );
	}

	/**
	 * OKLCH → "#rrggbb". A colour outside the screen's gamut loses strength until it fits.
	 *
	 * @param float $ll Lightness.
	 * @param float $c  Chroma.
	 * @param float $h  Hue in degrees.
	 * @return string
	 */
	private static function from_oklch( $ll, $c, $h ) {
		$try = function ( $c ) use ( $ll, $h ) {
			$a = $c * cos( $h * M_PI / 180 );
			$b = $c * sin( $h * M_PI / 180 );
			$l = pow( $ll + 0.3963377774 * $a + 0.2158037573 * $b, 3 );
			$m = pow( $ll - 0.1055613458 * $a - 0.0638541728 * $b, 3 );
			$s = pow( $ll - 0.0894841775 * $a - 1.291485548 * $b, 3 );
			return array(
				4.0767416621 * $l - 3.3077115913 * $m + 0.2309699292 * $s,
				-1.2684380046 * $l + 2.6097574011 * $m - 0.3413193965 * $s,
				-0.0041960863 * $l - 0.7034186147 * $m + 1.707614701 * $s,
			);
		};
		$out = function ( array $lin ) {
			foreach ( $lin as $v ) {
				if ( $v < -0.0005 || $v > 1.0005 ) {
					return true;
				}
			}
			return false;
		};
		$lin = $try( $c );
		for ( $i = 0; $i < 40 && $out( $lin ); $i++ ) {
			$c  *= 0.94;
			$lin = $try( $c );
		}
		$rgb = array();
		foreach ( $lin as $v ) {
			$x     = max( 0, min( 1, $v ) );
			$rgb[] = ( $x <= 0.0031308 ? 12.92 * $x : 1.055 * pow( $x, 1 / 2.4 ) - 0.055 ) * 255;
		}
		return self::hex( $rgb );
	}

	/**
	 * The same colour with at most $cap in strength. A colour under the cap is left as it is.
	 *
	 * @param string $color Colour.
	 * @param float  $cap   Most chroma.
	 * @return string
	 */
	public static function tame( $color, $cap ) {
		list( $l, $c, $h ) = self::oklch( $color );
		return $c <= $cap ? $color : self::from_oklch( $l, $cap, $h );
	}

	/**
	 * Moves $color away from $bg (lighter on a dark surface, darker on a light one) until the
	 * contrast is reached.
	 *
	 * @param string $color Colour.
	 * @param string $bg    Surface.
	 * @param float  $ratio Contrast to reach.
	 * @return string
	 */
	private static function until( $color, $bg, $ratio ) {
		if ( self::contrast( $color, $bg ) >= $ratio ) {
			return $color;
		}
		$to = self::is_dark( $bg ) ? '#ffffff' : '#000000';
		for ( $i = 1; $i <= 40; $i++ ) {
			$c = self::mix( $color, $to, $i / 40 );
			if ( self::contrast( $c, $bg ) >= $ratio ) {
				return $c;
			}
		}
		return $to;
	}

	/**
	 * One surface's set of colours (palett.ts yta()).
	 *
	 * @param string      $bg     The surface.
	 * @param string      $accent The accent.
	 * @param string|null $button The button's colour when it isn't the accent.
	 * @param string|null $worst  The lightest ground the text can get (text on a photo).
	 * @return array bg, ink, mut, rule, rule2, kort, acc, btn, btnInk, btnHov, ok, fa, full.
	 */
	private static function surface( $bg, $accent, $button = null, $worst = null ) {
		$dark   = self::is_dark( $bg );
		$card   = self::mix( $bg, $dark ? self::LIGHT_INK : self::DARK_INK, 0.045 );
		$against = null !== $worst ? $worst : $card;
		$ink    = self::until( $dark ? self::LIGHT_INK : self::DARK_INK, $against, 7 );
		$mut    = self::until( self::mix( $ink, $bg, 0.36 ), $against, 4.5 );
		$btn    = self::until( null !== $button ? $button : $accent, $against, 3 );
		$best   = function ( $a, $b ) use ( $btn ) {
			return self::contrast( $btn, $a ) >= self::contrast( $btn, $b ) ? $a : $b;
		};
		$first  = $best( self::DARK_INK, '#ffffff' );
		$btn_ink = self::contrast( $btn, $first ) >= 4.5 ? $first : $best( '#000000', '#ffffff' );
		list( $ah, $as ) = self::hsl( self::rgb( $accent ) );
		$dist   = function ( $h ) use ( $ah ) {
			return min( abs( $ah - $h ), 360 - abs( $ah - $h ) );
		};
		$status = function ( array $hues ) use ( $as, $dist, $dark, $against ) {
			$hue = $hues[0];
			if ( ! ( $as <= 0.12 || $dist( $hues[0] ) >= 28 ) ) {
				// The hue farthest from the accent's (the first of them on a tie, as a stable sort).
				$far = -1;
				foreach ( $hues as $h ) {
					if ( $dist( $h ) > $far ) {
						$far = $dist( $h );
						$hue = $h;
					}
				}
			}
			return self::until( self::from_hsl( $hue, $dark ? 0.5 : 0.62, $dark ? 0.68 : 0.32 ), $against, 4.5 );
		};
		return array(
			'bg'     => $bg,
			'ink'    => $ink,
			'mut'    => $mut,
			'rule'   => self::mix( $bg, $ink, 0.13 ),
			'rule2'  => self::mix( $bg, $ink, 0.27 ),
			'kort'   => $card,
			'acc'    => self::until( $accent, $against, 4.5 ),
			'btn'    => $btn,
			'btnInk' => $btn_ink,
			// Hover goes AWAY from the text's colour, so the contrast gets better, never worse.
			'btnHov' => self::mix( $btn, self::contrast( $btn_ink, '#000000' ) < self::contrast( $btn_ink, '#ffffff' ) ? '#ffffff' : '#000000', 0.12 ),
			'ok'     => $status( self::STATUS['ok'] ),
			'fa'     => $status( self::STATUS['fa'] ),
			'full'   => $status( self::STATUS['full'] ),
		);
	}

	/**
	 * A ground when the owner has none: a calm, dark sibling of the accent (same hue, low saturation).
	 *
	 * @param string $accent Accent.
	 * @return string
	 */
	public static function ground_from_accent( $accent ) {
		list( $h, $s ) = self::hsl( self::rgb( $accent ) );
		return self::from_hsl( $h, min( $s, 0.3 ) * 0.6, 0.16 );
	}

	/**
	 * The whole palette (palett.ts lyktanPalett()). $dark = dark paper (the theme's default).
	 * $ground may be any colour: only its hue and saturation are used, the lightness is set here,
	 * so a white or bright yellow ground can never give an unreadable page.
	 *
	 * @param string|null $ground Ground ('' / null: worked out from the accent).
	 * @param string      $accent Accent.
	 * @param bool        $dark   Dark paper.
	 * @return array sida, band, panel, papper, fot, foto (surface()), natt, ton.
	 */
	public static function lyktan( $ground, $accent, $dark ) {
		$caps = self::CAPS;
		$acc  = self::tame( self::is_hex( $accent ) ? strtolower( trim( $accent ) ) : self::LYKTAN_ACCENT, $caps['accent'] );
		$g    = self::is_hex( $ground ) ? strtolower( trim( $ground ) ) : self::ground_from_accent( $acc );
		list( $h, $s0, $l0 ) = self::hsl( self::rgb( $g ) );
		$s      = min( $s0, 0.5 ) * 0.82;
		$panel  = self::tame( self::from_hsl( $h, min( $s0, 0.55 ), max( 0.14, min( 0.2, $l0 ) ) ), $caps['panel'] );
		$night  = self::tame( self::from_hsl( $h, $s, 0.063 ), $caps['yta'] );
		$paper  = $dark ? '#f3ecdf' : self::tame( self::from_hsl( $h, $s, 0.09 ), $caps['yta'] );
		return array(
			'sida'   => self::surface( $dark ? $night : self::tame( self::from_hsl( $h, $s * 0.55, 0.965 ), $caps['ljus'] ), $acc ),
			'band'   => self::surface( $dark ? self::tame( self::from_hsl( $h, $s, 0.09 ), $caps['yta'] ) : self::tame( self::from_hsl( $h, $s * 0.55, 0.935 ), $caps['ljus'] ), $acc ),
			'panel'  => self::surface( $panel, $acc ),
			// On the light menu paper the button is the ground colour (as in the demo), not the accent.
			'papper' => self::surface( $paper, $acc, $dark ? $panel : null ),
			'fot'    => self::surface( self::tame( self::from_hsl( $h, $s, 0.047 ), $caps['yta'] ), $acc ),
			'foto'   => self::surface( $night, $acc, null, self::mix( $night, '#ffffff', 1 - self::VEIL ) ),
			'natt'   => $night,
			'ton'    => self::tame( self::from_hsl( $h, min( $s0, 0.6 ), 0.3 ), $caps['ton'] ),
		);
	}

	/**
	 * The two colours for a venue (content/venue `theme`): the venue's accent, and a ground worked
	 * out from it. Lyktan's own brass keeps Lyktan's dark green (the demo's pair). Dark paper follows
	 * the venue's theme (`dark`); without a theme (Goboblo can't be reached) Lyktan's own colours, dark.
	 *
	 * @param array|null $theme Goboblo_Events::clean_theme().
	 * @return array ground (string|null), accent, dark.
	 */
	public static function colors_for( $theme ) {
		if ( ! is_array( $theme ) || '' === $theme['accent'] ) {
			return array(
				'ground' => self::LYKTAN_GROUND,
				'accent' => self::LYKTAN_ACCENT,
				'dark'   => true,
			);
		}
		$accent = strtolower( $theme['accent'] );
		return array(
			'ground' => self::LYKTAN_ACCENT === $accent ? self::LYKTAN_GROUND : null,
			'accent' => $accent,
			'dark'   => ! empty( $theme['dark'] ),
		);
	}

	/**
	 * The palette as CSS (palett.ts palettCss()): one rule per surface, inside the page's colour
	 * mode $scope (a selector). The surface's class goes on a section, and everything in it inherits.
	 *
	 * @param array  $p     lyktan().
	 * @param string $scope Selector of the element in Goboblo's colours.
	 * @return string
	 */
	public static function css( array $p, $scope ) {
		$css = '';
		foreach ( self::SURFACES as $n ) {
			$y    = $p[ $n ];
			$css .= $scope . '.gb-ly-s--' . $n . ',' . $scope . ' .gb-ly-s--' . $n . '{'
				. '--bg:' . $y['bg'] . ';--ink:' . $y['ink'] . ';--mut:' . $y['mut'] . ';--rule:' . $y['rule'] . ';--rule2:' . $y['rule2'] . ';--kort:' . $y['kort'] . ';'
				. '--acc:' . $y['acc'] . ';--btn:' . $y['btn'] . ';--btn-ink:' . $y['btnInk'] . ';--btn-hov:' . $y['btnHov'] . ';--ok:' . $y['ok'] . ';--fa:' . $y['fa'] . ';--full:' . $y['full'] . ';'
				. 'background-color:' . $y['bg'] . ';color:' . $y['ink'] . '}';
		}
		return $css . $scope . '{--natt:' . $p['natt'] . ';--ton:' . $p['ton'] . ';--ton-stark:' . self::TINT['stark'] . ';--ton-svag:' . self::TINT['svag'] . ';--sloja:' . (int) round( self::VEIL * 100 ) . '%}';
	}
}
