<?php
declare(strict_types=1);

namespace PoochPasswordless;

use RuntimeException;

/**
 * Sign-in actions for a Pooch controller. Copy setup/auth_controller.php to
 * controllers/auth_controller.php, and fill in how your app emails a link and finds a user.
 *
 * Actions: /auth/login and /auth/verify/{token} (pages), and the POST-only /auth/send,
 * /auth/confirm/{token} and /auth/logout. Pooch routes the trait's public methods like any
 * action; every helper here is private or protected, so it can't be reached by URL. Override
 * an action by declaring it in your controller.
 */
trait PasswordlessActions
{
	use SignedIn;

	/**
	 * Email $url to $email; it works for $minutes minutes. To let only existing users in,
	 * return without sending when there's no user with that address: the visitor sees the same
	 * message either way, so the form doesn't reveal who has an account.
	 */
	abstract protected function passwordlessSend(string $email, string $url, int $minutes): void;

	/**
	 * The id of the user with this address, which the visitor has just proved is theirs. Create
	 * one if it's new, or return null to refuse them. $email is in lower case.
	 */
	abstract protected function passwordlessUser(string $email): ?int;

	/** Called after every sign-in, once the session holds the user. Override to record it. */
	protected function passwordlessSignedIn(int $userId, string $email): void
	{
	}

	/** GET /auth/login[?return=/path]: the sign-in form (your views/auth/login.php). */
	public function login()
	{
		$settings = $this->passwordlessSettings();
		if (isset($_GET['return'])) {
			ReturnPath::remember($_GET['return']);
		}
		if ($this->passwordlessUserId() !== null) {
			$this->redirect(ReturnPath::take($settings['after_sign_in']));
		}
		$email = $_SESSION['passwordless_email'] ?? '';
		unset($_SESSION['passwordless_email']);
		$this->values = array_merge((array) $this->values, [
			'email' => is_string($email) ? $email : '',
			'sent' => ($_GET['sent'] ?? '') === '1',
			'minutes' => $settings['link_minutes'],
		]);
	}

	/** POST /auth/send (email=...): emails a link. */
	public function send()
	{
		$settings = $this->passwordlessSettings();
		$this->passwordlessRequirePost();
		$email = Links::validEmail($_POST['email'] ?? null);
		if ($email === null) {
			// Shown in the form again, to correct
			$_SESSION['passwordless_email'] = is_string($_POST['email'] ?? null) ? mb_substr($_POST['email'], 0, 254, 'UTF-8') : '';
			flash('error', 'Enter a valid email address.');
			$this->redirect($settings['login_path']);
		}
		$token = $this->passwordlessLinks()->create($email, (string) ($_SERVER['REMOTE_ADDR'] ?? ''));
		if ($token === null) {
			flash('error', 'We\'ve already sent a few sign-in links in the last hour. Check your inbox and spam folder, or try again later.');
			$this->redirect($settings['login_path']);
		}
		$this->passwordlessSend($email, appUrl(rtrim($settings['verify_path'], '/').'/'.$token), $settings['link_minutes']);
		flash('notice', 'Check '.$email.' for a sign-in link. It works once, for '.$settings['link_minutes'].' minutes.');
		$this->redirect($settings['login_path'].'?sent=1');
	}

	/**
	 * GET /auth/verify/{token}: where the emailed link goes (your views/auth/verify.php). It asks
	 * the person to confirm, because some email services open links to scan them, which would
	 * use the link up. $view_data['email'] is null when the link no longer works.
	 */
	public function verify()
	{
		$this->passwordlessPrivatePage();
		$email = $this->passwordlessLinks()->email($this->id);
		$this->values = array_merge((array) $this->values, [
			'email' => $email,
			'token' => $email === null ? null : $this->id,
			'minutes' => $this->passwordlessSettings()['link_minutes'],
		]);
	}

	/** POST /auth/confirm/{token}: uses the link up and signs in. */
	public function confirm()
	{
		$settings = $this->passwordlessSettings();
		$this->passwordlessPrivatePage();
		$this->passwordlessRequirePost();
		$email = $this->passwordlessLinks()->consume($this->id);
		if ($email === null) {
			flash('error', 'That sign-in link has expired or was already used. Enter your email for a new one.');
			$this->redirect($settings['login_path']);
		}
		$userId = $this->passwordlessUser($email);
		if ($userId === null) {
			flash('error', 'There\'s no account for that email address.');
			$this->redirect($settings['login_path']);
		}
		$returnTo = ReturnPath::take($settings['after_sign_in']);
		// A new session id, so one planted before signing in is worthless
		if (!$this->passwordlessRegenerateSession()) {
			throw new RuntimeException('pooch_passwordless could not start a new session for the sign-in.');
		}
		$_SESSION[$settings['session_key']] = $userId;
		$this->passwordlessSignedIn($userId, $email);
		$this->redirect($returnTo);
	}

	/** POST /auth/logout */
	public function logout()
	{
		$this->passwordlessRequirePost();
		$_SESSION = [];
		$this->passwordlessRegenerateSession();
		$this->redirect($this->passwordlessSettings()['after_sign_out']);
	}

	protected function passwordlessLinks(): Links
	{
		return new Links($this->db, (array) $this->config);
	}

	protected function passwordlessRegenerateSession(): bool
	{
		return regenerateSession();
	}

	/** Keeps the token in the address out of caches and other sites' logs. */
	private function passwordlessPrivatePage(): void
	{
		header('Cache-Control: no-store');
		header('Referrer-Policy: no-referrer');
	}

	/** A POST with Pooch's CSRF token (csrfField() in the form), or back to sign-in with a message. */
	private function passwordlessRequirePost(): void
	{
		if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) !== 'POST') {
			header('Allow: POST');
			$this->halt(405, 'Method not allowed');
		}
		if (!csrfTokenIsValid()) {
			flash('error', 'Your session expired. Please try again.');
			$this->redirect($this->passwordlessSettings()['login_path']);
		}
	}
}
