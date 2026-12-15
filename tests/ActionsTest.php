<?php
declare(strict_types=1);

namespace PoochPasswordless\Tests;

use MysqliDb;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;
use PoochPasswordless\PasswordlessActions;
use PoochSignin\Identities;
use PoochSignin\Intent;
use PoochSignin\Method;
use PoochSignin\Methods;
use ReflectionClass;
use ReflectionMethod;

#[RunTestsInSeparateProcesses] // each starts its own session
final class ActionsTest extends TestCase
{
	private MysqliDb $db;
	private Identities $identities;

	protected function setUp(): void
	{
		global $config;
		$config = ['address' => 'https://app.example'];
		$this->db = TestDatabase::create() ?? self::markTestSkipped('MySQL is not available.');
		$this->identities = new Identities($this->db);
		Methods::register(new Method('google', 'Google', '/google/start'));
		session_start(['use_cookies' => 0, 'cache_limiter' => '', 'save_path' => sys_get_temp_dir()]);
		$this->newBrowser();
		$_SERVER['REMOTE_ADDR'] = '10.0.0.1';
	}

	private function newBrowser(): void
	{
		$_SESSION = ['pooch_csrf_token' => 'good'];
		$_GET = [];
		$_POST = [];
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

	/** Asks for a link and returns its URL. */
	private function link(string $email): string
	{
		$c = $this->controller();
		self::assertSame('redirect /passwordless/start?sent=1', $this->visit($c, 'send', ['email' => $email]));
		self::assertCount(1, $c->emails);
		self::assertStringStartsWith('https://app.example/passwordless/verify/', $c->emails[0][1]);
		return $c->emails[0][1];
	}

	/** A controller for an emailed link, or for the confirm form on its page. */
	private function open(string $url): FakeController
	{
		$parts = parse_url($url);
		parse_str($parts['query'] ?? '', $_GET);
		return $this->controller(basename($parts['path']));
	}

	private function users(): int
	{
		return (int) $this->db->getValue('users', 'COUNT(*)');
	}

	/** Signs in with another method, as its plugin would. */
	private function google(string $subject, ?string $email = null): string
	{
		$c = $this->controller();
		try {
			$c->signinComplete('google', $subject, ['email' => $email, 'email_verified' => $email !== null, 'fresh' => true]);
		} catch (Stopped $stopped) {
			return $stopped->getMessage();
		}
		self::fail('expected a redirect');
	}

	public function testItRegistersWithTheCore(): void
	{
		$method = Methods::find('passwordless');
		self::assertSame(['Email link', '/passwordless/start', 'passwordless/_form'], [$method->label, $method->startPath, $method->partial]);
		self::assertFileExists(dirname(__DIR__).'/setup/views/'.$method->partial.'.php');
	}

	public function testSigningIn(): void
	{
		$_SESSION['signin_return_to'] = '/orders/5';
		$c = $this->controller();
		self::assertNull($this->visit($c, 'start'));
		self::assertSame(['kept' => 1, 'email' => '', 'sent' => false, 'adding' => false], $c->values);

		$url = $this->link(' Pat@Example.com');
		$page = $this->open($url);
		self::assertNull($this->visit($page, 'verify'));
		self::assertSame('pat@example.com', $page->values['email']);
		self::assertSame(str_replace('/verify/', '/confirm/', $url), $page->values['confirm_url']);
		self::assertNull($page->signinUserId(), 'opening the link doesn\'t sign in');

		$c = $this->open($url);
		self::assertSame('redirect /orders/5', $this->visit($c, 'confirm', []));
		$pat = $c->signinUserId();
		self::assertSame($pat, $this->identities->userFor('passwordless', 'pat@example.com'));
		$profile = ['email' => 'pat@example.com', 'email_verified' => true, 'name' => null, 'fresh' => true];
		self::assertSame([$pat, 'passwordless', $profile], $c->signedIn);
		self::assertSame(1, $c->newSessions);
		self::assertSame('redirect /login', $this->visit($this->controller(), 'start'), 'already signed in');

		$this->newBrowser();
		$c = $this->open($this->link('PAT@example.com'));
		self::assertSame('redirect /home', $this->visit($c, 'confirm', []));
		self::assertSame($pat, $c->signinUserId(), 'the same user the second time');
		self::assertSame(1, $this->users());
	}

	public function testAUsedLinkDoesntSignIn(): void
	{
		$url = $this->link('pat@example.com');
		$this->visit($this->open($url), 'confirm', []);
		$this->newBrowser();
		$page = $this->open($url);
		self::assertNull($this->visit($page, 'verify'));
		self::assertNull($page->values['email']);
		self::assertNull($page->values['confirm_url']);
		$c = $this->open($url);
		self::assertSame('redirect /login', $this->visit($c, 'confirm', []));
		self::assertNull($c->signinUserId());
		self::assertStringContainsString('expired or was already used', (string) getFlash('error'));
	}

	public function testAddingItToAnAccount(): void
	{
		$this->google('g-1');
		$ana = $this->controller()->signinUserId();
		Intent::begin('link', 'passwordless', $ana);
		$c = $this->controller();
		self::assertNull($this->visit($c, 'start'));
		self::assertTrue($c->values['adding']);
		self::assertSame('redirect /passwordless/start', $this->visit($this->controller(), 'send', ['email' => 'typo']), 'still adding after a mistake');

		$c = $this->controller();
		$this->visit($c, 'send', ['email' => 'ana@example.com']);
		[, $url, $minutes] = $c->emails[0];
		self::assertStringEndsWith('?account=1', $url);
		self::assertContains($minutes, [14, 15], 'no longer than the core waits');
		$page = $this->open($url);
		self::assertNull($this->visit($page, 'verify'));
		self::assertTrue($page->values['adding']);
		self::assertStringEndsWith('?account=1', $page->values['confirm_url']);
		self::assertSame('redirect /account', $this->visit($this->open($url), 'confirm', []));
		self::assertSame($ana, $this->identities->userFor('passwordless', 'ana@example.com'));
		self::assertSame(1, $this->users());
	}

	public function testALinkForAddingNeverMakesASecondAccount(): void
	{
		$this->google('g-1');
		$session = $_SESSION;
		Intent::begin('link', 'passwordless', $this->controller()->signinUserId());
		$url = $this->link('ana@example.com');

		$_SESSION = $session; // too late: the core has stopped waiting
		self::assertSame('redirect /login', $this->visit($this->open($url), 'confirm', []));
		$this->newBrowser();
		self::assertSame('redirect /login', $this->visit($this->open($url), 'verify'));
		self::assertSame('redirect /login', $this->visit($this->open($url), 'confirm', []));
		self::assertNull($this->identities->userFor('passwordless', 'ana@example.com'));
		self::assertSame(1, $this->users());
	}

	public function testSomeoneElsesLinkIsntAddedToYourAccount(): void
	{
		$plain = $this->link('mallory@example.com');
		Intent::begin('link', 'passwordless', 99);
		$forAccount = $this->link('mallory@example.com');

		$this->newBrowser();
		$this->google('g-1');
		$ana = $this->controller()->signinUserId();
		foreach ([$plain, $plain.'?account=1', $forAccount] as $url) {
			foreach (['verify' => null, 'confirm' => []] as $action => $post) {
				Intent::begin('link', 'passwordless', $ana);
				self::assertSame('redirect /account', $this->visit($this->open($url), $action, $post));
			}
		}
		self::assertNull($this->identities->userFor('passwordless', 'mallory@example.com'));
		self::assertNull(Intent::for('passwordless'));
		$page = $this->open($plain);
		self::assertNull($this->visit($page, 'verify'));
		self::assertSame('mallory@example.com', $page->values['email'], 'not used up');
	}

	public function testConnectingWithAnExistingAccount(): void
	{
		// Someone from before, as the migration leaves them, now tries Google
		$pat = (int) $this->db->insert('users', ['email' => 'pat@example.com']);
		$this->db->rawQuery("INSERT INTO signin_identities (user_id, method, subject, email, email_verified, created_at) VALUES (?, 'passwordless', 'pat@example.com', 'pat@example.com', 1, NOW())", [$pat]);
		self::assertSame('redirect /signin/connect', $this->google('g-pat', 'pat@example.com'));
		Intent::begin('confirm', 'passwordless', null);
		$c = $this->open($this->link('pat@example.com'));
		self::assertSame('redirect /home', $this->visit($c, 'confirm', []));
		self::assertSame($pat, $c->signinUserId());
		self::assertSame($pat, $this->identities->userFor('google', 'g-pat'));

		// And the other way: an email link for an address Google has verified
		$this->newBrowser();
		$this->google('g-sam', 'sam@example.com');
		$this->newBrowser();
		$c = $this->open($this->link('sam@example.com'));
		self::assertSame('redirect /signin/connect', $this->visit($c, 'confirm', []));
		self::assertNull($c->signinUserId());
	}

	/** Opens an emailed link and confirms it, with the core's accounts_by_email on. */
	private function confirmByEmail(string $url): FakeController
	{
		$c = $this->open($url);
		$c->config['signin']['accounts_by_email'] = true;
		self::assertSame('redirect /home', $this->visit($c, 'confirm', []));
		return $c;
	}

	public function testWithAccountsByEmailALinkOpensTheAccountWithThatAddress(): void
	{
		if (!method_exists(Identities::class, 'usersOwningEmail')) {
			self::markTestSkipped('accounts_by_email needs pooch_signin 0.2.');
		}
		$this->google('g-sam', 'Sam@Example.com');
		$sam = $this->controller()->signinUserId();
		$this->newBrowser();
		self::assertSame($sam, $this->confirmByEmail($this->link('sam@example.com'))->signinUserId(), 'straight in, with no offer');
		self::assertSame($sam, $this->identities->userFor('passwordless', 'sam@example.com'));

		$this->newBrowser();
		self::assertNotSame($sam, $this->confirmByEmail($this->link('new@example.com'))->signinUserId());
		self::assertSame(2, $this->users());

		// Someone from before, as the migration leaves them
		$pat = (int) $this->db->insert('users', ['email' => 'Pat@Example.com']);
		$this->db->rawQuery("INSERT INTO signin_identities (user_id, method, subject, email, email_verified, created_at) VALUES (?, 'passwordless', 'pat@example.com', 'pat@example.com', 1, NOW())", [$pat]);
		$this->newBrowser();
		self::assertSame($pat, $this->confirmByEmail($this->link('PAT@example.com'))->signinUserId());
		self::assertSame(3, $this->users());
	}

	public function testMistypedEmailIsShownAgain(): void
	{
		$c = $this->controller();
		self::assertSame('redirect /passwordless/start', $this->visit($c, 'send', ['email' => 'pat@']));
		self::assertSame([], $c->emails);
		$this->visit($c, 'start');
		self::assertSame('pat@', $c->values['email']);
		$this->visit($c, 'start');
		self::assertSame('', $c->values['email']);
		self::assertSame('redirect /passwordless/start', $this->visit($c, 'send', ['email' => ['x']]));
	}

	public function testTooManyLinks(): void
	{
		for ($i = 0; $i < 3; $i++) {
			$this->link('pat@example.com');
		}
		$c = $this->controller();
		self::assertSame('redirect /passwordless/start', $this->visit($c, 'send', ['email' => 'pat@example.com']));
		self::assertSame([], $c->emails);
	}

	public function testChangesNeedAPostWithTheCsrfToken(): void
	{
		$url = $this->link('pat@example.com');
		foreach (['send', 'confirm'] as $action) {
			$c = $this->open($url);
			self::assertSame('halt 405', $this->visit($c, $action));
			self::assertSame('redirect /passwordless/start', $this->visit($c, $action, ['email' => 'pat@example.com', 'csrf_token' => 'bad']));
			self::assertSame([], $c->emails);
			self::assertNull($c->signinUserId());
		}
		self::assertSame('redirect /home', $this->visit($this->open($url), 'confirm', []), 'the link still works');
	}

	public function testNothingWorksWhenTheAppDoesntOfferIt(): void
	{
		$url = $this->link('pat@example.com');
		foreach (['start' => null, 'send' => ['email' => 'pat@example.com'], 'verify' => null, 'confirm' => []] as $action => $post) {
			$c = $this->open($url);
			$c->config['signin']['methods'] = ['google'];
			self::assertSame('halt 404', $this->visit($c, $action, $post));
			self::assertSame([], $c->emails);
		}
		self::assertSame('redirect /home', $this->visit($this->open($url), 'confirm', []), 'the link wasn\'t used up');
	}

	public function testOnlyTheActionsArePublic(): void
	{
		$public = array_map(fn ($m) => $m->getName(), (new ReflectionClass(PasswordlessActions::class))->getMethods(ReflectionMethod::IS_PUBLIC));
		sort($public);
		self::assertSame(['confirm', 'send', 'start', 'verify'], $public);
	}
}
