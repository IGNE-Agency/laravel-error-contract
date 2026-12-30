<?php

declare(strict_types=1);

use Igne\ErrorContract\AssignTraceId;
use Igne\ErrorContract\Problem;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Contracts\Validation\UncompromisedVerifier;
use Illuminate\Http\Request;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

it('answers a named error with its status, its message and the code of its class name', function () {
    $response = $this->getJson('/api/fixtures/articles/1');

    $this->assertProblem($response, 404, 'article_not_found')
        ->assertJson([
            'type' => 'https://www.rfc-editor.org/rfc/rfc9110#name-404-not-found',
            'title' => 'Not Found',
            'detail' => 'The article does not exist.',
            'instance' => '/api/fixtures/articles/1',
        ])
        ->assertJsonMissingPath('errors');

    expect(Str::isUuid($response->json('traceId')))->toBeTrue()
        ->and($response->json('traceId'))->toBe(Context::get(AssignTraceId::CONTEXT_KEY));
});

it('answers a validation error with the errors keyed by input, the failed rule and its parameters named after the placeholders of its message', function () {
    $response = $this->postJson('/api/fixtures/articles', ['summary' => 'lowercase', 'rating' => 9, 'tags' => [str_repeat('a', 21)]]);

    $this->assertValidationProblem($response, ['title', 'summary', 'rating', 'tags.0'])
        ->assertJson([
            'type' => 'https://www.rfc-editor.org/rfc/rfc9110#name-422-unprocessable-content',
            'title' => 'Unprocessable Content',
        ])
        ->assertExactJsonStructure(['type', 'title', 'status', 'detail', 'instance', 'traceId', 'code', 'errors'])
        ->assertJsonPath('errors', [
            'title' => [[
                'validation_rule_code' => 'required_without_all',
                'message' => __('validation.required_without_all', ['attribute' => 'title', 'values' => 'slug / subtitle']),
                'properties' => ['values' => ['slug', 'subtitle']],
            ]],
            'summary' => [[
                'validation_rule_code' => 'regex',
                'message' => __('validation.regex', ['attribute' => 'summary']),
            ]],
            'rating' => [[
                'validation_rule_code' => 'between',
                'message' => __('validation.between.numeric', ['attribute' => 'rating', 'min' => 1, 'max' => 5]),
                'properties' => ['min' => 1, 'max' => 5],
            ]],
            'tags.0' => [[
                'validation_rule_code' => 'max',
                'message' => __('validation.max.string', ['attribute' => 'tags.0', 'max' => 20]),
                'properties' => ['max' => 20],
            ]],
        ]);
});

it('summarises a validation error with the message Laravel gives the exception', function () {
    $response = $this->postJson('/api/fixtures/articles', ['rating' => 9]);

    expect($response->json('detail'))->toBe($response->exception->getMessage())
        ->and($response->json('detail'))->toStartWith($response->json('errors.title.0.message'));
});

it('gives the message of a rule object the code of its class', function () {
    $response = $this->postJson('/api/fixtures/articles', ['title' => 'Title', 'slug' => 'Upper']);

    $this->assertValidationProblem($response, 'slug')
        ->assertJsonPath('errors.slug', [['validation_rule_code' => 'lowercase', 'message' => 'The slug must be lowercase.']]);
});

it('answers each pattern a value does not match as a rule of its own, by the code of the pattern', function () {
    $response = $this->postJson('/api/fixtures/articles', ['title' => 'Title', 'alias' => '2 Articles']);

    $this->assertValidationProblem($response, 'alias')
        ->assertJsonPath('errors.alias', [
            ['validation_rule_code' => 'slug.characters', 'message' => 'The alias may only have lowercase letters, digits and dashes.'],
            ['validation_rule_code' => 'slug.start', 'message' => 'The alias must start with a letter.'],
        ]);
});

it('answers each requirement a password misses as the rule Laravel names it by, instead of the class of the Password rule', function () {
    $response = $this->postJson('/api/fixtures/articles', ['title' => 'Title', 'password' => '!!!']);

    $this->assertValidationProblem($response, 'password')
        ->assertJsonPath('errors.password', [
            ['validation_rule_code' => 'min', 'message' => __('validation.min.string', ['attribute' => 'password', 'min' => 8]), 'properties' => ['min' => 8]],
            ['validation_rule_code' => 'password.letters', 'message' => __('validation.password.letters', ['attribute' => 'password'])],
            ['validation_rule_code' => 'password.numbers', 'message' => __('validation.password.numbers', ['attribute' => 'password'])],
        ]);
});

it('names the requirements of a password next to the other rules of its input', function () {
    $response = $this->postJson('/api/fixtures/articles', ['title' => 'Title', 'new_password' => 'much-too-long-a-password']);

    $this->assertValidationProblem($response, 'new_password')
        ->assertJsonPath('errors.new_password.*.validation_rule_code', ['max', 'password.mixed', 'confirmed'])
        ->assertJsonPath('errors.new_password.0.properties', ['max' => 12]);
});

it('names a password that is not a string by the string rule', function () {
    $response = $this->postJson('/api/fixtures/articles', ['title' => 'Title', 'password' => 123]);

    $this->assertValidationProblem($response, 'password')
        ->assertJsonPath('errors.password.*.validation_rule_code', ['string', 'min']);
});

