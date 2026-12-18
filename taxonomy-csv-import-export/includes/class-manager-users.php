<?php
/**
 * Data Manager user list: preview, inline edits, role changes, password reset links,
 * and the read-only check of a user import.
 *
 * @package TaxoCSIE
 */

namespace TaxoCSIE;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ManagerUsers {

	public const NONCE_ACTION = 'taxocsie_manager_users';

	/** Highest number of users one request may change. */
	public const MAX_USERS = 100;

	public static function init(): void {
		$self = new self();
		add_action( 'wp_ajax_taxocsie_users_list', array( $self, 'handle_list' ) );
		add_action( 'wp_ajax_taxocsie_users_save', array( $self, 'handle_save' ) );
		add_action( 'wp_ajax_taxocsie_users_set_role', array( $self, 'handle_set_role' ) );
		add_action( 'wp_ajax_taxocsie_users_reset_password', array( $self, 'handle_reset_password' ) );
		add_action( 'wp_ajax_taxocsie_users_check_import', array( $self, 'handle_check_import' ) );
	}

	/** The screens of the Data Manager that read or change accounts need all of these. */
	public static function can_manage(): bool {
		return current_user_can( 'manage_options' ) && current_user_can( 'list_users' ) && current_user_can( 'edit_users' );
	}

	/** Importing accounts also creates them and sets their roles. */
	public static function can_import(): bool {
		return current_user_can( 'manage_options' ) && current_user_can( 'create_users' ) && current_user_can( 'edit_users' ) && current_user_can( 'promote_users' );
	}

	/** Core screen that asks what happens to the content before it deletes users; empty when this user may not delete. */
	public static function delete_url(): string {
		return current_user_can( 'delete_users' ) && ! is_multisite()
			? add_query_arg( '_wpnonce', wp_create_nonce( 'bulk-users' ), admin_url( 'users.php?action=delete' ) )
			: '';
	}

