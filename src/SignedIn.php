<?php
declare(strict_types=1);

namespace PoochPasswordless;

/**
 * Who is signed in, for every controller. Use it in your ApplicationController:
 *
 *   class ApplicationController extends Controller{
 *       use PoochPasswordless\SignedIn;
 *   }
 *
 * and in an action that needs a signed-in user:
 *
 *   $userId = $this->requireSignIn();
 *
 * These are protected, so Pooch never routes a URL to them.
 */
trait SignedIn
{
	/** The signed-in user's id, or null. */
	protected function passwordlessUserId(): ?int
	{
		$id = $_SESSION[$this->passwordlessSettings()['session_key']] ?? null;
		return is_numeric($id) && (int) $id > 0 ? (int) $id : null;
	}

	/**
	 * The signed-in user's id. Anyone else is sent to sign in, and brought back afterwards to
	 * $returnPath (default: the page they asked for; only paths on this site are kept).
	 */
	protected function requireSignIn(?string $returnPath = null): int
	{
		$userId = $this->passwordlessUserId();
		if ($userId !== null) {
			return $userId;
		}
		ReturnPath::remember($returnPath ?? currentPath());
		$this->redirect($this->passwordlessSettings()['login_path']);
		return 0; // not reached: redirect() exits
	}

	/** Signs this visitor out, e.g. when their user no longer exists. */
	protected function passwordlessForgetUser(): void
	{
		unset($_SESSION[$this->passwordlessSettings()['session_key']]);
	}

	/** @return array<string,mixed> */
	protected function passwordlessSettings(): array
	{
		return Settings::fromConfig((array) $this->config);
	}
}
