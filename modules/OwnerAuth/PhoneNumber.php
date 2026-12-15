<?php
/**
 * Country-aware phone validation + formatting for onboarding.
 *
 * Pure logic (no WordPress calls) so it can be unit tested and mirrored
 * by assets/js/get-started.js. Rules cover every country offered in the
 * Get Started wizard: dial code, national-number length range and
 * whether a leading trunk "0" is dropped. Numbers for other countries
 * fall back to strict E.164-style checks (7-15 digits, real country
 * code shape, no repeated/sequential spam patterns).
 *
 * @package EcommerceSaasManager\Modules\OwnerAuth
 */

namespace EcommerceSaasManager\Modules\OwnerAuth;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Phone number normalizer/validator.
 */
class PhoneNumber {

	/**
	 * Country rules: dial code, min/max national digits, trunk-zero flag,
	 * display example. National digits exclude dial code and trunk 0.
	 *
	 * @return array<string,array{dial:string,min:int,max:int,trunk:bool,example:string}>
	 */
	public static function rules() {
		return array(
			'US' => array( 'dial' => '1',   'min' => 10, 'max' => 10, 'trunk' => false, 'example' => '(626) 555-0100' ),
			'CA' => array( 'dial' => '1',   'min' => 10, 'max' => 10, 'trunk' => false, 'example' => '(416) 555-0100' ),
			'GB' => array( 'dial' => '44',  'min' => 10, 'max' => 10, 'trunk' => true,  'example' => '+44 7123 456780' ),
			'AU' => array( 'dial' => '61',  'min' => 9,  'max' => 9,  'trunk' => true,  'example' => '+61 412 345 678' ),
			'NP' => array( 'dial' => '977', 'min' => 8,  'max' => 10, 'trunk' => true,  'example' => '+977 984-123-4567' ),
			'IN' => array( 'dial' => '91',  'min' => 10, 'max' => 10, 'trunk' => true,  'example' => '+91 98123 45678' ),
			'PK' => array( 'dial' => '92',  'min' => 9,  'max' => 10, 'trunk' => true,  'example' => '+92 300 1234567' ),
			'BD' => array( 'dial' => '880', 'min' => 8,  'max' => 10, 'trunk' => true,  'example' => '+880 1712-345678' ),
			'AE' => array( 'dial' => '971', 'min' => 8,  'max' => 9,  'trunk' => true,  'example' => '+971 50 123 4567' ),
			'SA' => array( 'dial' => '966', 'min' => 8,  'max' => 9,  'trunk' => true,  'example' => '+966 50 123 4567' ),
			'QA' => array( 'dial' => '974', 'min' => 8,  'max' => 8,  'trunk' => false, 'example' => '+974 3312 3456' ),
			'KW' => array( 'dial' => '965', 'min' => 8,  'max' => 8,  'trunk' => false, 'example' => '+965 5123 4567' ),
			'MY' => array( 'dial' => '60',  'min' => 8,  'max' => 10, 'trunk' => true,  'example' => '+60 12-345 6789' ),
			'SG' => array( 'dial' => '65',  'min' => 8,  'max' => 8,  'trunk' => false, 'example' => '+65 8123 4567' ),
			'JP' => array( 'dial' => '81',  'min' => 9,  'max' => 10, 'trunk' => true,  'example' => '+81 90-1234-5678' ),
			'KR' => array( 'dial' => '82',  'min' => 9,  'max' => 10, 'trunk' => true,  'example' => '+82 10-1234-5678' ),
			'DE' => array( 'dial' => '49',  'min' => 8,  'max' => 11, 'trunk' => true,  'example' => '+49 151 23456789' ),
			'FR' => array( 'dial' => '33',  'min' => 9,  'max' => 9,  'trunk' => true,  'example' => '+33 6 12 34 56 78' ),
			'ES' => array( 'dial' => '34',  'min' => 9,  'max' => 9,  'trunk' => false, 'example' => '+34 612 34 56 78' ),
			'IT' => array( 'dial' => '39',  'min' => 8,  'max' => 10, 'trunk' => false, 'example' => '+39 312 345 6789' ),
			'NL' => array( 'dial' => '31',  'min' => 9,  'max' => 9,  'trunk' => true,  'example' => '+31 6 1234 5678' ),
			'IE' => array( 'dial' => '353', 'min' => 8,  'max' => 9,  'trunk' => true,  'example' => '+353 87 123 4567' ),
			'NZ' => array( 'dial' => '64',  'min' => 8,  'max' => 10, 'trunk' => true,  'example' => '+64 21 123 4567' ),
			'ZA' => array( 'dial' => '27',  'min' => 9,  'max' => 9,  'trunk' => true,  'example' => '+27 82 123 4567' ),
			'NG' => array( 'dial' => '234', 'min' => 8,  'max' => 10, 'trunk' => true,  'example' => '+234 803 123 4567' ),
			'KE' => array( 'dial' => '254', 'min' => 9,  'max' => 9,  'trunk' => true,  'example' => '+254 712 345678' ),
			'BR' => array( 'dial' => '55',  'min' => 10, 'max' => 11, 'trunk' => false, 'example' => '+55 11 91234-5678' ),
			'MX' => array( 'dial' => '52',  'min' => 10, 'max' => 10, 'trunk' => false, 'example' => '+52 55 1234 5678' ),
			'PH' => array( 'dial' => '63',  'min' => 9,  'max' => 10, 'trunk' => true,  'example' => '+63 917 123 4567' ),
			'ID' => array( 'dial' => '62',  'min' => 9,  'max' => 12, 'trunk' => true,  'example' => '+62 812-3456-7890' ),
		);
	}

