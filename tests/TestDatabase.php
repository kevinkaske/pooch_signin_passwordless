<?php
declare(strict_types=1);

namespace PoochPasswordless\Tests;

use MysqliDb;

/**
 * A MySQL database named pooch_passwordless_test (created if missing), as root with no
 * password, or POOCH_PASSWORDLESS_TEST_DB_* environment variables.
 */
final class TestDatabase
{
	public const NAME = 'pooch_passwordless_test';

	/** A connection to a database with empty sign_in_links, users and signin_identities tables, or null without MySQL. */
	public static function create(): ?MysqliDb
	{
		mysqli_report(MYSQLI_REPORT_OFF);
		[$host, $user, $pass] = self::login();
		$server = @new \mysqli($host, $user, $pass);
		if ($server->connect_errno) {
			return null;
		}
		$server->query('CREATE DATABASE IF NOT EXISTS `'.self::NAME.'` CHARACTER SET utf8mb4');
		$server->close();
		$db = self::connect();
		// The same table as setup/20260101000000_create_sign_in_links.php
		$db->rawQuery('DROP TABLE IF EXISTS sign_in_links');
		$db->rawQuery('CREATE TABLE sign_in_links (
			id INT AUTO_INCREMENT PRIMARY KEY,
			email VARCHAR(254) NOT NULL,
			ip_address VARCHAR(45) NULL,
			token_hash CHAR(64) NOT NULL,
			expires_at DATETIME NOT NULL,
			created_at DATETIME NOT NULL,
			UNIQUE KEY token_hash (token_hash),
			KEY email_created (email, created_at),
			KEY ip_created (ip_address, created_at),
			KEY created_at (created_at)
		) DEFAULT CHARSET=utf8mb4');
		$db->rawQuery('DROP TABLE IF EXISTS signin_identities');
		$db->rawQuery('DROP TABLE IF EXISTS users');
		// No unique index, and compared exactly, so tests can have emails that differ only in case
		$db->rawQuery('CREATE TABLE users (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, email VARCHAR(254) COLLATE utf8mb4_bin NULL) DEFAULT CHARSET=utf8mb4');
		$migration = (string) file_get_contents(dirname(__DIR__).'/vendor/kevinkaske/pooch_signin/setup/20260101000000_create_signin_identities.php');
		preg_match('/CREATE TABLE .*?COLLATE=utf8mb4_unicode_ci/s', $migration, $create);
		$db->rawQuery($create[0]);
		return $db;
	}

	public static function connect(): MysqliDb
	{
		return new MysqliDb(...[...self::login(), self::NAME]);
	}

	/** @return array{string,string,string} */
	public static function login(): array
	{
		return [
			getenv('POOCH_PASSWORDLESS_TEST_DB_HOST') ?: 'localhost',
			getenv('POOCH_PASSWORDLESS_TEST_DB_USER') ?: 'root',
			getenv('POOCH_PASSWORDLESS_TEST_DB_PASS') ?: '',
		];
	}
}
