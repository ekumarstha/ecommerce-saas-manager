<?php
/**
 * Standard default policy pages (Shipping, Return, Refund, Terms,
 * Privacy) generated automatically during onboarding.
 *
 * Content is real, standard store policy copy personalized with the
 * store name / contact email / city / country from onboarding, built
 * from plain Gutenberg heading/paragraph/list blocks so the owner can
 * edit every word in the block editor. Existing stores whose policy
 * pages still hold the old one-line placeholder get the standard
 * content via a one-time per-store upgrade on init; owner-written
 * policy content is never overwritten.
 *
 * @package EcommerceSaasManager\Modules\Provisioning
 */

namespace EcommerceSaasManager\Modules\Provisioning;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Default policy page content + existing-store upgrade.
 */
class PolicyPages {

	/**
	 * Policy pages: slug => title.
	 *
	 * @return array<string,string>
	 */
	public static function pages() {
		return array(
			'shipping-policy'      => __( 'Shipping Policy', 'ecommerce-saas-manager' ),
			'return-policy'        => __( 'Return Policy', 'ecommerce-saas-manager' ),
			'refund-policy'        => __( 'Refund Policy', 'ecommerce-saas-manager' ),
			'terms-and-conditions' => __( 'Terms and Conditions', 'ecommerce-saas-manager' ),
			'privacy-policy'       => __( 'Privacy Policy', 'ecommerce-saas-manager' ),
		);
	}

	/**
	 * Is this slug a policy page?
	 *
	 * @param string $slug Page slug.
	 * @return bool
	 */
	public static function is_policy_slug( $slug ) {
		return isset( self::pages()[ $slug ] );
	}

	/**
	 * Normalize business values from onboarding answers or the
	 * stored business-info option, with store-option fallbacks.
	 *
	 * @param array $business Raw values (business_values() shape).
	 * @return array {name,email,phone,city,state,country,location,url}
	 */
	private static function values( $business ) {
		$business = is_array( $business ) ? $business : array();
		$get      = function ( $key, $fallback = '' ) use ( $business ) {
			return isset( $business[ $key ] ) && '' !== trim( (string) $business[ $key ] )
				? trim( (string) $business[ $key ] )
				: $fallback;
		};

		$name  = sanitize_text_field( $get( 'business_name', (string) get_option( 'blogname', '' ) ) );
		$email = sanitize_email( $get( 'support_email', $get( 'business_email', (string) get_option( 'admin_email', '' ) ) ) );
		$city  = sanitize_text_field( $get( 'business_city', (string) get_option( 'woocommerce_store_city', '' ) ) );
		$state = sanitize_text_field( $get( 'business_state', '' ) );

		$country = strtoupper( sanitize_text_field( $get( 'business_country', '' ) ) );
		if ( '' === $country ) {
			$default = (string) get_option( 'woocommerce_default_country', 'US' );
			$country = strtoupper( sanitize_text_field( strtok( $default, ':' ) ) );
			if ( '' === $state && false !== strpos( $default, ':' ) ) {
				$state = sanitize_text_field( substr( $default, strpos( $default, ':' ) + 1 ) );
			}
		}
		$country_names = array(
			'US' => 'United States', 'CA' => 'Canada', 'GB' => 'United Kingdom',
			'AU' => 'Australia', 'NP' => 'Nepal', 'IN' => 'India',
			'DE' => 'Germany', 'FR' => 'France', 'AE' => 'United Arab Emirates',
		);
		$country_name  = isset( $country_names[ $country ] ) ? $country_names[ $country ] : $country;

		$location_parts = array_filter( array( $city, $state, $country_name ) );

		return array(
			'name'     => '' !== $name ? $name : __( 'Our Store', 'ecommerce-saas-manager' ),
			'email'    => $email,
			'phone'    => sanitize_text_field( $get( 'business_phone', '' ) ),
			'city'     => $city,
			'state'    => $state,
			'country'  => $country_name,
			'location' => implode( ', ', $location_parts ),
			'url'      => home_url( '/' ),
		);
	}

