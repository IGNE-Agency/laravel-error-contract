# igne-agency/laravel-error-contract

Answers every API error of a Laravel application as [RFC 9457](https://www.rfc-editor.org/rfc/rfc9457) Problem Details (`application/problem+json`). The package renders, and brings one validation rule whose failures tell which check failed. It holds no documentation and knows no documentation tool.

```json
{
    "type": "https://www.rfc-editor.org/rfc/rfc9110#name-404-not-found",
    "title": "Not Found",
    "status": 404,
    "detail": "The article does not exist.",
    "instance": "/api/articles/1",
    "traceId": "9f6e3c1e-6d0b-4a7e-9a55-2c1b0f4a8d11",
    "code": "article_not_found"
}
```

## Requirements

- PHP 8.4
- Laravel 12 or 13

## Install

```bash
composer require igne-agency/laravel-error-contract
```

Nothing else has to be registered. To change the settings, publish the config:

```bash
php artisan vendor:publish --tag=error-contract-config
```

| Key | Default | Meaning |
|---|---|---|
| `paths` | `['api/*']` | The request paths whose errors are answered as Problem Details, as patterns of `Request::is()`. An error on any other path is left to Laravel. |
| `namespaces` | `['App\\', 'Igne\\']` | An HTTP exception declared in one of these namespaces is a named error. |
| `codes` | `[]` | A single class from outside those namespaces to name, or a class to give another code than its name. |

## What it does

- Every exception on a configured path becomes a Problem Details response.
- `code` is the key a client switches on: the class name of a named error (`article_not_found`), the reason phrase of the status (`not_found`) for any other exception.
- A validation error lists its `errors` per input, each with the `validation_rule_code` of the failed rule, Laravel's `message` and the parameters of the rule as `properties`.
- A password that fails Laravel's `Password` rule is answered per requirement it misses, not as `password`. See [Password requirements](#password-requirements).
- A rule of coded patterns answers the code of each pattern that does not match. See [A rule of coded patterns](#a-rule-of-coded-patterns).
- Every request gets a trace id in the log context, returned as `traceId`.
- Laravel's `password.confirm` answers a JSON request itself, which no exception handler sees. The package points that alias at a version that throws, so the 423 is a problem like any other (`password_confirmation_required`). Outside the configured paths Laravel renders the same status and message as before.

## Named errors

An error with a class of its own is told by that class. Nothing has to extend a class of this package:

```php
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * The article was removed or never existed.
 */
final class ArticleNotFoundException extends NotFoundHttpException
{
    public function __construct()
    {
        parent::__construct('The article does not exist.');
    }
}
```

- The class name is the `code`: `article_not_found`.
- The message is the `detail`, shown to the user, so it must be safe to show.
- The status comes from the exception, as for any HTTP exception.

This holds for an HTTP exception of the application and of any package in a configured namespace. A package that throws Symfony's HTTP exceptions therefore needs no dependency on this one, and answers Laravel's own errors when this package is not installed. `ProblemException` remains as an optional base class for a status Symfony has no exception for.

Any other exception, Symfony's and Laravel's own HTTP exceptions and those of a third party included, is answered with the `code` of its status and without a `detail`. To name one of a third party, list it in `codes`, or map it to an exception of your own with Laravel's `$exceptions->map()`.

## Password requirements

Laravel's `Password` rule checks its requirements on a validator of its own and hands back only their messages, so a validation error would name every one of them `password`. This package names each message by the rule Laravel itself fails it under:

```json
"password": [
    { "validation_rule_code": "min", "message": "The password field must be at least 8 characters.", "properties": { "min": 8 } },
    { "validation_rule_code": "password.mixed", "message": "The password field must contain at least one uppercase and one lowercase letter." },
    { "validation_rule_code": "password.numbers", "message": "The password field must contain at least one number." }
]
```

| What the password misses | `validation_rule_code` |
|---|---|
| The length | `min` or `max`, with the length in `properties` |
| A kind of character | `password.letters`, `password.mixed`, `password.numbers`, `password.symbols` |
| It appeared in a data leak (`uncompromised()`) | `password.uncompromised` |
| It is no string, or absent where `Password::required()` asks it | `string`, `required` |
| A rule added by name with `Password::rules()` (`starts_with:1`) | that rule, with its parameters |

- Nothing changes in a request: it keeps `Password::default()` or the rule written out. A package whose requests use the rule is answered the same way.
- A message is told by the rule whose message it is, with the messages and attribute names of the request. Nothing is checked again, so a password is not looked up a second time.
- A rule object or a closure added with `Password::rules()` has no name. Its message keeps the code `password`.

## A rule of coded patterns

A `regex:` rule fails as `regex`, whatever the value lacks. `Igne\ErrorContract\PatternRule` is a base class for a rule made of several patterns, each with a code and a message of its own:

```php
use Igne\ErrorContract\Pattern;
use Igne\ErrorContract\PatternRule;

final class PhoneNumber extends PatternRule
{
    public function patterns(): array
    {
        return [
            new Pattern('phone_number.prefix', '^(\+31|0)', __('validation.phone_number.prefix')),
            new Pattern('phone_number.digits', '^\+?[0-9]+$', __('validation.phone_number.digits')),
        ];
    }
}
```

```php
'phone_number' => ['required', 'string', new PhoneNumber],
```

```json
"phone_number": [
    { "validation_rule_code": "phone_number.prefix", "message": "The phone number must start with +31 or 0." }
]
```

- A pattern that does not match fails the input as a rule of its own, named by its code. `$validator->failed()` holds the codes, so the rule works the same with Laravel's own errors, where it shows its messages.
- The message of a pattern is the fallback. A request that has a message for the code (`'phone_number.phone_number.prefix' => '...'`) keeps it.
- A pattern is written without delimiters and flags, in the syntax PHP and JavaScript share, so the server and a client check the same expression. Both read it with the `u` flag, so `\p{L}` is a letter of any script on either side, and `$` is the very end of the value.
- Two things differ with the `u` flag, so a pattern stays away from them: JavaScript refuses an escape that is not needed (`\-`, `\_`) and a lone `{`, and `\d`, `\w` and `\b` know every script in PHP and only ASCII in JavaScript. Write `[0-9]` or `\p{N}`, whichever is meant.
- A value that is not UTF-8 matches no pattern.
- `patterns()` is public, so whatever lists the checks of an input for a client reads the codes and the patterns from the rule.

## Documentation

This package documents nothing. [`igne-agency/laravel-api-docs`](https://github.com/IGNE-Agency/laravel-api-docs) documents the errors of an API by asking the application what it answers, so it documents Problem Details when this package is installed, without the two referring to each other.

## Development

```bash
composer install
composer test
```

`tests/Packages` answers the errors of a real package that knows nothing of this one: [`igne-agency/laravel-auth`](https://github.com/IGNE-Agency/laravel-auth), installed for development only. A package is tested together with this one here, never in the package itself. The auth package needs Laravel 13, so on Laravel 12 it is left out and these tests define nothing.
