<?php
/**
 * Websites admin page (Network Admin > eCommerce SaaS Manager >
 * Websites) — spec sections 03 and 06, builder sections 42-45, 58.
 *
 * All Websites list with status filter views, Add Website (creates a
 * provisioning job from owner/subscription/type/category/template),
 * website detail with job progress + steps, and nonce/capability
 * protected actions: publish (section 58 checklist confirmations),
 * unpublish, suspend/reactivate/archive, retry, remove sample
 * products, delete = soft delete to Draft (backend kept, restorable).
 *
 * @package EcommerceSaasManager\Modules\Provisioning
 */

namespace EcommerceSaasManager\Modules\Provisioning;

use EcommerceSaasManager\Modules\Design\ColorPatterns;
use EcommerceSaasManager\Modules\Payments\BillingAdminTrait;
use EcommerceSaasManager\Modules\Plans\PlanRepository;
use EcommerceSaasManager\Modules\Subscriptions\SubscriptionRepository;
use EcommerceSaasManager\Modules\WebsiteTypes\WebsiteTypeRepository;
use EcommerceSaasManager\Permissions\Capabilities;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Websites admin page.
 */
class WebsitesAdminPage {

	use BillingAdminTrait;

	const PAGE_SLUG = 'saas-websites';

	/** @var WebsiteProvisioningService */
	private $provisioning;

	/** @var WebsiteTypeRepository */
	private $website_types;

	/** @var SubscriptionRepository */
	private $subscriptions;

	/** @var PlanRepository */
	private $plans;

	/** @var Capabilities */
	private $capabilities;

