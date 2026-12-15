<?php
declare(strict_types=1);

namespace PoochPasswordless;

use InvalidArgumentException;

/**
 * Reads $config['passwordless'] and fills in defaults. Every setting is optional.
 *
 *   $config['passwordless'] = array(
 *       'link_minutes'  => 30,
 *       'after_sign_in' => '/account',
 *   );
 */
final class Settings
{
	private const DEFAULTS = [
		// The table sign-in links are kept in
		'table' => 'sign_in_links',
		// How long a link works for
		'link_minutes' => 30,
		// Links that can be asked for in an hour: for one email address, and by one IP address
		// across every email. 0 for no limit.
		'links_per_hour' => 3,
		'links_per_ip_per_hour' => 10,
		// $_SESSION key that holds the signed-in user's id
		'session_key' => 'user_id',
		// Paths in your app, without the folder it's served from
		'login_path' => '/auth/login',
		'verify_path' => '/auth/verify',
		'after_sign_in' => '/',
		'after_sign_out' => '/',
	];

	/** @return array<string,mixed> */
	public static function fromConfig(array $config): array
	{
		$settings = array_merge(self::DEFAULTS, is_array($config['passwordless'] ?? null) ? $config['passwordless'] : []);
		if (!is_string($settings['table']) || !preg_match('/^[A-Za-z_][A-Za-z0-9_]{0,63}$/D', $settings['table'])) {
			throw new InvalidArgumentException('passwordless table must be a plain table name.');
		}
		if (!is_int($settings['link_minutes']) || $settings['link_minutes'] < 1 || $settings['link_minutes'] > 1440) {
			throw new InvalidArgumentException('passwordless link_minutes must be a whole number from 1 to 1440 (a day).');
		}
		foreach (['links_per_hour', 'links_per_ip_per_hour'] as $name) {
			if (!is_int($settings[$name]) || $settings[$name] < 0) {
				throw new InvalidArgumentException("passwordless {$name} must be a whole number, or 0 for no limit.");
			}
		}
		if (!is_string($settings['session_key']) || $settings['session_key'] === '') {
			throw new InvalidArgumentException('passwordless session_key must be a name.');
		}
		foreach (['login_path', 'verify_path', 'after_sign_in', 'after_sign_out'] as $name) {
			if (ReturnPath::safe($settings[$name], '') === '') {
				throw new InvalidArgumentException("passwordless {$name} must be a path in your app, such as '/account'.");
			}
		}
		return $settings;
	}
}
