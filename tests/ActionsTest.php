<?php
declare(strict_types=1);

namespace PoochPasswordless\Tests;

use MysqliDb;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

#[RunTestsInSeparateProcesses] // each starts its own session
final class ActionsTest extends TestCase
{
	private MysqliDb $db;

	protected function setUp(): void
	{
		global $config;
		$config = ['address' => 'https://app.example'];
		$this->db = TestDatabase::create() ?? self::markTestSkipped('MySQL is not available.');
		session_start(['use_cookies' => 0, 'cache_limiter' => '', 'save_path' => sys_get_temp_dir()]);
		$_SESSION = ['pooch_csrf_token' => 'good'];
		$_GET = [];
		$_POST = [];
		$_SERVER['REMOTE_ADDR'] = '10.0.0.1';
	}

	/** Runs an action as a GET, or as a POST with a CSRF token, and returns where it stopped. */
	private function visit(FakeController $c, string $action, ?array $post = null): ?string
	{
		$_SERVER['REQUEST_METHOD'] = $post === null ? 'GET' : 'POST';
		$_POST = $post === null ? [] : $post + ['csrf_token' => 'good'];
		try {
			$c->$action();
		} catch (Stopped $stopped) {
			return $stopped->getMessage();
		}
		return null;
	}

	private function controller(?string $id = null): FakeController
	{
		return new FakeController($this->db, $id);
	}

	/** Asks for a link and returns its token. */
	private function link(string $email): string
	{
		$c = $this->controller();
		self::assertSame('redirect /auth/login?sent=1', $this->visit($c, 'send', ['email' => $email]));
		self::assertCount(1, $c->emails);
		self::assertStringStartsWith('https://app.example/auth/verify/', $c->emails[0][1]);
		return basename($c->emails[0][1]);
	}

	public function testSigningIn(): void
	{
		$_GET['return'] = '/orders/5';
		$c = $this->controller();
		self::assertNull($this->visit($c, 'login'));
		self::assertSame(['kept' => 1, 'email' => '', 'sent' => false, 'minutes' => 30], $c->values);

		$token = $this->link('Pat@Example.com');

		$page = $this->controller($token);
		self::assertNull($this->visit($page, 'verify'));
		self::assertSame('pat@example.com', $page->values['email']);
		self::assertSame($token, $page->values['token']);
		self::assertNull($page->passwordlessUserId(), 'opening the link doesn\'t sign in');

		$c = $this->controller($token);
		self::assertSame('redirect /orders/5', $this->visit($c, 'confirm', []));
		self::assertSame(7, $c->passwordlessUserId());
		self::assertSame([7, 'pat@example.com', 7], $c->signedIn);
		self::assertSame(1, $c->newSessions);

		$_GET = [];
		self::assertSame('redirect /account', $this->visit($this->controller(), 'login'), 'already signed in');
	}

	public function testAUsedLinkDoesntSignIn(): void
	{
		$token = $this->link('pat@example.com');
		$this->visit($this->controller($token), 'confirm', []);
		unset($_SESSION['user_id']);
		$page = $this->controller($token);
		$this->visit($page, 'verify');
		self::assertNull($page->values['email']);
		self::assertNull($page->values['token']);
		$c = $this->controller($token);
		self::assertSame('redirect /auth/login', $this->visit($c, 'confirm', []));
		self::assertNull($c->passwordlessUserId());
		self::assertStringContainsString('expired or was already used', (string) getFlash('error'));
	}

	public function testAUserTheAppRefusesIsntSignedIn(): void
	{
		$c = $this->controller($this->link('stranger@example.com'));
		self::assertSame('redirect /auth/login', $this->visit($c, 'confirm', []));
		self::assertNull($c->passwordlessUserId());
		self::assertSame(0, $c->newSessions);
	}

	public function testMistypedEmailIsShownAgain(): void
	{
		$c = $this->controller();
		self::assertSame('redirect /auth/login', $this->visit($c, 'send', ['email' => 'pat@']));
		self::assertSame([], $c->emails);
		$this->visit($c, 'login');
		self::assertSame('pat@', $c->values['email']);
		$this->visit($c, 'login');
		self::assertSame('', $c->values['email']);
		self::assertSame('redirect /auth/login', $this->visit($c, 'send', ['email' => ['x']]));
	}

	public function testTooManyLinks(): void
	{
		for ($i = 0; $i < 3; $i++) {
			$this->link('pat@example.com');
		}
		$c = $this->controller();
		self::assertSame('redirect /auth/login', $this->visit($c, 'send', ['email' => 'pat@example.com']));
		self::assertSame([], $c->emails);
	}

	public function testChangesNeedAPostWithTheCsrfToken(): void
	{
		$token = $this->link('pat@example.com');
		foreach (['send', 'confirm', 'logout'] as $action) {
			$c = $this->controller($token);
			self::assertSame('halt 405', $this->visit($c, $action));
			self::assertSame('redirect /auth/login', $this->visit($c, $action, ['email' => 'pat@example.com', 'csrf_token' => 'bad']));
			self::assertSame([], $c->emails);
			self::assertNull($c->passwordlessUserId());
		}
		self::assertSame('redirect /account', $this->visit($this->controller($token), 'confirm', []), 'the link still works');
	}

	public function testSigningOut(): void
	{
		$_SESSION['user_id'] = 7;
		$_SESSION['other'] = 'x';
		$c = $this->controller();
		self::assertSame('redirect /bye', $this->visit($c, 'logout', []));
		self::assertSame([], $_SESSION);
		self::assertSame(1, $c->newSessions);
	}

	public function testRequireSignIn(): void
	{
		$_SERVER['REQUEST_URI'] = '/library?x=1';
		$c = $this->controller();
		try {
			$c->requireSignIn();
			self::fail('expected a redirect');
		} catch (Stopped $stopped) {
			self::assertSame('redirect /auth/login', $stopped->getMessage());
		}
		self::assertSame('/library?x=1', $_SESSION['passwordless_return_to']);
		foreach ([null, '', '0', '-3', 'abc', [1]] as $junk) {
			$_SESSION['user_id'] = $junk;
			self::assertNull($c->passwordlessUserId());
		}
		$_SESSION['user_id'] = '42';
		self::assertSame(42, $c->requireSignIn());
		$c->passwordlessForgetUser();
		self::assertNull($c->passwordlessUserId());
	}

	public function testOnlyTheActionsArePublic(): void
	{
		$public = array_map(fn ($m) => $m->getName(), (new ReflectionClass(\PoochPasswordless\PasswordlessActions::class))->getMethods(\ReflectionMethod::IS_PUBLIC));
		sort($public);
		self::assertSame(['confirm', 'login', 'logout', 'send', 'verify'], $public);
	}
}
