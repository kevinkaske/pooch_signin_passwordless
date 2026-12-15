<?php
declare(strict_types=1);

namespace PoochPasswordless;

use PoochSignin\Intent;
use PoochSignin\Methods;
use PoochSignin\SignsIn;

/**
 * Email links as a pooch_signin sign-in method. Copy setup/passwordless_controller.php to
 * controllers/, and fill in how your app emails a link. Your ApplicationController needs
 * PoochSignin\SignedIn and signinCreateUser(), as in pooch_signin's README.
 *
 * Actions: /passwordless/start and /passwordless/verify/{token} (pages), and the POST-only
 * /passwordless/send and /passwordless/confirm/{token}. Pooch routes the trait's public methods
 * like any action; every helper here is private or protected, so it can't be reached by URL.
 * Override an action by declaring it in your controller.
 */
trait PasswordlessActions
{
	use SignsIn;

	/**
	 * Email $url to $email; it works for $minutes minutes. To let only existing users in,
	 * return without sending for anyone else (see the README): the visitor sees the same message
	 * either way, so the form doesn't reveal who has an account.
	 */
	abstract protected function passwordlessSend(string $email, string $url, int $minutes): void;

	/** GET /passwordless/start: the email form (your views/passwordless/start.php). */
	public function start()
	{
		$this->passwordlessRequireEnabled();
		// Signed in, and not here to add or confirm: the sign-in page sends them on
		if ($this->signinUserId() !== null && !$this->signinNeedsFreshSignIn('passwordless')) {
			$this->redirect($this->signinSettings()['login_path']);
		}
		$email = $_SESSION['passwordless_email'] ?? '';
		unset($_SESSION['passwordless_email']);
		$this->values = array_merge((array) $this->values, [
			'email' => is_string($email) ? $email : '',
			'sent' => ($_GET['sent'] ?? '') === '1',
			'adding' => $this->passwordlessAdding(),
		]);
	}

	/** POST /passwordless/send (email=...): emails a link. */
	public function send()
	{
		$this->passwordlessRequireEnabled();
		$this->passwordlessRequirePost();
		$settings = $this->passwordlessSettings();
		// Not signinFailed() for these: they can be corrected here, still adding or confirming
		$email = Links::validEmail($_POST['email'] ?? null);
		if ($email === null) {
			// Shown in the form again, to correct
			$_SESSION['passwordless_email'] = is_string($_POST['email'] ?? null) ? mb_substr($_POST['email'], 0, 254, 'UTF-8') : '';
			flash('error', 'Enter a valid email address.');
			$this->redirect($this->passwordlessStartPath());
		}
		$token = $this->passwordlessLinks()->create($email, (string) ($_SERVER['REMOTE_ADDR'] ?? ''));
		if ($token === null) {
			flash('error', 'We\'ve already sent a few sign-in links in the last hour. Check your inbox and spam folder, or try again later.');
			$this->redirect($this->passwordlessStartPath());
		}
		$path = rtrim($settings['verify_path'], '/').'/'.$token;
		$minutes = $settings['link_minutes'];
		$where = '';
		$intent = Intent::for('passwordless');
		if ($intent !== null) {
			// To add this method to an account, or confirm one: only for this browser, while it's waiting
			$asked = (array) ($_SESSION['passwordless_account_links'] ?? []);
			$asked[] = hash('sha256', $token);
			$_SESSION['passwordless_account_links'] = array_slice($asked, -10);
			$path .= '?account=1';
			$minutes = max(1, min($minutes, intdiv($intent['expires'] - time(), 60)));
			$where = ' Open it in this browser.';
		}
		$this->passwordlessSend($email, appUrl($path), $minutes);
		flash('notice', 'Check '.$email.' for a sign-in link. It works once, for '.$minutes.' minute'.($minutes === 1 ? '' : 's').'.'.$where);
		$this->redirect($this->passwordlessStartPath().'?sent=1');
	}

