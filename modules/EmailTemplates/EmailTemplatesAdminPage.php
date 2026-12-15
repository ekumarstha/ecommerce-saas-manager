<?php
/**
 * Email Templates admin page (Network Admin > System Manager >
 * Email Templates), v1.19.7, back in the left menu as its own
 * page v1.19.19 (not a Settings tab).
 *
 * Notifications and Notification Templates are merged into
 * this page as the Notification channel tab (Email |
 * Notification tabs), so their submenu entries are hidden and
 * their old URLs redirect here. Templates are grouped
 * (Account, Subscriptions, Notification, Orders, Payments,
 * Support, General) with a group badge + group filter in the
 * list, search + pagination via the shared admin design
 * layout (admin.js). Add/Edit open their own clean page
 * (v1.20.23, no popup): left info card, right form, with a
 * live preview of the general branded email wrapper
 * (platform logo header, body, footer).
 *
 * Templates are stored for real in a network option (seeded
 * once with the planned set) with nonce + manage_network
 * capability checks on every save / delete. Sending is live
 * (v1.20.5): BillingNotifier sends these as branded HTML email
 * for account/website/trial/payment events; an empty body uses
 * the built-in copy, an inactive template is not sent.
 *
 * @package EcommerceSaasManager\Modules\EmailTemplates
 */

namespace EcommerceSaasManager\Modules\EmailTemplates;

use EcommerceSaasManager\Modules\Email\BillingNotifier;
use EcommerceSaasManager\Modules\Email\EmailWrapper;
use EcommerceSaasManager\Modules\Payments\BillingAdminTrait;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Email / notification templates admin page.
 */
class EmailTemplatesAdminPage {

	use BillingAdminTrait;

	const PAGE_SLUG = 'saas-email-templates';

	/**
	 * Network option holding all templates.
	 */
	const OPTION = 'ecommerce_saas_manager_message_templates';

	/**
	 * Channels (page tabs): slug => label.
	 *
	 * @return array
	 */
	public static function channels() {
		return array(
			'email'        => __( 'Email', 'ecommerce-saas-manager' ),
			'notification' => __( 'Notification', 'ecommerce-saas-manager' ),
		);
	}

	/**
	 * Template groups: slug => label.
	 *
	 * @return array
	 */
	public static function groups() {
		return array(
			'account'       => __( 'Account', 'ecommerce-saas-manager' ),
			'subscriptions' => __( 'Subscriptions', 'ecommerce-saas-manager' ),
			'notification'  => __( 'Notification', 'ecommerce-saas-manager' ),
			'orders'        => __( 'Orders', 'ecommerce-saas-manager' ),
			'payments'      => __( 'Payments', 'ecommerce-saas-manager' ),
			'support'       => __( 'Support', 'ecommerce-saas-manager' ),
			'general'       => __( 'General', 'ecommerce-saas-manager' ),
		);
	}

	/**
	 * Admin URL for this page.
	 *
	 * @param array $args Extra query args.
	 * @return string
	 */
	public static function url( $args = array() ) {
		return add_query_arg(
			array_merge( array( 'page' => self::PAGE_SLUG ), $args ),
			network_admin_url( 'admin.php' )
		);
	}

