# pooch_signin_passwordless

[Pooch Sign-in website](https://kevinkaske.github.io/pooch_signin/)

> **This was `kevinkaske/pooch_passwordless` until 0.2.1.** Only the package's name changed. To switch:
> `composer remove kevinkaske/pooch_passwordless`, then `composer require kevinkaske/pooch_signin_passwordless`.

Email link sign-in for [Pooch](https://github.com/kevinkaske/pooch) apps: people enter their email, and a one-time link
signs them in. It's a sign-in method for [pooch_signin](https://github.com/kevinkaske/pooch_signin), which keeps the
accounts, so an app can offer it alone or along with others, such as Google or passwords.

- Links work once and expire (30 minutes by default). Only a hash of each is stored.
- Using a link stops every other link for that address.
- Hourly limits for each email address and each visitor, which hold when requests are sent at the same time.
- Opening a link asks the person to confirm, so email scanners that open links don't use them up.
- A link asked for to add email sign-in to an account only works for that, in the browser that asked for it.
- Your app sends the email.

Requires PHP 8.3+, Pooch 1.9.3+, pooch_signin and MySQL.

Coming from 0.1? See [Upgrading](#upgrading-from-01).

## Install

```shell
composer require kevinkaske/pooch_signin_passwordless
```

This installs pooch_signin too.

## Set up

1. Set up [pooch_signin](https://github.com/kevinkaske/pooch_signin#install): its migration, controller and views, and
   `SignedIn` and `signinCreateUser()` in your `ApplicationController`. It has the sign-in page, sign-out,
   `requireSignIn()` and the account page.
2. Copy `setup/20260101000000_create_sign_in_links.php` into `migrations/`, give it a current timestamp, and run
   `vendor/bin/phinx migrate`.
3. Copy `setup/passwordless_controller.php` to `controllers/`, and change `passwordlessSend()` to email the link your
   way. The example sends with [pooch_mail](https://github.com/kevinkaske/pooch_mail).
4. Copy `setup/views/passwordless/` to `views/passwordless/`, and `setup/views/emails/` to `views/emails/`.
5. Copy `setup/jobs/prune_sign_in_links.php` to `jobs/`, and run it daily from cron.
6. Set `$config['sessions'] = true`, and `$config['address']` to your site's address: links are built from it.

Installing it registers the method, and its form appears on the sign-in page. If you list `methods` in
`$config['signin']`, include `'passwordless'`.

### Only letting existing users in

Send nothing to anyone else. They see the same message either way:

```php
protected function passwordlessSend(string $email, string $url, int $minutes): void{
	$identities = PoochSignin\Identities::fromSettings($this->db, $this->signinSettings());
	//Someone adding email sign-in to their account has no sign-in with it yet
	if($identities->userFor('passwordless', $email) === null && !$this->signinNeedsFreshSignIn('passwordless')){
		return;
	}
	$this->mailer()->send($email, 'Your sign-in link', 'sign_in', array('url' => $url, 'minutes' => $minutes));
}
```

When you make a user for someone, give them email sign-in too. The address must be in the form links use:

```php
$email = PoochPasswordless\Links::normalizeEmail($email);
$identities->link($user_id, 'passwordless', $email, array('email' => $email));
```

### With `accounts_by_email`

pooch_signin 0.2 adds the `accounts_by_email` setting, which makes the verified email address the account. Email links
need no changes for it: opening one always proves the address. A link for an address that an account already has, such as
from Google, signs straight in to that account, and a new address gets a new account. Read
[what it trusts](https://github.com/kevinkaske/pooch_signin#one-account-per-address) before turning it on.

If you only let existing users in, also send links to people whose account has the address from another method:

```php
if($identities->userFor('passwordless', $email) === null && $identities->usersOwningEmail($email) === array()
	&& !$this->signinNeedsFreshSignIn('passwordless')){
	return;
}
```

When upgrading from 0.1, the migration marks every address in `users.email` as verified. If your app let people change
that address without proving the new one is theirs, check for that before turning the setting on.

## Settings

All optional, in `$config['passwordless']`. Where people go before and after signing in is in pooch_signin's settings.

| Key | Default | |
| --- | --- | --- |
| `table` | `sign_in_links` | The table links are kept in. |
| `link_minutes` | `30` | How long a link works, up to 1440. One for adding email sign-in to an account works for 15 at most. |
| `links_per_hour` | `3` | Links for one email address in an hour. `0` for no limit. |
| `links_per_ip_per_hour` | `10` | Links one IP address can ask for in an hour, across every email. `0` for no limit. |
| `verify_path` | `/passwordless/verify` | The page links go to, if you route it elsewhere. |

The IP address is `$_SERVER['REMOTE_ADDR']`. Behind a proxy, have your web server set it to the visitor's address, or
everyone shares one limit.

## Upgrading from 0.1

In your `composer.json`, replace `kevinkaske/pooch_passwordless` with `"kevinkaske/pooch_signin_passwordless": "^0.2.1"`,
and remove this repository from `repositories` if you added it. Then run `composer update 'kevinkaske/*' -W`.

`PoochPasswordless\Links` hasn't changed. If that's all you use, with your own controller and accounts, update and
you're done: skip the rest.

Accounts, sessions and sign-out are pooch_signin's now. Everyone keeps their account, as long as you run the migration
in step 2 before anyone signs in with the new version. Without it, each person's next sign-in looks like a new person's.

1. Set up pooch_signin, as in its README. Move `session_key`, `login_path`, `after_sign_in` and `after_sign_out` from
   `$config['passwordless']` to `$config['signin']`. Keep `session_key` the same, so people stay signed in. The default
   `login_path` is now `/login`, which needs the route in pooch_signin's README.
2. Copy `setup/20260101000001_add_passwordless_identities.php` into `migrations/` with a timestamp after pooch_signin's
   own migration. If your users aren't in `users` with an `email`, change the names at the top. Then run
   `vendor/bin/phinx migrate` and read what it prints:
   - **Users with the same address** apart from capitals or spaces: the one 0.1 signed in keeps email sign-in, and the
     others are listed. They can't sign in by email until you combine them, or give them another address.
   - **Users skipped** because what they have isn't an email address. A link could never be sent to them.
3. Replace `controllers/auth_controller.php` with `setup/passwordless_controller.php`, keeping your
   `passwordlessSend()`. Creating a user moves from `passwordlessUser()` to `signinCreateUser()` in your
   `ApplicationController`, which must not look for an existing user by email. If `passwordlessUser()` refused people,
   see [Only letting existing users in](#only-letting-existing-users-in).
4. Replace `views/auth/` with `setup/views/passwordless/` and pooch_signin's `views/signin/`. Sign-out forms post to
   `/signin/logout`.
5. Rename in your code:

| 0.1 | 0.2 |
| --- | --- |
| `PoochPasswordless\SignedIn` | `PoochSignin\SignedIn` |
| `passwordlessUserId()` | `signinUserId()` |
| `passwordlessForgetUser()` | `signinForgetUser()` |
| `passwordlessSignedIn($user_id, $email)` | `signinSignedIn($user_id, $method, $profile)` |
| `PoochPasswordless\ReturnPath` | `PoochSignin\ReturnPath` |

Links emailed before the update go to `/auth/verify`, which is gone: those people ask for a new one.

Two things work differently:

- **Changing `users.email` no longer changes who can sign in.** The old address keeps working, and the new one doesn't.
  Have people add the new address and remove the old one on pooch_signin's account page.
- **Two users can have the same email**, when someone chooses a separate account instead of connecting. If `users.email`
  has a unique index, drop it, or set `one_account_per_email` in `$config['signin']`.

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

Call `regenerateSession()` when you sign someone in, if you don't use pooch_signin. Times are in UTC.

## Development

```shell
composer install
composer test
```

The tests need MySQL: they create a `pooch_passwordless_test` database, as `root` with no password unless
`POOCH_PASSWORDLESS_TEST_DB_HOST`, `POOCH_PASSWORDLESS_TEST_DB_USER` and `POOCH_PASSWORDLESS_TEST_DB_PASS` are set.

## License

MIT
