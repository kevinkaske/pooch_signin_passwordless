<?php
declare(strict_types=1);

namespace PoochPasswordless\Tests;

use MysqliDb;
use PoochPasswordless\PasswordlessActions;

/** Stands in for an app's AuthController: keeps what it was asked to do instead of exiting. */
final class FakeController
{
	use PasswordlessActions {
		requireSignIn as public;
		passwordlessUserId as public;
		passwordlessForgetUser as public;
	}

	public array $config = ['passwordless' => ['after_sign_in' => '/account', 'after_sign_out' => '/bye']];
	public $values = ['kept' => 1];
	/** @var list<array{string,string,int}> */
	public array $emails = [];
	/** @var array<string,int> */
	public array $users = ['pat@example.com' => 7];
	public array $signedIn = [];
	public int $newSessions = 0;

	public function __construct(public MysqliDb $db, public ?string $id = null)
	{
	}

	protected function passwordlessSend(string $email, string $url, int $minutes): void
	{
		$this->emails[] = [$email, $url, $minutes];
	}

	protected function passwordlessUser(string $email): ?int
	{
		return $this->users[$email] ?? null;
	}

	protected function passwordlessSignedIn(int $userId, string $email): void
	{
		$this->signedIn = [$userId, $email, $_SESSION['user_id'] ?? null];
	}

	protected function passwordlessRegenerateSession(): bool
	{
		$this->newSessions++;
		return true;
	}

	public function redirect($url, $allow_external = false)
	{
		throw new Stopped('redirect '.$url);
	}

	public function halt($status, $message = '')
	{
		throw new Stopped('halt '.$status);
	}
}