	/**
	 * Validate + format a phone number for the selected country.
	 *
	 * Accepts national format ("6266791860", "09841234567" for NP) and
	 * international format ("+1 626 679 1860", "00977..."). An
	 * international number whose dial code belongs to another known
	 * country is validated against that country (a real number is never
	 * blocked just because the business country differs).
	 *
	 * @param string $raw     User input.
	 * @param string $country Selected ISO country code.
	 * @return string|null Formatted display number, or null when invalid.
	 */
	public static function normalize( $raw, $country ) {
		$raw     = trim( (string) $raw );
		$country = strtoupper( trim( (string) $country ) );
		if ( '' === $raw || ! preg_match( '/^\+?[0-9().\-\s]+$/', $raw ) ) {
			return null;
		}
		$international = ( '+' === $raw[0] );
		$digits        = preg_replace( '/\D+/', '', $raw );
		if ( ! $international && 0 === strpos( $digits, '00' ) ) {
			$international = true;
			$digits        = substr( $digits, 2 );
		}
		if ( '' === $digits || self::is_spam_pattern( $digits ) ) {
			return null;
		}

		$rules = self::rules();
		if ( $international ) {
			$match = self::match_dial_code( $digits, $country );
			if ( is_array( $match ) ) {
				return self::format_national( $match[0], $match[1] );
			}
			if ( false === $match ) {
				// Known dial code but wrong national length: invalid.
				return null;
			}
			// Unknown country: strict E.164 shape only.
			if ( strlen( $digits ) < 8 || strlen( $digits ) > 15 || '0' === $digits[0] ) {
				return null;
			}
			return '+' . $digits;
		}

		if ( ! isset( $rules[ $country ] ) ) {
			if ( strlen( $digits ) < 7 || strlen( $digits ) > 15 ) {
				return null;
			}
			return $digits;
		}
		$rule = $rules[ $country ];
		// National input that already carries the dial code (no +).
		if ( strlen( $digits ) > $rule['max']
			&& 0 === strpos( $digits, $rule['dial'] )
			&& strlen( $digits ) - strlen( $rule['dial'] ) >= $rule['min']
			&& strlen( $digits ) - strlen( $rule['dial'] ) <= $rule['max'] ) {
			$digits = substr( $digits, strlen( $rule['dial'] ) );
		}
		if ( $rule['trunk'] && '0' === $digits[0] ) {
			$digits = substr( $digits, 1 );
		}
		return self::format_national( $country, $digits );
	}

	/**
	 * Whether the number is valid for the selected country.
	 *
	 * @param string $raw     User input.
	 * @param string $country Selected ISO country code.
	 * @return bool
	 */
	public static function is_valid( $raw, $country ) {
		return null !== self::normalize( $raw, $country );
	}

	/**
	 * Human hint for the selected country (dial code + example).
	 *
	 * @param string $country ISO country code.
	 * @return string
	 */
	public static function hint( $country ) {
		$rules   = self::rules();
		$country = strtoupper( trim( (string) $country ) );
		if ( ! isset( $rules[ $country ] ) ) {
			return '';
		}
		$rule = $rules[ $country ];
		$len  = $rule['min'] === $rule['max']
			? $rule['max'] . ' digits'
			: $rule['min'] . '-' . $rule['max'] . ' digits';
		return '+' . $rule['dial'] . ' · ' . $len . ' · e.g. ' . $rule['example'];
	}

