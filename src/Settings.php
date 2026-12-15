<?php
declare(strict_types=1);

namespace PoochPasswordless;

use InvalidArgumentException;
use PoochSignin\ReturnPath;

/**
 * Reads $config['passwordless'] and fills in defaults. Every setting is optional. Who is signed
 * in, and where people go before and after, are pooch_signin's settings ($config['signin']).
 *
 *   $config['passwordless'] = array(
 *       'link_minutes' => 30,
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
		// The page emailed links go to, without the folder your app is served from
		'verify_path' => '/passwordless/verify',
	];

	// Settings from 0.1 that pooch_signin has now, under the same names
	private const MOVED = ['session_key', 'login_path', 'after_sign_in', 'after_sign_out'];

	/** @return array<string,mixed> */
	public static function fromConfig(array $config): array
	{
		$given = is_array($config['passwordless'] ?? null) ? $config['passwordless'] : [];
		// Ignoring these would quietly change who is signed in, or where they're sent
		$moved = array_intersect(self::MOVED, array_keys($given));
		if ($moved !== []) {
			throw new InvalidArgumentException('Move these from $config[\'passwordless\'] to $config[\'signin\']: '.implode(', ', $moved).'.');
		}
		$settings = array_merge(self::DEFAULTS, $given);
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
		if (ReturnPath::safe($settings['verify_path'], '') === '' || strpbrk($settings['verify_path'], '?#') !== false) {
			throw new InvalidArgumentException("passwordless verify_path must be a path in your app, such as '/passwordless/verify'.");
		}
		return $settings;
	}
}
