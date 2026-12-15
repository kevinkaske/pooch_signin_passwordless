<?php
declare(strict_types=1);

namespace PoochPasswordless\Tests;

use MysqliDb;
use Phinx\Config\Config;
use Phinx\Migration\Manager;
use PHPUnit\Framework\TestCase;
use PoochSignin\Identities;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;

/** setup/'s migration for apps that used 0.1, run by Phinx */
final class MigrationTest extends TestCase
{
	private const FILE = '20260101000001_add_passwordless_identities.php';
	private MysqliDb $db;
	private string $folder;

	protected function setUp(): void
	{
		$this->db = TestDatabase::create() ?? self::markTestSkipped('MySQL is not available.');
		$this->db->rawQuery('DROP TABLE IF EXISTS phinxlog');
		$this->folder = sys_get_temp_dir().'/pooch_passwordless_'.bin2hex(random_bytes(6));
		mkdir($this->folder);
		// Required rather than copied, so Phinx running it twice doesn't declare the class twice
		file_put_contents($this->folder.'/'.self::FILE, '<?php require_once '.var_export(dirname(__DIR__).'/setup/'.self::FILE, true).';');
	}

	protected function tearDown(): void
	{
		if (isset($this->folder)) {
			unlink($this->folder.'/'.self::FILE);
			rmdir($this->folder);
			$this->db->rawQuery('DROP TABLE IF EXISTS phinxlog');
		}
	}

	private function phinx(string $command): string
	{
		[$host, $user, $pass] = TestDatabase::login();
		$output = new BufferedOutput();
		$manager = new Manager(new Config([
			'paths' => ['migrations' => $this->folder],
			'environments' => ['default_migration_table' => 'phinxlog', 'test' => [
				'adapter' => 'mysql', 'host' => $host, 'user' => $user, 'pass' => $pass, 'name' => TestDatabase::NAME, 'charset' => 'utf8mb4',
			]],
		]), new ArrayInput([]), $output);
		$command === 'up' ? $manager->migrate('test') : $manager->rollback('test', 0);
		$manager->getEnvironment('test')->getAdapter()->disconnect();
		return $output->fetch();
	}

	private function user(?string $email): int
	{
		return (int) $this->db->insert('users', ['email' => $email]);
	}

	/** @return array<string,int> user ids by subject */
	private function identities(): array
	{
		return array_column($this->db->rawQuery('SELECT subject, user_id FROM signin_identities ORDER BY id'), 'user_id', 'subject');
	}

	public function testEveryoneKeepsTheirAccount(): void
	{
		$pat = $this->user('pat@example.com');
		$sam = $this->user(' Sam@Example.com ');
		$this->user(null);
		$this->user('');
		$bad = $this->user('not an address');
		$output = $this->phinx('up');

		self::assertSame(['pat@example.com' => $pat, 'sam@example.com' => $sam], $this->identities());
		$row = $this->db->where('user_id', $sam)->getOne('signin_identities');
		self::assertSame(['passwordless', 'sam@example.com', 1, null], [$row['method'], $row['email'], (int) $row['email_verified'], $row['last_used_at']]);
		self::assertEqualsWithDelta(time(), strtotime($row['created_at'].' UTC'), 5);
		self::assertStringContainsString('Added email sign-in for 2 users.', $output);
		self::assertStringContainsString("isn't an email address: user {$bad}.", $output);
		self::assertSame($sam, (new Identities($this->db))->userFor('passwordless', 'sam@example.com'));
	}

	public function testAddressesThatDifferOnlyInCaseAreReported(): void
	{
		$first = $this->user('Pat@Example.com');
		$used = $this->user('pat@example.com');
		$sam = $this->user('SAM@example.com');
		$samToo = $this->user('Sam@example.com');
		$output = $this->phinx('up');

		self::assertSame(['pat@example.com' => $used, 'sam@example.com' => $sam], $this->identities(), 'the one 0.1 signed in, or the first');
		self::assertStringContainsString("pat@example.com signs in to user {$used}. No email sign-in for the others with that address: user {$first}.", $output);
		self::assertStringContainsString("sam@example.com signs in to user {$sam}. No email sign-in for the others with that address: user {$samToo}.", $output);
	}

	public function testSignInsThatAlreadyExistAreLeftAlone(): void
	{
		$old = $this->user('pat@example.com');
		$new = $this->user(null);
		$sam = $this->user('sam@example.com');
		(new Identities($this->db))->link($new, 'passwordless', 'pat@example.com', []);
		$output = $this->phinx('up');
		self::assertSame(['pat@example.com' => $new, 'sam@example.com' => $sam], $this->identities());
		self::assertStringContainsString("pat@example.com signs in to user {$new}. No email sign-in for the others with that address: user {$old}.", $output);
	}

	public function testRollingBackKeepsTheOnesInUseAndItCanRunAgain(): void
	{
		$pat = $this->user('pat@example.com');
		$sam = $this->user('sam@example.com');
		$this->phinx('up');
		$identities = new Identities($this->db);
		self::assertSame($pat, $identities->signIn('passwordless', 'pat@example.com', [], fn (): int => self::fail('a new user')));
		$this->phinx('down');
		self::assertSame(['pat@example.com' => $pat], $this->identities());
		$this->phinx('up');
		self::assertSame(['pat@example.com' => $pat, 'sam@example.com' => $sam], $this->identities());
	}

	public function testMoreUsersThanOneBatch(): void
	{
		$values = implode(', ', array_map(fn (int $i): string => "('user{$i}@example.com')", range(1, 2100)));
		$this->db->rawQuery('INSERT INTO users (email) VALUES '.$values);
		self::assertStringContainsString('Added email sign-in for 2100 users.', $this->phinx('up'));
		self::assertCount(2100, $this->identities());
	}
}