	/**
	 * All stored templates, seeded once with the planned set.
	 *
	 * @return array[] Template rows.
	 */
	public function templates() {
		$stored = get_site_option( self::OPTION, null );
		if ( ! is_array( $stored ) ) {
			$stored = self::defaults();
			update_site_option( self::OPTION, $stored );
			update_site_option( self::OPTION . '_seeded_v2', 1 );
		} elseif ( ! get_site_option( self::OPTION . '_seeded_v2' ) ) {
			// One-time merge (v1.20.5): add the trial/plan expiry
			// templates to installs seeded before they existed,
			// without touching edited templates. Runs once, so a
			// template deleted afterwards stays deleted.
			$existing = array();
			foreach ( $stored as $template ) {
				if ( is_array( $template ) && isset( $template['channel'], $template['key'] ) ) {
					$existing[ $template['channel'] . ':' . $template['key'] ] = true;
				}
			}
			$max_id = 0;
			foreach ( $stored as $template ) {
				if ( is_array( $template ) && isset( $template['id'] ) ) {
					$max_id = max( $max_id, (int) $template['id'] );
				}
			}
			foreach ( self::defaults() as $template ) {
				if ( ! isset( $existing[ $template['channel'] . ':' . $template['key'] ] ) ) {
					$template['id'] = ++$max_id;
					$stored[]       = $template;
				}
			}
			update_site_option( self::OPTION, array_values( $stored ) );
			update_site_option( self::OPTION . '_seeded_v2', 1 );
		}
		return array_values( array_filter( $stored, 'is_array' ) );
	}

	/**
	 * Planned template set, stored on first use so every row is
	 * really editable/deletable.
	 *
	 * @return array[]
	 */
	private static function defaults() {
		$seed = array(
			// channel, group, name, subject.
			array( 'email', 'account', 'Welcome', 'Welcome to {{site_name}} — your account is ready' ),
			array( 'email', 'account', 'Verify email', 'Verify your email address' ),
			array( 'email', 'account', 'Password reset', 'Reset your password' ),
			array( 'email', 'subscriptions', 'Subscription trial started', 'Your {{plan_name}} free trial has started' ),
			array( 'email', 'subscriptions', 'Trial ending soon', 'Your trial ends on {{trial_ends_at}} — renew now' ),
			array( 'email', 'subscriptions', 'Trial expired', 'Your trial has expired — renew to keep your website live' ),
			array( 'email', 'subscriptions', 'Plan expired', 'Your {{plan_name}} plan has expired — renew now' ),
			array( 'email', 'subscriptions', 'Renewal reminder', 'Your {{plan_name}} plan finishes on {{expires_at}} — renew now' ),
			array( 'email', 'subscriptions', 'Subscription cancelled', 'Your subscription was cancelled' ),
			array( 'email', 'payments', 'Payment received', 'Thank you for your payment — invoice {{invoice_number}}' ),
			array( 'email', 'payments', 'Payment failed', 'Payment failed — action needed' ),
			array( 'email', 'payments', 'Invoice issued', 'New invoice {{invoice_number}}' ),
			array( 'email', 'notification', 'Store ready', 'Your website {{store_name}} is live' ),
			array( 'notification', 'notification', 'Store ready', 'Your store is ready' ),
			array( 'notification', 'orders', 'New order', 'New order received' ),
			array( 'notification', 'orders', 'Order status updated', 'Order status updated' ),
			array( 'notification', 'subscriptions', 'Renewal due', 'Subscription renewal due' ),
			array( 'notification', 'payments', 'Payment failed', 'Payment failed — action needed' ),
			array( 'notification', 'support', 'Support reply', 'Support replied to you' ),
		);
		$rows = array();
		foreach ( $seed as $index => $item ) {
			$rows[] = array(
				'id'         => $index + 1,
				'channel'    => $item[0],
				'group'      => $item[1],
				'name'       => $item[2],
				'key'        => sanitize_title( $item[2] ),
				'subject'    => $item[3],
				'body'       => '',
				'is_active'  => 1,
				'updated_at' => '',
			);
		}
		return $rows;
	}

