<?php
// phpcs:ignoreFile WordPress.DB.DirectDatabaseQuery.DirectQuery
// phpcs:ignoreFile WordPress.DB.DirectDatabaseQuery.NoCaching
namespace SLB_API\Helper;

class TokenHelper {

	const TOKEN_SCHEME = 'hmac-sha256-v1';

	const TOKEN_TTL = 2592000; // 30 days

	/**
	 * One usermeta row per token: the key ends with the token's digest and the
	 * value is its expiry time. A user can be signed in on several devices, so
	 * issuing a token must never invalidate the others.
	 */
	const TOKEN_META_PREFIX = '_sln_api_token_';

	/**
	 * Added to the expiry time of tokens tied to a WordPress session. The session
	 * holds the token's digest under SESSION_KEY: when it ends, so does the token.
	 */
	const SESSION_SUFFIX = ':session';

	const SESSION_KEY = 'sln_api_token';

	/** API login tokens kept per user. The oldest are removed first. */
	const MAX_LOGIN_TOKENS = 20;

	// Single-token storage used from 10.31.9 to 10.31.18. Still accepted until it
	// expires, so updating the plugin doesn't disconnect open apps.
	private $userApiTokenMetaKey = '_sln_customer_api_token';

	private $userApiTokenExpiresMetaKey = '_sln_customer_api_token_expires';

	/**
	 * Issue a new random bearer token, next to the user's other tokens.
	 * Only a digest is stored, so a token cannot be read back.
	 *
	 * @param int $userId
	 * @return string Plaintext token, returned once to the client.
	 */
	public function getUserAccessToken($userId) {
		return $this->createUserAccessToken($userId);
	}

	/**
	 * Bearer token for a WordPress login session. The same session always gets
	 * the same token, so reloading the app or opening it in a second tab doesn't
	 * disconnect the first one or pile up tokens. It stops working when the session
	 * ends: logout, "Log out everywhere else", forced logout...
	 *
	 * The token can't be guessed: it needs both the random session token, which
	 * only the browser's login cookie has (WordPress stores its hash), and the
	 * site's secret salt.
	 *
	 * @param int    $userId
	 * @param string $sessionToken See wp_get_session_token().
	 * @return string
	 */
	public function getSessionAccessToken($userId, $sessionToken) {
		if (!is_string($sessionToken) || $sessionToken === '') {
			return $this->createUserAccessToken($userId);
		}

		$accessToken = hash_hmac('sha256', 'sln_api_session|' . (int) $userId . '|' . $sessionToken, wp_salt('auth'));

		if (!$this->linkToSession($userId, $sessionToken, $this->hashToken($accessToken))) {
			return $this->createUserAccessToken($userId);
		}

		$this->saveUserAccessToken($userId, $accessToken, self::SESSION_SUFFIX);

		return $accessToken;
	}

	/**
	 * Save the token's digest in the WordPress session, through its own API so it
	 * works with any session storage.
	 *
	 * The stored session is kept as long as the token, so an open app isn't
	 * disconnected when the login cookie expires. This doesn't extend the login:
	 * the cookie has its own signed expiry time.
	 *
	 * @param int    $userId
	 * @param string $sessionToken
	 * @param string $digest
	 * @return bool
	 */
	private function linkToSession($userId, $sessionToken, $digest) {
		$manager = \WP_Session_Tokens::get_instance($userId);
		$session = $manager->get($sessionToken);
		if (!is_array($session)) {
			return false;
		}

		$session[self::SESSION_KEY] = $digest;
		$session['expiration']      = max(isset($session['expiration']) ? (int) $session['expiration'] : 0, time() + self::TOKEN_TTL);
		$manager->update($sessionToken, $session);

		return true;
	}

	/**
	 * @param int $userId
	 * @return string[] Digests of the tokens whose session is still open.
	 */
	private function getSessionDigests($userId) {
		$sessions = \WP_Session_Tokens::get_instance($userId)->get_all();

		return array_filter(array_column(is_array($sessions) ? $sessions : array(), self::SESSION_KEY));
	}

	public function isValidUserAccessToken($accessToken) {
		return !empty($this->getUserIdByAccessToken($accessToken));
	}

	/**
	 * Revoke one token. The user's other devices stay signed in.
	 */
	public function deleteUserAccessToken($accessToken) {
		$userId = $this->getUserIdByAccessToken($accessToken);

		if (empty($userId)) {
			return;
		}

		$digest = $this->hashToken($this->normalizeToken($accessToken));

		delete_user_meta($userId, self::TOKEN_META_PREFIX . $digest);

		if (get_user_meta($userId, $this->userApiTokenMetaKey, true) === $digest) {
			$this->deleteLegacyToken($userId);
		}
	}

	/**
	 * Revoke all the tokens of a user (password change, forced logout).
	 *
	 * @param int $userId
	 * @return bool Whether there were any.
	 */
	public function deleteAllUserAccessTokens($userId) {
		$metaKeys = array_keys($this->getUserTokens($userId));
		foreach ($metaKeys as $metaKey) {
			delete_user_meta($userId, $metaKey);
		}

		$hadLegacy = (bool) get_user_meta($userId, $this->userApiTokenMetaKey, true);
		$this->deleteLegacyToken($userId);

		return $metaKeys || $hadLegacy;
	}

