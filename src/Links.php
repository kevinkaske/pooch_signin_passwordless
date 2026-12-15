<?php
declare(strict_types=1);

namespace PoochPasswordless;

use InvalidArgumentException;
use MysqliDb;
use RuntimeException;

/**
 * One-time sign-in links. Each is a random token sent to an email address; whoever has the
 * token can read that address's email, so using it proves the address is theirs. Only a hash
 * of the token is stored.
 *
 *   $links = new PoochPasswordless\Links($db, $config);
 *   $token = $links->create('pat@example.com', $_SERVER['REMOTE_ADDR']);
 *   // email them appUrl('/auth/verify/'.$token), and when they confirm:
 *   $email = $links->consume($token);
 */
final class Links
{
	/** @var array<string,mixed> */
	private array $settings;

	public function __construct(private MysqliDb $db, array $config = [])
	{
		$this->settings = Settings::fromConfig($config);
	}

	/** An email address the way links store it: trimmed and in lower case. */
	public static function normalizeEmail(string $email): string
	{
		return mb_strtolower(trim($email), 'UTF-8');
	}

	/** The normalized address from a form field, or null if it isn't an email address. */
	public static function validEmail(mixed $input): ?string
	{
		$email = is_string($input) ? self::normalizeEmail($input) : '';
		return filter_var($email, FILTER_VALIDATE_EMAIL) === false ? null : $email;
	}

	/**
	 * A new link's token for this address, or null when too many were asked for in the last
	 * hour, for the address or by $ip. Pass the visitor's IP address, so one visitor can't have
	 * your app email any number of people. The token isn't stored, so it can't be read back.
	 */
	public function create(string $email, ?string $ip = null): ?string
	{
		$email = self::validEmail($email) ?? throw new InvalidArgumentException('Not an email address.');
		$ip = $ip === null || $ip === '' ? null : mb_substr($ip, 0, 45, 'UTF-8');

		// One at a time: requests sent together would otherwise all be counted before any is saved
		$lock = 'pooch_passwordless_'.md5($this->databaseName().'.'.$this->settings['table']);
		if ((int) $this->value('SELECT GET_LOCK(?, 5)', [$lock]) !== 1) {
			return null;
		}
		try {
			if ($this->tooMany('email', $email, $this->settings['links_per_hour'])
				|| ($ip !== null && $this->tooMany('ip_address', $ip, $this->settings['links_per_ip_per_hour']))) {
				return null;
			}
			$token = bin2hex(random_bytes(32));
			$saved = $this->db->insert($this->settings['table'], [
				'email' => $email,
				'ip_address' => $ip,
				'token_hash' => hash('sha256', $token),
				'expires_at' => gmdate('Y-m-d H:i:s', time() + 60 * $this->settings['link_minutes']),
				'created_at' => gmdate('Y-m-d H:i:s'),
			]);
			if (!$saved) {
				throw new RuntimeException('Could not save the sign-in link: '.$this->db->getLastError());
			}
			return $token;
		} finally {
			$this->value('SELECT RELEASE_LOCK(?)', [$lock]);
		}
	}

	/**
	 * The address a token would sign in, without using it up, or null if it's wrong, expired or
	 * already used. For the page that asks someone to confirm.
	 */
	public function email(mixed $token): ?string
	{
		if (!is_string($token) || preg_match('/^[a-f0-9]{64}$/D', $token) !== 1) {
			return null;
		}
		$this->db->where('token_hash', hash('sha256', $token));
		$this->db->where('expires_at', gmdate('Y-m-d H:i:s'), '>');
		$email = $this->db->getValue($this->settings['table'], 'email');
		return is_string($email) ? $email : null;
	}

	/**
	 * Uses up a token and returns the address it proves, or null if it's wrong, expired or
	 * already used. Every other link for that address stops working too.
	 */
	public function consume(mixed $token): ?string
	{
		$email = $this->email($token);
		if ($email === null) {
			return null;
		}
		// Two tabs can get here with the same link: only the one that deletes its row signs in
		$this->db->where('token_hash', hash('sha256', $token));
		$this->db->delete($this->settings['table']);
		if ($this->db->count !== 1) {
			return null;
		}
		$this->forget($email);
		return $email;
	}

	/** Stops every link for an address, such as when its account is deleted or its email changes. */
	public function forget(string $email): void
	{
		$this->db->where('email', self::normalizeEmail($email));
		$this->db->delete($this->settings['table']);
	}

	/** Deletes links made over a day ago, which have all expired. Returns how many. */
	public function prune(): int
	{
		// Not sooner: the last hour of links counts towards the limits, and a link can last a day
		$this->db->where('created_at', gmdate('Y-m-d H:i:s', time() - 86400), '<');
		$this->db->delete($this->settings['table']);
		return max(0, (int) $this->db->count);
	}

	private function tooMany(string $column, string $value, int $limit): bool
	{
		if ($limit === 0) {
			return false;
		}
		$this->db->where($column, $value);
		$this->db->where('created_at', gmdate('Y-m-d H:i:s', time() - 3600), '>=');
		return (int) $this->db->getValue($this->settings['table'], 'COUNT(*)') >= $limit;
	}

	private function databaseName(): string
	{
		return (string) $this->value('SELECT DATABASE()');
	}

	/** @param list<mixed> $values */
	private function value(string $sql, array $values = []): mixed
	{
		$rows = $this->db->rawQuery($sql, $values === [] ? null : $values);
		return $rows ? reset($rows[0]) : null;
	}
}
