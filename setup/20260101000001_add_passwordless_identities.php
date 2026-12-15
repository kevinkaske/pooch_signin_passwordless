<?php
use Phinx\Migration\AbstractMigration;
use PoochPasswordless\Links;

/**
 * Only for apps that used pooch_passwordless 0.1: gives every existing user with an email address
 * a pooch_signin identity, so their sign-in links keep opening the account they have now. Copy
 * into your app's migrations folder with a timestamp after the signin_identities migration's,
 * change the names below if yours differ, then run vendor/bin/phinx migrate.
 *
 * Two users can have the same address apart from capitals and spaces. Only one can have its
 * identity: the one 0.1's example controller signed in. The others are listed, and left alone.
 */
final class AddPasswordlessIdentities extends AbstractMigration
{
	private const USERS = 'users';
	private const USERS_EMAIL = 'email';
	private const IDENTITIES = 'signin_identities';
	private const IDENTITIES_USER = 'user_id';

	public function up(): void
	{
		$users = [];
		$invalid = [];
		$lastId = 0;
		do {
			$rows = $this->fetchAll(sprintf('SELECT id, `%s` AS email FROM `%s` WHERE id > %d ORDER BY id LIMIT 1000', self::USERS_EMAIL, self::USERS, $lastId));
			foreach ($rows as $row) {
				$lastId = (int) $row['id'];
				if (trim((string) $row['email']) === '') {
					continue;
				}
				//The same form links use, so the two always match
				$email = Links::validEmail($row['email']);
				if ($email === null) {
					$invalid[] = $lastId;
				} else {
					$users[$email][] = $lastId;
				}
			}
		} while ($rows !== []);

		$existing = [];
		foreach ($this->fetchAll(sprintf("SELECT subject, `%s` AS user_id FROM `%s` WHERE method = 'passwordless'", self::IDENTITIES_USER, self::IDENTITIES)) as $row) {
			$existing[$row['subject']] = (int) $row['user_id'];
		}

		$new = [];
		foreach ($users as $email => $ids) {
			$owner = $existing[$email] ?? null;
			if ($owner === null) {
				$owner = count($ids) === 1 ? $ids[0] : $this->signedInBefore((string) $email, $ids);
				$new[] = [$owner, $email];
			}
			$others = array_diff($ids, [$owner]);
			if ($others !== []) {
				$this->say("{$email} signs in to user {$owner}. No email sign-in for the others with that address: user ".implode(', ', $others).'.');
			}
		}
		foreach (array_chunk($new, 500) as $chunk) {
			$values = [];
			foreach ($chunk as [$id, $email]) {
				array_push($values, $id, $email, $email);
			}
			$this->execute(sprintf('INSERT INTO `%s` (`%s`, method, subject, email, email_verified, created_at) VALUES ', self::IDENTITIES, self::IDENTITIES_USER)
				.implode(', ', array_fill(0, count($chunk), "(?, 'passwordless', ?, ?, 1, UTC_TIMESTAMP(6))")), $values);
		}
		if ($invalid !== []) {
			$this->say('Skipped, because what they have isn\'t an email address: user '.implode(', ', $invalid).'.');
		}
		$this->say('Added email sign-in for '.count($new).' users.');
	}

	/** Removes the ones nobody has signed in with since: pooch_signin sets last_used_at on the rest */
	public function down(): void
	{
		$this->execute(sprintf("DELETE FROM `%s` WHERE method = 'passwordless' AND last_used_at IS NULL", self::IDENTITIES));
	}

	/** Which of these users 0.1 found by this address, or the first if it wouldn't have found any */
	private function signedInBefore(string $email, array $ids): int
	{
		$row = $this->query(sprintf('SELECT id FROM `%s` WHERE `%s` = ? AND id IN (%s) ORDER BY id LIMIT 1', self::USERS, self::USERS_EMAIL, implode(', ', $ids)), [$email])->fetch();
		return $row ? (int) $row['id'] : $ids[0];
	}

	private function say(string $message): void
	{
		$this->getOutput()?->writeln(' -- '.$message);
	}
}
