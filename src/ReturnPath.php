<?php
declare(strict_types=1);

namespace PoochPasswordless;

/** Where to send someone after they sign in: only ever a path on this site. */
final class ReturnPath
{
	public const SESSION_KEY = 'passwordless_return_to';

	/** $path if it's a path on this site like "/products/x?y=1", otherwise $fallback. */
	public static function safe(mixed $path, string $fallback = '/'): string
	{
		if (!is_string($path) || $path === '' || $path[0] !== '/' || str_starts_with($path, '//') || str_contains($path, '\\')) {
			return $fallback;
		}
		return preg_match('/[\x00-\x1f\x7f]/', $path) ? $fallback : $path;
	}

	/** Remember a path to return to after signing in. An unsafe one is dropped. */
	public static function remember(mixed $path): void
	{
		$safe = self::safe($path, '');
		if ($safe === '') {
			unset($_SESSION[self::SESSION_KEY]);
			return;
		}
		$_SESSION[self::SESSION_KEY] = $safe;
	}

	/** The remembered path (or $fallback), forgetting it. */
	public static function take(string $fallback = '/'): string
	{
		$path = self::safe($_SESSION[self::SESSION_KEY] ?? null, $fallback);
		unset($_SESSION[self::SESSION_KEY]);
		return $path;
	}
}