	/** One page of users, filtered by role and search text. */
	public function handle_list(): void {
		$this->authorize();

		$available = array_keys( wp_roles()->roles );
		$roles     = isset( $_POST['roles'] ) && is_array( $_POST['roles'] ) // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Checked in authorize().
			? array_values( array_intersect( array_filter( wp_unslash( $_POST['roles'] ), 'is_string' ), $available ) ) // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Compared with the registered roles.
			: array();
		$search    = sanitize_text_field( wp_unslash( $_POST['search'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$page      = max( 1, absint( wp_unslash( $_POST['page_number'] ?? 1 ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$per_page  = min( 50, max( 1, absint( wp_unslash( $_POST['per_page'] ?? 10 ) ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing

		$args = array(
			'number'  => $per_page,
			'paged'   => $page,
			'orderby' => 'login',
			'order'   => 'ASC',
		);
		if ( $roles ) {
			$args['role__in'] = $roles;
		}
		if ( '' !== $search ) {
			$args['search']         = '*' . $search . '*';
			$args['search_columns'] = array( 'user_login', 'user_email', 'display_name' );
		}
		$query = new \WP_User_Query( $args );
		$total = (int) $query->get_total();
		$pages = max( 1, (int) ceil( $total / $per_page ) );
		if ( $page > $pages ) {
			$args['paged'] = $pages;
			$page          = $pages;
			$query         = new \WP_User_Query( $args );
		}

		$users  = $query->get_results();
		$counts = $users ? count_many_users_posts( wp_list_pluck( $users, 'ID' ) ) : array();
		$names  = wp_roles()->get_names();
		$rows   = array();
		foreach ( $users as $user ) {
			$labels = array();
			foreach ( $user->roles as $role ) {
				$labels[] = translate_user_role( $names[ $role ] ?? $role );
			}
			$rows[] = array(
				'id'       => (int) $user->ID,
				'login'    => $user->user_login,
				'name'     => $user->display_name,
				'email'    => $user->user_email,
				'roles'    => implode( ', ', $labels ),
				'posts'    => (int) ( $counts[ $user->ID ] ?? 0 ),
				'editable' => current_user_can( 'edit_user', $user->ID ),
			);
		}

		wp_send_json_success(
			array(
				'rows'       => $rows,
				'total'      => $total,
				'page'       => $page,
				'totalPages' => $pages,
			)
		);
	}

	/** Save edited display names and email addresses. */
	public function handle_save(): void {
		$this->authorize();

		$rows = json_decode( (string) wp_unslash( $_POST['users'] ?? '' ), true ); // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- JSON, each value is sanitized below.
		if ( ! is_array( $rows ) || ! $rows || count( $rows ) > self::MAX_USERS ) {
			wp_send_json_error( array( 'message' => __( 'No valid user changes were received.', 'taxonomy-csv-import-export' ) ), 400 );
		}

		$updated = array();
		$errors  = array();
		foreach ( $rows as $row ) {
			$id   = is_array( $row ) ? absint( $row['id'] ?? 0 ) : 0;
			$user = $id ? get_userdata( $id ) : false;
			if ( ! $user ) {
				$errors[ $id ] = __( 'This user no longer exists.', 'taxonomy-csv-import-export' );
				continue;
			}
			if ( ! current_user_can( 'edit_user', $id ) ) {
				$errors[ $id ] = __( 'You cannot edit this user.', 'taxonomy-csv-import-export' );
				continue;
			}
			$name  = sanitize_text_field( is_scalar( $row['name'] ?? null ) ? (string) $row['name'] : '' );
			$email = trim( is_scalar( $row['email'] ?? null ) ? (string) $row['email'] : '' );
			if ( '' === $name || mb_strlen( $name ) > 250 ) {
				$errors[ $id ] = __( 'Enter a name.', 'taxonomy-csv-import-export' );
				continue;
			}
			$changes = array( 'display_name' => wp_slash( $name ) );
			if ( $email !== $user->user_email ) {
				if ( ! is_email( $email ) || sanitize_email( $email ) !== $email ) {
					$errors[ $id ] = __( 'Enter a valid email address.', 'taxonomy-csv-import-export' );
					continue;
				}
				$owner = email_exists( $email );
				if ( $owner && (int) $owner !== $id ) {
					$errors[ $id ] = __( 'Another user already has this email address.', 'taxonomy-csv-import-export' );
					continue;
				}
				$changes['user_email'] = wp_slash( $email );
			}
			$result = wp_update_user( array( 'ID' => $id ) + $changes );
			if ( is_wp_error( $result ) ) {
				$errors[ $id ] = $result->get_error_message();
				continue;
			}
			$updated[] = $id;
		}

		/* translators: %d: number of saved users. */
		$message = sprintf( _n( '%d user saved.', '%d users saved.', count( $updated ), 'taxonomy-csv-import-export' ), count( $updated ) );
		wp_send_json_success(
			array(
				'updated' => $updated,
				'errors'  => (object) $errors,
				'message' => $errors ? $message . ' ' . reset( $errors ) : $message,
			)
		);
	}

	/** Give the selected users one role, replacing the roles they have now. */
	public function handle_set_role(): void {
		$this->authorize();

		$role = sanitize_key( wp_unslash( $_POST['role'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
		if ( ! current_user_can( 'promote_users' ) || ! isset( get_editable_roles()[ $role ] ) ) {
			wp_send_json_error( array( 'message' => __( 'You cannot give users this role.', 'taxonomy-csv-import-export' ) ), 403 );
		}

		$done    = 0;
		$skipped = 0;
		foreach ( $this->requested_users() as $id ) {
			// Changing your own role could lock you out of this screen.
			if ( get_current_user_id() === $id || ! get_userdata( $id ) || ! current_user_can( 'promote_user', $id ) ) {
				++$skipped;
				continue;
			}
			( new \WP_User( $id ) )->set_role( $role );
			++$done;
		}
		/* translators: %d: number of users. */
		$this->send_bulk_result( $done, $skipped, _n( 'Role changed for %d user.', 'Role changed for %d users.', $done, 'taxonomy-csv-import-export' ) );
	}

	/** Email the selected users a link to choose a new password. */
	public function handle_reset_password(): void {
		$this->authorize();

		$done    = 0;
		$skipped = 0;
		foreach ( $this->requested_users() as $id ) {
			$user = get_userdata( $id );
			if ( get_current_user_id() === $id || ! $user || ! current_user_can( 'edit_user', $id ) || true !== retrieve_password( $user->user_login ) ) {
				++$skipped;
				continue;
			}
			++$done;
		}
		/* translators: %d: number of users. */
		$this->send_bulk_result( $done, $skipped, _n( 'Password reset email sent to %d user.', 'Password reset email sent to %d users.', $done, 'taxonomy-csv-import-export' ) );
	}

	/** Say what a user import would do. Read-only, and never returns values from the file. */
	public function handle_check_import(): void {
		check_ajax_referer( 'taxocsie_import_users_nonce', 'taxocsie_nonce' );
		if ( ! self::can_import() ) {
			wp_send_json_error( array( 'message' => __( 'You cannot import users.', 'taxonomy-csv-import-export' ) ), 403 );
		}

		$format = sanitize_key( wp_unslash( $_POST['user_format'] ?? 'csv' ) );
		$file   = UserFormats::uploaded_file( 'taxocsie_import_file', $format );
		if ( false === $file ) {
			wp_send_json_error( array( 'message' => __( 'The file could not be checked.', 'taxonomy-csv-import-export' ) ), 400 );
		}
		$rows = UserFormats::read( $file, $format, UserFormats::submitted_mapping() );
		if ( is_wp_error( $rows ) ) {
			wp_send_json_error( array( 'message' => $rows->get_error_message() ), 400 );
		}
		wp_send_json_success( UserFormats::check( $rows ) );
	}

	private function authorize(): void {
		check_ajax_referer( self::NONCE_ACTION, 'nonce' );
		if ( ! self::can_manage() ) {
			wp_send_json_error( array( 'message' => __( 'You cannot manage users.', 'taxonomy-csv-import-export' ) ), 403 );
		}
	}

	/**
	 * Selected user IDs. Ends the request when there are none or too many.
	 *
	 * @return int[]
	 */
	private function requested_users(): array {
		$ids = isset( $_POST['user_ids'] ) && is_array( $_POST['user_ids'] ) // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Checked in authorize().
			? array_values( array_unique( array_filter( array_map( 'absint', wp_unslash( $_POST['user_ids'] ) ) ) ) ) // phpcs:ignore WordPress.Security.NonceVerification.Missing
			: array();
		if ( ! $ids || count( $ids ) > self::MAX_USERS ) {
			/* translators: %d: maximum number of users. */
			wp_send_json_error( array( 'message' => sprintf( __( 'Select between 1 and %d users.', 'taxonomy-csv-import-export' ), self::MAX_USERS ) ), 400 );
		}
		return $ids;
	}

	private function send_bulk_result( int $done, int $skipped, string $template ): void {
		$message = sprintf( $template, $done );
		if ( $skipped ) {
			/* translators: %d: number of users. */
			$message .= ' ' . sprintf( __( 'Skipped: %d (your own account, or no permission).', 'taxonomy-csv-import-export' ), $skipped );
		}
		wp_send_json_success(
			array(
				'done'    => $done,
				'skipped' => $skipped,
				'message' => $message,
			)
		);
	}
}
