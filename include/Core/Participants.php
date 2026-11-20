<?php
namespace CodeFaeries\AdventCalendar\Core;

// don't call the file directly
if (!defined('ABSPATH')) exit();

/** Visitors identified by an e-mail address, one row per address. Their opener is minus their id. */
class Participants
{
	/** @return string the address trimmed and lower cased, '' when it is not a valid address or exceeds 190 bytes. */
	public static function normalize(string $email): string
	{
		$email = \strtolower(\trim($email));
		// The email column holds 190 bytes: a longer address would be cut on insert and never found again.
		return \strlen($email) <= 190 && \is_email($email) ? $email : '';
	}

	/** The unique key on email settles two requests creating the same address at once.
	 *  @return int the participant id, 0 on an invalid address. */
	public static function findOrCreate(string $email, string $ipHash): int
	{
		$email = self::normalize($email);
		if ('' === $email) {
			return 0;
		}
		$id = self::idByEmail($email);
		if ($id) {
			return $id;
		}

		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$inserted = $wpdb->query($wpdb->prepare(
			"INSERT IGNORE INTO {$wpdb->codefaeriesAdventCalendarParticipants} (email, created_at, ip_hash) VALUES (%s, %s, %s)",
			$email,
			\gmdate('Y-m-d H:i:s'),
			$ipHash
		));
		if (1 === $inserted) {
			return (int) $wpdb->insert_id;
		}
		return self::idByEmail($email);
	}

	/** @return object|null the participant with id, email, user_id, created_at, ip_hash. */
	public static function find(int $id)
	{
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return $wpdb->get_row($wpdb->prepare(
			"SELECT id, email, user_id, created_at, ip_hash FROM {$wpdb->codefaeriesAdventCalendarParticipants} WHERE id = %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$id
		));
	}

	/** @return int the participant id of that address, 0 when unknown or invalid. */
	public static function idByEmail(string $email): int
	{
		$email = self::normalize($email);
		if ('' === $email) {
			return 0;
		}
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return (int) $wpdb->get_var($wpdb->prepare(
			"SELECT id FROM {$wpdb->codefaeriesAdventCalendarParticipants} WHERE email = %s", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$email
		));
	}

	/** Moves the openings of a participant to a user, keeping one opening per box, and remembers the owner.
	 *  Does nothing for an unknown participant, a user id not above 0, or a participant already attached to another user. */
	public static function attachUser(int $participantId, int $userId): void
	{
		if ($userId <= 0) {
			return;
		}
		$participant = self::find($participantId);
		if (!$participant || ($participant->user_id && (int) $participant->user_id !== $userId)) {
			return;
		}

		global $wpdb;
		$openings = $wpdb->codefaeriesAdventCalendarOpenings;
		// The unique key (user, participant, box) skips the boxes the user already opened; what is skipped is dropped.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query($wpdb->prepare("UPDATE IGNORE {$openings} SET user_id = %d, participant_id = 0 WHERE participant_id = %d", $userId, $participantId));
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query($wpdb->prepare("DELETE FROM {$openings} WHERE participant_id = %d", $participantId));
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->update($wpdb->codefaeriesAdventCalendarParticipants, array('user_id' => $userId), array('id' => $participantId), array('%d'), array('%d'));
	}

	/** wp_login: the participant of the cookie and the one holding the user's address join the account. */
	public static function attachOnLogin(string $userLogin, $user): void
	{
		if ($user instanceof \WP_User) {
			self::attachAccount((int) $user->ID, true);
		}
	}

	/** user_register: the cookie participant joins only a self-registration, never an account an administrator creates. */
	public static function attachOnRegister(int $userId): void
	{
		self::attachAccount($userId, 0 === (int) \get_current_user_id());
	}

	private static function attachAccount(int $userId, bool $withCookie): void
	{
		// The participants table does not exist until the updater has run after a plugin update.
		if (\version_compare((string) \get_option('codefaeries_advent_calendar_version', '0'), CODEFAERIES_ADVENT_CALENDAR_VERSION, '<')) {
			return;
		}
		$user = \get_userdata($userId);
		if (!$user) {
			return;
		}
		$cookie = $withCookie ? Opener::fromCookie() : 0;
		if ($cookie < 0) {
			self::attachUser(-$cookie, $userId);
			Opener::forget();
		}
		$byAddress = self::idByEmail((string) $user->user_email);
		if ($byAddress && $byAddress !== -$cookie) {
			self::attachUser($byAddress, $userId);
		}
	}

	public static function count(): int
	{
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->codefaeriesAdventCalendarParticipants}");
	}
}