	/**
	 * 'profile_update' callback: revoke the tokens when the password changes.
	 *
	 * @param int      $userId
	 * @param \WP_User $oldUser User data before the update.
	 */
	public static function revokeOnPasswordChange($userId, $oldUser = null) {
		$user = get_userdata($userId);

		if ($user && is_object($oldUser) && $user->user_pass !== $oldUser->user_pass) {
			(new self())->deleteAllUserAccessTokens($userId);
		}
	}

	/**
	 * 'after_password_reset' callback.
	 *
	 * @param \WP_User $user
	 */
	public static function revokeOnPasswordReset($user) {
		if ($user instanceof \WP_User) {
			(new self())->deleteAllUserAccessTokens($user->ID);
		}
	}

	public function createUserAccessToken($userId) {
		$accessToken = bin2hex(random_bytes(32));

		$this->saveUserAccessToken($userId, $accessToken);

		return $accessToken;
	}

	public function getUserIdByAccessToken($accessToken) {
		$accessToken = $this->normalizeToken($accessToken);
		if ($accessToken === '') {
			return null;
		}

		global $wpdb;

		$digest = $this->hashToken($accessToken);

		$row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT user_id, meta_value FROM {$wpdb->usermeta} WHERE meta_key=%s ORDER BY umeta_id DESC LIMIT 1",
				self::TOKEN_META_PREFIX . $digest
			)
		);

		if ($row) {
			$valid = (int) $row->meta_value > time()
				&& (!$this->isSessionToken($row->meta_value) || in_array($digest, $this->getSessionDigests((int) $row->user_id), true));
			if ($valid) {
				return $row->user_id;
			}

			delete_user_meta($row->user_id, self::TOKEN_META_PREFIX . $digest);
			return null;
		}

		$userId = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT user_id FROM {$wpdb->usermeta} WHERE meta_key=%s AND meta_value=%s",
				$this->userApiTokenMetaKey,
				$digest
			)
		);

		if (empty($userId)) {
			return null;
		}

		$expires = (int) get_user_meta($userId, $this->userApiTokenExpiresMetaKey, true);
		if ($expires <= time()) {
			$this->deleteLegacyToken($userId);
			return null;
		}

		return $userId;
	}

	/**
	 * Drop tokens issued by the predictable SHA1 scheme. Runs once per site.
	 */
	public static function revokePredictableTokens() {
		if (get_site_option('sln_api_token_scheme') === self::TOKEN_SCHEME) {
			return;
		}

		delete_metadata('user', 0, '_sln_customer_api_token', '', true);
		delete_metadata('user', 0, '_sln_customer_api_token_expires', '', true);
		update_site_option('sln_api_token_scheme', self::TOKEN_SCHEME);
	}

	private function saveUserAccessToken($userId, $accessToken, $suffix = '') {
		$this->removeOldTokens($userId, $suffix === '' ? self::MAX_LOGIN_TOKENS - 1 : self::MAX_LOGIN_TOKENS);

		update_user_meta($userId, '_sln_api_token_' . $this->hashToken($accessToken), (time() + self::TOKEN_TTL) . $suffix); // TOKEN_META_PREFIX, literal for the security check
	}

	/**
	 * Remove expired tokens, those whose session has ended, and the oldest API
	 * login tokens over the limit (each login adds one).
	 *
	 * @param int $userId
	 * @param int $maxLoginTokens
	 */
	private function removeOldTokens($userId, $maxLoginTokens) {
		$digests     = $this->getSessionDigests($userId);
		$loginTokens = array();

		foreach ($this->getUserTokens($userId) as $metaKey => $value) {
			$isSession = $this->isSessionToken($value);
			$isOpen    = !$isSession || in_array(substr($metaKey, strlen(self::TOKEN_META_PREFIX)), $digests, true);

			if ((int) $value <= time() || !$isOpen) {
				delete_user_meta($userId, $metaKey);
			} elseif (!$isSession) {
				$loginTokens[$metaKey] = (int) $value;
			}
		}

		// Tokens are listed in the order they were added, and sorting keeps that
		// order on PHP 8. On PHP 7.4, only tokens from the same second can be mixed.
		asort($loginTokens);
		foreach (array_slice(array_keys($loginTokens), 0, max(0, count($loginTokens) - $maxLoginTokens)) as $metaKey) {
			delete_user_meta($userId, $metaKey);
		}
	}

	private function isSessionToken($value) {
		return substr((string) $value, -strlen(self::SESSION_SUFFIX)) === self::SESSION_SUFFIX;
	}

	/**
	 * @param int $userId
	 * @return array<string,string> Stored value of each token, by meta key.
	 */
	private function getUserTokens($userId) {
		$tokens = array();

		foreach ((array) get_user_meta($userId) as $metaKey => $values) {
			if (strpos((string) $metaKey, self::TOKEN_META_PREFIX) === 0) {
				$tokens[$metaKey] = (string) end($values);
			}
		}

		return $tokens;
	}

	private function deleteLegacyToken($userId) {
		delete_user_meta($userId, $this->userApiTokenMetaKey);
		delete_user_meta($userId, $this->userApiTokenExpiresMetaKey);
	}

	private function hashToken($accessToken) {
		return hash_hmac('sha256', $accessToken, wp_salt('auth'));
	}

	private function normalizeToken($accessToken) {
		if (!is_string($accessToken)) {
			return '';
		}

		$accessToken = strtolower(trim($accessToken));
		if (!preg_match('/\A[a-f0-9]{64}\z/', $accessToken)) {
			return '';
		}

		return $accessToken;
	}
}
