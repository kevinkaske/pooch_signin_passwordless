<?php
declare(strict_types=1);

namespace PoochPasswordless\Tests;

use InvalidArgumentException;
use MysqliDb;
use PHPUnit\Framework\TestCase;
use PoochPasswordless\Links;

final class LinksTest extends TestCase
{
	private static ?MysqliDb $db = null;

	public static function setUpBeforeClass(): void
	{
		self::$db = TestDatabase::create() ?? self::markTestSkipped('MySQL is not available.');
	}

	protected function setUp(): void
	{
		self::$db->rawQuery('DELETE FROM sign_in_links');
	}

	private function links(array $settings = []): Links
	{
		return new Links(self::$db, ['passwordless' => $settings]);
	}

	private function stored(): int
	{
		return (int) self::$db->getValue('sign_in_links', 'COUNT(*)');
	}

	public function testALinkWorksOnce(): void
	{
		$token = $this->links()->create(' PAT@Example.com ', '10.0.0.1');
		self::assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $token);
		self::assertSame('pat@example.com', $this->links()->email($token));
		self::assertSame('pat@example.com', $this->links()->email($token), 'looking doesn\'t use it up');
		self::assertSame('pat@example.com', $this->links()->consume($token));
		self::assertNull($this->links()->email($token));
		self::assertNull($this->links()->consume($token));
	}

	public function testOnlyTheTokensHashIsStored(): void
	{
		$token = $this->links()->create('pat@example.com', '10.0.0.1');
		$row = self::$db->getOne('sign_in_links');
		self::assertSame(hash('sha256', $token), $row['token_hash']);
		self::assertStringNotContainsString($token, implode(' ', $row));
		self::assertNull($this->links()->consume($row['token_hash']), 'the hash isn\'t a token');
	}

	public function testUsingALinkStopsTheAddressesOthers(): void
	{
		$first = $this->links()->create('pat@example.com');
		$second = $this->links()->create('pat@example.com');
		$other = $this->links()->create('sam@example.com');
		self::assertSame('pat@example.com', $this->links()->consume($second));
		self::assertNull($this->links()->consume($first));
		self::assertSame('sam@example.com', $this->links()->consume($other));
	}

	public function testLinksExpire(): void
	{
		$token = $this->links(['link_minutes' => 5])->create('pat@example.com');
		$left = strtotime(self::$db->getValue('sign_in_links', 'expires_at').' UTC') - time();
		self::assertEqualsWithDelta(300, $left, 2);
		self::$db->rawQuery('UPDATE sign_in_links SET expires_at = ?', [gmdate('Y-m-d H:i:s', time() - 1)]);
		self::assertNull($this->links()->email($token));
		self::assertNull($this->links()->consume($token));
	}

	public function testTheAppsTimeZoneDoesntMatter(): void
	{
		$zone = date_default_timezone_get();
		try {
			date_default_timezone_set('Pacific/Auckland');
			$token = $this->links()->create('pat@example.com');
			date_default_timezone_set('America/Los_Angeles');
			self::assertSame('pat@example.com', $this->links()->consume($token));
		} finally {
			date_default_timezone_set($zone);
		}
	}

	public function testJunkIsNotAToken(): void
	{
		$token = $this->links()->create('pat@example.com');
		foreach ([null, '', 'abc', 12, [$token], strtoupper($token), $token."\n", $token.'0', str_repeat('a', 64)] as $junk) {
			self::assertNull($this->links()->email($junk));
			self::assertNull($this->links()->consume($junk));
		}
		self::assertSame(1, $this->stored());
	}

	public function testLimitForOneEmail(): void
	{
		for ($i = 0; $i < 3; $i++) {
			self::assertNotNull($this->links()->create('pat@example.com', '10.0.0.'.$i));
		}
		self::assertNull($this->links()->create('PAT@example.com', '10.0.0.9'));
		self::assertNotNull($this->links()->create('sam@example.com', '10.0.0.9'));
		self::$db->rawQuery('UPDATE sign_in_links SET created_at = ?', [gmdate('Y-m-d H:i:s', time() - 3601)]);
		self::assertNotNull($this->links()->create('pat@example.com', '10.0.0.9'), 'an hour later');
	}

	public function testLimitForOneVisitorAcrossEmails(): void
	{
		for ($i = 0; $i < 10; $i++) {
			self::assertNotNull($this->links()->create('person'.$i.'@example.com', '10.0.0.1'));
		}
		self::assertNull($this->links()->create('another@example.com', '10.0.0.1'));
		self::assertNotNull($this->links()->create('another@example.com', '10.0.0.2'));
		self::assertNotNull($this->links()->create('someone@example.com'), 'without an address, only the email counts');
	}

	public function testZeroIsNoLimit(): void
	{
		for ($i = 0; $i < 12; $i++) {
			self::assertNotNull($this->links(['links_per_hour' => 0, 'links_per_ip_per_hour' => 0])->create('pat@example.com', '10.0.0.1'));
		}
	}

	public function testRequestsSentTogetherDontGetPastTheLimit(): void
	{
		$at = (string) (microtime(true) + 1.0);
		$running = [];
		for ($i = 0; $i < 12; $i++) {
			$process = proc_open([PHP_BINARY, __DIR__.'/request_link.php', $at], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
			$running[] = [$process, $pipes];
		}
		$results = '';
		foreach ($running as [$process, $pipes]) {
			$results .= stream_get_contents($pipes[1]).stream_get_contents($pipes[2]);
			proc_close($process);
		}
		self::assertSame(12, strlen($results), $results);
		self::assertSame(3, substr_count($results, '1'), $results);
		self::assertSame(3, $this->stored());
	}

	public function testForget(): void
	{
		$token = $this->links()->create('pat@example.com');
		$other = $this->links()->create('sam@example.com');
		$this->links()->forget('Pat@Example.com');
		self::assertNull($this->links()->email($token));
		self::assertNotNull($this->links()->email($other));
	}

	public function testPrune(): void
	{
		$this->links()->create('old@example.com');
		self::$db->rawQuery('UPDATE sign_in_links SET created_at = ?', [gmdate('Y-m-d H:i:s', time() - 86401)]);
		$this->links()->create('new@example.com');
		self::assertSame(1, $this->links()->prune());
		self::assertSame(0, $this->links()->prune());
		self::assertSame('new@example.com', self::$db->getValue('sign_in_links', 'email'));
	}

	public function testOnlyEmailAddresses(): void
	{
		self::assertSame('pat+x@example.com', Links::validEmail(' Pat+X@Example.com '));
		foreach ([null, '', 'pat', "pat@example.com\r\nBcc: x@example.com", 'a@b.com,c@d.com', ['pat@example.com']] as $bad) {
			self::assertNull(Links::validEmail($bad));
		}
		$this->expectException(InvalidArgumentException::class);
		$this->links()->create('pat');
	}

	public function testItWorksInATransaction(): void
	{
		self::$db->startTransaction();
		$token = $this->links()->create('pat@example.com');
		self::$db->rollback();
		self::assertNull($this->links()->email($token));
	}
}
