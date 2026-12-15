# Changelog

What changed in each release of pooch_signin_passwordless, named pooch_passwordless before 0.2.1.

## Unreleased
Nothing yet.

## [0.2.2] - 2026-12-15
- Works with pooch_signin 0.2 as well as 0.1. No code changes.
- The README covers using email links with pooch_signin 0.2's `accounts_by_email` setting.

## [0.2.1] - 2026-12-15
The package is now `kevinkaske/pooch_signin_passwordless`, to match other pooch_signin methods. No code changes: the
`PoochPasswordless` namespace, the `passwordless` method and setting names, and the tables are the same. In your app's
`composer.json`, replace `kevinkaske/pooch_passwordless` with `kevinkaske/pooch_signin_passwordless`.

## [0.2.0] - 2026-12-15
Email links are now a sign-in method for [pooch_signin](https://github.com/kevinkaske/pooch_signin), so an app can offer
them along with others. This breaks apps that use the 0.1 controller: see
[Upgrading](README.md#upgrading-from-01). `Links` hasn't changed, so apps that only use it have nothing to do.

### Added
- The method registers itself as `passwordless`, with an email form for the sign-in page.
- Email links can be added to an account, and can confirm one. A link sent for that only works in the browser that asked
  for it, and no other link can be added to an account.
- A migration that gives existing users their `passwordless` identity, so they keep their accounts. It lists users whose
  addresses differ only in capitals or spaces.

### Changed
- Requires Pooch 1.9.3 and pooch_signin.
- The pages are `/passwordless/start` and `/passwordless/verify/{token}`, instead of `/auth/login` and `/auth/verify/{token}`.
- The controller answers 404 when `$config['signin']['methods']` leaves out `passwordless`.

### Removed
- `SignedIn`, `ReturnPath`, sign-out, `passwordlessUser()` and `passwordlessSignedIn()`: pooch_signin has these.
- The `session_key`, `login_path`, `after_sign_in` and `after_sign_out` settings, which are now in `$config['signin']`.
  Leaving one in `$config['passwordless']` is an error that says so.

## [0.1.0] - 2026-12-15
The first release, based on the customer sign-in links in [Pouch](https://github.com/kevinkaske/pouch).

[0.2.2]: https://github.com/kevinkaske/pooch_signin_passwordless/compare/v0.2.1...v0.2.2
[0.2.1]: https://github.com/kevinkaske/pooch_signin_passwordless/compare/v0.2.0...v0.2.1
[0.2.0]: https://github.com/kevinkaske/pooch_signin_passwordless/compare/v0.1.0...v0.2.0
[0.1.0]: https://github.com/kevinkaske/pooch_signin_passwordless/releases/tag/v0.1.0