	/**
	 * One Gutenberg heading block.
	 *
	 * @param string $text Heading text.
	 * @return string
	 */
	private static function heading( $text ) {
		return "<!-- wp:heading {\"level\":2} -->\n<h2 class=\"wp-block-heading\">" . esc_html( $text ) . "</h2>\n<!-- /wp:heading -->\n";
	}

	/**
	 * One Gutenberg paragraph block.
	 *
	 * @param string $text Paragraph text.
	 * @return string
	 */
	private static function paragraph( $text ) {
		return "<!-- wp:paragraph -->\n<p>" . esc_html( $text ) . "</p>\n<!-- /wp:paragraph -->\n";
	}

	/**
	 * One Gutenberg list block.
	 *
	 * @param array $items List items.
	 * @return string
	 */
	private static function bullet_list( $items ) {
		$out = "<!-- wp:list -->\n<ul class=\"wp-block-list\">\n";
		foreach ( $items as $item ) {
			$out .= '<!-- wp:list-item --><li>' . esc_html( $item ) . "</li><!-- /wp:list-item -->\n";
		}
		return $out . "</ul>\n<!-- /wp:list -->\n";
	}

	/**
	 * Contact sentence shared by every policy.
	 *
	 * @param array $v Normalized values.
	 * @return string
	 */
	private static function contact_line( $v ) {
		if ( $v['email'] ) {
			$line = sprintf(
				/* translators: 1: store name, 2: contact email. */
				__( 'Questions about this policy? Contact %1$s at %2$s and we will be happy to help.', 'ecommerce-saas-manager' ),
				$v['name'],
				$v['email']
			);
		} else {
			$line = sprintf(
				/* translators: %s: store name. */
				__( 'Questions about this policy? Contact %s through our Contact Us page and we will be happy to help.', 'ecommerce-saas-manager' ),
				$v['name']
			);
		}
		if ( $v['location'] ) {
			$line .= ' ' . sprintf(
				/* translators: 1: store name, 2: city/state/country. */
				__( '%1$s is based in %2$s.', 'ecommerce-saas-manager' ),
				$v['name'],
				$v['location']
			);
		}
		return $line;
	}

