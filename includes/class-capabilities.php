<?php
/**
 * Custom capabilities.
 *
 * @package AI_Customer_Experience
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers and resolves plugin capabilities.
 *
 * - aicxa_manage:             settings, content scanner, knowledge base.
 * - aicxa_view_conversations: visitors, leads, conversations, analytics.
 * - aicxa_export:             data exports.
 *
 * Administrators get all three on activation. Any user with manage_options
 * is also granted them at runtime so a role reset cannot lock admins out.
 */
final class AICXA_Capabilities {

	const MANAGE = 'aicxa_manage';
	const VIEW   = 'aicxa_view_conversations';
	const EXPORT = 'aicxa_export';

	/**
	 * All plugin capabilities.
	 *
	 * @return string[]
	 */
	public static function all() {
		return array( self::MANAGE, self::VIEW, self::EXPORT );
	}

	/**
	 * Adds capabilities to the administrator role.
	 *
	 * @return void
	 */
	public static function add() {
		$role = get_role( 'administrator' );
		if ( ! $role ) {
			return;
		}
		foreach ( self::all() as $cap ) {
			$role->add_cap( $cap );
		}
	}

	/**
	 * Removes capabilities from every role.
	 *
	 * @return void
	 */
	public static function remove() {
		$roles = wp_roles();
		foreach ( array_keys( $roles->roles ) as $role_name ) {
			$role = get_role( $role_name );
			if ( ! $role ) {
				continue;
			}
			foreach ( self::all() as $cap ) {
				$role->remove_cap( $cap );
			}
		}
	}

	/**
	 * Grants plugin capabilities to users who can manage options.
	 *
	 * @param bool[] $allcaps All capabilities of the user.
	 * @return bool[]
	 */
	public static function grant_to_option_managers( $allcaps ) {
		if ( ! empty( $allcaps['manage_options'] ) ) {
			foreach ( self::all() as $cap ) {
				$allcaps[ $cap ] = true;
			}
		}
		return $allcaps;
	}
}
