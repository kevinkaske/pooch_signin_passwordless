<?php
declare(strict_types=1);

namespace PoochPasswordless\Tests;

use MysqliDb;
use PoochPasswordless\PasswordlessActions;
use PoochSignin\SignedIn;

/** Stands in for an app's PasswordlessController: keeps what it was asked to do instead of exiting. */
final class FakeController
{
	use SignedIn;
	use PasswordlessActions {
		signinUserId as public;
		signinComplete as public;
	}

	public array $config = ['address' => 'https://app.example', 'signin' => ['after_sign_in' => '/home']];
	public $values = ['kept' => 1];
	/** @var list<array{string,string,int}> */
	public array $emails = [];
	public array $signedIn = [];
	public int $newSessions = 0;

	public function __construct(public MysqliDb $db, public ?string $id = null)
	{
	}

	protected function passwordlessSend(string $email, string $url, int $minutes): void
	{
		$this->emails[] = [$email, $url, $minutes];
	}

	protected function signinCreateUser(array $profile): int
	{
		return (int) $this->db->insert('users', ['email' => $profile['email']]);
	}

	protected function signinSignedIn(int $userId, string $method, array $profile): void
	{
		$this->signedIn = [$userId, $method, $profile];
	}

	protected function signinNewSessionId(): void
	{
		$this->newSessions++;
	}

	public function redirect($url, $allow_external = false)
	{
		throw new Stopped('redirect '.$url);
	}

	public function halt($status, $message = '')
	{
		throw new Stopped('halt '.$status);
	}

	public function notFound()
	{
		throw new Stopped('halt 404');
	}
}
