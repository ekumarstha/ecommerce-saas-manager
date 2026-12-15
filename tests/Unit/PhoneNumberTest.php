<?php
/**
 * Unit tests for country-aware onboarding phone validation/format.
 *
 * @package EcommerceSaasManager\Tests
 */

use EcommerceSaasManager\Modules\OwnerAuth\PhoneNumber;
use PHPUnit\Framework\TestCase;

/**
 * PhoneNumber pure-logic tests.
 */
class PhoneNumberTest extends TestCase {

	public function test_us_auto_format() {
		$this->assertSame( '(626) 679-1860', PhoneNumber::normalize( '6266791860', 'US' ) );
		$this->assertSame( '(626) 679-1860', PhoneNumber::normalize( '1-626-679-1860', 'US' ) );
		$this->assertSame( '(626) 679-1860', PhoneNumber::normalize( '+1 (626) 679-1860', 'US' ) );
	}

	public function test_country_auto_format() {
		$this->assertSame( '+977 984 123 4567', PhoneNumber::normalize( '9841234567', 'NP' ) );
		$this->assertSame( '+977 984 123 4567', PhoneNumber::normalize( '09841234567', 'NP' ) );
		$this->assertSame( '+977 984 123 4567', PhoneNumber::normalize( '+9779841234567', 'US' ) );
		$this->assertSame( '+91 98123 45678', PhoneNumber::normalize( '9812345678', 'IN' ) );
		$this->assertSame( '+44 7123 456780', PhoneNumber::normalize( '07123456780', 'GB' ) );
	}

	public function test_invalid_blocked() {
		// Screenshot case: 17 digits for the United States.
		$this->assertNull( PhoneNumber::normalize( '55250225668588555', 'US' ) );
		$this->assertNull( PhoneNumber::normalize( '626679186', 'US' ) ); // Too short.
		$this->assertNull( PhoneNumber::normalize( '1266791860', 'US' ) ); // Area code starts 1.
		$this->assertNull( PhoneNumber::normalize( '6261791860', 'US' ) ); // Exchange starts 1.
		$this->assertNull( PhoneNumber::normalize( '+97798412345678', 'NP' ) ); // Too long for NP.
		$this->assertNull( PhoneNumber::normalize( '984123', 'NP' ) ); // Too short for NP.
		$this->assertNull( PhoneNumber::normalize( '1111111111', 'US' ) ); // Repeated spam.
		$this->assertNull( PhoneNumber::normalize( 'call-me-now', 'US' ) );
		$this->assertNull( PhoneNumber::normalize( '', 'US' ) );
	}
}