	/**
	 * Constructor.
	 *
	 * @param WebsiteProvisioningService $provisioning Provisioning service.
	 * @param WebsiteTypeRepository      $website_types Types/categories/templates.
	 * @param SubscriptionRepository     $subscriptions Subscriptions.
	 * @param PlanRepository             $plans Plans.
	 * @param Capabilities               $capabilities Capabilities.
	 */
	public function __construct(
		WebsiteProvisioningService $provisioning,
		WebsiteTypeRepository $website_types,
		SubscriptionRepository $subscriptions,
		PlanRepository $plans,
		Capabilities $capabilities
	) {
		$this->provisioning  = $provisioning;
		$this->website_types = $website_types;
		$this->subscriptions = $subscriptions;
		$this->plans         = $plans;
		$this->capabilities  = $capabilities;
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
	 * Status filter views: key => {label, statuses}.
	 *
	 * @return array
	 */
	private function status_views() {
		return array(
			'all'       => array( __( 'All', 'ecommerce-saas-manager' ), array() ),
			'active'    => array( __( 'Active', 'ecommerce-saas-manager' ), array( 'published', 'active' ) ),
			'trial'     => array( __( 'Trial / Preview', 'ecommerce-saas-manager' ), array( 'trial', 'preview', 'provisioning' ) ),
			'suspended' => array( __( 'Suspended', 'ecommerce-saas-manager' ), array( 'suspended' ) ),
			'expired'   => array( __( 'Expired', 'ecommerce-saas-manager' ), array( 'expired' ) ),
			'archived'  => array( __( 'Archived', 'ecommerce-saas-manager' ), array( 'archived' ) ),
			'failed'    => array( __( 'Failed', 'ecommerce-saas-manager' ), array( 'failed' ) ),
		);
	}

	/**
	 * Whether the current user may manage websites network-wide.
	 *
	 * @return bool
	 */
	private function current_user_can_manage() {
		return current_user_can( 'manage_network' ) || $this->capabilities->can_manage_platform();
	}

	/**
	 * Die unless the current user may manage websites.
	 */
	private function require_manager() {
		if ( ! $this->current_user_can_manage() ) {
			wp_die(
				esc_html__( 'Sorry, you are not allowed to manage websites.', 'ecommerce-saas-manager' ),
				esc_html__( 'Access denied', 'ecommerce-saas-manager' ),
				array( 'response' => 403 )
			);
		}
	}

	/**
	 * Handle POST actions on admin_init (nonce + capability checked).
	 */
	public function handle_actions() {
		if ( ! isset( $_REQUEST['page'] ) || self::PAGE_SLUG !== sanitize_key( wp_unslash( $_REQUEST['page'] ) ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- routing only.
			return;
		}
		if ( empty( $_POST['esm_website_action'] ) ) {
			return;
		}
		$this->require_manager();

		$action   = sanitize_key( wp_unslash( $_POST['esm_website_action'] ) );
		$store_id = isset( $_POST['store_id'] ) ? absint( $_POST['store_id'] ) : 0;

		if ( 'create' === $action ) {
			check_admin_referer( 'esm_website_create' );
			$this->handle_create();
			return;
		}

		$known = array( 'publish', 'unpublish', 'suspend', 'reactivate', 'archive', 'retry', 'generate', 'remove_samples', 'delete', 'restore' );
		if ( ! in_array( $action, $known, true ) || $store_id <= 0 ) {
			return;
		}
		check_admin_referer( 'esm_website_' . $action . '_' . $store_id );

		$detail = self::url( array( 'view' => 'detail', 'store_id' => $store_id ) );

		switch ( $action ) {
			case 'publish':
				$confirmations = array();
				foreach ( array( 'prices_confirmed', 'stock_confirmed', 'sample_products_reviewed', 'tax_confirmed', 'legal_reviewed', 'catalog_only' ) as $key ) {
					$confirmations[ $key ] = ! empty( $_POST[ $key ] );
				}
				$result  = $this->provisioning->publish_store( $store_id, $confirmations );
				$message = __( 'Website published. It is now live and indexable.', 'ecommerce-saas-manager' );
				if ( is_wp_error( $result ) && 'esm_publish_checklist_failed' === $result->get_error_code() ) {
					$data    = $result->get_error_data();
					$missing = array();
					if ( isset( $data['checklist']['items'] ) && is_array( $data['checklist']['items'] ) ) {
						foreach ( $data['checklist']['items'] as $item ) {
							if ( empty( $item['passed'] ) && empty( $item['waived'] ) ) {
								$missing[] = $item['label'];
							}
						}
					}
					$message = __( 'Publishing checklist incomplete:', 'ecommerce-saas-manager' ) . ' ' . implode( '; ', $missing );
				}
				break;
			case 'unpublish':
				$result  = $this->provisioning->unpublish_store( $store_id );
				$message = __( 'Website moved back to preview (coming-soon, noindex).', 'ecommerce-saas-manager' );
				break;
			case 'suspend':
			case 'reactivate':
			case 'archive':
				$result  = $this->provisioning->change_store_status( $store_id, $action );
				$message = __( 'Website status updated.', 'ecommerce-saas-manager' );
				break;
			case 'retry':
			case 'generate':
				// Synchronous admin fallback: run now so the admin sees
				// the result; the job lock prevents concurrent runs.
				$result  = $this->provisioning->generate_store( $store_id, true );
				$message = __( 'Website generation completed. The store is ready for preview.', 'ecommerce-saas-manager' );
				break;
			case 'remove_samples':
				$result  = $this->provisioning->remove_sample_products( $store_id );
				$message = is_wp_error( $result )
					? $result->get_error_message()
					: sprintf(
						/* translators: %d: number of products removed. */
						__( '%d sample product(s) removed. Real products were not touched.', 'ecommerce-saas-manager' ),
						isset( $result['removed'] ) ? (int) $result['removed'] : 0
					);
				break;
			case 'delete':
				if ( empty( $_POST['confirm_delete'] ) ) {
					$this->redirect_with_notice( $detail, true, __( 'Tick the confirmation box to move this website to Draft.', 'ecommerce-saas-manager' ) );
				}
				// Soft delete only: backend site/data kept as Draft.
				// Admin/network delete: hidden from the owner's
				// dashboard (only owner-deleted Drafts show there).
				$result  = $this->provisioning->soft_delete_store( $store_id, 'network_admin' );
				$message = __( 'Website moved to Draft and hidden from the owner dashboard. Backend site and data are kept; restore it live any time.', 'ecommerce-saas-manager' );
				break;
			case 'restore':
				$result  = $this->provisioning->restore_store( $store_id );
				$message = __( 'Website restored and live again.', 'ecommerce-saas-manager' );
				break;
			default:
				return;
		}

		$this->redirect_with_notice(
			$detail,
			is_wp_error( $result ),
			is_wp_error( $result ) ? ( 'publish' === $action ? $message : $result->get_error_message() ) : $message
		);
	}

	/**
	 * Create a website + provisioning job from the Add Website form.
	 */
	private function handle_create() {
		$input = array(
			'owner_id'             => isset( $_POST['owner_id'] ) ? absint( $_POST['owner_id'] ) : 0,
			'subscription_id'      => isset( $_POST['subscription_id'] ) ? absint( $_POST['subscription_id'] ) : 0,
			'website_type_id'      => isset( $_POST['website_type_id'] ) ? absint( $_POST['website_type_id'] ) : 0,
			'business_category_id' => isset( $_POST['business_category_id'] ) ? absint( $_POST['business_category_id'] ) : 0,
			'template_slug'        => isset( $_POST['template_slug'] ) ? sanitize_title( wp_unslash( $_POST['template_slug'] ) ) : '',
			'subdomain'            => isset( $_POST['subdomain'] ) ? sanitize_text_field( wp_unslash( $_POST['subdomain'] ) ) : '',
			'business_name'        => isset( $_POST['business_name'] ) ? sanitize_text_field( wp_unslash( $_POST['business_name'] ) ) : '',
			'answers'              => array(
				'business_name'           => isset( $_POST['business_name'] ) ? sanitize_text_field( wp_unslash( $_POST['business_name'] ) ) : '',
				'business_email'          => isset( $_POST['business_email'] ) ? sanitize_email( wp_unslash( $_POST['business_email'] ) ) : '',
				'business_phone'          => isset( $_POST['business_phone'] ) ? sanitize_text_field( wp_unslash( $_POST['business_phone'] ) ) : '',
				'business_country'        => isset( $_POST['business_country'] ) ? sanitize_text_field( wp_unslash( $_POST['business_country'] ) ) : 'US',
				'business_city'           => isset( $_POST['business_city'] ) ? sanitize_text_field( wp_unslash( $_POST['business_city'] ) ) : '',
				'generate_sample_content' => ! empty( $_POST['generate_sample_content'] ),
				// Blank/invalid = template palette (no pattern override).
				'color_pattern'           => isset( $_POST['color_pattern'] ) && ColorPatterns::exists( sanitize_key( wp_unslash( $_POST['color_pattern'] ) ) )
					? sanitize_key( wp_unslash( $_POST['color_pattern'] ) )
					: '',
			),
			// Admin-triggered runs execute immediately (synchronous
			// fallback); the persisted job still tracks every step.
			'run_immediately'      => ! empty( $_POST['run_immediately'] ),
		);

		$result = $this->provisioning->create_store( $input );
		if ( is_wp_error( $result ) ) {
			$data = $result->get_error_data();
			if ( isset( $data['store_id'] ) ) {
				$this->redirect_with_notice(
					self::url( array( 'view' => 'detail', 'store_id' => (int) $data['store_id'] ) ),
					true,
					$result->get_error_message()
				);
			}
			$this->redirect_with_notice( self::url( array( 'view' => 'add' ) ), true, $result->get_error_message() );
		}

		$this->redirect_with_notice(
			self::url( array( 'view' => 'detail', 'store_id' => (int) $result['store']['id'] ) ),
			false,
			__( 'Website created. Generation progress is shown below.', 'ecommerce-saas-manager' )
		);
	}

	/**
	 * Render list / add / detail views.
	 */
	public function render() {
		$this->require_manager();

		$view = isset( $_GET['view'] ) ? sanitize_key( wp_unslash( $_GET['view'] ) ) : 'list'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only routing.

		echo '<div class="wrap esm-websites" data-esm-noun="websites" data-esm-add-label="+ Website">';
		echo '<h1>' . esc_html__( 'Websites', 'ecommerce-saas-manager' );
		echo ' <a class="page-title-action" href="' . esc_url( self::url( array( 'view' => 'add' ) ) ) . '">' . esc_html__( 'Add Website', 'ecommerce-saas-manager' ) . '</a>';
		echo '</h1>';
		$this->render_notice();

		if ( 'add' === $view ) {
			$this->render_add_form();
		} elseif ( 'detail' === $view ) {
			$this->render_detail( isset( $_GET['store_id'] ) ? absint( $_GET['store_id'] ) : 0 ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		} else {
			$this->render_list();
		}

		echo '</div>';
	}

	/**
	 * All Websites list with status filter views.
	 */
	private function render_list() {
		$views   = $this->status_views();
		$current = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : 'all'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! isset( $views[ $current ] ) ) {
			$current = 'all';
		}
		$search = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		$counts = $this->provisioning->repository()->count_stores_by_status();
		echo '<label class="esm-design-filter-select"><span class="screen-reader-text">' . esc_html__( 'Filter websites', 'ecommerce-saas-manager' ) . '</span>';
		echo '<select id="esm-website-filter" aria-label="' . esc_attr__( 'Filter websites', 'ecommerce-saas-manager' ) . '">';
		$links = array();
		foreach ( $views as $key => $view ) {
			$count = 0;
			if ( 'all' === $key ) {
				$count = array_sum( $counts );
			} else {
				foreach ( $view[1] as $status ) {
					$count += isset( $counts[ $status ] ) ? (int) $counts[ $status ] : 0;
				}
			}
			$links[] = sprintf(
				'<option value="%s"%s>%s (%d)</option>',
				esc_url( self::url( array( 'status' => $key ) ) ),
				$key === $current ? ' selected' : '',
				esc_html( $view[0] ),
				$count
			);
		}
		echo implode( '', $links ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
		echo '</select></label>';

		echo '<form method="get" action="' . esc_url( network_admin_url( 'admin.php' ) ) . '">';
		echo '<input type="hidden" name="page" value="' . esc_attr( self::PAGE_SLUG ) . '" />';
		echo '<input type="hidden" name="status" value="' . esc_attr( $current ) . '" />';
		echo '<p class="search-box"><input type="search" name="s" value="' . esc_attr( $search ) . '" placeholder="' . esc_attr__( 'Search name or subdomain', 'ecommerce-saas-manager' ) . '" /> ';
		submit_button( __( 'Search Websites', 'ecommerce-saas-manager' ), '', '', false );
		echo '</p></form>';

		$result = $this->provisioning->list_stores_for_current_user(
			array(
				'statuses' => $views[ $current ][1],
				'search'   => $search,
				'limit'    => 100,
			)
		);

		echo '<table class="wp-list-table widefat fixed striped">';
		echo '<thead><tr>';
		foreach ( array( 'Website', 'Owner', 'Type / Category', 'URL', 'Plan', 'Status', 'Created', 'Actions' ) as $heading ) {
			echo '<th>' . esc_html( $heading ) . '</th>';
		}
		echo '</tr></thead><tbody>';

		if ( ! $result['stores'] ) {
			echo '<tr><td colspan="8">' . esc_html__( 'No websites found. Use Add Website to generate the first store.', 'ecommerce-saas-manager' ) . '</td></tr>';
		}
		foreach ( $result['stores'] as $store ) {
			$detail = self::url( array( 'view' => 'detail', 'store_id' => $store['id'] ) );
			echo '<tr>';
			echo '<td><strong><a href="' . esc_url( $detail ) . '">' . esc_html( $store['name'] ) . '</a></strong>';
			if ( $store['template_slug'] ) {
				echo '<br /><span class="description">' . esc_html( $store['template_slug'] ) . '</span>';
			}
			echo '</td>';
			echo '<td>' . $this->owner_label( $store['owner_id'] ) . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in helper.
			echo '<td>' . esc_html( trim( (string) $store['website_type'] . ( $store['business_category'] ? ' / ' . $store['business_category'] : '' ) ) ) . '</td>';
			echo '<td><a href="' . esc_url( $store['url'] ) . '" target="_blank" rel="noopener">' . esc_html( $store['subdomain'] ? $store['subdomain'] : $store['url'] ) . '</a></td>';
			echo '<td>' . esc_html( $store['plan_name'] ? $store['plan_name'] : '—' ) . '</td>';
			echo '<td>' . $this->status_label( $store['status'] ) . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in helper.
			echo '<td>' . $this->date_label( $store['created_at'] ) . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in helper.
			echo '<td><a href="' . esc_url( $detail ) . '">' . esc_html__( 'Manage', 'ecommerce-saas-manager' ) . '</a>';
			if ( $store['dashboard_url'] ) {
				echo ' | <a href="' . esc_url( $store['dashboard_url'] ) . '">' . esc_html__( 'Dashboard', 'ecommerce-saas-manager' ) . '</a>';
			}
			echo '</td></tr>';
		}
		echo '</tbody></table>';
	}

	/**
	 * Add Website form.
	 */
	private function render_add_form() {
		$owners        = get_users( array( 'number' => 200, 'orderby' => 'display_name' ) );
		$subscriptions = $this->subscriptions->list_subscriptions( array( 'limit' => 200 ) );
		$types         = $this->website_types->list_types( true );
		$categories    = $this->website_types->list_categories( 0, true );
		$templates     = $this->website_types->list_templates( true );
		$type_names    = array();
		foreach ( $types as $type ) {
			$type_names[ (int) $type->id ] = $type->name;
		}

		echo '<h2>' . esc_html__( 'Add Website', 'ecommerce-saas-manager' ) . '</h2>';
		echo '<p class="description">' . esc_html__( 'Creates the store record and a provisioning job. The category template auto-applies when no template is chosen. Generation runs in the background, or immediately when requested.', 'ecommerce-saas-manager' ) . '</p>';
		echo '<form method="post" action="' . esc_url( self::url() ) . '">';
		wp_nonce_field( 'esm_website_create' );
		echo '<input type="hidden" name="esm_website_action" value="create" />';
		echo '<table class="form-table" role="presentation">';

		$this->select_row( 'owner_id', __( 'Business owner', 'ecommerce-saas-manager' ), $owners, function ( $user ) {
			return array( $user->ID, sprintf( '%s <%s>', $user->display_name, $user->user_email ) );
		} );
		$this->select_row( 'subscription_id', __( 'Subscription (plan)', 'ecommerce-saas-manager' ), $subscriptions, function ( $subscription ) {
			$plan  = $this->plans->get_plan( (int) $subscription->plan_id );
			$owner = get_userdata( (int) $subscription->owner_id );
			return array(
				$subscription->id,
				sprintf(
					'#%d — %s — %s (%s)',
					(int) $subscription->id,
					$owner ? $owner->display_name : '#' . (int) $subscription->owner_id,
					$plan ? $plan->name : __( 'Plan', 'ecommerce-saas-manager' ),
					$subscription->status
				),
			);
		} );
		$this->select_row( 'website_type_id', __( 'Website type', 'ecommerce-saas-manager' ), $types, function ( $type ) {
			return array( $type->id, $type->name );
		}, true );
		$this->select_row( 'business_category_id', __( 'Business category', 'ecommerce-saas-manager' ), $categories, function ( $category ) use ( $type_names ) {
			$prefix = isset( $type_names[ (int) $category->website_type_id ] ) ? $type_names[ (int) $category->website_type_id ] . ' — ' : '';
			return array( $category->id, $prefix . $category->name );
		}, true );
		$this->select_row( 'template_slug', __( 'Template (blank = auto-apply by category)', 'ecommerce-saas-manager' ), $templates, function ( $template ) {
			return array( $template->slug, $template->name . ( ! empty( $template->is_premium ) ? ' (Premium)' : '' ) );
		}, true );
		$color_patterns = array();
		foreach ( ColorPatterns::all() as $pattern_slug => $pattern ) {
			$color_patterns[] = (object) array(
				'slug' => $pattern_slug,
				'name' => $pattern['name'],
			);
		}
		$this->select_row( 'color_pattern', __( 'Color pattern (blank = template colors)', 'ecommerce-saas-manager' ), $color_patterns, function ( $pattern ) {
			return array( $pattern->slug, $pattern->name );
		}, true );

		$this->text_row( 'business_name', __( 'Business name', 'ecommerce-saas-manager' ), true );
		$this->text_row( 'subdomain', __( 'Subdomain (blank = from business name)', 'ecommerce-saas-manager' ) );
		$this->text_row( 'business_email', __( 'Business email', 'ecommerce-saas-manager' ), false, 'email' );
		$this->text_row( 'business_phone', __( 'Business phone', 'ecommerce-saas-manager' ) );
		$this->text_row( 'business_country', __( 'Country code', 'ecommerce-saas-manager' ), false, 'text', 'US' );
		$this->text_row( 'business_city', __( 'City', 'ecommerce-saas-manager' ) );

		echo '<tr><th scope="row">' . esc_html__( 'Sample content', 'ecommerce-saas-manager' ) . '</th><td>';
		echo '<label><input type="checkbox" name="generate_sample_content" value="1" checked /> ' . esc_html__( 'Generate sample categories and published demo products', 'ecommerce-saas-manager' ) . '</label>';
		echo '</td></tr>';
		echo '<tr><th scope="row">' . esc_html__( 'Run now', 'ecommerce-saas-manager' ) . '</th><td>';
		echo '<label><input type="checkbox" name="run_immediately" value="1" /> ' . esc_html__( 'Generate immediately instead of in the background', 'ecommerce-saas-manager' ) . '</label>';
		echo '</td></tr>';
		echo '</table>';
		submit_button( __( 'Create Website', 'ecommerce-saas-manager' ) );
		echo '</form>';
	}

	/**
	 * One select row in the Add Website form.
	 *
	 * @param string   $name Field name.
	 * @param string   $label Label.
	 * @param array    $items Items.
	 * @param callable $formatter Item => {value, label}.
	 * @param bool     $allow_blank Include a blank option.
	 */
	private function select_row( $name, $label, $items, $formatter, $allow_blank = false ) {
		echo '<tr><th scope="row"><label for="esm-' . esc_attr( $name ) . '">' . esc_html( $label ) . '</label></th><td>';
		echo '<select name="' . esc_attr( $name ) . '" id="esm-' . esc_attr( $name ) . '">';
		if ( $allow_blank ) {
			echo '<option value="">' . esc_html__( '— Auto / none —', 'ecommerce-saas-manager' ) . '</option>';
		}
		foreach ( (array) $items as $item ) {
			list( $value, $text ) = call_user_func( $formatter, $item );
			echo '<option value="' . esc_attr( $value ) . '">' . esc_html( $text ) . '</option>';
		}
		echo '</select></td></tr>';
	}

	/**
	 * One text row in the Add Website form.
	 *
	 * @param string $name Field name.
	 * @param string $label Label.
	 * @param bool   $required Required attribute.
	 * @param string $type Input type.
	 * @param string $value Default value.
	 */
	private function text_row( $name, $label, $required = false, $type = 'text', $value = '' ) {
		echo '<tr><th scope="row"><label for="esm-' . esc_attr( $name ) . '">' . esc_html( $label ) . '</label></th><td>';
		echo '<input type="' . esc_attr( $type ) . '" name="' . esc_attr( $name ) . '" id="esm-' . esc_attr( $name ) . '" class="regular-text" value="' . esc_attr( $value ) . '"' . ( $required ? ' required' : '' ) . ' />';
		echo '</td></tr>';
	}

	/**
	 * Website detail: summary, job progress/steps, actions.
	 *
	 * @param int $store_id Store ID.
	 */
	private function render_detail( $store_id ) {
		$store_row = $this->provisioning->repository()->get_store( $store_id );
		if ( ! $store_row ) {
			echo '<p>' . esc_html__( 'Website not found.', 'ecommerce-saas-manager' ) . '</p>';
			return;
		}
		$store = $this->provisioning->format_store( $store_row );
		$job   = $this->provisioning->repository()->get_latest_job_for_store( $store_id );

		echo '<h2>' . esc_html( $store['name'] ) . ' <span class="description">(' . $this->status_label( $store['status'] ) . ')</span></h2>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in helper.
		echo '<table class="form-table" role="presentation">';
		$rows = array(
			__( 'Owner', 'ecommerce-saas-manager' )        => $this->owner_label( $store['owner_id'] ),
			__( 'URL', 'ecommerce-saas-manager' )          => '<a href="' . esc_url( $store['url'] ) . '" target="_blank" rel="noopener">' . esc_html( $store['url'] ) . '</a>',
			__( 'Type / Category', 'ecommerce-saas-manager' ) => esc_html( trim( (string) $store['website_type'] . ( $store['business_category'] ? ' / ' . $store['business_category'] : '' ) ) ),
			__( 'Template', 'ecommerce-saas-manager' )     => esc_html( (string) $store['template_slug'] ),
			__( 'Plan', 'ecommerce-saas-manager' )         => esc_html( $store['plan_name'] ? $store['plan_name'] : '—' ),
			__( 'Site ID', 'ecommerce-saas-manager' )      => esc_html( $store['blog_id'] ? (string) $store['blog_id'] : '—' ),
			__( 'Created', 'ecommerce-saas-manager' )      => $this->date_label( $store['created_at'] ),
			__( 'Published', 'ecommerce-saas-manager' )    => $this->date_label( $store['published_at'] ),
		);
		foreach ( $rows as $label => $value ) {
			echo '<tr><th scope="row">' . esc_html( $label ) . '</th><td>' . $value . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
		}
		echo '</table>';

		echo '<p>';
		echo '<a class="button" href="' . esc_url( $this->provisioning->preview_link( $store_row ) ) . '" target="_blank" rel="noopener">' . esc_html__( 'Signed Preview Link', 'ecommerce-saas-manager' ) . '</a> ';
		if ( $store['dashboard_url'] ) {
			echo '<a class="button" href="' . esc_url( $store['dashboard_url'] ) . '">' . esc_html__( 'Open Dashboard', 'ecommerce-saas-manager' ) . '</a> ';
		}
		echo '<a class="button" href="' . esc_url( self::url() ) . '">' . esc_html__( 'Back to All Websites', 'ecommerce-saas-manager' ) . '</a>';
		echo '</p>';

		if ( $job ) {
			$formatted = $this->provisioning->format_job( $job, true );
			echo '<h3>' . esc_html__( 'Provisioning Job', 'ecommerce-saas-manager' ) . ' #' . esc_html( (string) $formatted['job_id'] ) . ' — ' . $this->status_label( $formatted['status'] ) . '</h3>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in helper.
			echo '<div style="background:#dcdcde;height:18px;max-width:600px;"><div style="background:#0866f5;height:18px;width:' . esc_attr( (string) $formatted['progress'] ) . '%;"></div></div>';
			echo '<p>' . esc_html(
				sprintf(
					/* translators: 1: progress percent, 2: completed steps, 3: total steps, 4: current step. */
					__( '%1$d%% — %2$d of %3$d steps%4$s', 'ecommerce-saas-manager' ),
					$formatted['progress'],
					$formatted['completed_steps'],
					$formatted['total_steps'],
					$formatted['current_step'] ? ' — ' . $formatted['current_step'] : ''
				)
			) . '</p>';
			if ( $formatted['error_message'] ) {
				echo '<div class="notice notice-error"><p>' . esc_html( $formatted['error_message'] ) . '</p></div>';
			}
			echo '<table class="wp-list-table widefat striped"><thead><tr><th>' . esc_html__( 'Step', 'ecommerce-saas-manager' ) . '</th><th>' . esc_html__( 'Status', 'ecommerce-saas-manager' ) . '</th><th>' . esc_html__( 'Attempts', 'ecommerce-saas-manager' ) . '</th><th>' . esc_html__( 'Message', 'ecommerce-saas-manager' ) . '</th></tr></thead><tbody>';
			foreach ( $formatted['steps'] as $step ) {
				echo '<tr><td>' . esc_html( $step['label'] ) . '</td><td>' . $this->status_label( $step['status'] ) . '</td><td>' . esc_html( (string) $step['attempts'] ) . '</td><td>' . esc_html( (string) $step['message'] ) . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- status escaped in helper.
			}
			echo '</tbody></table>';
		} else {
			echo '<p>' . esc_html__( 'No provisioning job yet.', 'ecommerce-saas-manager' ) . '</p>';
		}

		$this->render_actions( $store );
	}

	/**
	 * Action forms for one store.
	 *
	 * @param array $store Formatted store.
	 */
	private function render_actions( $store ) {
		$store_id = (int) $store['id'];
		echo '<h3>' . esc_html__( 'Actions', 'ecommerce-saas-manager' ) . '</h3>';

		// Publish with section 58 confirmations.
		echo '<form method="post" action="' . esc_url( self::url() ) . '" style="margin-bottom:12px;">';
		wp_nonce_field( 'esm_website_publish_' . $store_id );
		echo '<input type="hidden" name="esm_website_action" value="publish" /><input type="hidden" name="store_id" value="' . esc_attr( (string) $store_id ) . '" />';
		$confirmations = array(
			'prices_confirmed'          => __( 'Product prices confirmed', 'ecommerce-saas-manager' ),
			'stock_confirmed'           => __( 'Product stock confirmed', 'ecommerce-saas-manager' ),
			'sample_products_reviewed'  => __( 'Sample products reviewed', 'ecommerce-saas-manager' ),
			'tax_confirmed'             => __( 'Tax configuration confirmed', 'ecommerce-saas-manager' ),
			'legal_reviewed'            => __( 'Legal policies reviewed', 'ecommerce-saas-manager' ),
			'catalog_only'              => __( 'Catalog-only mode (no checkout)', 'ecommerce-saas-manager' ),
		);
		foreach ( $confirmations as $key => $label ) {
			echo '<label style="margin-right:14px;"><input type="checkbox" name="' . esc_attr( $key ) . '" value="1" /> ' . esc_html( $label ) . '</label>';
		}
		echo '<p>';
		submit_button( __( 'Publish Website', 'ecommerce-saas-manager' ), 'primary', '', false );
		echo '</p></form>';

		$buttons = array(
			'unpublish'      => __( 'Unpublish to Preview', 'ecommerce-saas-manager' ),
			'generate'       => __( 'Generate / Retry Now', 'ecommerce-saas-manager' ),
			'remove_samples' => __( 'Remove Sample Products', 'ecommerce-saas-manager' ),
			'suspend'        => __( 'Suspend', 'ecommerce-saas-manager' ),
			'reactivate'     => __( 'Reactivate', 'ecommerce-saas-manager' ),
			'archive'        => __( 'Archive', 'ecommerce-saas-manager' ),
		);
		foreach ( $buttons as $action => $label ) {
			echo '<form method="post" action="' . esc_url( self::url() ) . '" style="display:inline-block;margin-right:8px;">';
			wp_nonce_field( 'esm_website_' . $action . '_' . $store_id );
			echo '<input type="hidden" name="esm_website_action" value="' . esc_attr( $action ) . '" /><input type="hidden" name="store_id" value="' . esc_attr( (string) $store_id ) . '" />';
			submit_button( $label, 'secondary', '', false );
			echo '</form>';
		}

		if ( ! empty( $store['is_soft_deleted'] ) ) {
			echo '<form method="post" action="' . esc_url( self::url() ) . '" style="display:inline-block;margin-right:8px;">';
			wp_nonce_field( 'esm_website_restore_' . $store_id );
			echo '<input type="hidden" name="esm_website_action" value="restore" /><input type="hidden" name="store_id" value="' . esc_attr( (string) $store_id ) . '" />';
			submit_button( __( 'Restore Live', 'ecommerce-saas-manager' ), 'primary', '', false );
			echo '</form>';
		}
		{
			echo '<form method="post" action="' . esc_url( self::url() ) . '" style="margin-top:16px;" onsubmit="return confirm(\'' . esc_js( __( 'Move this website to Draft? Backend site and data are kept and it can be restored live later.', 'ecommerce-saas-manager' ) ) . '\');">';
			wp_nonce_field( 'esm_website_delete_' . $store_id );
			echo '<input type="hidden" name="esm_website_action" value="delete" /><input type="hidden" name="store_id" value="' . esc_attr( (string) $store_id ) . '" />';
			echo '<label><input type="checkbox" name="confirm_delete" value="1" /> ' . esc_html__( 'I understand this moves the website to Draft; its site, products, orders and customers are kept in the backend and can be restored live later.', 'ecommerce-saas-manager' ) . '</label> ';
			submit_button( __( 'Delete (Move to Draft)', 'ecommerce-saas-manager' ), 'delete', '', false );
			echo '</form>';
		}
	}
}
