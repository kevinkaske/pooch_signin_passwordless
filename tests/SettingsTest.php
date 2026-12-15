<?php
declare(strict_types=1);

namespace PoochPasswordless\Tests;

use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use PoochPasswordless\ReturnPath;
use PoochPasswordless\Settings;

final class SettingsTest extends TestCase
{
	public function testDefaults(): void
	{
		$settings = Settings::fromConfig([]);
		self::assertSame('sign_in_links', $settings['table']);
		self::assertSame(30, $settings['link_minutes']);
		self::assertSame(45, Settings::fromConfig(['passwordless' => ['link_minutes' => 45]])['link_minutes']);
	}

	public static function mistakes(): array
	{
		return [
			[['table' => 'links; DROP TABLE users']],
			[['table' => "links\n"]],
			[['link_minutes' => 0]],
			[['link_minutes' => 1441]],
			[['link_minutes' => '30']],
			[['links_per_hour' => -1]],
			[['links_per_ip_per_hour' => null]],
			[['session_key' => '']],
			[['after_sign_in' => 'https://evil.example']],
			[['login_path' => '//evil.example']],
		];
	}

	#[DataProvider('mistakes')]
	public function testMistakesThrow(array $settings): void
	{
		$this->expectException(InvalidArgumentException::class);
		Settings::fromConfig(['passwordless' => $settings]);
	}

	public function testReturnPathsStayOnThisSite(): void
	{
		$_SESSION = [];
		self::assertSame('/products/x?y=1', ReturnPath::safe('/products/x?y=1'));
		foreach (['https://evil.example', '//evil.example', '/\\evil.example', "/x\r\nSet-Cookie: a", '', 'x', null, ['/x']] as $bad) {
			self::assertSame('/home', ReturnPath::safe($bad, '/home'));
		}
		ReturnPath::remember('/orders');
		self::assertSame('/orders', ReturnPath::take());
		self::assertSame('/', ReturnPath::take(), 'once');
		ReturnPath::remember('/orders');
		ReturnPath::remember('//evil.example');
		self::assertSame('/', ReturnPath::take());
	}
}
