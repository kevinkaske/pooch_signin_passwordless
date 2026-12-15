<?php
declare(strict_types=1);

namespace PoochPasswordless\Tests;

use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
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
			[['verify_path' => 'https://evil.example']],
			[['verify_path' => '//evil.example']],
			[['verify_path' => '/verify?x=1']],
		];
	}

	#[DataProvider('mistakes')]
	public function testMistakesThrow(array $settings): void
	{
		$this->expectException(InvalidArgumentException::class);
		Settings::fromConfig(['passwordless' => $settings]);
	}

	public function testSettingsTheCoreHasNowSayWhereTheyWent(): void
	{
		foreach (['session_key', 'login_path', 'after_sign_in', 'after_sign_out'] as $name) {
			try {
				Settings::fromConfig(['passwordless' => [$name => '/x']]);
				self::fail('expected an exception');
			} catch (InvalidArgumentException $e) {
				self::assertStringContainsString("\$config['signin']: {$name}", $e->getMessage());
			}
		}
	}
}