it('answers a leaked password as password.uncompromised, without looking it up again', function () {
    $verifier = new class implements UncompromisedVerifier
    {
        public int $lookups = 0;

        public function verify($data): bool
        {
            $this->lookups++;

            return false;
        }
    };
    $this->app->instance(UncompromisedVerifier::class, $verifier);

    $response = $this->postJson('/api/fixtures/articles', ['title' => 'Title', 'leaked_password' => 'password123']);

    $this->assertValidationProblem($response, 'leaked_password')
        ->assertJsonPath('errors.leaked_password.*.validation_rule_code', ['password.uncompromised']);

    expect($verifier->lookups)->toBe(1);
});

it('names a rule added to the Password rule by its own name, and keeps the code of the Password rule for one without a name', function () {
    $response = $this->postJson('/api/fixtures/articles', ['title' => 'Title', 'pin' => '23']);

    $this->assertValidationProblem($response, 'pin')
        ->assertJsonPath('errors.pin', [
            ['validation_rule_code' => 'min', 'message' => __('validation.min.string', ['attribute' => 'pin', 'min' => 4]), 'properties' => ['min' => 4]],
            ['validation_rule_code' => 'starts_with', 'message' => __('validation.starts_with', ['attribute' => 'pin', 'values' => '1']), 'properties' => ['values' => ['1']]],
            ['validation_rule_code' => 'password', 'message' => 'The pin is too easy to guess.'],
        ]);
});

function problemOf(array $data, array $rules, array $messages = [], array $attributes = []): Problem
{
    $validator = Validator::make($data, $rules, $messages, $attributes);

    expect($validator->fails())->toBeTrue();

    return Problem::fromException(new ValidationException($validator), Request::create('/api/fixtures/articles', 'POST'));
}

it('names the requirement by the message the request gives it', function () {
    $problem = problemOf(
        ['account' => ['secret' => 'abc']],
        ['account.secret' => [Password::min(8)->numbers()]],
        ['account.secret.min' => 'Use at least :min characters.', 'account.secret.password.numbers' => 'Add a digit.'],
        ['account.secret' => 'secret'],
    );

    expect($problem->errors)->toBe(['account.secret' => [
        ['validation_rule_code' => 'min', 'message' => 'Use at least 8 characters.', 'properties' => ['min' => 8]],
        ['validation_rule_code' => 'password.numbers', 'message' => 'Add a digit.'],
    ]]);
});

it('names a password the rule itself requires by the required rule', function () {
    $problem = problemOf([], ['recovery_password' => [Password::required()]]);

    expect($problem->errors)->toBe(['recovery_password' => [
        ['validation_rule_code' => 'required', 'message' => __('validation.required', ['attribute' => 'recovery password'])],
    ]]);
});

it('gives a message added without a rule the invalid code', function () {
    $response = $this->postJson('/api/fixtures/articles/1/publish');

    $this->assertValidationProblem($response, 'title')
        ->assertJsonPath('errors.title', [['validation_rule_code' => 'invalid', 'message' => 'The article is already published.']]);
});

it('answers an exception of the framework with the code, title and type of its status', function (Throwable $exception, int $status, string $code, string $title, string $type) {
    Route::get('api/fixtures/framework-exception', fn () => throw $exception);

    $this->assertProblem($this->getJson('/api/fixtures/framework-exception'), $status, $code)
        ->assertJson(['type' => $type, 'title' => $title, 'instance' => '/api/fixtures/framework-exception'])
        ->assertJsonMissingPath('detail');
})->with([
    'unauthenticated' => [new AuthenticationException, 401, 'unauthorized', 'Unauthorized', 'https://www.rfc-editor.org/rfc/rfc9110#name-401-unauthorized'],
    'denied authorization' => [new AuthorizationException, 403, 'forbidden', 'Forbidden', 'https://www.rfc-editor.org/rfc/rfc9110#name-403-forbidden'],
    'HTTP exception of Symfony' => [new ConflictHttpException('Not shown'), 409, 'conflict', 'Conflict', 'https://www.rfc-editor.org/rfc/rfc9110#name-409-conflict'],
    'expired CSRF token' => [new TokenMismatchException, 419, 'page_expired', 'Page Expired', 'about:blank'],
]);

it('answers an unknown path with a 404 whose code is the status', function () {
    $this->assertProblem($this->getJson('/api/fixtures/does-not-exist'), 404, 'not_found')
        ->assertJsonMissingPath('detail');
});

it('answers a throttled request with a 429 and keeps the headers of the exception', function () {
    Route::get('api/fixtures/throttled', fn () => response()->noContent())->middleware('throttle:1,1');

    $this->getJson('/api/fixtures/throttled')->assertNoContent();

    $this->assertProblem($this->getJson('/api/fixtures/throttled'), 429, 'too_many_requests')
        ->assertHeader('Retry-After')
        ->assertJsonPath('type', 'https://www.rfc-editor.org/rfc/rfc6585#section-4');
});

it('answers an unexpected error with a 500 whose detail is the message only while debugging', function (bool $debug, ?string $detail) {
    config(['app.debug' => $debug]);
    Route::get('api/fixtures/unexpected', fn () => throw new RuntimeException('Kaboom'));

    $response = $this->assertProblem($this->getJson('/api/fixtures/unexpected'), 500, 'internal_server_error');

    expect($response->json('detail'))->toBe($detail);
})->with([
    'debugging' => [true, 'Kaboom'],
    'not debugging' => [false, null],
]);

it('leaves an error outside the configured paths to Laravel', function () {
    $this->get('/does-not-exist')
        ->assertNotFound()
        ->assertHeader('Content-Type', 'text/html; charset=UTF-8');
});
