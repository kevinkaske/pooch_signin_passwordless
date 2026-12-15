# pooch_passwordless

Passwordless sign-in for [Pooch](https://github.com/kevinkaske/pooch) apps: people enter their email, and a one-time link signs
them in.

- Links work once and expire (30 minutes by default). Only a hash of each is stored.
- Using a link stops every other link for that address.
- Hourly limits for each email address and each visitor, which hold when requests are sent at the same time.
- Opening a link asks the person to confirm, so email scanners that open links don't use them up.
- New session id on sign-in, return paths only to your own site, and CSRF-checked POST-only actions.
- Your app sends the email and keeps its own users table.

Requires PHP 8.3+, Pooch 1.6+ and MySQL.

## Install

Until it's on Packagist, add the repository first:

```shell
composer config repositories.pooch_passwordless vcs https://github.com/kevinkaske/pooch_passwordless
composer require kevinkaske/pooch_passwordless:dev-main
```

## Set up

1. Copy `setup/20260101000000_create_sign_in_links.php` into `migrations/`, give it a current timestamp, and run
   `vendor/bin/phinx migrate`.
2. Copy `setup/auth_controller.php` to `controllers/`, and change its two methods to suit your app:
   `passwordlessSend()` emails the link, and `passwordlessUser()` returns the id of the user with an address (creating
   one if you like), or `null` to refuse them. The example sends with
   [pooch_mail](https://github.com/kevinkaske/pooch_mail) and needs a `users` table with a unique `email`.
3. Copy `setup/views/auth/` to `views/auth/`, and `setup/views/emails/` to `views/emails/`.
4. Copy `setup/jobs/prune_sign_in_links.php` to `jobs/`, and run it daily from cron.
5. Set `$config['sessions'] = true`, and `$config['address']` to your site's address: links are built from it.

The sign-in page is `/auth/login`. Sign out with a form that posts to `/auth/logout` and includes `csrfField()`.

To require sign-in, add `use PoochPasswordless\SignedIn;` to `ApplicationController`, and call
`$user_id = $this->requireSignIn();` in an action. Visitors come back to that page after signing in.

To let only existing users in, have `passwordlessSend()` return without sending when nobody has the address. The visitor
sees the same message either way.

## Settings

All optional, in `$config['passwordless']`:

| Key | Default | |
| --- | --- | --- |
| `table` | `sign_in_links` | The table links are kept in. |
| `link_minutes` | `30` | How long a link works, up to 1440. |
| `links_per_hour` | `3` | Links for one email address in an hour. `0` for no limit. |
| `links_per_ip_per_hour` | `10` | Links one IP address can ask for in an hour, across every email. `0` for no limit. |
| `session_key` | `user_id` | The `$_SESSION` key that holds the user's id. |
| `login_path`, `verify_path` | `/auth/login`, `/auth/verify` | Where those pages are, if you route them elsewhere. Change the copied views' addresses too. |
| `after_sign_in`, `after_sign_out` | `/` | Where people go next. |

The IP address is `$_SERVER['REMOTE_ADDR']`. Behind a proxy, have your web server set it to the visitor's address, or
everyone shares one limit.

## Without the controller

`PoochPasswordless\Links` works on its own, with your own controller and pages:

```php
$links = new PoochPasswordless\Links($this->db, $this->config);
```

| Method | |
| --- | --- |
| `create($email, $ip)` | A new link's token, or `null` over a limit. Throws `InvalidArgumentException` if it isn't an email address. |
| `email($token)` | The address a token would sign in, or `null`. Doesn't use it up. |
| `consume($token)` | Uses the token up and returns the address, or `null`. |
| `forget($email)` | Stops every link for an address, such as when its account is deleted. |
| `prune()` | Deletes links made over a day ago. Returns how many. |
| `Links::validEmail($input)` | A form field's address in lower case, or `null`. |

Call `regenerateSession()` when you sign someone in. Times are in UTC.

## Development

```shell
composer install
composer test
```

The tests need MySQL: they create a `pooch_passwordless_test` database, as `root` with no password unless
`POOCH_PASSWORDLESS_TEST_DB_HOST`, `POOCH_PASSWORDLESS_TEST_DB_USER` and `POOCH_PASSWORDLESS_TEST_DB_PASS` are set.

## License

MIT