	/**
	 * Match international digits to a known dial code.
	 * Prefers the selected country, then the longest dial code whose
	 * remaining national part fits that country's length range.
	 *
	 * @param string $digits  All digits after + / 00.
	 * @param string $country Selected ISO country code.
	 * @return array|false|null [country, national] | false known-dial invalid | null unknown dial
	 */
	private static function match_dial_code( $digits, $country ) {
		$rules = self::rules();
		$order = array_keys( $rules );
		usort(
			$order,
			function ( $a, $b ) use ( $rules, $country ) {
				if ( $a === $country ) {
					return -1;
				}
				if ( $b === $country ) {
					return 1;
				}
				return strlen( $rules[ $b ]['dial'] ) - strlen( $rules[ $a ]['dial'] );
			}
		);
		foreach ( $order as $code ) {
			$rule = $rules[ $code ];
			if ( 0 !== strpos( $digits, $rule['dial'] ) ) {
				continue;
			}
			$national = substr( $digits, strlen( $rule['dial'] ) );
			if ( $rule['trunk'] && '' !== $national && '0' === $national[0] ) {
				$national = substr( $national, 1 );
			}
			if ( strlen( $national ) >= $rule['min'] && strlen( $national ) <= $rule['max'] ) {
				return array( $code, $national );
			}
			// Known dial code but wrong national length: invalid, do
			// not reinterpret as another country or generic E.164.
			return false;
		}
		return null;
	}

	/**
	 * Validate national digits and build the display format.
	 *
	 * @param string $country  ISO country code.
	 * @param string $national National digits (no dial code/trunk).
	 * @return string|null
	 */
	private static function format_national( $country, $national ) {
		$rules = self::rules();
		if ( ! isset( $rules[ $country ] ) || '' === $national ) {
			return null;
		}
		$rule = $rules[ $country ];
		$len  = strlen( $national );
		if ( $len < $rule['min'] || $len > $rule['max'] ) {
			return null;
		}
		if ( 'IT' !== $country && '0' === $national[0] ) {
			return null;
		}
		if ( self::is_spam_pattern( $national ) ) {
			return null;
		}
		if ( 'US' === $country || 'CA' === $country ) {
			// NANP: area code and exchange cannot start with 0/1.
			if ( $national[0] < '2' || $national[3] < '2' ) {
				return null;
			}
			return '(' . substr( $national, 0, 3 ) . ') ' . substr( $national, 3, 3 ) . '-' . substr( $national, 6, 4 );
		}
		return '+' . $rule['dial'] . ' ' . self::group( $country, $national );
	}

	/**
	 * Group national digits for display.
	 *
	 * @param string $country  ISO country code.
	 * @param string $national National digits.
	 * @return string
	 */
	private static function group( $country, $national ) {
		$patterns = array(
			'IN' => array( 5, 5 ),
			'GB' => array( 4, 6 ),
			'FR' => array( 1, 2, 2, 2, 2 ),
			'ES' => array( 3, 2, 2, 2 ),
			'NP' => array( 3, 3, 4 ),
			'BD' => array( 4, 6 ),
		);
		if ( isset( $patterns[ $country ] ) && array_sum( $patterns[ $country ] ) === strlen( $national ) ) {
			$parts  = array();
			$offset = 0;
			foreach ( $patterns[ $country ] as $size ) {
				$parts[] = substr( $national, $offset, $size );
				$offset += $size;
			}
			return implode( ' ', $parts );
		}
		// Generic: groups of 3, last group takes the remainder (3-4).
		$parts = array();
		$rest  = $national;
		while ( strlen( $rest ) > 4 ) {
			$parts[] = substr( $rest, 0, 3 );
			$rest    = substr( $rest, 3 );
		}
		$parts[] = $rest;
		return implode( ' ', $parts );
	}

	/**
	 * Obvious fake patterns: one repeated digit or a straight run.
	 *
	 * @param string $digits Digits only.
	 * @return bool
	 */
	private static function is_spam_pattern( $digits ) {
		if ( strlen( $digits ) >= 7 && 1 === preg_match( '/^(\d)\1+$/', $digits ) ) {
			return true;
		}
		return false !== strpos( '01234567890123456789', $digits ) && strlen( $digits ) >= 8
			|| false !== strpos( '98765432109876543210', $digits ) && strlen( $digits ) >= 8;
	}
}