	/**
	 * GET /passwordless/verify/{token}: where the emailed link goes (your
	 * views/passwordless/verify.php). It asks the person to confirm, because some email services
	 * open links to scan them, which would use the link up. $view_data['email'] is null when the
	 * link no longer works.
	 */
	public function verify()
	{
		$this->passwordlessPrivatePage();
		$this->passwordlessRequireEnabled();
		$email = $this->passwordlessLinks()->email($this->id);
		if ($email !== null) {
			$this->passwordlessRequireSamePurpose();
		}
		$this->values = array_merge((array) $this->values, [
			'email' => $email,
			'confirm_url' => $email === null ? null : appUrl('/passwordless/confirm/'.$this->id.($this->passwordlessForAccount() ? '?account=1' : '')),
			'minutes' => $this->passwordlessSettings()['link_minutes'],
			'adding' => $this->passwordlessAdding(),
		]);
	}

	/** POST /passwordless/confirm/{token}: uses the link up, and hands over to pooch_signin. */
	public function confirm()
	{
		$this->passwordlessPrivatePage();
		$this->passwordlessRequireEnabled();
		$this->passwordlessRequirePost();
		$links = $this->passwordlessLinks();
		if ($links->email($this->id) !== null) {
			$this->passwordlessRequireSamePurpose();
		}
		$email = $links->consume($this->id);
		if ($email === null) {
			$this->signinFailed('passwordless', 'That sign-in link has expired or was already used. Enter your email for a new one.');
		}
		unset($_SESSION['passwordless_account_links']);
		// Opening the link proves the address is theirs, just now
		$this->signinComplete('passwordless', $email, ['email' => $email, 'email_verified' => true, 'name' => null, 'fresh' => true]);
	}

	protected function passwordlessLinks(): Links
	{
		return new Links($this->db, (array) $this->config);
	}

	/** @return array<string,mixed> */
	protected function passwordlessSettings(): array
	{
		return Settings::fromConfig((array) $this->config);
	}

	/** The email form's page, as registered with pooch_signin */
	private function passwordlessStartPath(): string
	{
		return Methods::find('passwordless')->startPath;
	}

	/** True while the visitor is adding this method to the account they're signed in to */
	private function passwordlessAdding(): bool
	{
		return (Intent::for('passwordless')['mode'] ?? null) === 'link';
	}

	/** True for a link that was sent to add this method to an account, or to confirm one */
	private function passwordlessForAccount(): bool
	{
		return ($_GET['account'] ?? '') === '1';
	}

	/**
	 * A link sent to add to or confirm an account only does that, in the browser that asked for
	 * it. Opened anywhere else it would make a second account. And no other link may do it, or
	 * someone could send you theirs while you're adding one, and get a way into your account.
	 */
	private function passwordlessRequireSamePurpose(): void
	{
		$waiting = $this->signinNeedsFreshSignIn('passwordless');
		if (!$waiting && !$this->passwordlessForAccount()) {
			return;
		}
		$asked = (array) ($_SESSION['passwordless_account_links'] ?? []);
		if (!$waiting || !in_array(hash('sha256', (string) $this->id), $asked, true)) {
			$this->signinFailed('passwordless', $this->passwordlessForAccount()
				? 'Open that link in the browser where you asked for it, within 15 minutes, or start again.'
				: 'That link wasn\'t sent for this. Start again, or open it once more to sign in with it.');
		}
	}

	/** 404 unless the app offers this method ($config['signin']['methods']) */
	private function passwordlessRequireEnabled(): void
	{
		if (Methods::enabledMethod($this->signinSettings(), 'passwordless') === null) {
			$this->notFound();
		}
	}

	/** Keeps the token in the address out of caches and other sites' logs. */
	private function passwordlessPrivatePage(): void
	{
		header('Cache-Control: no-store');
		header('Referrer-Policy: no-referrer');
	}

	/** A POST with Pooch's CSRF token (csrfField() in the form), or back to the form with a message. */
	private function passwordlessRequirePost(): void
	{
		if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) !== 'POST') {
			header('Allow: POST');
			$this->halt(405, 'Method not allowed');
		}
		if (!csrfTokenIsValid()) {
			flash('error', 'Your session expired. Please try again.');
			$this->redirect($this->passwordlessStartPath());
		}
	}
}
