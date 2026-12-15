<?php
use Phinx\Migration\AbstractMigration;

/**
 * Copy into your app's migrations folder (rename the timestamp to now), then run
 * vendor/bin/phinx migrate. One row for each sign-in link that hasn't been used. Times are UTC.
 */
final class CreateSignInLinks extends AbstractMigration
{
	public function change(): void
	{
		$this->table('sign_in_links')
			->addColumn('email', 'string', ['limit' => 254])
			//Who asked for it, for the hourly limit
			->addColumn('ip_address', 'string', ['limit' => 45, 'null' => true])
			//SHA-256 of the token: the token itself is only in the email
			->addColumn('token_hash', 'char', ['limit' => 64])
			->addColumn('expires_at', 'datetime')
			->addColumn('created_at', 'datetime')
			->addIndex(['token_hash'], ['unique' => true])
			->addIndex(['email', 'created_at'])
			->addIndex(['ip_address', 'created_at'])
			->addIndex(['created_at'])
			->create();
	}
}