	/**
	 * Handle save/delete POST actions on admin_init.
	 */
	public function handle_actions() {
		$page = isset( $_REQUEST['page'] ) ? sanitize_key( wp_unslash( $_REQUEST['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- routing only.
		$settings_tab = isset( $_REQUEST['tab'] ) ? sanitize_key( wp_unslash( $_REQUEST['tab'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- routing only.
		if ( self::PAGE_SLUG !== $page && ! ( 'saas-settings' === $page && 'email-templates' === $settings_tab ) ) {
			return;
		}
		if ( empty( $_POST['esm_template_action'] ) ) {
			return;
		}
		if ( ! current_user_can( 'manage_network' ) ) {
			wp_die( esc_html__( 'You do not have permission to manage templates.', 'ecommerce-saas-manager' ) );
		}

		$action      = sanitize_key( wp_unslash( $_POST['esm_template_action'] ) );
		$template_id = isset( $_POST['template_id'] ) ? absint( $_POST['template_id'] ) : 0;
		$templates   = $this->templates();

		if ( 'delete' === $action ) {
			check_admin_referer( 'esm_template_delete_' . $template_id );
			$channel   = 'email';
			$remaining = array();
			foreach ( $templates as $template ) {
				if ( (int) $template['id'] === $template_id ) {
					$channel = $template['channel'];
					continue;
				}
				$remaining[] = $template;
			}
			update_site_option( self::OPTION, $remaining );
			$this->redirect_with_notice(
				self::url( array( 'channel' => $channel ) ),
				count( $remaining ) === count( $templates ),
				count( $remaining ) === count( $templates )
					? __( 'Template not found.', 'ecommerce-saas-manager' )
					: __( 'Template deleted.', 'ecommerce-saas-manager' )
			);
		}

		if ( 'save' === $action ) {
			check_admin_referer( 'esm_template_save_' . $template_id );
			$input   = isset( $_POST['template'] ) && is_array( $_POST['template'] ) ? wp_unslash( $_POST['template'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized below.
			$channel = isset( $input['channel'] ) && isset( self::channels()[ sanitize_key( $input['channel'] ) ] )
				? sanitize_key( $input['channel'] ) : 'email';
			$group   = isset( $input['group'] ) && isset( self::groups()[ sanitize_key( $input['group'] ) ] )
				? sanitize_key( $input['group'] ) : 'general';
			$name    = isset( $input['name'] ) ? sanitize_text_field( $input['name'] ) : '';
			if ( '' === $name ) {
				$this->redirect_with_notice(
					$template_id > 0
						? self::url( array( 'channel' => $channel, 'template_id' => $template_id ) )
						: self::url( array( 'channel' => $channel, 'action' => 'add' ) ),
					true,
					__( 'Template name is required.', 'ecommerce-saas-manager' )
				);
			}
			$key = isset( $input['key'] ) && '' !== trim( (string) $input['key'] )
				? sanitize_title( $input['key'] ) : sanitize_title( $name );
			// Key stays unique inside its channel.
			$base_key = $key;
			$suffix   = 2;
			while ( $this->key_taken( $templates, $channel, $key, $template_id ) ) {
				$key = $base_key . '-' . $suffix;
				$suffix++;
			}
			$row = array(
				'id'         => $template_id > 0 ? $template_id : $this->next_id( $templates ),
				'channel'    => $channel,
				'group'      => $group,
				'name'       => $name,
				'key'        => $key,
				'subject'    => isset( $input['subject'] ) ? sanitize_text_field( $input['subject'] ) : '',
				'body'       => isset( $input['body'] ) ? sanitize_textarea_field( $input['body'] ) : '',
				'is_active'  => empty( $input['is_active'] ) ? 0 : 1,
				'updated_at' => current_time( 'mysql' ),
			);
			$found = false;
			foreach ( $templates as $index => $template ) {
				if ( (int) $template['id'] === $row['id'] ) {
					$templates[ $index ] = $row;
					$found               = true;
					break;
				}
			}
			if ( ! $found ) {
				$templates[] = $row;
			}
			update_site_option( self::OPTION, array_values( $templates ) );
			$this->redirect_with_notice(
				self::url( array( 'channel' => $channel, 'template_id' => (int) $row['id'] ) ),
				false,
				$template_id > 0
					? __( 'Template updated.', 'ecommerce-saas-manager' )
					: __( 'Template created.', 'ecommerce-saas-manager' )
			);
		}
	}

	/**
	 * Whether a key is used by another template in the channel.
	 *
	 * @param array[] $templates   All templates.
	 * @param string  $channel     Channel slug.
	 * @param string  $key         Template key.
	 * @param int     $template_id Template being saved (0 = new).
	 * @return bool
	 */
	private function key_taken( $templates, $channel, $key, $template_id ) {
		foreach ( $templates as $template ) {
			if ( $channel === $template['channel'] && $key === $template['key']
				&& (int) $template['id'] !== $template_id ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Next template ID.
	 *
	 * @param array[] $templates All templates.
	 * @return int
	 */
	private function next_id( $templates ) {
		$max = 0;
		foreach ( $templates as $template ) {
			$max = max( $max, (int) $template['id'] );
		}
		return $max + 1;
	}

	/**
	 * Render the Email Templates page (left menu).
	 */
	public function render() {
		if ( ! current_user_can( 'manage_network' ) ) {
			wp_die( esc_html__( 'You do not have permission to manage templates.', 'ecommerce-saas-manager' ) );
		}
		$tab = isset( $_GET['channel'] ) ? sanitize_key( wp_unslash( $_GET['channel'] ) ) : 'email'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only routing.
		if ( ! isset( self::channels()[ $tab ] ) ) {
			$tab = 'email';
		}
		$action      = isset( $_GET['action'] ) ? sanitize_key( wp_unslash( $_GET['action'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only routing.
		$template_id = isset( $_GET['template_id'] ) ? absint( $_GET['template_id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only routing.
		$editing     = null;
		if ( $template_id > 0 ) {
			foreach ( $this->templates() as $template ) {
				if ( (int) $template['id'] === $template_id ) {
					$editing = $template;
					$tab     = $template['channel'];
					break;
				}
			}
		}

		if ( 'add' === $action || $editing ) {
			echo '<div class="wrap esm-design-page esm-email-templates esm-template-edit-page">';
			echo '<h1>' . esc_html( $editing
				? __( 'Edit Template', 'ecommerce-saas-manager' )
				: __( 'Add Template', 'ecommerce-saas-manager' ) ) . '</h1>';
			$this->render_form_page( $editing, $tab );
			echo '</div>';
			return;
		}

		echo '<div class="wrap esm-design-page esm-email-templates" data-esm-noun="templates">';
		echo '<h1>' . esc_html__( 'Email Templates', 'ecommerce-saas-manager' ) . '</h1>';
		$this->render_embedded();
		echo '</div>';
	}

	/**
	 * Render channel/group filter dropdowns + list.
	 */
	public function render_embedded() {
		if ( ! current_user_can( 'manage_network' ) ) {
			wp_die( esc_html__( 'You do not have permission to manage templates.', 'ecommerce-saas-manager' ) );
		}

		$tab = isset( $_GET['channel'] ) ? sanitize_key( wp_unslash( $_GET['channel'] ) ) : ( isset( $_GET['tab'] ) && isset( self::channels()[ sanitize_key( wp_unslash( $_GET['tab'] ) ) ] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'email' ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only routing.
		if ( ! isset( self::channels()[ $tab ] ) ) {
			$tab = 'email';
		}
		$group_filter = isset( $_GET['group'] ) ? sanitize_key( wp_unslash( $_GET['group'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only routing.
		if ( '' !== $group_filter && ! isset( self::groups()[ $group_filter ] ) ) {
			$group_filter = '';
		}
		$templates = $this->templates();
		$counts    = array( 'email' => 0, 'notification' => 0 );
		foreach ( $templates as $template ) {
			if ( isset( $counts[ $template['channel'] ] ) ) {
				$counts[ $template['channel'] ]++;
			}
		}
		$rows = array_filter(
			$templates,
			function ( $template ) use ( $tab, $group_filter ) {
				return $tab === $template['channel']
					&& ( '' === $group_filter || $group_filter === $template['group'] );
			}
		);

		$this->render_notice();

		// + Template opens its own Add page (no popup).
		printf(
			'<a data-esm-design-add-link href="%s">%s</a>',
			esc_url( self::url( array( 'channel' => $tab, 'action' => 'add' ) ) ),
			esc_html__( '+ Template', 'ecommerce-saas-manager' )
		);

		// Channel + group filter dropdowns (inline with search).
		echo '<label class="esm-design-filter-select"><span class="screen-reader-text">' . esc_html__( 'Filter templates by channel', 'ecommerce-saas-manager' ) . '</span>';
		echo '<select id="esm-template-channel-filter" aria-label="' . esc_attr__( 'Filter templates by channel', 'ecommerce-saas-manager' ) . '">';
		foreach ( self::channels() as $channel => $label ) {
			printf(
				'<option value="%s"%s>%s (%d)</option>',
				esc_url( self::url( array( 'channel' => $channel ) ) ),
				$channel === $tab ? ' selected' : '',
				esc_html( $label ),
				(int) $counts[ $channel ]
			);
		}
		echo '</select></label>';
		echo '<label class="esm-design-filter-select"><span class="screen-reader-text">' . esc_html__( 'Filter templates by group', 'ecommerce-saas-manager' ) . '</span>';
		echo '<select id="esm-template-group-filter" aria-label="' . esc_attr__( 'Filter templates by group', 'ecommerce-saas-manager' ) . '">';
		printf(
			'<option value="%s"%s>%s</option>',
			esc_url( self::url( array( 'channel' => $tab ) ) ),
			'' === $group_filter ? ' selected' : '',
			esc_html__( 'All groups', 'ecommerce-saas-manager' )
		);
		foreach ( self::groups() as $group => $label ) {
			printf(
				'<option value="%s"%s>%s</option>',
				esc_url( self::url( array( 'channel' => $tab, 'group' => $group ) ) ),
				$group === $group_filter ? ' selected' : '',
				esc_html( $label )
			);
		}
		echo '</select></label>';

		echo '<table class="wp-list-table widefat fixed striped"><thead><tr>';
		foreach ( array( 'Template', 'Group', 'Subject', 'Status', 'Actions' ) as $heading ) {
			echo '<th scope="col">' . esc_html( $heading ) . '</th>';
		}
		echo '</tr></thead><tbody>';
		if ( empty( $rows ) ) {
			echo '<tr><td colspan="5">' . esc_html__( 'No templates yet.', 'ecommerce-saas-manager' ) . '</td></tr>';
		}
		foreach ( $rows as $template ) {
			$group_label = isset( self::groups()[ $template['group'] ] )
				? self::groups()[ $template['group'] ] : $template['group'];
			echo '<tr>';
			printf(
				'<td><strong><a data-esm-no-popup href="%s">%s</a></strong><br><code>%s</code></td>',
				esc_url( self::url( array( 'channel' => $tab, 'template_id' => (int) $template['id'] ) ) ),
				esc_html( $template['name'] ),
				esc_html( $template['key'] )
			);
			echo '<td><span class="esm-design-badge">' . esc_html( $group_label ) . '</span></td>';
			echo '<td>' . esc_html( $template['subject'] ) . '</td>';
			echo '<td><span class="esm-design-badge ' . ( ! empty( $template['is_active'] ) ? 'is-on' : 'is-off' ) . '">'
				. esc_html( ! empty( $template['is_active'] ) ? __( 'Active', 'ecommerce-saas-manager' ) : __( 'Inactive', 'ecommerce-saas-manager' ) )
				. '</span></td>';
			echo '<td><form method="post" action="' . esc_url( self::url( array( 'channel' => $tab ) ) ) . '" class="esm-inline-form">';
			wp_nonce_field( 'esm_template_delete_' . (int) $template['id'] );
			echo '<input type="hidden" name="esm_template_action" value="delete">';
			echo '<input type="hidden" name="template_id" value="' . esc_attr( (int) $template['id'] ) . '">';
			printf(
				'<a class="button button-primary button-small" data-esm-no-popup href="%s">%s</a> ',
				esc_url( self::url( array( 'channel' => $tab, 'template_id' => (int) $template['id'] ) ) ),
				esc_html__( 'Edit', 'ecommerce-saas-manager' )
			);
			printf(
				'<button type="submit" class="button button-secondary button-small" data-confirm="%s">%s</button>',
				esc_attr(
					sprintf(
						/* translators: %s: template name. */
						__( 'Delete the “%s” template? This action cannot be undone.', 'ecommerce-saas-manager' ),
						$template['name']
					)
				),
				esc_html__( 'Delete', 'ecommerce-saas-manager' )
			);
			echo '</form></td></tr>';
		}
		echo '</tbody></table>';

	}

	/**
	 * Add/Edit template own page (no popup): left info card,
	 * right form + branded email preview. Stacks on mobile.
	 *
	 * @param array|null $template Template being edited.
	 * @param string     $tab      Current channel tab.
	 */
	private function render_form_page( $template, $tab ) {
		$this->render_notice();
		printf(
			'<p><a href="%s">&larr; %s</a></p>',
			esc_url( self::url( array( 'channel' => $tab ) ) ),
			esc_html__( 'Email Templates', 'ecommerce-saas-manager' )
		);

		$channel_label = $template && isset( self::channels()[ $template['channel'] ] )
			? self::channels()[ $template['channel'] ] : self::channels()[ $tab ];
		$group_label   = $template && isset( self::groups()[ $template['group'] ] )
			? self::groups()[ $template['group'] ] : self::groups()['general'];

		echo '<div class="esm-settings-split">';
		echo '<aside class="esm-design-card esm-settings-info">';
		printf( '<h2>%s', esc_html( $template ? $template['name'] : __( 'New template', 'ecommerce-saas-manager' ) ) );
		if ( $template ) {
			printf(
				' <span class="esm-design-badge %s">%s</span>',
				! empty( $template['is_active'] ) ? 'is-on' : 'is-off',
				esc_html( ! empty( $template['is_active'] )
					? __( 'Active', 'ecommerce-saas-manager' )
					: __( 'Inactive', 'ecommerce-saas-manager' ) )
			);
		}
		echo '</h2>';
		echo '<p>' . esc_html__( 'Every email is sent inside the general branded wrapper: platform logo header, your subject and body, a button, and the footer. The preview shows exactly how it looks.', 'ecommerce-saas-manager' ) . '</p>';
		echo '<dl>';
		$rows = array(
			__( 'Channel', 'ecommerce-saas-manager' ) => $channel_label,
			__( 'Group', 'ecommerce-saas-manager' )   => $group_label,
			__( 'Key', 'ecommerce-saas-manager' )     => $template ? $template['key'] : __( 'From name', 'ecommerce-saas-manager' ),
			__( 'Updated', 'ecommerce-saas-manager' ) => $template && ! empty( $template['updated_at'] )
				? $template['updated_at'] : __( 'Not saved yet', 'ecommerce-saas-manager' ),
		);
		foreach ( $rows as $label => $value ) {
			echo '<dt>' . esc_html( $label ) . '</dt><dd>' . esc_html( $value ) . '</dd>';
		}
		echo '</dl>';
		echo '<p class="esm-template-placeholders"><strong>' . esc_html__( 'Placeholders', 'ecommerce-saas-manager' ) . '</strong><br>';
		foreach ( array( 'owner_name', 'site_name', 'store_name', 'store_url', 'plan_name', 'amount', 'currency', 'billing_cycle', 'trial_ends_at', 'expires_at', 'pay_url', 'dashboard_url', 'invoice_number', 'invoice_total', 'invoice_url' ) as $placeholder ) {
			echo '<code>{{' . esc_html( $placeholder ) . '}}</code> ';
		}
		echo '</p>';
		echo '</aside>';

		echo '<div class="esm-settings-main">';
		$this->render_form( $template, $tab );
		echo '<section class="esm-design-form-card esm-template-preview">';
		echo '<h2>' . esc_html__( 'Email preview', 'ecommerce-saas-manager' ) . '</h2>';
		echo '<p class="description">' . esc_html__( 'Sample values. Subject and body update as you type; save to refresh everything else.', 'ecommerce-saas-manager' ) . '</p>';
		printf(
			'<iframe id="esm-template-preview" title="%s" srcdoc="%s"></iframe>',
			esc_attr__( 'Email preview', 'ecommerce-saas-manager' ),
			esc_attr( $this->preview_html( $template, $tab ) )
		);
		echo '</section>';
		echo '</div></div>';
	}

	/**
	 * Preview HTML: current subject/body (built-in copy when
	 * empty) with sample placeholder values, inside the same
	 * general wrapper used for outgoing email.
	 *
	 * @param array|null $template Template being edited.
	 * @param string     $tab      Current channel tab.
	 * @return string
	 */
	private function preview_html( $template, $tab ) {
		$defaults = BillingNotifier::default_copy();
		$key      = $template ? (string) $template['key'] : '';
		$fallback = isset( $defaults[ $key ] ) ? $defaults[ $key ]
			: array( 'subject' => __( 'Your subject here', 'ecommerce-saas-manager' ), 'body' => __( "Hi {{owner_name}},\n\nYour email body here.", 'ecommerce-saas-manager' ) );
		$subject  = $template && '' !== trim( (string) $template['subject'] ) ? (string) $template['subject'] : $fallback['subject'];
		$body     = $template && '' !== trim( (string) $template['body'] ) ? (string) $template['body'] : $fallback['body'];

		$site_name = EmailWrapper::site_name();
		$samples   = array(
			'owner_name'     => 'Alex',
			'name'           => 'Alex',
			'site_name'      => $site_name,
			'store_name'     => __( 'My Store', 'ecommerce-saas-manager' ),
			'store_url'      => 'https://shopeyai.com/',
			'plan_name'      => 'Professional',
			'amount'         => '79.99',
			'currency'       => 'USD',
			'billing_cycle'  => 'monthly',
			'trial_ends_at'  => date_i18n( get_option( 'date_format', 'F j, Y' ), time() + ( 7 * DAY_IN_SECONDS ) ),
			'expires_at'     => date_i18n( get_option( 'date_format', 'F j, Y' ), time() + ( 30 * DAY_IN_SECONDS ) ),
			'pay_url'        => 'https://shopeyai.com/dashboard/?section=plans',
			'dashboard_url'  => 'https://shopeyai.com/dashboard/',
			'invoice_number' => 'INV-2026-000001',
			'invoice_total'  => '79.99 USD',
			'invoice_url'    => 'https://shopeyai.com/dashboard/?section=billing',
		);
		foreach ( $samples as $name => $value ) {
			$subject = str_replace( '{{' . $name . '}}', $value, $subject );
			$body    = str_replace( '{{' . $name . '}}', $value, $body );
		}

		return EmailWrapper::wrap(
			$subject,
			$body,
			__( 'Open your dashboard', 'ecommerce-saas-manager' ),
			'https://shopeyai.com/dashboard/',
			$site_name
		);
	}

	/**
	 * Create/edit template form (right column of its own page).
	 *
	 * @param array|null $template Template being edited.
	 * @param string     $tab      Current channel tab.
	 */
	private function render_form( $template, $tab ) {
		$template_id = $template ? (int) $template['id'] : 0;
		$channel     = $template ? $template['channel'] : $tab;
		$group       = $template ? $template['group'] : 'general';

		echo '<section class="esm-design-form-card">';
		echo '<h2>' . ( $template
			? esc_html__( 'Edit Template', 'ecommerce-saas-manager' )
			: esc_html__( 'Create Template', 'ecommerce-saas-manager' ) ) . '</h2>';
		echo '<form method="post" action="' . esc_url( self::url( array( 'channel' => $tab ) ) ) . '">';
		wp_nonce_field( 'esm_template_save_' . $template_id );
		echo '<input type="hidden" name="esm_template_action" value="save">';
		echo '<input type="hidden" name="template_id" value="' . esc_attr( $template_id ) . '">';
		echo '<table class="form-table"><tbody>';

		echo '<tr><th scope="row"><label for="esm-template-name">' . esc_html__( 'Name', 'ecommerce-saas-manager' ) . '</label></th>';
		echo '<td><input id="esm-template-name" name="template[name]" type="text" required value="'
			. esc_attr( $template ? $template['name'] : '' ) . '" class="regular-text"></td></tr>';

		echo '<tr><th scope="row"><label for="esm-template-key">' . esc_html__( 'Key', 'ecommerce-saas-manager' ) . '</label></th>';
		echo '<td><input id="esm-template-key" name="template[key]" type="text" value="'
			. esc_attr( $template ? $template['key'] : '' ) . '" class="regular-text"> '
			. '<span class="description">' . esc_html__( 'Empty = from name.', 'ecommerce-saas-manager' ) . '</span></td></tr>';

		echo '<tr><th scope="row"><label for="esm-template-channel">' . esc_html__( 'Channel', 'ecommerce-saas-manager' ) . '</label></th><td>';
		echo '<select id="esm-template-channel" name="template[channel]">';
		foreach ( self::channels() as $value => $label ) {
			printf(
				'<option value="%s"%s>%s</option>',
				esc_attr( $value ),
				selected( $value, $channel, false ),
				esc_html( $label )
			);
		}
		echo '</select></td></tr>';

		echo '<tr><th scope="row"><label for="esm-template-group">' . esc_html__( 'Group', 'ecommerce-saas-manager' ) . '</label></th><td>';
		echo '<select id="esm-template-group" name="template[group]">';
		foreach ( self::groups() as $value => $label ) {
			printf(
				'<option value="%s"%s>%s</option>',
				esc_attr( $value ),
				selected( $value, $group, false ),
				esc_html( $label )
			);
		}
		echo '</select></td></tr>';

		echo '<tr><th scope="row"><label for="esm-template-subject">' . esc_html__( 'Subject', 'ecommerce-saas-manager' ) . '</label></th>';
		echo '<td><input id="esm-template-subject" name="template[subject]" type="text" value="'
			. esc_attr( $template ? $template['subject'] : '' ) . '" class="large-text"></td></tr>';

		echo '<tr><th scope="row"><label for="esm-template-body">' . esc_html__( 'Body', 'ecommerce-saas-manager' ) . '</label></th>';
		echo '<td><textarea id="esm-template-body" name="template[body]" rows="10" class="large-text">'
			. esc_textarea( $template ? $template['body'] : '' ) . '</textarea>'
			. '<p class="description">' . esc_html__( 'Sent inside the branded wrapper (logo header + footer). Empty body uses the built-in copy shown in the preview.', 'ecommerce-saas-manager' ) . '</p></td></tr>';

		echo '<tr><th scope="row">' . esc_html__( 'Active', 'ecommerce-saas-manager' ) . '</th>';
		echo '<td><label><input name="template[is_active]" type="checkbox" value="1"'
			. checked( ! $template || ! empty( $template['is_active'] ), true, false ) . '> '
			. esc_html__( 'Template is active', 'ecommerce-saas-manager' ) . '</label></td></tr>';

		echo '</tbody></table>';
		echo '<p class="submit">';
		printf(
			'<button type="submit" class="button button-primary">%s</button> ',
			esc_html( $template
				? __( 'Save Template', 'ecommerce-saas-manager' )
				: __( 'Create Template', 'ecommerce-saas-manager' ) )
		);
		printf(
			'<a class="button" href="%s">%s</a>',
			esc_url( self::url( array( 'channel' => $tab ) ) ),
			esc_html__( 'Cancel', 'ecommerce-saas-manager' )
		);
		echo '</p></form></section>';
	}

}
