<?php
namespace CodeFaeries\AdventCalendar\Core;

// don't call the file directly
if (!defined('ABSPATH')) exit();

/** Registers the plugin's personal data with the WordPress export, erasure and privacy policy tools. */
class Privacy
{
	const GROUP_PARTICIPANT = 'codefaeries_advent_calendar_participant';
	const GROUP_ACCOUNT = 'codefaeries_advent_calendar_account';
	const TOOL_ID = 'lws-advent-calendar';

	public static function register(): void
	{
		\add_filter('wp_privacy_personal_data_exporters', array(self::class, 'registerExporter'));
		\add_filter('wp_privacy_personal_data_erasers', array(self::class, 'registerEraser'));
		\add_action('admin_init', array(self::class, 'addPolicyContent'));
	}

	public static function registerExporter(array $exporters): array
	{
		$exporters[self::TOOL_ID] = array(
			'exporter_friendly_name' => \__('Advent calendar', 'lws-advent-calendar'),
			'callback'               => array(self::class, 'export'),
		);
		return $exporters;
	}

	public static function registerEraser(array $erasers): array
	{
		$erasers[self::TOOL_ID] = array(
			'eraser_friendly_name' => \__('Advent calendar', 'lws-advent-calendar'),
			'callback'             => array(self::class, 'erase'),
		);
		return $erasers;
	}

	public static function addPolicyContent(): void
	{
		if (\function_exists('wp_add_privacy_policy_content')) {
			\wp_add_privacy_policy_content(\__('My Christmas Advent Calendar for WooCommerce', 'lws-advent-calendar'), self::policyText());
		}
	}

	public static function policyText(): string
	{
		return \wp_kses_post(
			'<p class="privacy-policy-tutorial">' . \__('Suggested text, adapt it to your shop.', 'lws-advent-calendar') . '</p>'
			. '<p>' . \__('When the advent calendar opens by e-mail, we store the e-mail address a visitor types, the boxes they open and when they open them. We also set a cookie holding a signed identifier, which contains no personal data and lasts 60 days, and we keep a keyed hash of the visitor\'s IP address, used only to limit abuse. When a visitor later logs in to or creates an account, the boxes they opened are linked to that account. Nothing is sent to a third party.', 'lws-advent-calendar') . '</p>'
			. '<p>' . \__('For a logged-in customer, we store which boxes the account opened and when.', 'lws-advent-calendar') . '</p>'
		);
	}

	/** @param string $email The address the export is asked for.
	 *  @param int $page Unused: everything is exported in one page.
	 *  @return array{data: array, done: bool} */
	public static function export($email, $page = 1): array
	{
		$data = array();
		$email = Participants::normalize((string) $email);
		$participantId = Participants::idByEmail($email);
		$participant = $participantId ? Participants::find($participantId) : null;
		if ($participant) {
			$data[] = array(
				'group_id'    => self::GROUP_PARTICIPANT,
				'group_label' => \__('Advent calendar participant', 'lws-advent-calendar'),
				'item_id'     => 'advent-calendar-participant-' . $participantId,
				'data'        => array(
					array('name' => \__('Email address', 'lws-advent-calendar'), 'value' => (string) $participant->email),
					array('name' => \__('Registered on', 'lws-advent-calendar'), 'value' => (string) $participant->created_at),
					array('name' => \__('IP address hash', 'lws-advent-calendar'), 'value' => (string) $participant->ip_hash),
				),
			);
			$data = \array_merge($data, self::openingItems('participant_id', $participantId, self::GROUP_PARTICIPANT, \__('Advent calendar participant', 'lws-advent-calendar'), 'participant'));
		}
		$userId = self::userId($email);
		if ($userId) {
			$data = \array_merge($data, self::openingItems('user_id', $userId, self::GROUP_ACCOUNT, \__('Advent calendar account', 'lws-advent-calendar'), 'account'));
		}
		return array('data' => $data, 'done' => true);
	}

	/** @param string $email The address the erasure is asked for.
	 *  @param int $page Unused: everything is erased in one page.
	 *  @return array{items_removed: bool, items_retained: bool, messages: array, done: bool} */
	public static function erase($email, $page = 1): array
	{
		global $wpdb;
		$removed = 0;
		$email = Participants::normalize((string) $email);
		$participantId = Participants::idByEmail($email);
		$userId = self::userId($email);

		if ($participantId) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$removed += (int) $wpdb->delete($wpdb->codefaeriesAdventCalendarOpenings, array('participant_id' => $participantId, 'user_id' => 0), array('%d', '%d'));
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$removed += (int) $wpdb->delete($wpdb->codefaeriesAdventCalendarParticipants, array('id' => $participantId), array('%d'));
		}
		if ($userId) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$removed += (int) $wpdb->delete($wpdb->codefaeriesAdventCalendarOpenings, array('user_id' => $userId), array('%d'));
		}

		return array('items_removed' => $removed > 0, 'items_retained' => false, 'messages' => array(), 'done' => true);
	}

	/** A request for an address reaches that address's own account and participant, never an account the participant
	 *  was attached to under another address.
	 *  @return int the id of the WordPress user holding that address, 0 when there is none. */
	private static function userId(string $email): int
	{
		if ('' === $email) {
			return 0;
		}
		$user = \get_user_by('email', $email);
		return $user ? (int) $user->ID : 0;
	}

	/** One export item per opening of the given opener column.
	 *  @return array[] */
	private static function openingItems(string $column, int $id, string $groupId, string $groupLabel, string $slug): array
	{
		global $wpdb;
		$extra = \esc_sql('participant_id' === $column ? ' AND user_id = 0' : '');
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = $wpdb->get_results($wpdb->prepare(
			"SELECT o.id, o.opened_at, b.label FROM {$wpdb->codefaeriesAdventCalendarOpenings} o LEFT JOIN {$wpdb->codefaeriesAdventCalendarBoxes} b ON b.id = o.box_id WHERE o." . \esc_sql($column) . " = %d{$extra} ORDER BY o.opened_at, o.id", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$id
		));
		$items = array();
		foreach ((array) $rows as $row) {
			$items[] = array(
				'group_id'    => $groupId,
				'group_label' => $groupLabel,
				'item_id'     => 'advent-calendar-' . $slug . '-opening-' . $row->id,
				'data'        => array(
					array('name' => \__('Box opened', 'lws-advent-calendar'), 'value' => (string) $row->label),
					array('name' => \__('Opened on', 'lws-advent-calendar'), 'value' => (string) $row->opened_at),
				),
			);
		}
		return $items;
	}
}