	/**
	 * Standard policy content for one slug as editable Gutenberg
	 * blocks, personalized with the store details.
	 *
	 * @param string $slug Policy page slug.
	 * @param array  $business Business values (onboarding shape).
	 * @return string Serialized block markup ('' for unknown slug).
	 */
	public static function content( $slug, $business = array() ) {
		if ( ! self::is_policy_slug( $slug ) ) {
			return '';
		}
		$v    = self::values( $business );
		$name = $v['name'];

		$out  = self::paragraph(
			sprintf(
				/* translators: %s: date. */
				__( 'Last updated: %s', 'ecommerce-saas-manager' ),
				date_i18n( get_option( 'date_format', 'F j, Y' ) )
			)
		);

		switch ( $slug ) {
			case 'shipping-policy':
				$out .= self::paragraph( sprintf( __( 'Thank you for shopping with %s. This Shipping Policy explains how and when your order is processed and delivered.', 'ecommerce-saas-manager' ), $name ) );
				$out .= self::heading( __( 'Order processing', 'ecommerce-saas-manager' ) );
				$out .= self::paragraph( __( 'Orders are processed within 1–3 business days (Monday to Friday, excluding public holidays) after payment is confirmed. You will receive an order confirmation email when your order is placed, and a shipping confirmation email with tracking information once your order has been dispatched.', 'ecommerce-saas-manager' ) );
				$out .= self::heading( __( 'Delivery times', 'ecommerce-saas-manager' ) );
				$out .= self::bullet_list(
					array(
						__( 'Standard delivery: 3–7 business days after dispatch.', 'ecommerce-saas-manager' ),
						__( 'Express delivery (where offered at checkout): 1–3 business days after dispatch.', 'ecommerce-saas-manager' ),
						__( 'Delivery times are estimates and may vary due to carrier delays, weather, or peak seasons.', 'ecommerce-saas-manager' ),
					)
				);
				$out .= self::heading( __( 'Shipping rates', 'ecommerce-saas-manager' ) );
				$out .= self::paragraph( __( 'Shipping charges are calculated and shown at checkout before you pay. Free shipping promotions, where offered, apply automatically to qualifying orders. Any taxes or duties that apply to your order are shown at checkout or charged by the carrier on delivery, depending on your location.', 'ecommerce-saas-manager' ) );
				$out .= self::heading( __( 'Shipping address', 'ecommerce-saas-manager' ) );
				$out .= self::paragraph( __( 'Please make sure your shipping address is complete and correct at checkout. We are not responsible for orders delivered to an incorrect address provided by the customer. If you notice an error, contact us as soon as possible and we will do our best to update the address before dispatch.', 'ecommerce-saas-manager' ) );
				$out .= self::heading( __( 'Tracking your order', 'ecommerce-saas-manager' ) );
				$out .= self::paragraph( __( 'When your order ships, we email you a tracking number (where tracking is available) so you can follow your delivery with the carrier.', 'ecommerce-saas-manager' ) );
				$out .= self::heading( __( 'Damaged or lost packages', 'ecommerce-saas-manager' ) );
				$out .= self::paragraph( __( 'If your order arrives damaged, or does not arrive within the estimated delivery time, please contact us within 7 days of the expected delivery date with your order number and, for damaged items, photos of the product and packaging. We will arrange a replacement or refund as appropriate.', 'ecommerce-saas-manager' ) );
				$out .= self::heading( __( 'Local pickup', 'ecommerce-saas-manager' ) );
				$out .= self::paragraph( __( 'Where local pickup is offered at checkout, we will notify you by email when your order is ready for collection. Please bring your order confirmation when collecting.', 'ecommerce-saas-manager' ) );
				break;

			case 'return-policy':
				$out .= self::paragraph( sprintf( __( 'We want you to be happy with your purchase from %s. If something is not right, you may return eligible items under the conditions below.', 'ecommerce-saas-manager' ), $name ) );
				$out .= self::heading( __( 'Return window', 'ecommerce-saas-manager' ) );
				$out .= self::paragraph( __( 'You may request a return within 30 days of receiving your order. Items returned after 30 days may not be accepted.', 'ecommerce-saas-manager' ) );
				$out .= self::heading( __( 'Condition of returned items', 'ecommerce-saas-manager' ) );
				$out .= self::bullet_list(
					array(
						__( 'Items must be unused, unworn, and in their original condition and packaging, with all tags attached.', 'ecommerce-saas-manager' ),
						__( 'You will need your order number or proof of purchase.', 'ecommerce-saas-manager' ),
						__( 'For hygiene and safety reasons, certain items (such as opened personal-care products, undergarments, and perishable goods) cannot be returned unless they arrive damaged or defective.', 'ecommerce-saas-manager' ),
						__( 'Gift cards and downloadable/digital products are not returnable.', 'ecommerce-saas-manager' ),
					)
				);
				$out .= self::heading( __( 'How to start a return', 'ecommerce-saas-manager' ) );
				$out .= self::paragraph( $v['email']
					? sprintf( __( 'Email us at %s with your order number and the reason for the return. We will reply with return instructions and the return address. Please do not send items back before contacting us, as unapproved returns may not be accepted.', 'ecommerce-saas-manager' ), $v['email'] )
					: __( 'Contact us through our Contact Us page with your order number and the reason for the return. We will reply with return instructions and the return address. Please do not send items back before contacting us, as unapproved returns may not be accepted.', 'ecommerce-saas-manager' ) );
				$out .= self::heading( __( 'Return shipping costs', 'ecommerce-saas-manager' ) );
				$out .= self::paragraph( __( 'Unless the item arrived damaged, defective, or incorrect, you are responsible for the cost of return shipping. We recommend using a trackable shipping service, as we cannot guarantee receipt of returned items sent without tracking.', 'ecommerce-saas-manager' ) );
				$out .= self::heading( __( 'Damaged, defective, or incorrect items', 'ecommerce-saas-manager' ) );
				$out .= self::paragraph( __( 'Please inspect your order on delivery and contact us within 7 days if an item is damaged, defective, or not what you ordered. We will arrange a replacement or a full refund, including any return shipping cost, for these cases.', 'ecommerce-saas-manager' ) );
				$out .= self::heading( __( 'Exchanges', 'ecommerce-saas-manager' ) );
				$out .= self::paragraph( __( 'The fastest way to get a different size or item is to return the original item under this policy and place a new order. Once your return is approved, your refund is processed under our Refund Policy.', 'ecommerce-saas-manager' ) );
				break;

			case 'refund-policy':
				$out .= self::paragraph( sprintf( __( 'This Refund Policy explains how refunds are handled at %s for returned, cancelled, damaged, or incorrect orders.', 'ecommerce-saas-manager' ), $name ) );
				$out .= self::heading( __( 'Refund eligibility', 'ecommerce-saas-manager' ) );
				$out .= self::paragraph( __( 'Refunds are issued for items returned in line with our Return Policy (within 30 days, unused and in original condition), for orders cancelled before dispatch, and for items that arrive damaged, defective, or incorrect.', 'ecommerce-saas-manager' ) );
				$out .= self::heading( __( 'Inspection and approval', 'ecommerce-saas-manager' ) );
				$out .= self::paragraph( __( 'Once we receive and inspect your returned item, we will email you to confirm whether your refund is approved. Items that show signs of use or damage not caused by us may receive a partial refund or be returned to you.', 'ecommerce-saas-manager' ) );
				$out .= self::heading( __( 'How refunds are paid', 'ecommerce-saas-manager' ) );
				$out .= self::bullet_list(
					array(
						__( 'Approved refunds are paid to your original payment method.', 'ecommerce-saas-manager' ),
						__( 'Refunds are processed within 5–10 business days of approval; your bank or card provider may take additional time to post the credit.', 'ecommerce-saas-manager' ),
						__( 'Original shipping charges are refunded only where the item was damaged, defective, or incorrect, or where required by law.', 'ecommerce-saas-manager' ),
					)
				);
				$out .= self::heading( __( 'Order cancellations', 'ecommerce-saas-manager' ) );
				$out .= self::paragraph( __( 'You may cancel your order free of charge before it has been dispatched by contacting us with your order number. Once an order has shipped, it can no longer be cancelled, but you may return it under our Return Policy after delivery.', 'ecommerce-saas-manager' ) );
				$out .= self::heading( __( 'Late or missing refunds', 'ecommerce-saas-manager' ) );
				$out .= self::paragraph( __( 'If you have not received your refund after 10 business days from our approval email, please check with your bank or card provider first, then contact us with your order number and we will investigate.', 'ecommerce-saas-manager' ) );
				break;

			case 'terms-and-conditions':
				$out .= self::paragraph( sprintf( __( 'Welcome to %s. By accessing this website and placing an order, you agree to these Terms and Conditions. Please read them carefully before shopping with us.', 'ecommerce-saas-manager' ), $name ) );
				$out .= self::heading( __( 'Products and pricing', 'ecommerce-saas-manager' ) );
				$out .= self::paragraph( __( 'We make every effort to display product descriptions, images, and prices accurately. Prices are shown in the currency indicated on the store and may change without notice. If a pricing or description error occurs, we may cancel or correct the affected order and will contact you before charging any difference.', 'ecommerce-saas-manager' ) );
				$out .= self::heading( __( 'Orders and payment', 'ecommerce-saas-manager' ) );
				$out .= self::bullet_list(
					array(
						__( 'Placing an order is an offer to buy; we accept your order when we send the order confirmation email.', 'ecommerce-saas-manager' ),
						__( 'Payment must be completed at checkout using one of the payment methods offered, unless cash on delivery is selected where available.', 'ecommerce-saas-manager' ),
						__( 'We may refuse or cancel an order if a product is out of stock, payment cannot be verified, or we suspect fraud. Any payment taken for a cancelled order will be refunded.', 'ecommerce-saas-manager' ),
					)
				);
				$out .= self::heading( __( 'Shipping, returns, and refunds', 'ecommerce-saas-manager' ) );
				$out .= self::paragraph( __( 'Delivery, returns, and refunds are governed by our Shipping Policy, Return Policy, and Refund Policy published on this website.', 'ecommerce-saas-manager' ) );
				$out .= self::heading( __( 'Your account', 'ecommerce-saas-manager' ) );
				$out .= self::paragraph( __( 'If you create an account, you are responsible for keeping your login details secure and for all activity under your account. Please notify us immediately of any unauthorized use.', 'ecommerce-saas-manager' ) );
				$out .= self::heading( __( 'Acceptable use', 'ecommerce-saas-manager' ) );
				$out .= self::paragraph( __( 'You agree not to misuse this website, interfere with its operation or security, attempt unauthorized access, or use it for any unlawful purpose.', 'ecommerce-saas-manager' ) );
				$out .= self::heading( __( 'Intellectual property', 'ecommerce-saas-manager' ) );
				$out .= self::paragraph( sprintf( __( 'All content on this website, including text, images, logos, and design, belongs to %s or its licensors and may not be copied or reused without permission.', 'ecommerce-saas-manager' ), $name ) );
				$out .= self::heading( __( 'Limitation of liability', 'ecommerce-saas-manager' ) );
				$out .= self::paragraph( __( 'To the fullest extent permitted by law, our liability for any claim relating to an order is limited to the amount you paid for that order. Nothing in these terms limits liability that cannot be limited by law, or your statutory consumer rights.', 'ecommerce-saas-manager' ) );
				$out .= self::heading( __( 'Governing law', 'ecommerce-saas-manager' ) );
				$out .= self::paragraph( $v['location']
					? sprintf( __( 'These terms are governed by the laws applicable in %s, and disputes will be handled by the courts with jurisdiction there, without affecting any consumer rights you have in your place of residence.', 'ecommerce-saas-manager' ), $v['location'] )
					: __( 'These terms are governed by the laws applicable where our business is registered, without affecting any consumer rights you have in your place of residence.', 'ecommerce-saas-manager' ) );
				$out .= self::heading( __( 'Changes to these terms', 'ecommerce-saas-manager' ) );
				$out .= self::paragraph( __( 'We may update these Terms and Conditions from time to time. The version published on this page at the time you place your order applies to that order.', 'ecommerce-saas-manager' ) );
				break;

			case 'privacy-policy':
				$out .= self::paragraph( sprintf( __( 'This Privacy Policy explains what personal information %s collects when you visit our store or place an order, how we use it, and the choices you have.', 'ecommerce-saas-manager' ), $name ) );
				$out .= self::heading( __( 'Information we collect', 'ecommerce-saas-manager' ) );
				$out .= self::bullet_list(
					array(
						__( 'Order information: your name, billing and shipping address, email address, phone number, and the products you buy.', 'ecommerce-saas-manager' ),
						__( 'Account information: login details and order history if you create an account.', 'ecommerce-saas-manager' ),
						__( 'Payment information is processed securely by our payment providers; we do not store your full card details on this website.', 'ecommerce-saas-manager' ),
						__( 'Device and usage information: IP address, browser type, and pages visited, collected through cookies and similar technologies.', 'ecommerce-saas-manager' ),
					)
				);
				$out .= self::heading( __( 'How we use your information', 'ecommerce-saas-manager' ) );
				$out .= self::bullet_list(
					array(
						__( 'To process, ship, and deliver your orders and handle returns and refunds.', 'ecommerce-saas-manager' ),
						__( 'To communicate with you about your order, account, and customer support requests.', 'ecommerce-saas-manager' ),
						__( 'To prevent fraud and keep our store secure.', 'ecommerce-saas-manager' ),
						__( 'To improve our products and website, and, where you have agreed, to send marketing emails you can unsubscribe from at any time.', 'ecommerce-saas-manager' ),
					)
				);
				$out .= self::heading( __( 'Cookies', 'ecommerce-saas-manager' ) );
				$out .= self::paragraph( __( 'We use cookies to keep your cart and account working, remember your preferences, and understand how visitors use our store. You can control cookies through your browser settings; disabling them may affect checkout and account features.', 'ecommerce-saas-manager' ) );
				$out .= self::heading( __( 'Sharing your information', 'ecommerce-saas-manager' ) );
				$out .= self::paragraph( __( 'We share personal information only with service providers who help us run the store — such as payment processors, shipping carriers, and website hosting/analytics providers — and only as needed for them to provide their services. We do not sell your personal information. We may disclose information where required by law.', 'ecommerce-saas-manager' ) );
				$out .= self::heading( __( 'Data retention', 'ecommerce-saas-manager' ) );
				$out .= self::paragraph( __( 'We keep order and account information for as long as needed to provide our services and to meet legal, tax, and accounting obligations, after which it is deleted or anonymized.', 'ecommerce-saas-manager' ) );
				$out .= self::heading( __( 'Your rights', 'ecommerce-saas-manager' ) );
				$out .= self::paragraph( __( 'Depending on where you live, you may have the right to access, correct, or delete your personal information, and to object to or restrict certain processing. To exercise any of these rights, contact us using the details below and we will respond within a reasonable time.', 'ecommerce-saas-manager' ) );
				$out .= self::heading( __( 'Security', 'ecommerce-saas-manager' ) );
				$out .= self::paragraph( __( 'We use reasonable technical and organizational measures, including encrypted connections, to protect your personal information. No method of transmission over the internet is completely secure.', 'ecommerce-saas-manager' ) );
				$out .= self::heading( __( 'Children', 'ecommerce-saas-manager' ) );
				$out .= self::paragraph( __( 'Our store is not directed at children under 13 (or the minimum age in your country), and we do not knowingly collect personal information from them.', 'ecommerce-saas-manager' ) );
				$out .= self::heading( __( 'Changes to this policy', 'ecommerce-saas-manager' ) );
				$out .= self::paragraph( __( 'We may update this Privacy Policy from time to time. Changes take effect when posted on this page, and the "Last updated" date above will be revised.', 'ecommerce-saas-manager' ) );
				break;
		}

		$out .= self::heading( __( 'Contact us', 'ecommerce-saas-manager' ) );
		$out .= self::paragraph( self::contact_line( $v ) );
		return $out;
	}

	/**
	 * Does this page still hold only the old generated placeholder
	 * (or nothing)? Owner-written content returns false and is
	 * never overwritten.
	 *
	 * @param string $content Page content.
	 * @return bool
	 */
	public static function is_placeholder( $content ) {
		$text = trim( wp_strip_all_tags( (string) $content ) );
		if ( '' === $text ) {
			return true;
		}
		$markers = array(
			'must be reviewed by the business owner before publishing',
			'This page was generated for',
			'Add your most common customer questions',
		);
		foreach ( $markers as $marker ) {
			if ( false !== stripos( $text, $marker ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * One-time per-store upgrade (v1.20.11): existing stores get the
	 * standard policy content. Missing policy pages are created
	 * published; placeholder pages are replaced and published;
	 * owner-written pages are left exactly as they are. Runs on
	 * init, guarded by a per-site option flag, never fatal.
	 */
	public static function maybe_upgrade_existing_store() {
		try {
			if ( is_main_site() ) {
				return;
			}
			if ( ! get_option( 'ecommerce_saas_manager_policy_pages_v1' ) ) {
				self::upgrade_policy_pages_v1();
			}
			if ( ! get_option( 'ecommerce_saas_manager_footer_contact_v2' ) ) {
				self::maybe_add_footer_policy_links();
				self::maybe_dedupe_contact_info();
				update_option( 'ecommerce_saas_manager_footer_contact_v2', 1 );
			}
		} catch ( \Throwable $e ) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Degrade, never break storefront.
			error_log( 'SaaS policy pages upgrade failed: ' . $e->getMessage() );
		}
	}

	/**
	 * v1 body: standard policy pages + contact form guarantee.
	 */
	private static function upgrade_policy_pages_v1() {
		try {
			$business = get_option( 'ecommerce_saas_manager_business_info', array() );
			$business = is_array( $business ) ? $business : array();
			// Only provisioned stores: business info recorded, or a
			// generated policy page already exists. Anything else is
			// not a store yet — leave the flag unset and re-check.
			$is_store = ! empty( $business );
			if ( ! $is_store ) {
				foreach ( array_keys( self::pages() ) as $slug ) {
					if ( get_page_by_path( $slug, OBJECT, 'page' ) ) {
						$is_store = true;
						break;
					}
				}
			}
			if ( ! $is_store ) {
				return;
			}

			foreach ( self::pages() as $slug => $title ) {
				$page    = get_page_by_path( $slug, OBJECT, 'page' );
				$content = self::content( $slug, $business );
				if ( ! $page ) {
					$page_id = wp_insert_post(
						array(
							'post_type'    => 'page',
							'post_status'  => 'publish',
							'post_title'   => $title,
							'post_name'    => $slug,
							'post_content' => wp_slash( $content ),
						),
						true
					);
					if ( $page_id && ! is_wp_error( $page_id ) ) {
						update_post_meta( (int) $page_id, '_saas_generated_page', 'yes' );
						update_post_meta( (int) $page_id, '_saas_policy_default', 'v1' );
						$page = get_post( (int) $page_id );
					}
				} elseif ( self::is_placeholder( $page->post_content ) ) {
					wp_update_post(
						array(
							'ID'           => (int) $page->ID,
							'post_status'  => 'publish',
							'post_content' => wp_slash( $content ),
						)
					);
					update_post_meta( (int) $page->ID, '_saas_policy_default', 'v1' );
				}
				// Point WordPress/WooCommerce at the real pages.
				if ( $page && 'privacy-policy' === $slug && ! (int) get_option( 'wp_page_for_privacy_policy' ) ) {
					update_option( 'wp_page_for_privacy_policy', (int) $page->ID );
				}
				if ( $page && 'terms-and-conditions' === $slug && ! (int) get_option( 'woocommerce_terms_page_id' ) ) {
					update_option( 'woocommerce_terms_page_id', (int) $page->ID );
				}
			}
			self::maybe_add_contact_form();
			update_option( 'ecommerce_saas_manager_policy_pages_v1', 1 );
		} catch ( \Throwable $e ) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Degrade, never break storefront.
			error_log( 'SaaS policy pages upgrade failed: ' . $e->getMessage() );
		}
	}

	/**
	 * Existing stores: contact page must have a real contact form
	 * (right column; info/hours left via the storefront contact
	 * grid). Pages that already contain any form are untouched.
	 * Missing info/hours blocks are added so the left column is
	 * never empty. Runs inside the one-time upgrade above.
	 */
	private static function maybe_add_contact_form() {
		$page = get_page_by_path( 'contact', OBJECT, 'page' );
		if ( ! $page ) {
			return;
		}
		$content = (string) $page->post_content;
		if ( false !== strpos( $content, 'saas/contact-form' ) || false !== stripos( $content, '<form' ) ) {
			return;
		}
		$prefix = '';
		if ( false === strpos( $content, 'saas/contact-info' ) ) {
			$prefix .= "<!-- wp:saas/contact-info /-->\n\n";
		}
		if ( false === strpos( $content, 'saas/business-hours' ) ) {
			$prefix .= "<!-- wp:saas/business-hours {\"heading\":\"Business Hours\"} /-->\n\n";
		}
		$form = "<!-- wp:saas/contact-form {\"heading\":\"Send Us a Message\"} /-->\n\n";
		$pos  = strpos( $content, '<!-- wp:saas/newsletter' );
		$content = false !== $pos
			? $prefix . substr( $content, 0, $pos ) . $form . substr( $content, $pos )
			: $prefix . $content . "\n" . $form;
		wp_update_post(
			array(
				'ID'           => (int) $page->ID,
				'post_content' => wp_slash( $content ),
			)
		);
		update_post_meta( (int) $page->ID, '_saas_contact_form_default', 'v1' );
	}

	/**
	 * Existing stores (v1.20.13): footer Help links gain Refund
	 * Policy, Terms and Conditions and Privacy Policy. Inserts
	 * after the Return Policy link in the stored footer template
	 * part (paragraph <br> style and list-item style alike);
	 * footers already carrying the links are untouched.
	 */
	private static function maybe_add_footer_policy_links() {
		$parts = get_posts(
			array(
				'post_type'      => 'wp_template_part',
				'post_status'    => 'publish',
				'name'           => 'footer',
				'posts_per_page' => 5,
			)
		);
		foreach ( $parts as $part ) {
			$content = (string) $part->post_content;
			if ( false !== strpos( $content, '/refund-policy/' ) || false === strpos( $content, '/return-policy/' ) ) {
				continue;
			}
			$para = '<a href="/return-policy/">Return Policy</a><br>';
			if ( false !== strpos( $content, $para ) ) {
				$content = str_replace(
					$para,
					$para . '<a href="/refund-policy/">Refund Policy</a><br><a href="/terms-and-conditions/">Terms and Conditions</a><br><a href="/privacy-policy/">Privacy Policy</a><br>',
					$content
				);
			} elseif ( preg_match( '#<li><a href="/return-policy/">[^<]*</a></li>\s*<!-- /wp:list-item -->#', $content, $m ) ) {
				$add = "\n\n<!-- wp:list-item -->\n<li><a href=\"/refund-policy/\">Refund Policy</a></li>\n<!-- /wp:list-item -->"
					. "\n\n<!-- wp:list-item -->\n<li><a href=\"/terms-and-conditions/\">Terms</a></li>\n<!-- /wp:list-item -->"
					. "\n\n<!-- wp:list-item -->\n<li><a href=\"/privacy-policy/\">Privacy Policy</a></li>\n<!-- /wp:list-item -->";
				$content = str_replace( $m[0], $m[0] . $add, $content );
			} else {
				continue;
			}
			wp_update_post(
				array(
					'ID'           => (int) $part->ID,
					'post_content' => wp_slash( $content ),
				)
			);
		}
	}

	/**
	 * Existing stores (v1.20.13): contact page duplicate info
	 * card removed — keep the first contact-info and first
	 * business-hours block (left column), strip later duplicates;
	 * the form stays right. Single-info pages are untouched.
	 */
	private static function maybe_dedupe_contact_info() {
		$page = get_page_by_path( 'contact', OBJECT, 'page' );
		if ( ! $page ) {
			return;
		}
		$content = (string) $page->post_content;
		$updated = $content;
		foreach ( array( 'contact-info', 'business-hours' ) as $block ) {
			$seen    = 0;
			$updated = preg_replace_callback(
				'#<!-- wp:saas/' . $block . '(?:\s+\{[^}]*\})?\s*/-->\s*#',
				function ( $m ) use ( &$seen ) {
					$seen++;
					return 1 === $seen ? $m[0] : '';
				},
				$updated
			);
		}
		if ( $updated !== $content ) {
			wp_update_post(
				array(
					'ID'           => (int) $page->ID,
					'post_content' => wp_slash( $updated ),
				)
			);
			update_post_meta( (int) $page->ID, '_saas_contact_dedupe', 'v2' );
		}
	}
}
